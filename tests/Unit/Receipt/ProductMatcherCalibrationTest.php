<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Receipts\Matching\MatchCandidate;
use App\Receipts\Matching\MatchReason;
use App\Receipts\Matching\ProductMatcher;
use Tests\TestCase;

/**
 * Spec 002 task A9 calibration: the configured threshold and lead (config/receipts.php, matching.*) run over the
 * committed fixtures in tests/Fixtures/Receipts/matching. Criterion: zero wrong links first, then coverage.
 *
 * Uses the Laravel TestCase only to read the real config and to prove the container builds the matcher from it.
 * No database is touched.
 */
class ProductMatcherCalibrationTest extends TestCase
{
    /**
     * Coverage floor (links found / expected links). Measured 32/33 = 0.97 at 0.55 / 0.1, unchanged by the guard (plan 12.3, D9, D12).
     */
    private const MIN_COVERAGE = 0.96;

    /**
     * Measured on holdout.php with the processing-word guard: 23/24 = 0.96 (plan D12). Never tune the matcher by reading
     * holdout.php.
     */
    private const HOLDOUT_MIN_COVERAGE = 0.95;

    /**
     * @return list<MatchCandidate>
     */
    private function catalog(): array
    {
        /** @var list<array{id: int, name: string, unit: string}> $rows */
        $rows = require base_path('tests/Fixtures/Receipts/matching/catalog.php');

        return array_map(
            fn (array $row): MatchCandidate => new MatchCandidate($row['id'], $row['name'], CatalogUnit::from($row['unit'])),
            $rows,
        );
    }

    /**
     * @return list<array{description: string, unit: string|null, expected: string|null}>
     */
    private function descriptions(): array
    {
        return require base_path('tests/Fixtures/Receipts/matching/descriptions.php');
    }

    /**
     * @return list<array{description: string, unit: string|null, expected: string|null}>
     */
    private function holdout(): array
    {
        return require base_path('tests/Fixtures/Receipts/matching/holdout.php');
    }

    /**
     * @param  list<array{description: string, unit: string|null, expected: string|null}>|null  $rows  Defaults to descriptions.php.
     * @return array{wrong: list<string>, found: int, expected: int, missed: list<string>}
     */
    private function runFixtures(?array $rows = null): array
    {
        $matcher = $this->app->make(ProductMatcher::class);
        $candidates = $this->catalog();
        $nameById = [];
        foreach ($candidates as $candidate) {
            $nameById[$candidate->id] = $candidate->name;
        }

        $wrong = [];
        $missed = [];
        $found = 0;
        $expected = 0;

        foreach ($rows ?? $this->descriptions() as $row) {
            $unit = $row['unit'] === null ? null : CatalogUnit::from($row['unit']);
            $outcome = $matcher->match($row['description'], $unit, $candidates);
            $linkedName = $outcome->catalogProductId === null ? null : $nameById[$outcome->catalogProductId];

            if ($row['expected'] !== null) {
                $expected++;
            }

            if ($linkedName !== null && $linkedName !== $row['expected']) {
                $wrong[] = sprintf(
                    '%s [%s] linked to "%s" (expected %s; score %.4f, second %.4f)',
                    $row['description'],
                    $row['unit'] ?? 'no unit',
                    $linkedName,
                    $row['expected'] ?? 'null',
                    $outcome->bestScore,
                    $outcome->secondScore,
                );
            } elseif ($linkedName !== null) {
                $found++;
            } elseif ($row['expected'] !== null) {
                $missed[] = sprintf('%s (%s, best %.4f, second %.4f)', $row['description'], $outcome->reason->name, $outcome->bestScore, $outcome->secondScore);
            }
        }

        return ['wrong' => $wrong, 'found' => $found, 'expected' => $expected, 'missed' => $missed];
    }

    public function test_fixture_sets_are_large_enough(): void
    {
        $rows = $this->descriptions();
        $links = array_filter($rows, fn (array $row): bool => $row['expected'] !== null);
        $nulls = array_filter($rows, fn (array $row): bool => $row['expected'] === null);
        $names = array_column(array_map(fn (MatchCandidate $c): array => ['name' => $c->name], $this->catalog()), 'name');

        $this->assertGreaterThanOrEqual(40, count($rows));
        $this->assertGreaterThanOrEqual(25, count($links));
        $this->assertGreaterThanOrEqual(15, count($nulls));
        foreach ($links as $row) {
            $this->assertContains($row['expected'], $names, $row['description']);
        }
    }

    public function test_holdout_set_is_large_enough_and_disjoint_from_the_tuning_set(): void
    {
        $rows = $this->holdout();
        $links = array_filter($rows, fn (array $row): bool => $row['expected'] !== null);
        $nulls = array_filter($rows, fn (array $row): bool => $row['expected'] === null);
        $names = array_map(fn (MatchCandidate $c): string => $c->name, $this->catalog());
        $tuning = array_map(fn (array $row): string => $row['description'], $this->descriptions());

        $this->assertGreaterThanOrEqual(40, count($rows));
        $this->assertGreaterThanOrEqual(15, count($links));
        $this->assertGreaterThanOrEqual(20, count($nulls));
        foreach ($links as $row) {
            $this->assertContains($row['expected'], $names, $row['description']);
        }
        foreach ($rows as $row) {
            $this->assertNotContains($row['description'], $tuning, 'Holdout row also in descriptions.php: '.$row['description']);
        }
    }

    public function test_ac70_no_wrong_links_on_the_fixture_set(): void
    {
        $result = $this->runFixtures();

        $this->assertSame(
            [],
            $result['wrong'],
            sprintf(
                "Wrong links with the configured threshold/lead. Coverage %d/%d.\n%s",
                $result['found'],
                $result['expected'],
                implode("\n", $result['wrong']),
            ),
        );
    }

    public function test_ac51_coverage_on_the_fixture_set_stays_above_the_floor(): void
    {
        $result = $this->runFixtures();
        $coverage = $result['expected'] === 0 ? 0.0 : $result['found'] / $result['expected'];

        $this->assertGreaterThanOrEqual(
            self::MIN_COVERAGE,
            $coverage,
            sprintf("Coverage %d/%d = %.2f. Missed:\n%s", $result['found'], $result['expected'], $coverage, implode("\n", $result['missed'])),
        );
    }

    public function test_ac70_no_wrong_links_on_the_holdout_set(): void
    {
        $result = $this->runFixtures($this->holdout());

        $this->assertSame(
            [],
            $result['wrong'],
            sprintf(
                "Wrong links on the held-out set with the configured threshold/lead. Coverage %d/%d.\n%s",
                $result['found'],
                $result['expected'],
                implode("\n", $result['wrong']),
            ),
        );
    }

    public function test_ac51_holdout_coverage_stays_above_the_floor(): void
    {
        $result = $this->runFixtures($this->holdout());
        $coverage = $result['expected'] === 0 ? 0.0 : $result['found'] / $result['expected'];

        $this->assertGreaterThanOrEqual(
            self::HOLDOUT_MIN_COVERAGE,
            $coverage,
            sprintf("Holdout coverage %d/%d = %.2f. Missed:\n%s", $result['found'], $result['expected'], $coverage, implode("\n", $result['missed'])),
        );
    }

    public function test_ac53_unit_mismatch_rows_of_the_fixture_are_left_unlinked_for_the_unit_reason(): void
    {
        $matcher = $this->app->make(ProductMatcher::class);

        $outcome = $matcher->match('KIWI VERDI', CatalogUnit::Piece, $this->catalog());

        $this->assertNull($outcome->catalogProductId);
        $this->assertSame(MatchReason::UnitMismatch, $outcome->reason);
    }

    public function test_config_defaults_are_in_range_and_declared_in_env_example(): void
    {
        $threshold = config('receipts.matching.threshold');
        $minLead = config('receipts.matching.min_lead');

        $this->assertIsFloat($threshold);
        $this->assertIsFloat($minLead);
        $this->assertGreaterThan(0.0, $threshold);
        $this->assertLessThanOrEqual(1.0, $threshold);
        $this->assertGreaterThanOrEqual(0.0, $minLead);
        $this->assertLessThan(1.0, $minLead);

        $env = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('RECEIPT_MATCH_THRESHOLD=', $env);
        $this->assertStringContainsString('RECEIPT_MATCH_MIN_LEAD=', $env);
    }

    public function test_container_builds_the_matcher_from_config(): void
    {
        $candidates = $this->catalog();

        config(['receipts.matching.threshold' => 1.0, 'receipts.matching.min_lead' => 0.0]);
        $this->app->forgetInstance(ProductMatcher::class);
        $strict = $this->app->make(ProductMatcher::class)->match('BANANE CHIQUITA', null, $candidates);

        config(['receipts.matching.threshold' => 0.6, 'receipts.matching.min_lead' => 0.0]);
        $this->app->forgetInstance(ProductMatcher::class);
        $loose = $this->app->make(ProductMatcher::class)->match('BANANE CHIQUITA', null, $candidates);

        $this->assertNull($strict->catalogProductId);
        $this->assertSame(1, $loose->catalogProductId);
    }
}
