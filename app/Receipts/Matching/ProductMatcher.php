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
 */
final class ProductMatcher
{
    /**
     * Words that carry no product information: connectors, "tipo", and units.
     *
     * @var list<string>
     */
    private const array STOP_WORDS = ['di', 'da', 'a', 'e', 'o', 'con', 'in', 'al', 'alla', 'del', 'della', 'x', 'tipo', 'g', 'gr', 'kg', 'ml', 'cl', 'l', 'lt', 'pz'];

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

        if ($lineUnit !== null && $lineUnit !== $best['candidate']->unit) {
            return new MatchOutcome(null, MatchReason::UnitMismatch, $bestScore, $secondScore);
        }

        return new MatchOutcome($best['candidate']->id, MatchReason::Linked, $bestScore, $secondScore);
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
