<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Receipts\Matching\MatchCandidate;
use App\Receipts\Matching\ProductMatcher;
use Tests\TestCase;

/**
 * Spec 002, AC-70 / AC-51: blind held-out measurement of the product matcher.
 * The fixture was written without seeing the matcher; never tune the matcher against it.
 */
class ProductMatcherBlindHoldoutTest extends TestCase
{
    /**
     * Coverage floor. Set from the first measured run (0.67); raise it only when a measured run supports it.
     */
    private const BLIND_MIN_COVERAGE = 0.67;

    /**
     * @return list<array{description: string, unit: ?string, expected: ?string}>
     */
    private function rows(): array
    {
        return require base_path('tests/Fixtures/Receipts/matching/holdout_blind.php');
    }

    /**
     * @return list<array{id: int, name: string, unit: string}>
     */
    private function catalog(): array
    {
        return require base_path('tests/Fixtures/Receipts/matching/catalog.php');
    }

    /**
     * @return list<MatchCandidate>
     */
    private function candidates(): array
    {
        return array_map(
            fn (array $p): MatchCandidate => new MatchCandidate($p['id'], $p['name'], CatalogUnit::from($p['unit'])),
            $this->catalog(),
        );
    }

    private function lineUnit(?string $unit): ?CatalogUnit
    {
        return match ($unit) {
            'kg', 'g' => CatalogUnit::Kg,
            'l', 'ml' => CatalogUnit::L,
            'piece' => CatalogUnit::Piece,
            default => null,
        };
    }

    /**
     * @return array{wrong: list<string>, links: int, correct: int, expectedLinks: int}
     */
    private function measure(): array
    {
        $matcher = $this->app->make(ProductMatcher::class);
        $candidates = $this->candidates();
        $idByName = array_column($this->catalog(), 'id', 'name');
        $nameById = array_column($this->catalog(), 'name', 'id');

        $wrong = [];
        $links = 0;
        $correct = 0;
        $expectedLinks = 0;

        foreach ($this->rows() as $row) {
            $expectedId = $row['expected'] === null ? null : $idByName[$row['expected']];
            $outcome = $matcher->match($row['description'], $this->lineUnit($row['unit']), $candidates);
            $linkedId = $outcome->catalogProductId;

            if ($expectedId !== null) {
                $expectedLinks++;
            }
            if ($linkedId !== null) {
                $links++;
            }
            if ($linkedId !== null && $linkedId === $expectedId) {
                $correct++;
            }
            if ($linkedId !== null && $linkedId !== $expectedId) {
                $wrong[] = sprintf(
                    '"%s" linked to "%s", expected %s (bestScore=%s, secondScore=%s)',
                    $row['description'],
                    $nameById[$linkedId] ?? "#{$linkedId}",
                    $row['expected'] === null ? 'no link' : '"'.$row['expected'].'"',
                    var_export($outcome->bestScore, true),
                    var_export($outcome->secondScore, true),
                );
            }
        }

        return ['wrong' => $wrong, 'links' => $links, 'correct' => $correct, 'expectedLinks' => $expectedLinks];
    }

    public function test_ac70_no_wrong_links_on_the_blind_holdout(): void
    {
        $result = $this->measure();

        $this->assertSame([], $result['wrong'], "Wrong links:\n".implode("\n", $result['wrong']));
    }

    public function test_ac51_blind_holdout_coverage_is_reported(): void
    {
        $result = $this->measure();
        $coverage = $result['correct'] / $result['expectedLinks'];

        fwrite(STDERR, sprintf(
            "\nBlind coverage: %d/%d = %.1f%% (links made: %d, wrong: %d)\n",
            $result['correct'],
            $result['expectedLinks'],
            $coverage * 100,
            $result['links'],
            count($result['wrong']),
        ));

        $this->assertGreaterThanOrEqual(self::BLIND_MIN_COVERAGE, $coverage);
    }

    public function test_blind_holdout_fixture_is_consistent(): void
    {
        $rows = $this->rows();
        $names = array_column($this->catalog(), 'name');

        $this->assertGreaterThanOrEqual(80, count($rows));
        $this->assertGreaterThanOrEqual(30, count(array_filter($rows, fn (array $r): bool => $r['expected'] !== null)));
        $this->assertGreaterThanOrEqual(40, count(array_filter($rows, fn (array $r): bool => $r['expected'] === null)));

        foreach ($rows as $row) {
            if ($row['expected'] !== null) {
                $this->assertContains($row['expected'], $names, "Unknown product: {$row['expected']}");
            }
        }

        $descriptions = array_column($rows, 'description');
        $this->assertSame(count($descriptions), count(array_unique($descriptions)), 'Duplicate descriptions');
    }
}
