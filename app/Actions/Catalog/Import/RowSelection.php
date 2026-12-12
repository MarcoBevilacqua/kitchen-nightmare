<?php

namespace App\Actions\Catalog\Import;

use App\Enums\ImportRowReason;
use App\Models\CatalogProduct;

/**
 * Picks one row per (name key, unit, Province) within the file (spec 001 AC-23, R5, R8): the latest
 * (year, month), then the smallest line number.
 */
class RowSelection
{
    /**
     * @param  list<ParsedRow>  $rows
     * @return array{winners: list<ParsedRow>, skipped: list<ImportRowIssue>}
     */
    public function select(array $rows): array
    {
        /** @var array<string, ParsedRow> $best */
        $best = [];

        foreach ($rows as $row) {
            $key = $this->groupKey($row);

            if (! isset($best[$key]) || $this->beats($row, $best[$key])) {
                $best[$key] = $row;
            }
        }

        $winners = [];
        $skipped = [];

        foreach ($rows as $row) {
            $winner = $best[$this->groupKey($row)];

            if ($winner === $row) {
                $winners[] = $row;

                continue;
            }

            $skipped[] = new ImportRowIssue(
                $row->line,
                $row->rawProduct,
                $row->provinceCode,
                $this->period($row) < $this->period($winner) ? ImportRowReason::OlderMonthInFile : ImportRowReason::DuplicateRow,
            );
        }

        usort($winners, fn (ParsedRow $a, ParsedRow $b): int => $a->line <=> $b->line);
        usort($skipped, fn (ImportRowIssue $a, ImportRowIssue $b): int => $a->line <=> $b->line);

        return ['winners' => $winners, 'skipped' => $skipped];
    }

    private function groupKey(ParsedRow $row): string
    {
        return CatalogProduct::nameKey($row->name).'|'.$row->unit->value.'|'.$row->provinceId;
    }

    private function period(ParsedRow $row): int
    {
        return $row->year * 100 + $row->month;
    }

    private function beats(ParsedRow $candidate, ParsedRow $current): bool
    {
        return $this->period($candidate) > $this->period($current)
            || ($this->period($candidate) === $this->period($current) && $candidate->line < $current->line);
    }
}
