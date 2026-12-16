<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Receipts\Matching\MatchCandidate;
use App\Receipts\Matching\MatchOutcome;
use App\Receipts\Matching\MatchReason;
use App\Receipts\Matching\ProductMatcher;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 plan section 12.3 (R15, AC-51, AC-53, AC-70, AC-71). Pure class, no framework.
 *
 * Shapes assumed (plan 12.3):
 * - `new ProductMatcher(float $threshold, float $minLead)`, throws `InvalidArgumentException` outside
 *   `0 < threshold <= 1` and `0 <= minLead < 1`.
 * - `match(string $description, ?CatalogUnit $lineUnit, list<MatchCandidate> $candidates): MatchOutcome`
 * - `new MatchCandidate(int $id, string $name, CatalogUnit $unit)` (readonly, public properties).
 * - `MatchOutcome` (readonly): `?int $catalogProductId`, `MatchReason $reason`, `float $bestScore`, `float $secondScore`.
 * - `MatchReason`: `Linked`, `NoTokens`, `BelowThreshold`, `NoLead`, `UnitMismatch`.
 * The candidates are only the products visible to the User (D8): the matcher has no visibility flag.
 *
 * Fail-safe rules (Review 4 S4, user decision), replacing the processing-word guard: every description token must be
 * explained by a token of the product name (exact, prefix of 4+ letters, near-spelling) or by a harmless label; the first
 * word of the product name must be explained by a description token; a 3-letter token only counts when it equals a word;
 * near-spelling must not bridge different products. The tests assert `null` for the new refusals and not a
 * `MatchReason` case, because the implementer names the new reason.
 */
class ProductMatcherTest extends TestCase
{
    private function matcher(float $threshold = 0.6, float $minLead = 0.1): ProductMatcher
    {
        return new ProductMatcher($threshold, $minLead);
    }

    private function candidate(int $id, string $name, CatalogUnit $unit = CatalogUnit::Kg): MatchCandidate
    {
        return new MatchCandidate($id, $name, $unit);
    }

    /**
     * @return list<MatchCandidate>
     */
    private function fruitCandidates(): array
    {
        return [
            $this->candidate(1, 'Banane'),
            $this->candidate(2, 'Ananas'),
            $this->candidate(6, 'Mele Delicious Rosse'),
            $this->candidate(7, 'Mele Golden Delicious'),
            $this->candidate(9, 'Pesche Pasta Gialla'),
            $this->candidate(10, 'Pesche Percoche'),
            $this->candidate(3, 'Limoni Gialli'),
            $this->candidate(4, 'Limoni Verdelli'),
            $this->candidate(16, 'Insalata Lattuga Romana'),
        ];
    }

    public function test_ac51_unique_best_match_above_threshold_is_linked(): void
    {
        $outcome = $this->matcher()->match('BANANE', null, $this->fruitCandidates());

        $this->assertSame(1, $outcome->catalogProductId);
        $this->assertSame(MatchReason::Linked, $outcome->reason);
        $this->assertEqualsWithDelta(1.0, $outcome->bestScore, 0.0001);
        $this->assertLessThan($outcome->bestScore, $outcome->secondScore);
    }

    public function test_ac51_abbreviated_description_is_linked_to_the_full_name(): void
    {
        $outcome = $this->matcher()->match('INSAL ROMANA', null, $this->fruitCandidates());

        $this->assertSame(16, $outcome->catalogProductId);
        $this->assertSame(MatchReason::Linked, $outcome->reason);
    }

    public function test_ac51_extra_words_in_the_product_prefer_the_closer_name(): void
    {
        $outcome = $this->matcher()->match('MELE GOLD', null, $this->fruitCandidates());

        $this->assertSame(7, $outcome->catalogProductId);
    }

    public function test_ac51_brand_word_is_not_harmless_and_blocks_the_link(): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('BANANE CHIQUITA', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertNotSame(MatchReason::Linked, $outcome->reason);
    }

    public function test_ac51_empty_candidate_list_links_nothing(): void
    {
        $outcome = $this->matcher()->match('BANANE', null, []);

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::BelowThreshold, $outcome->reason);
        $this->assertSame(0.0, $outcome->bestScore);
    }

    public function test_ac53_incompatible_unit_leaves_the_line_unlinked(): void
    {
        $outcome = $this->matcher()->match('BANANE', CatalogUnit::Piece, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::UnitMismatch, $outcome->reason);
    }

    public function test_ac53_compatible_unit_is_linked(): void
    {
        $outcome = $this->matcher()->match('BANANE', CatalogUnit::Kg, $this->fruitCandidates());

        $this->assertSame(1, $outcome->catalogProductId);
        $this->assertSame(MatchReason::Linked, $outcome->reason);
    }

    public function test_ac53_line_without_unit_matches_any_product_unit(): void
    {
        $candidates = [$this->candidate(1, 'Uova', CatalogUnit::Piece), $this->candidate(2, 'Latte', CatalogUnit::L)];

        $this->assertSame(1, $this->matcher()->match('UOVA', null, $candidates)->catalogProductId);
        $this->assertSame(2, $this->matcher()->match('LATTE', null, $candidates)->catalogProductId);
    }

    public function test_ac53_unit_mismatch_never_falls_back_to_another_product(): void
    {
        $candidates = [
            $this->candidate(1, 'Mele Golden Delicious', CatalogUnit::Kg),
            $this->candidate(2, 'Mele Delicious Rosse', CatalogUnit::Piece),
        ];

        $outcome = $this->matcher()->match('MELE GOLDEN DELICIOUS', CatalogUnit::Piece, $candidates);

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::UnitMismatch, $outcome->reason);
    }

    public function test_ac53_a_product_that_is_not_a_candidate_is_never_linked(): void
    {
        $candidates = [$this->candidate(1, 'Banane')];

        $outcome = $this->matcher()->match('ANANAS', null, $candidates);

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::BelowThreshold, $outcome->reason);
    }

    public function test_ac53_best_visible_candidate_is_linked_when_the_better_product_is_not_offered(): void
    {
        $candidates = [$this->candidate(7, 'Mele Golden Delicious'), $this->candidate(1, 'Banane')];

        $outcome = $this->matcher()->match('MELE DELICIOUS', null, $candidates);

        $this->assertSame(7, $outcome->catalogProductId);
    }

    public function test_ac70_below_threshold_leaves_unlinked(): void
    {
        $outcome = $this->matcher()->match('PASTA DE CECCO', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::BelowThreshold, $outcome->reason);
        $this->assertLessThan(0.6, $outcome->bestScore);
    }

    /**
     * S4: a one-word product plus one unrelated receipt word scores 0.625 (0.75 x 1/2 + 0.25) and was linked.
     * A processed good (juice, jam, cake) is not the fresh product.
     */
    public function test_ac70_processed_good_on_a_one_word_product_is_not_linked(): void
    {
        $matcher = $this->matcher(0.55, 0.1);

        foreach (['SUCCO ANANAS', 'ANANAS SCIROPPATO'] as $description) {
            $alone = $matcher->match($description, null, [$this->candidate(2, 'Ananas')]);
            $this->assertNull($alone->catalogProductId, $description.' against Ananas alone (score '.$alone->bestScore.')');

            $list = $matcher->match($description, null, $this->fruitCandidates());
            $this->assertNull($list->catalogProductId, $description.' against the candidate list (score '.$list->bestScore.')');
        }

        $this->assertNull($matcher->match('SUCCO CAROTE', null, [$this->candidate(31, 'Carote')])->catalogProductId);
        $this->assertNull($matcher->match('CLEMENTINE SUCCO', null, [$this->candidate(5, 'Clementine')])->catalogProductId);
    }

    /**
     * @return list<MatchCandidate>
     */
    private function failSafeCandidates(): array
    {
        return [
            $this->candidate(1, 'Banane'),
            $this->candidate(2, 'Ananas'),
            $this->candidate(9, 'Pesche Pasta Gialla'),
            $this->candidate(10, 'Pesche Percoche'),
            $this->candidate(11, 'Uva Baresana'),
            $this->candidate(12, 'Uva Italia O Moscato'),
            $this->candidate(16, 'Insalata Lattuga Romana'),
            $this->candidate(20, 'Spinaci A Foglia Liscia O Riccia'),
            $this->candidate(23, 'Cetrioli'),
            $this->candidate(25, 'Pomodori Da Insalata Ciliegini Rossi A Grappolo'),
            $this->candidate(26, 'Pomodori Da Insalata Datterini'),
            $this->candidate(27, 'Pomodori Da Sugo Tipo San Marzano'),
            $this->candidate(30, 'Fagiolini Metis (filiformi, Cornetti)'),
            $this->candidate(31, 'Carote'),
            $this->candidate(32, 'Agli Bianchi Secchi'),
            $this->candidate(35, 'Cipolle Rosse'),
            $this->candidate(36, 'Finocchi Tondi'),
            $this->candidate(37, 'Patate Comuni Lunghe'),
        ];
    }

    /**
     * Rule 1: a description token that neither the product name nor the harmless list explains blocks the link,
     * whether it is a brand, a preserve, a cut or a word the matcher has never seen.
     *
     * @return array<string, array{string}>
     */
    public static function unexplainedWords(): array
    {
        return [
            'brand' => ['BANANE CHIQUITA'],
            'candied' => ['ANANAS CANDITO'],
            'sweet and sour' => ['CETRIOLI AGRODOLCE'],
            'sweet and sour, with a stop word' => ['CIPOLLE ROSSE IN AGRODOLCE'],
            'canned' => ['POMODORI CILIEGINI LATTINA'],
            'grated' => ['CAROTE GRATTUGIATE'],
            'a word nobody listed' => ['CAROTE ZZXQ'],
            'juice, still blocked' => ['SUCCO ANANAS'],
        ];
    }

    #[DataProvider('unexplainedWords')]
    public function test_ac70_unexplained_word_blocks_the_link(string $description): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match($description, null, $this->failSafeCandidates());

        $this->assertNull($outcome->catalogProductId, $description.' (score '.$outcome->bestScore.')');
        $this->assertNotSame(MatchReason::Linked, $outcome->reason);
    }

    public function test_ac70_unexplained_word_blocks_the_link_even_against_a_single_candidate(): void
    {
        $matcher = $this->matcher(0.55, 0.1);

        $this->assertNull($matcher->match('CAROTE GRATTUGIATE', null, [$this->candidate(31, 'Carote')])->catalogProductId);
        $this->assertSame(31, $matcher->match('CAROTE', null, [$this->candidate(31, 'Carote')])->catalogProductId);
    }

    /**
     * Rule 1: the harmless labels. Assumed list (from the task): organic, quality, origin and packaging words. The
     * implementer may add more, never fewer.
     *
     * @return array<string, array{string}>
     */
    public static function harmlessWords(): array
    {
        $words = [
            'bio', 'biologico', 'igp', 'dop', 'stg', 'extra', 'fresco', 'fresca', 'freschi', 'fresche',
            'italia', 'italiano', 'italiane', 'nostrano', 'nostrane', 'sicilia', 'puglia', 'calabria',
            'sfuso', 'sfuse', 'cat', 'categoria', 'vaschetta', 'retina', 'busta',
        ];

        return array_combine($words, array_map(fn (string $word): array => [$word], $words));
    }

    #[DataProvider('harmlessWords')]
    public function test_ac70_harmless_words_do_not_block(string $word): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('CAROTE '.strtoupper($word), null, $this->failSafeCandidates());

        $this->assertSame(31, $outcome->catalogProductId, $word.' (score '.$outcome->bestScore.', '.$outcome->reason->name.')');
        $this->assertSame(MatchReason::Linked, $outcome->reason);
    }

    public function test_ac70_a_harmless_word_does_not_help_a_product_that_does_not_carry_the_other_words(): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('UVA ITALIA', null, $this->failSafeCandidates());

        $this->assertSame(12, $outcome->catalogProductId);
        $this->assertGreaterThanOrEqual(0.1, $outcome->bestScore - $outcome->secondScore);
    }

    public function test_ac70_harmless_words_alone_never_link(): void
    {
        foreach (['BIO', 'BIO ITALIA', 'EXTRA FRESCO'] as $description) {
            $this->assertNull($this->matcher(0.55, 0.1)->match($description, null, $this->failSafeCandidates())->catalogProductId, $description);
        }
    }

    public function test_ac70_first_word_of_the_product_must_match(): void
    {
        $matcher = $this->matcher(0.55, 0.1);
        $candidates = $this->failSafeCandidates();

        foreach (['PASTA', 'PASTA GIALLA', 'PESCHE PASTA BIANCA', 'GIALLA'] as $description) {
            $this->assertNull($matcher->match($description, null, $candidates)->catalogProductId, $description);
        }
        $this->assertNull($matcher->match('LATTUGA ROMANA', null, $candidates)->catalogProductId, 'first word Insalata is missing');

        $this->assertSame(9, $matcher->match('PESCHE PASTA GIALLA', null, $candidates)->catalogProductId);
        $this->assertSame(16, $matcher->match('INSALATA ROMANA', null, $candidates)->catalogProductId);
        $this->assertSame(16, $matcher->match('INSAL ROMANA', null, $candidates)->catalogProductId);
    }

    public function test_ac70_three_letter_prefix_does_not_count(): void
    {
        $matcher = $this->matcher(0.55, 0.1);
        $candidates = $this->failSafeCandidates();

        foreach (['PES PERCOCHE', 'PES PASTA GIALLA', 'SPI FOGLIA', 'POM SAN MARZ', 'POM SAN MAR', 'PAT COMUNI', 'PAT COM LUNGHE'] as $description) {
            $outcome = $matcher->match($description, null, $candidates);
            $this->assertNull($outcome->catalogProductId, $description.' (score '.$outcome->bestScore.')');
        }

        $this->assertSame(10, $matcher->match('PESC PERCOCHE', null, $candidates)->catalogProductId);
        $this->assertSame(9, $matcher->match('PESC PASTA GIAL', null, $candidates)->catalogProductId);
        $this->assertSame(37, $matcher->match('PATAT COMUNI', null, $candidates)->catalogProductId);
        $this->assertSame(20, $matcher->match('SPIN FOGLIA', null, $candidates)->catalogProductId);
        $this->assertSame(27, $matcher->match('POMOD SAN MARZ', null, $candidates)->catalogProductId);
    }

    public function test_ac70_three_letter_token_counts_when_it_is_equal_to_a_word(): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('UVA BARESANA', null, $this->failSafeCandidates());

        $this->assertSame(11, $outcome->catalogProductId);
    }

    /**
     * Rule 4. FAGIOLI is a prefix of Fagiolini and a near spelling of it, FINOCCHIONA (a salami) and FINOCCHIETTO (an
     * herb) are near spellings of Finocchi, PERINI of Datterini, CIPOLLOTTO of Cipolle: all different products.
     * Suggested mechanism, not asserted: near-spelling and prefixes accept a difference of one letter at most
     * (banana/banane, cavolfiore/cavolfiori, aglio/agli, finocchio/finocchi), never two or more.
     */
    public function test_ac70_near_spelling_does_not_bridge_different_products(): void
    {
        $matcher = $this->matcher(0.55, 0.1);
        $candidates = $this->failSafeCandidates();

        foreach (['FAGIOLI', 'FINOCCHIONA', 'FINOCCHIETTO', 'POMODORI PERINI', 'CIPOLLOTTO ROSSO'] as $description) {
            $outcome = $matcher->match($description, null, $candidates);
            $this->assertNull($outcome->catalogProductId, $description.' (score '.$outcome->bestScore.')');
        }
    }

    public function test_ac70_near_spelling_still_accepts_singular_and_plural(): void
    {
        $matcher = $this->matcher(0.55, 0.1);
        $candidates = [
            ...$this->failSafeCandidates(),
            $this->candidate(14, 'Cavolfiori Bianchi'),
            $this->candidate(34, 'Cipolle Bianche'),
        ];

        $this->assertSame(1, $matcher->match('BANANA', null, $candidates)->catalogProductId);
        $this->assertSame(14, $matcher->match('CAVOLFIORE', null, $candidates)->catalogProductId);
        $this->assertSame(32, $matcher->match('AGLIO', null, $candidates)->catalogProductId);
        $this->assertSame(36, $matcher->match('FINOCCHIO', null, $candidates)->catalogProductId);
        $this->assertSame(35, $matcher->match('CIPOLLA ROSSA', null, $candidates)->catalogProductId);
        $this->assertSame(30, $matcher->match('FAGIOLINI', null, $candidates)->catalogProductId);
        $this->assertSame(10, $matcher->match('PESCHE PERCOCHE', null, $candidates)->catalogProductId);
    }

    /**
     * S4 remainder (Review 5, D13): the one-letter difference is allowed only at the end of the word (Italian
     * singular/plural and gender endings). A difference in the middle links a different product. Each description is
     * tried against a single candidate, so no tie between two products can hide the wrong link.
     */
    public function test_ac70_near_spelling_only_at_the_end_of_the_word(): void
    {
        $matcher = $this->matcher(0.55, 0.1);

        $cases = [
            'PEPE against Pere Abate Fetel' => ['PEPE', $this->candidate(3, 'Pere Abate Fetel')],
            'PERLE against Pere Abate Fetel' => ['PERLE', $this->candidate(3, 'Pere Abate Fetel')],
            'MIELE against Mele Golden Delicious' => ['MIELE', $this->candidate(7, 'Mele Golden Delicious')],
            'PESCE against Pesche Percoche' => ['PESCE', $this->candidate(10, 'Pesche Percoche')],
        ];

        foreach ($cases as $label => [$description, $candidate]) {
            $outcome = $matcher->match($description, null, [$candidate]);

            $this->assertNull($outcome->catalogProductId, $label.' (score '.$outcome->bestScore.')');
            $this->assertNotSame(MatchReason::Linked, $outcome->reason, $label);
        }
    }

    public function test_ac70_unexplained_word_is_refused_with_its_own_reason(): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('CAROTE GRATTUGIATE', null, [$this->candidate(31, 'Carote')]);

        $this->assertNull($outcome->catalogProductId);
        $this->assertGreaterThanOrEqual(0.55, $outcome->bestScore, 'precondition: threshold met, so only rule 1 refuses');
        $this->assertSame(MatchReason::UnexplainedWord, $outcome->reason);
    }

    public function test_ac70_missing_first_word_is_refused_with_its_own_reason(): void
    {
        $outcome = $this->matcher(0.55, 0.1)->match('LATTUGA ROMANA', null, [$this->candidate(16, 'Insalata Lattuga Romana')]);

        $this->assertNull($outcome->catalogProductId);
        $this->assertGreaterThanOrEqual(0.55, $outcome->bestScore, 'precondition: threshold met, so only rule 2 refuses');
        $this->assertSame(MatchReason::FirstWordMissing, $outcome->reason);
    }

    /**
     * N14. The best candidate is refused (its first word is not in the description), and the second best would link
     * on its own (threshold and lead met). The matcher must not try it.
     */
    public function test_ac70_rejected_best_candidate_never_falls_back_to_a_qualifying_second_best(): void
    {
        $matcher = $this->matcher(0.55, 0.05);
        $refused = $this->candidate(9, 'Pesche Pasta Gialla');
        $second = $this->candidate(50, 'Pasta Gialla Integrale Italiana Grande');

        $secondAlone = $matcher->match('PASTA GIALLA', null, [$second]);
        $this->assertSame(50, $secondAlone->catalogProductId, 'precondition: the second best links on its own');

        $both = $matcher->match('PASTA GIALLA', null, [$refused, $second]);

        $this->assertGreaterThan($both->secondScore, $both->bestScore, 'precondition: the refused candidate scores best');
        $this->assertGreaterThanOrEqual(0.05, $both->bestScore - $both->secondScore, 'precondition: lead met');
        $this->assertGreaterThanOrEqual(0.55, $both->secondScore, 'precondition: second best above the threshold');
        $this->assertNull($both->catalogProductId);
        $this->assertNotSame(MatchReason::Linked, $both->reason);
    }

    public function test_ac70_threshold_is_inclusive_and_configurable(): void
    {
        $score = $this->matcher(0.01)->match('MELE GOLD', null, $this->fruitCandidates())->bestScore;

        $linked = $this->matcher($score)->match('MELE GOLD', null, $this->fruitCandidates());
        $unlinked = $this->matcher(min(1.0, $score + 0.01))->match('MELE GOLD', null, $this->fruitCandidates());

        $this->assertSame(7, $linked->catalogProductId);
        $this->assertNull($unlinked->catalogProductId);
        $this->assertSame(MatchReason::BelowThreshold, $unlinked->reason);
    }

    public function test_ac70_insufficient_lead_over_the_second_best_leaves_unlinked(): void
    {
        $outcome = $this->matcher()->match('PESCHE', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::NoLead, $outcome->reason);
        $this->assertGreaterThanOrEqual(0.6, $outcome->bestScore);
        $this->assertLessThan(0.1, $outcome->bestScore - $outcome->secondScore);
    }

    public function test_ac70_tie_between_varieties_leaves_unlinked(): void
    {
        $outcome = $this->matcher()->match('LIMONI', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::NoLead, $outcome->reason);
        $this->assertSame($outcome->bestScore, $outcome->secondScore);
    }

    public function test_ac70_never_falls_back_to_the_second_best(): void
    {
        $outcome = $this->matcher()->match('MELE', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::NoLead, $outcome->reason);
    }

    public function test_ac70_lead_is_configurable(): void
    {
        $candidates = $this->fruitCandidates();

        $this->assertNull($this->matcher(0.6, 0.1)->match('PESCHE', null, $candidates)->catalogProductId);
        $this->assertSame(10, $this->matcher(0.6, 0.0)->match('PESCHE', null, $candidates)->catalogProductId);
    }

    public function test_ac70_description_without_tokens_is_not_linked(): void
    {
        $outcome = $this->matcher()->match('1 KG 500 G', null, $this->fruitCandidates());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::NoTokens, $outcome->reason);
    }

    public function test_ac70_unrelated_description_scores_zero(): void
    {
        $outcome = $this->matcher()->match('TAVOLA', null, [$this->candidate(1, 'Banane')]);

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(0.0, $outcome->bestScore);
    }

    public function test_ac71_same_input_gives_the_same_result(): void
    {
        $matcher = $this->matcher();
        $candidates = $this->fruitCandidates();

        foreach (['BANANE CHIQUITA', 'PESCHE', 'LIMONI', 'PASTA DE CECCO', 'MELE GOLD'] as $description) {
            $first = $matcher->match($description, null, $candidates);

            $this->assertEquals($first, $matcher->match($description, null, $candidates));
            $this->assertEquals($first, $this->matcher()->match($description, null, $candidates));
        }
    }

    public function test_ac71_candidate_order_does_not_change_the_result(): void
    {
        $candidates = $this->fruitCandidates();
        $reversed = array_reverse($candidates);
        $rotated = [...array_slice($candidates, 3), ...array_slice($candidates, 0, 3)];

        foreach (['BANANE CHIQUITA', 'PESCHE', 'LIMONI', 'MELE GOLD', 'INSAL ROMANA', 'PASTA DE CECCO'] as $description) {
            $expected = $this->matcher()->match($description, null, $candidates);

            $this->assertEquals($expected, $this->matcher()->match($description, null, $reversed), $description);
            $this->assertEquals($expected, $this->matcher()->match($description, null, $rotated), $description);
        }
    }

    public function test_ac71_scores_are_rounded_to_four_decimals(): void
    {
        $outcome = $this->matcher()->match('CAVOLFIORE', null, [$this->candidate(14, 'Cavolfiori Bianchi')]);

        $this->assertSame(round($outcome->bestScore, 4), $outcome->bestScore);
    }

    public function test_normalisation_folds_accents_and_apostrophes_and_ignores_case(): void
    {
        $candidates = [$this->candidate(1, 'Caffè Macinato'), $this->candidate(2, 'Banane')];

        $this->assertSame(1, $this->matcher()->match("CAFFE' MACINATO", null, $candidates)->catalogProductId);
        $this->assertSame(1, $this->matcher()->match('caffè macinato', null, $candidates)->catalogProductId);
        $this->assertSame(1, $this->matcher()->match('Caffe Macinato', null, $candidates)->catalogProductId);
    }

    #[DataProvider('droppedTokens')]
    public function test_normalisation_drops_stop_words_and_size_tokens(string $description): void
    {
        $outcome = $this->matcher()->match($description, null, [$this->candidate(1, 'Banane'), $this->candidate(2, 'Ananas')]);

        $this->assertSame(1, $outcome->catalogProductId, $description);
        $this->assertEqualsWithDelta(1.0, $outcome->bestScore, 0.0001, $description);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function droppedTokens(): array
    {
        return [
            'weight in kg' => ['BANANE 1 KG'],
            'glued weight' => ['BANANE 500G'],
            'glued decimal weight' => ['BANANE 1.5KG'],
            'pieces' => ['BANANE X 2 PZ'],
            'stop words' => ['BANANE DI CON IN'],
            'liter unit' => ['BANANE 1 LT'],
            'single character token' => ['BANANE K'],
        ];
    }

    public function test_normalisation_prefix_of_at_least_four_characters_counts_as_abbreviation(): void
    {
        $candidates = [$this->candidate(7, 'Mele Golden Delicious'), $this->candidate(3, 'Pere Abate Fetel')];

        $linked = $this->matcher()->match('MELE GOLD', null, $candidates);
        $this->assertSame(7, $linked->catalogProductId);

        $short = $this->matcher()->match('MELE GO', null, $candidates);
        $this->assertNull($short->catalogProductId);
    }

    public function test_normalisation_similar_spelling_counts_as_one_letter_of_difference(): void
    {
        $candidates = [$this->candidate(1, 'Banane'), $this->candidate(2, 'Ananas')];

        $this->assertSame(1, $this->matcher()->match('BANANA', null, $candidates)->catalogProductId);
        $this->assertSame(1, $this->matcher()->match('BANANE', null, [$this->candidate(1, 'Banana')])->catalogProductId);
    }

    public function test_normalisation_exact_token_scores_higher_than_prefix_and_near_spelling(): void
    {
        $exact = $this->matcher(0.01)->match('INSALATA', null, [$this->candidate(1, 'Insalata')]);
        $prefix = $this->matcher(0.01)->match('INSAL', null, [$this->candidate(1, 'Insalata')]);
        $nearSpelling = $this->matcher(0.01)->match('INSALATE', null, [$this->candidate(1, 'Insalata')]);

        $this->assertEqualsWithDelta(1.0, $exact->bestScore, 0.0001);
        $this->assertGreaterThan($prefix->bestScore, $exact->bestScore);
        $this->assertGreaterThan(0.0, $nearSpelling->bestScore);
        $this->assertLessThan($exact->bestScore, $nearSpelling->bestScore);
    }

    #[DataProvider('invalidConfig')]
    public function test_constructor_rejects_out_of_range_config(float $threshold, float $minLead): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProductMatcher($threshold, $minLead);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function invalidConfig(): array
    {
        return [
            'zero threshold' => [0.0, 0.1],
            'negative threshold' => [-0.5, 0.1],
            'threshold above one' => [1.1, 0.1],
            'negative lead' => [0.6, -0.1],
            'lead of one' => [0.6, 1.0],
        ];
    }

    public function test_constructor_accepts_the_boundary_values(): void
    {
        $this->assertInstanceOf(MatchOutcome::class, (new ProductMatcher(1.0, 0.0))->match('BANANE', null, []));
        $this->assertInstanceOf(MatchOutcome::class, (new ProductMatcher(0.01, 0.99))->match('BANANE', null, []));
    }
}
