<?php

namespace App\Receipts\Matching;

use App\Enums\CatalogUnit;
use App\Models\CatalogProduct;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Links a printed receipt description to one catalog product by token scoring (spec 002 R15, plan 12.3).
 *
 * Pure: no database, deterministic. It never falls back to the second-best product.
 *
 * Processing-word guard (plan D12): a description that carries a processing or compound-product word the best product's
 * name does not carry ("SUCCO ANANAS" against "Ananas") is never linked, because token scoring alone cannot tell juice
 * from fruit.
 */
final class ProductMatcher
{
    /**
     * Words that carry no product information: connectors, "tipo", and units.
     *
     * @var list<string>
     */
    private const array STOP_WORDS = ['di', 'da', 'a', 'e', 'o', 'con', 'in', 'al', 'alla', 'del', 'della', 'x', 'tipo', 'g', 'gr', 'kg', 'ml', 'cl', 'l', 'lt', 'pz'];

    /**
     * Words that mark a processed, preserved, cooked or compound good (juice, jam, frozen, canned, snack, dessert...).
     * Written from general knowledge of Italian grocery receipts and from the tuning fixture only, never from the
     * holdout set. Singular and plural, masculine and feminine forms are listed because a receipt token matches a word
     * when it is equal to it or is a prefix of at least 3 characters ("SURG", "SCIROPP"). A word counts as present in a
     * product name by the same rule, so "Agli Bianchi Secchi" keeps "secchi". Extend the list here, in one place.
     *
     * @var list<string>
     */
    private const array PROCESSING_WORDS = [
        // Juices and drinks
        'succo', 'succhi', 'spremuta', 'centrifugato', 'estratto', 'frullato', 'smoothie', 'nettare', 'bevanda', 'bibita', 'sciroppo',
        // Jams, preserves, sauces, canned
        'confettura', 'marmellata', 'composta', 'passata', 'sugo', 'salsa', 'polpa', 'pelati', 'concentrato', 'conserva',
        'ketchup', 'maionese', 'pesto', 'scatola', 'sottaceto', 'sottaceti', 'sottolio', 'sciroppato', 'sciroppata', 'sciroppati', 'aceto',
        // Frozen, dried, cooked, fried
        'surgelato', 'surgelata', 'surgelati', 'surgelate', 'congelato', 'congelata', 'congelati', 'congelate',
        'essiccato', 'essiccata', 'essiccati', 'essiccate', 'disidratato', 'disidratata', 'disidratati', 'disidratate',
        'liofilizzato', 'fritto', 'fritta', 'fritti', 'fritte', 'cotto', 'cotta', 'cotti', 'cotte', 'precotto', 'precotta',
        'lessato', 'lessata', 'lesso', 'lesse', 'arrosto', 'grigliato', 'grigliata', 'grigliati', 'grigliate',
        'impanato', 'impanata', 'impanati', 'impanate', 'gratinato', 'ripieno', 'ripiena', 'ripieni', 'ripiene',
        // Snacks, sweets, dairy and ready meals
        'chips', 'patatine', 'yogurt', 'yoghurt', 'gelato', 'sorbetto', 'torta', 'crostata', 'biscotti', 'merendina', 'budino',
        'crema', 'purea', 'gnocchi', 'vellutata', 'minestrone', 'zuppa', 'brodo', 'polpette', 'burger', 'hamburger', 'spiedini', 'pizza',
    ];

    private const float PREFIX_SIMILARITY = 0.9;

    private const float DICE_FACTOR = 0.8;

    private const float MIN_DICE = 0.5;

    private const float DESCRIPTION_WEIGHT = 0.75;

    private const float PRODUCT_WEIGHT = 0.25;

    public function __construct(
        private readonly float $threshold,
        private readonly float $minLead,
    ) {
        if ($threshold <= 0.0 || $threshold > 1.0) {
            throw new InvalidArgumentException('The match threshold must be greater than 0 and at most 1.');
        }

        if ($minLead < 0.0 || $minLead >= 1.0) {
            throw new InvalidArgumentException('The match lead must be at least 0 and less than 1.');
        }
    }

    /**
     * @param  list<MatchCandidate>  $candidates
     */
    public function match(string $description, ?CatalogUnit $lineUnit, array $candidates): MatchOutcome
    {
        $descriptionTokens = $this->tokens($description);

        if ($descriptionTokens === []) {
            return new MatchOutcome(null, MatchReason::NoTokens, 0.0, 0.0);
        }

        $scored = [];
        foreach ($candidates as $candidate) {
            $scored[] = ['candidate' => $candidate, 'score' => $this->score($descriptionTokens, $this->tokens($candidate->name))];
        }

        usort($scored, fn (array $a, array $b): int => [$b['score'], $a['candidate']->id] <=> [$a['score'], $b['candidate']->id]);

        $best = $scored[0] ?? null;
        $bestScore = $best['score'] ?? 0.0;
        $secondScore = $scored[1]['score'] ?? 0.0;

        if ($best === null || $bestScore < $this->threshold) {
            return new MatchOutcome(null, MatchReason::BelowThreshold, $bestScore, $secondScore);
        }

        if ($bestScore - $secondScore < $this->minLead) {
            return new MatchOutcome(null, MatchReason::NoLead, $bestScore, $secondScore);
        }

        $productTokens = $this->tokens($best['candidate']->name);
        if (array_diff($this->processingWords($descriptionTokens), $this->processingWords($productTokens)) !== []) {
            return new MatchOutcome(null, MatchReason::ProcessedGood, $bestScore, $secondScore);
        }

        if ($lineUnit !== null && $lineUnit !== $best['candidate']->unit) {
            return new MatchOutcome(null, MatchReason::UnitMismatch, $bestScore, $secondScore);
        }

        return new MatchOutcome($best['candidate']->id, MatchReason::Linked, $bestScore, $secondScore);
    }

    /**
     * The processing words the tokens stand for, each once.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function processingWords(array $tokens): array
    {
        $found = [];
        foreach ($tokens as $token) {
            foreach (self::PROCESSING_WORDS as $word) {
                if ($token === $word || (strlen($token) >= 3 && str_starts_with($word, $token))) {
                    $found[$word] = true;
                }
            }
        }

        return array_map('strval', array_keys($found));
    }

    /**
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        $parts = preg_split('/[^a-z0-9]+/', Str::ascii(CatalogProduct::nameKey($text)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(
            $parts === false ? [] : $parts,
            fn (string $token): bool => strlen($token) >= 2
                && ! ctype_digit($token[0])
                && ! in_array($token, self::STOP_WORDS, true),
        ));
    }

    /**
     * @param  list<string>  $descriptionTokens
     * @param  list<string>  $productTokens
     */
    private function score(array $descriptionTokens, array $productTokens): float
    {
        if ($productTokens === []) {
            return 0.0;
        }

        $sum = 0.0;
        $explained = [];

        foreach ($descriptionTokens as $descriptionToken) {
            $bestSimilarity = 0.0;
            $bestIndex = null;
            foreach ($productTokens as $index => $productToken) {
                $similarity = $this->similarity($descriptionToken, $productToken);
                if ($similarity > $bestSimilarity) {
                    $bestSimilarity = $similarity;
                    $bestIndex = $index;
                }
            }
            $sum += $bestSimilarity;
            if ($bestIndex !== null) {
                $explained[$bestIndex] = true;
            }
        }

        $score = self::DESCRIPTION_WEIGHT * $sum / count($descriptionTokens)
            + self::PRODUCT_WEIGHT * count($explained) / count($productTokens);

        return round($score, 4);
    }

    private function similarity(string $descriptionToken, string $productToken): float
    {
        if ($descriptionToken === $productToken) {
            return 1.0;
        }

        if (strlen($descriptionToken) >= 3 && str_starts_with($productToken, $descriptionToken)) {
            return self::PREFIX_SIMILARITY;
        }

        $dice = $this->dice($descriptionToken, $productToken);

        return $dice >= self::MIN_DICE ? self::DICE_FACTOR * $dice : 0.0;
    }

    private function dice(string $a, string $b): float
    {
        $trigramsA = $this->trigrams($a);
        $trigramsB = $this->trigrams($b);

        if ($trigramsA === [] || $trigramsB === []) {
            return 0.0;
        }

        $common = count(array_intersect($trigramsA, $trigramsB));

        return 2 * $common / (count($trigramsA) + count($trigramsB));
    }

    /**
     * @return list<string>
     */
    private function trigrams(string $token): array
    {
        $grams = [];
        for ($i = 0; $i <= strlen($token) - 3; $i++) {
            $grams[substr($token, $i, 3)] = true;
        }

        return array_map('strval', array_keys($grams));
    }
}
