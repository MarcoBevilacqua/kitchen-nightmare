<?php

namespace App\Console\Commands;

use App\Actions\Catalog\Import\ImportOutcome;
use App\Actions\Catalog\Import\ImportResult;
use App\Actions\Catalog\Import\ImportRowIssue;
use App\Actions\Catalog\Import\ImportStarterCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:import {file : CSV file in the MIMIT "Osservatorio prezzi e tariffe" layout} {--source= : Source name recorded on each Reference price}')]
#[Description('Import the Starter catalog (products and Province prices) from a MIMIT CSV file')]
class ImportStarterCatalogCommand extends Command
{
    public function handle(ImportStarterCatalog $import): int
    {
        $source = $this->option('source');
        $sourceName = trim(is_string($source) && trim($source) !== '' ? $source : (string) config('catalog.default_source_name'));

        if (mb_strlen($sourceName) > 200) {
            $this->error(__('catalog.import.source_too_long'));

            return self::FAILURE;
        }

        $result = $import((string) $this->argument('file'), $sourceName);

        if ($result->outcome !== ImportOutcome::Completed) {
            $this->error((string) $result->message);

            return self::FAILURE;
        }

        $this->printReport($result);

        return self::SUCCESS;
    }

    private function printReport(ImportResult $result): void
    {
        foreach ([
            'rows_imported' => $result->rowsImported,
            'rows_with_warning' => $result->rowsWithWarning,
            'rows_skipped' => $result->rowsSkipped,
            'products_created' => $result->productsCreated,
            'prices_created' => $result->pricesCreated,
            'prices_updated' => $result->pricesUpdated,
            'prices_unchanged' => $result->pricesUnchanged,
        ] as $key => $count) {
            $this->line(__("catalog.import.{$key}", ['count' => $count]));
        }

        if ($result->issues === []) {
            return;
        }

        $this->newLine();
        $this->table(
            [__('catalog.import.columns.line'), __('catalog.import.columns.product'), __('catalog.import.columns.province'), __('catalog.import.columns.reason')],
            array_map(fn (ImportRowIssue $issue): array => [
                $issue->line,
                $issue->product,
                $issue->provinceCode,
                __("catalog.import.reasons.{$issue->reason->value}"),
            ], $result->issues),
        );
    }
}
