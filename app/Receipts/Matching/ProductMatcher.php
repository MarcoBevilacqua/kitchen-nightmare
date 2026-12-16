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
 * Fail-safe rules (plan D13): a wrong automatic link is permanent, so the best product is refused unless every
 * description token is explained by a token of its name or is a harmless label, and the first word of its name is
 * explained by a description token. An abbreviation needs 4 letters, and near-spelling is one letter of difference at
 * the end of the word only, so it never bridges two products (fagioli and fagiolini, finocchiona and finocchi).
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
     * Labels that never block a link when the product name does not carry them: organic, quality, origin, packaging.
     * Brands are not here on purpose. They earn no credit: an unmatched harmless token scores 0 like any other.
     * Extend the list here, in one place, and only with words that cannot change which product it is.
     *
     * @var list<string>
     */
    private const array HARMLESS_WORDS = [
        'bio', 'biologico', 'biologica', 'igp', 'dop', 'stg', 'extra',
        'fresco', 'fresca', 'freschi', 'fresche',
        'italia', 'italiano', 'italiana', 'italiani', 'italiane', 'nostrano', 'nostrana', 'nostrani', 'nostrane',
        'sicilia', 'puglia', 'calabria', 'campania', 'sardegna', 'lazio', 'toscana', 'veneto', 'piemonte', 'lombardia',
        'liguria', 'abruzzo', 'basilicata', 'umbria', 'marche', 'molise', 'emilia', 'romagna', 'friuli', 'trentino',
        'sfuso', 'sfusa', 'sfusi', 'sfuse', 'cat', 'categoria', 'vaschetta', 'retina', 'busta',
    ];

    private const int MIN_ABBREVIATION_LENGTH = 4;

    private const float PREFIX_SIMILARITY = 0.9;

    private const float SPELLING_SIMILARITY = 0.8;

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
        if ($this->hasUnexplainedToken($descriptionTokens, $productTokens)) {
            return new MatchOutcome(null, MatchReason::UnexplainedWord, $bestScore, $secondScore);
        }

        if (! $this->firstWordIsExplained($descriptionTokens, $productTokens)) {
            return new MatchOutcome(null, MatchReason::FirstWordMissing, $bestScore, $secondScore);
        }

        if ($lineUnit !== null && $lineUnit !== $best['candidate']->unit) {
            return new MatchOutcome(null, MatchReason::UnitMismatch, $bestScore, $secondScore);
        }

        return new MatchOutcome($best['candidate']->id, MatchReason::Linked, $bestScore, $secondScore);
    }

    /**
     * @param  list<string>  $descriptionTokens
     * @param  list<string>  $productTokens
     */
    private function hasUnexplainedToken(array $descriptionTokens, array $productTokens): bool
    {
        foreach ($descriptionTokens as $descriptionToken) {
            if (in_array($descriptionToken, self::HARMLESS_WORDS, true)) {
                continue;
            }

            $explained = false;
            foreach ($productTokens as $productToken) {
                if ($this->similarity($descriptionToken, $productToken) > 0.0) {
                    $explained = true;
                    break;
                }
            }

            if (! $explained) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $descriptionTokens
     * @param  list<string>  $productTokens
     */
    private function firstWordIsExplained(array $descriptionTokens, array $productTokens): bool
    {
        foreach ($descriptionTokens as $descriptionToken) {
            if ($this->similarity($descriptionToken, $productTokens[0]) > 0.0) {
                return true;
            }
        }

        return false;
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

    /**
     * 1.0 for equal tokens. 0.9 for an abbreviation: a prefix of at least 4 letters that ends on a consonant, because a
     * token that ends on a vowel is a whole word (fagioli is not an abbreviation of fagiolini). 0.8 for a spelling that
     * differs by one letter (banana/banane, aglio/agli), never two. Three-letter tokens only count when equal.
     */
    private function similarity(string $descriptionToken, string $productToken): float
    {
        if ($descriptionToken === $productToken) {
            return 1.0;
        }

        $length = strlen($descriptionToken);
        if ($length < self::MIN_ABBREVIATION_LENGTH) {
            return 0.0;
        }

        if (str_starts_with($productToken, $descriptionToken) && ! str_contains('aeiou', $descriptionToken[$length - 1])) {
            return self::PREFIX_SIMILARITY;
        }

        if ($this->differsOnlyInTheLastLetter($descriptionToken, $productToken)) {
            return self::SPELLING_SIMILARITY;
        }

        return 0.0;
    }

    /**
     * True when the tokens share every letter except the last: the last letter is substituted, or one extra or missing
     * last letter. A difference inside the word (pepe/pere, miele/mele, pesce/pesche) is a different word.
     */
    private function differsOnlyInTheLastLetter(string $a, string $b): bool
    {
        $lengthA = strlen($a);
        $lengthB = strlen($b);

        if (min($lengthA, $lengthB) < self::MIN_ABBREVIATION_LENGTH || abs($lengthA - $lengthB) > 1) {
            return false;
        }

        $shared = min($lengthA, $lengthB) - ($lengthA === $lengthB ? 1 : 0);

        return $a !== $b && substr($a, 0, $shared) === substr($b, 0, $shared);
    }
}
