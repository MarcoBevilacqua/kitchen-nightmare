<?php

namespace App\Actions\Catalog\Import;

use App\Models\CatalogProduct;
use App\Models\Province;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Imports a MIMIT file into the shared catalog in one transaction (spec 001 AC-10 to AC-14, AC-22 to AC-25,
 * AC-55, R8). The first statement takes a transaction-level advisory lock, so a second concurrent run is
 * refused before it opens the file and the lock goes away at commit or rollback. It never throws: a refused
 * or failed run is returned as an {@see ImportResult} and leaves the catalog as it was.
 */
class ImportStarterCatalog
{
    public function __construct(
        private readonly CatalogCsvReader $reader,
        private readonly RowSelection $selection,
        private readonly ImportProductRows $importProducts,
    ) {}

    public function __invoke(string $path, string $sourceName): ImportResult
    {
        try {
            return DB::transaction(function () use ($path, $sourceName): ImportResult {
                if (! $this->acquireLock()) {
                    throw new ImportRefusedException;
                }

                return $this->import($path, $sourceName);
            });
        } catch (ImportRefusedException) {
            return ImportResult::refused(__('catalog.import.another_running'));
        } catch (CatalogImportException $exception) {
            return ImportResult::failed($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return ImportResult::failed(__('catalog.import.unexpected_error').' '.$exception->getMessage());
        }
    }

    private function acquireLock(): bool
    {
        $row = DB::selectOne("SELECT pg_try_advisory_xact_lock(hashtextextended('starter_catalog_import', 0)) AS locked");

        return (bool) ($row->locked ?? false);
    }

    private function import(string $path, string $sourceName): ImportResult
    {
        $parser = new CatalogRowParser($this->provinceIdsByCode());

        $parsed = [];
        /** @var list<ImportRowIssue> $issues */
        $issues = [];

        foreach ($this->reader->read($path) as $line => $row) {
            $result = $parser->parse($line, $row);

            if ($result instanceof ImportRowIssue) {
                $issues[] = $result;
            } else {
                $parsed[] = $result;
            }
        }

        $selected = $this->selection->select($parsed);
        $winners = $selected['winners'];
        $skippedInSelection = $selected['skipped'];

        $productsCreated = ($this->importProducts)($winners);
        $counts = $this->upsertPrices($winners, $sourceName);

        $withWarning = 0;
        foreach ($winners as $winner) {
            if ($winner->warning !== null) {
                $withWarning++;
                $issues[] = $winner->warning;
            }
        }

        $issues = [...$issues, ...$skippedInSelection];
        usort($issues, fn (ImportRowIssue $a, ImportRowIssue $b): int => $a->line <=> $b->line);

        return new ImportResult(
            outcome: ImportOutcome::Completed,
            rowsImported: count($winners) - $withWarning,
            rowsWithWarning: $withWarning,
            rowsSkipped: count(array_filter($issues, fn (ImportRowIssue $issue): bool => ! $issue->reason->isWarning())),
            productsCreated: $productsCreated,
            pricesCreated: $counts['created'],
            pricesUpdated: $counts['updated'],
            pricesUnchanged: $counts['unchanged'],
            issues: $issues,
        );
    }

    /**
     * @return array<string, int>
     */
    private function provinceIdsByCode(): array
    {
        /** @var array<string, int> $map */
        $map = Province::query()->pluck('id', 'istat_code')->all();

        return $map;
    }

    /**
     * Upserts the prices of the winning rows in chunks; applying them in ascending line order.
     *
     * @param  list<ParsedRow>  $winners
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function upsertPrices(array $winners, string $sourceName): array
    {
        $productIds = $this->productIds($winners);
        $now = now()->format('Y-m-d H:i:s.uP');
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        foreach (array_chunk($winners, max(1, (int) config('catalog.import_chunk_size'))) as $chunk) {
            $bindings = [];

            foreach ($chunk as $row) {
                array_push(
                    $bindings,
                    $productIds[CatalogProduct::nameKey($row->name).'|'.$row->unit->value],
                    $row->provinceId,
                    $row->priceAvg,
                    $row->priceMin,
                    $row->priceMax,
                    sprintf('%04d-%02d-01', $row->year, $row->month),
                    $sourceName,
                    $now,
                    $now,
                );
            }

            $placeholders = implode(', ', array_fill(0, count($chunk), '(?::bigint, ?::bigint, ?::numeric, ?::numeric, ?::numeric, ?::date, ?::text, ?::timestamptz, ?::timestamptz)'));

            $returned = DB::select(<<<SQL
                INSERT INTO reference_prices (catalog_product_id, province_id, price_avg, price_min, price_max, reference_month, source_name, created_at, updated_at)
                VALUES {$placeholders}
                ON CONFLICT (catalog_product_id, province_id) DO UPDATE
                   SET price_avg = EXCLUDED.price_avg, price_min = EXCLUDED.price_min, price_max = EXCLUDED.price_max,
                       reference_month = EXCLUDED.reference_month, source_name = EXCLUDED.source_name,
                       updated_at = EXCLUDED.updated_at
                 WHERE (reference_prices.price_avg, reference_prices.price_min, reference_prices.price_max,
                        reference_prices.reference_month, reference_prices.source_name)
                       IS DISTINCT FROM
                       (EXCLUDED.price_avg, EXCLUDED.price_min, EXCLUDED.price_max, EXCLUDED.reference_month, EXCLUDED.source_name)
                RETURNING (old.id IS NULL) AS inserted
                SQL, $bindings);

            foreach ($returned as $result) {
                $counts[$result->inserted ? 'created' : 'updated']++;
            }

            $counts['unchanged'] += count($chunk) - count($returned);
        }

        return $counts;
    }

    /**
     * @param  list<ParsedRow>  $winners
     * @return array<string, int> `name_key|unit` => catalog product id
     */
    private function productIds(array $winners): array
    {
        $nameKeys = array_values(array_unique(array_map(fn (ParsedRow $row): string => CatalogProduct::nameKey($row->name), $winners)));
        $ids = [];

        foreach (array_chunk($nameKeys, 1000) as $chunk) {
            foreach (DB::table('catalog_products')->whereIn('name_key', $chunk)->get(['id', 'name_key', 'unit']) as $product) {
                $ids[$product->name_key.'|'.$product->unit] = (int) $product->id;
            }
        }

        return $ids;
    }
}
