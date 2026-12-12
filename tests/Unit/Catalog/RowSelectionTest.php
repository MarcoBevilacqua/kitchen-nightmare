<?php

namespace Tests\Unit\Catalog;

use App\Actions\Catalog\Import\ImportRowIssue;
use App\Actions\Catalog\Import\ParsedRow;
use App\Actions\Catalog\Import\RowSelection;
use App\Enums\CatalogUnit;
use App\Enums\ImportRowReason;
use PHPUnit\Framework\TestCase;

/**
 * Spec 001 AC-23, R5, R8 and plan 3b step 5: `RowSelection::select(array $rows): array` over `ParsedRow`s
 * returns `['winners' => list<ParsedRow> (ascending line order), 'skipped' => list<ImportRowIssue> (ascending line order)]`.
 * Rows are grouped by (name key, unit, province id). The winner has the latest (year, month); among
 * those the smallest line number. Losers with an older month get `older_month_in_file`, losers with the
 * same month `duplicate_row`. The issue carries the loser's line, raw product and province code.
 */
class RowSelectionTest extends TestCase
{
    private function row(int $line, string $name = 'Banane', int $year = 2026, int $month = 10, int $provinceId = 2, CatalogUnit $unit = CatalogUnit::Kg): ParsedRow
    {
        return new ParsedRow(
            line: $line,
            rawProduct: $name.' (1000 Gr)',
            name: $name,
            unit: $unit,
            category: 'orto',
            provinceId: $provinceId,
            provinceCode: $provinceId === 2 ? '072' : '058',
            year: $year,
            month: $month,
            priceAvg: '2.0000',
            priceMin: null,
            priceMax: null,
        );
    }

    /**
     * @param  array{winners: list<ParsedRow>, skipped: list<ImportRowIssue>}  $result
     * @return list<int>
     */
    private function winnerLines(array $result): array
    {
        return array_map(fn (ParsedRow $row): int => $row->line, $result['winners']);
    }

    /**
     * @param  array{winners: list<ParsedRow>, skipped: list<ImportRowIssue>}  $result
     * @return array<int, string>
     */
    private function skippedReasons(array $result): array
    {
        $reasons = [];
        foreach ($result['skipped'] as $issue) {
            $reasons[$issue->line] = $issue->reason->value;
        }

        return $reasons;
    }

    public function test_ac23_selection_rules(): void
    {
        $result = (new RowSelection)->select([
            $this->row(2, month: 9),
            $this->row(3, month: 10),
            $this->row(4, month: 10),
            $this->row(5, month: 8),
        ]);

        $this->assertSame([3], $this->winnerLines($result));
        $this->assertSame([2 => 'older_month_in_file', 4 => 'duplicate_row', 5 => 'older_month_in_file'], $this->skippedReasons($result));
    }

    public function test_ac23_the_first_row_by_line_number_wins_whatever_the_array_order(): void
    {
        $result = (new RowSelection)->select([$this->row(9), $this->row(4), $this->row(6)]);

        $this->assertSame([4], $this->winnerLines($result));
        $this->assertSame([6 => 'duplicate_row', 9 => 'duplicate_row'], $this->skippedReasons($result));
    }

    public function test_ac23_the_year_counts_before_the_month(): void
    {
        $result = (new RowSelection)->select([
            $this->row(2, year: 2025, month: 12),
            $this->row(3, year: 2026, month: 1),
        ]);

        $this->assertSame([3], $this->winnerLines($result));
        $this->assertSame([2 => 'older_month_in_file'], $this->skippedReasons($result));
    }

    public function test_ac23_names_equal_ignoring_case_and_spacing_are_the_same_product(): void
    {
        $result = (new RowSelection)->select([
            $this->row(2, 'Banane  Gialle'),
            $this->row(3, ' banane gialle'),
            $this->row(4, 'BANANE GIALLE', month: 11),
        ]);

        $this->assertSame([4], $this->winnerLines($result));
        $this->assertSame([2 => 'older_month_in_file', 3 => 'older_month_in_file'], $this->skippedReasons($result));
    }

    public function test_ac23_accents_still_distinguish_products(): void
    {
        $result = (new RowSelection)->select([$this->row(2, 'Caffe'), $this->row(3, 'Caffè')]);

        $this->assertSame([2, 3], $this->winnerLines($result));
        $this->assertSame([], $result['skipped']);
    }

    public function test_ac23_other_province_or_unit_is_another_group(): void
    {
        $result = (new RowSelection)->select([
            $this->row(2),
            $this->row(3, provinceId: 1),
            $this->row(4, unit: CatalogUnit::L),
        ]);

        $this->assertSame([2, 3, 4], $this->winnerLines($result));
        $this->assertSame([], $result['skipped']);
    }

    public function test_ac23_the_skipped_issue_carries_the_losers_data(): void
    {
        $result = (new RowSelection)->select([$this->row(2, 'Mele'), $this->row(8, 'Mele')]);

        $this->assertCount(1, $result['skipped']);
        $issue = $result['skipped'][0];
        $this->assertSame(8, $issue->line);
        $this->assertSame('Mele (1000 Gr)', $issue->product);
        $this->assertSame('072', $issue->provinceCode);
        $this->assertSame(ImportRowReason::DuplicateRow, $issue->reason);
    }

    public function test_ac23_no_rows_means_nothing_selected(): void
    {
        $this->assertSame(['winners' => [], 'skipped' => []], (new RowSelection)->select([]));
    }
}
