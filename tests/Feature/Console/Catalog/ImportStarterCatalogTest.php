<?php

namespace Tests\Feature\Console\Catalog;

use App\Actions\Catalog\Import\ImportOutcome;
use App\Actions\Catalog\Import\ImportResult;
use App\Actions\Catalog\Import\ImportStarterCatalog;
use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001 A4 (MVP, plan 0b): `php artisan catalog:import {file} {--source=}`.
 *
 * Production API these tests assume:
 * - `App\Actions\Catalog\Import\ImportStarterCatalog::__invoke(string $path, string $sourceName): ImportResult`
 *   (resolved from the container). It never throws for a refused or failed run: it returns an `ImportResult`.
 * - `ImportResult` (readonly): `ImportOutcome $outcome` (enum `Completed`, `Refused`, `Failed`),
 *   `?string $message` (null when completed), `int $rowsImported`, `int $rowsWithWarning`, `int $rowsSkipped`,
 *   `int $productsCreated`, `int $pricesCreated`, `int $pricesUpdated`, `int $pricesUnchanged`,
 *   `list<ImportRowIssue> $issues` (skipped and warning rows in ascending line order). A refused or failed
 *   result has every count 0 and no issues.
 * - Winning rows are applied to the database in ascending line order.
 * - Command: exit 0 when completed, 1 when refused or failed. It prints, with the translations in
 *   `lang/{en,it}/catalog.php` (each text contains its placeholder):
 *     `catalog.import.rows_imported`, `rows_with_warning`, `rows_skipped`, `products_created`, `prices_created`,
 *     `prices_updated`, `prices_unchanged` (placeholder `:count`), one line each;
 *     then one table line per skipped or warning row containing its line number, raw product, province code
 *     and the label `catalog.import.reasons.<reason value>`;
 *     `catalog.import.another_running` (refused); `catalog.import.file_unreadable` and
 *     `catalog.import.missing_field` (placeholder `:field`) for the failures; `catalog.import.unexpected_error`
 *     followed by the exception message for any other failure.
 * - `config('catalog.default_source_name')` (non-empty string) is the source when `--source` is not given.
 */
class ImportStarterCatalogTest extends TestCase
{
    use CreatesProvinces;
    use RefreshDatabase;

    private Province $roma;

    private Province $bari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roma = $this->roma();
        $this->bari = $this->bari();
    }

    private function fixture(string $name): string
    {
        return base_path('tests/Fixtures/Catalog/'.$name);
    }

    /**
     * Runs the command and returns the exit code; the output is kept for lastOutput().
     */
    private function runImport(string $file, ?string $source = 'MIMIT'): int
    {
        $arguments = ['file' => $file];
        if ($source !== null) {
            $arguments['--source'] = $source;
        }

        return Artisan::call('catalog:import', $arguments);
    }

    private function lastOutput(): string
    {
        return Artisan::output();
    }

    private function import(string $file, string $source = 'MIMIT'): ImportResult
    {
        return app(ImportStarterCatalog::class)($file, $source);
    }

    private function product(string $name, string $unit = 'kg'): CatalogProduct
    {
        return CatalogProduct::query()->where('name', $name)->where('unit', $unit)->firstOrFail();
    }

    private function price(string $name, Province $province, string $unit = 'kg'): ReferencePrice
    {
        return ReferencePrice::query()
            ->where('catalog_product_id', $this->product($name, $unit)->id)
            ->where('province_id', $province->id)
            ->firstOrFail();
    }

    /**
     * @param  list<string>  $lines  data lines (without the header)
     */
    private function tempCsv(array $lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog');
        file_put_contents($path, "year,month,category,province_istat,product,price_min,price_max,price_avg\n".implode("\n", $lines)."\n");
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'products' => DB::table('catalog_products')->orderBy('id')->get()->toArray(),
            'prices' => DB::table('reference_prices')->orderBy('id')->get()->toArray(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function reasonsByLine(ImportResult $result): array
    {
        $reasons = [];
        foreach ($result->issues as $issue) {
            $reasons[$issue->line] = $issue->reason->value;
        }

        return $reasons;
    }

    public function test_ac10_imports_products_and_provincial_prices_from_the_mimit_layout(): void
    {
        $exit = $this->runImport($this->fixture('v1.csv'), 'MIMIT');

        $this->assertSame(0, $exit);
        $this->assertSame(3, CatalogProduct::query()->count());
        $this->assertSame(3, ReferencePrice::query()->count());

        $banane = $this->product('Banane');
        $this->assertSame('orto', $banane->category);
        $price = $this->price('Banane', $this->bari);
        $this->assertSame('2.0000', $price->price_avg);
        $this->assertSame('1.4000', $price->price_min);
        $this->assertSame('3.0000', $price->price_max);
        $this->assertSame('2026-10-01', $price->reference_month->toDateString());
        $this->assertSame('MIMIT', $price->source_name);

        $latte = $this->product('Latte Fresco', 'l');
        $this->assertSame('latticini', $latte->category);
        $romaPrice = $this->price('Latte Fresco', $this->roma, 'l');
        $this->assertSame('1.5000', $romaPrice->price_avg);
        $this->assertSame('1.1000', $romaPrice->price_min);
        $this->assertSame('1.9000', $romaPrice->price_max);

        $this->assertSame(0, ReferencePrice::query()->where('catalog_product_id', $banane->id)->where('province_id', $this->roma->id)->count());
    }

    public function test_ac10_real_sample_file_imports_every_row(): void
    {
        $exit = $this->runImport(base_path('database/fixtures/Catalog/ortofrutta.csv'), 'MIMIT');

        $this->assertSame(0, $exit);
        $this->assertSame(37, CatalogProduct::query()->count());
        $this->assertSame(37, ReferencePrice::query()->where('province_id', $this->bari->id)->where('source_name', 'MIMIT')->count());
        $this->assertSame(37, CatalogProduct::query()->where('unit', 'kg')->where('category', 'orto')->count());

        $this->assertNotNull(CatalogProduct::query()->where('name', 'Cicoria Witlof (belga)')->first(), 'only the last bracket group is the unit');
        $this->assertNotNull(CatalogProduct::query()->where('name', 'Fagiolini Metis (filiformi, Cornetti)')->first());
        $this->assertNotNull(CatalogProduct::query()->where('name', 'Cipollotto Fresco Gambo (bianco)')->first());
        $this->assertSame(0, CatalogProduct::query()->where('name', 'like', '%(1000 Gr)%')->count());

        $banane = $this->price('Banane', $this->bari);
        $this->assertSame('2.0000', $banane->price_avg);
        $this->assertSame('1.4000', $banane->price_min);
        $this->assertSame('3.0000', $banane->price_max);
        $this->assertSame('2026-10-01', $banane->reference_month->toDateString());
    }

    public function test_ac10_extra_fields_are_ignored(): void
    {
        $result = $this->import($this->fixture('extras.csv'));

        $this->assertSame(ImportOutcome::Completed, $result->outcome);
        $this->assertSame(1, CatalogProduct::query()->count());
        $this->assertDatabaseHas('catalog_products', ['name' => 'Banane', 'unit' => 'kg', 'category' => 'orto']);
        $this->assertDatabaseMissing('catalog_products', ['name' => 'IGNORED NAME']);
        $this->assertSame('2.0000', $this->price('Banane', $this->bari)->price_avg);
    }

    public function test_ac11_prices_are_converted_per_kg_l_or_piece(): void
    {
        $result = $this->import($this->fixture('units.csv'));

        $this->assertSame(6, $result->rowsImported);
        $this->assertSame(0, $result->rowsSkipped);

        $expected = [
            ['Patate Comuni Lunghe', 'kg', '1.2000', '1.0000', '1.5000'],
            ['Farina', 'kg', '2.0000', '1.6000', '2.4000'],
            ['Zucchero', 'kg', '2.0000', '1.5000', '2.5000'],
            ['Acqua Frizzante', 'l', '4.0000', '3.2000', '4.8000'],
            ['Latte', 'l', '0.9000', '0.7000', '1.1000'],
            ['Uova Fresche', 'piece', '0.3000', '0.2500', '0.3500'],
        ];

        foreach ($expected as [$name, $unit, $avg, $min, $max]) {
            $price = $this->price($name, $this->bari, $unit);
            $this->assertSame($avg, $price->price_avg, "{$name} avg");
            $this->assertSame($min, $price->price_min, "{$name} min");
            $this->assertSame($max, $price->price_max, "{$name} max");
        }
    }

    public function test_ac12_bad_rows_are_skipped_with_reasons(): void
    {
        $result = $this->import($this->fixture('bad-rows.csv'));

        $this->assertSame(ImportOutcome::Completed, $result->outcome);
        $this->assertSame(2, $result->rowsImported);
        $this->assertSame(1, $result->rowsWithWarning);
        $this->assertSame(7, $result->rowsSkipped);

        $this->assertSame([
            3 => 'invalid_month',
            4 => 'unknown_province',
            5 => 'empty_product_name',
            6 => 'unit_not_recognised',
            7 => 'unit_not_recognised',
            8 => 'invalid_average_price',
            9 => 'price_out_of_range',
            11 => 'price_range_inconsistent',
        ], $this->reasonsByLine($result));

        $this->assertEqualsCanonicalizing(['Banane', 'Pere', 'Uva'], CatalogProduct::query()->pluck('name')->all());
        $this->assertSame(3, ReferencePrice::query()->count());
    }

    public function test_ac12_printed_report_lists_counts_and_skipped_and_warning_rows(): void
    {
        $exit = $this->runImport($this->fixture('bad-rows.csv'));
        $output = $this->lastOutput();

        $this->assertSame(0, $exit);

        foreach ([
            'rows_imported' => 2, 'rows_with_warning' => 1, 'rows_skipped' => 7,
            'products_created' => 3, 'prices_created' => 3, 'prices_updated' => 0, 'prices_unchanged' => 0,
        ] as $key => $count) {
            $line = __("catalog.import.{$key}", ['count' => $count]);
            $this->assertNotSame("catalog.import.{$key}", $line, "missing translation catalog.import.{$key}");
            $this->assertStringContainsString($line, $output);
        }

        $lines = explode("\n", $output);
        $expectedRows = [
            [3, 'Mele (1000 Gr)', '072', 'invalid_month'],
            [4, 'Kiwi (1000 Gr)', '999', 'unknown_province'],
            [5, '', '072', 'empty_product_name'],
            [6, 'Pane (Conf)', '072', 'unit_not_recognised'],
            [7, 'Riso', '072', 'unit_not_recognised'],
            [8, 'Fichi (1000 Gr)', '072', 'invalid_average_price'],
            [9, 'Sale (100000 Kg)', '072', 'price_out_of_range'],
            [11, 'Uva (1000 Gr)', '072', 'price_range_inconsistent'],
        ];

        foreach ($expectedRows as [$lineNumber, $product, $province, $reason]) {
            $label = __("catalog.import.reasons.{$reason}");
            $this->assertNotSame("catalog.import.reasons.{$reason}", $label, "missing translation catalog.import.reasons.{$reason}");

            $found = collect($lines)->contains(fn (string $line): bool => preg_match('/(?<!\d)'.$lineNumber.'(?!\d)/', $line) === 1
                && str_contains($line, $product)
                && str_contains($line, $province)
                && str_contains($line, $label));
            $this->assertTrue($found, "report has no line for row {$lineNumber} ({$reason}):\n{$output}");
        }
    }

    public function test_ac13_rerun_creates_nothing_and_reports_unchanged(): void
    {
        $this->assertSame(0, $this->runImport($this->fixture('v1.csv')));
        $before = $this->snapshot();

        $this->travel(2)->hours();
        $result = $this->import($this->fixture('v1.csv'));

        $this->assertSame(ImportOutcome::Completed, $result->outcome);
        $this->assertSame(3, $result->rowsImported);
        $this->assertSame(0, $result->productsCreated);
        $this->assertSame(0, $result->pricesCreated);
        $this->assertSame(0, $result->pricesUpdated);
        $this->assertSame(3, $result->pricesUnchanged);
        $this->assertEquals($before, $this->snapshot(), 'products and prices, including updated_at, are untouched');

        $this->assertSame(0, $this->runImport($this->fixture('v1.csv')));
        $this->assertStringContainsString(__('catalog.import.prices_unchanged', ['count' => 3]), $this->lastOutput());
    }

    public function test_ac13_names_match_ignoring_case_spaces_and_encoding(): void
    {
        $existing = CatalogProduct::factory()->kg()->create(['name' => 'Caffè Forte']);
        $path = $this->tempCsv([
            "2026,10,orto,072,  CAFFE\u{0300}   forte (1000 Gr),1,3,2",
            '2026,10,orto,072,Caffe Forte (1000 Gr),1,3,2',
            '2026,10,orto,072,Caffè Forte (1 Lt),1,3,2',
        ]);

        $result = $this->import($path);

        $this->assertSame(2, $result->productsCreated, 'caffe stays different from caffè, and litres from kilos');
        $this->assertSame(3, CatalogProduct::query()->count());
        $this->assertSame('Caffè Forte', $existing->fresh()->name);
        $this->assertSame(1, ReferencePrice::query()->where('catalog_product_id', $existing->id)->count());
        $this->assertDatabaseHas('catalog_products', ['name' => 'Caffe Forte', 'unit' => 'kg']);
        $this->assertDatabaseHas('catalog_products', ['name' => 'Caffè Forte', 'unit' => 'l']);
    }

    public function test_ac13_overrides_are_untouched(): void
    {
        $this->import($this->fixture('v1.csv'));
        $override = PriceOverride::factory()->create(['catalog_product_id' => $this->product('Banane')->id, 'price' => '1.7500']);
        $before = $override->fresh()->getAttributes();

        $this->travel(1)->hours();
        $this->import($this->fixture('v1.csv'));

        $this->assertSame(1, PriceOverride::query()->count());
        $this->assertSame($before, $override->fresh()->getAttributes());
    }

    public function test_ac14_newer_file_updates_matches_adds_new_and_keeps_missing_with_their_date(): void
    {
        $this->import($this->fixture('v1.csv'));
        $bananePublicId = $this->product('Banane')->public_id;
        $patate = $this->price('Patate Comuni Lunghe', $this->bari)->getAttributes();
        $latte = $this->price('Latte Fresco', $this->roma, 'l')->getAttributes();

        $this->travel(1)->days();
        $result = $this->import($this->fixture('v2-newer.csv'), 'MIMIT');

        $this->assertSame(3, $result->rowsImported);
        $this->assertSame(1, $result->productsCreated);
        $this->assertSame(2, $result->pricesCreated);
        $this->assertSame(1, $result->pricesUpdated);
        $this->assertSame(0, $result->pricesUnchanged);

        $banane = $this->price('Banane', $this->bari);
        $this->assertSame('2.5000', $banane->price_avg);
        $this->assertSame('1.5000', $banane->price_min);
        $this->assertSame('3.2000', $banane->price_max);
        $this->assertSame('2026-11-01', $banane->reference_month->toDateString());

        $this->assertSame($bananePublicId, $this->product('Banane')->public_id);
        $this->assertSame('1.4000', $this->price('Banane', $this->roma)->price_avg, 'new Roma price for an existing product');
        $this->assertSame(4, CatalogProduct::query()->count());
        $this->assertSame('2.3500', $this->price('Ananas', $this->bari)->price_avg);
        $this->assertSame(5, ReferencePrice::query()->count());

        $this->assertSame($patate, $this->price('Patate Comuni Lunghe', $this->bari)->getAttributes(), 'absent from the file: untouched, own older date');
        $this->assertSame('2026-10-01', $this->price('Patate Comuni Lunghe', $this->bari)->reference_month->toDateString());
        $this->assertSame($latte, $this->price('Latte Fresco', $this->roma, 'l')->getAttributes());
    }

    public function test_ac14_overrides_are_untouched(): void
    {
        $this->import($this->fixture('v1.csv'));
        $override = PriceOverride::factory()->create(['catalog_product_id' => $this->product('Banane')->id, 'price' => '1.7500']);
        $before = $override->fresh()->getAttributes();

        $this->travel(1)->days();
        $this->import($this->fixture('v2-newer.csv'));

        $this->assertSame($before, $override->fresh()->getAttributes());
        $this->assertSame(1, PriceOverride::query()->count());
    }

    public function test_ac22_older_row_replaces_the_stored_price_and_month(): void
    {
        $this->import($this->fixture('v1.csv'));
        $this->import($this->fixture('v2-newer.csv'));

        $result = $this->import($this->fixture('older.csv'));

        $this->assertSame(1, $result->pricesUpdated);
        $price = $this->price('Banane', $this->bari);
        $this->assertSame('1.9000', $price->price_avg);
        $this->assertSame('1.0000', $price->price_min);
        $this->assertSame('2.8000', $price->price_max);
        $this->assertSame('2026-09-01', $price->reference_month->toDateString());
    }

    public function test_ac23_latest_month_then_first_row_wins(): void
    {
        $result = $this->import($this->fixture('duplicates.csv'));

        $this->assertSame(3, $result->rowsImported);
        $this->assertSame(2, $result->rowsSkipped);
        $this->assertSame([2 => 'older_month_in_file', 4 => 'duplicate_row'], $this->reasonsByLine($result));

        $this->assertSame(2, CatalogProduct::query()->count());
        $banane = $this->price('Banane', $this->bari);
        $this->assertSame('2.0000', $banane->price_avg);
        $this->assertSame('2026-10-01', $banane->reference_month->toDateString());
        $this->assertSame('1.5000', $this->price('Banane', $this->roma)->price_avg, 'the Roma row is a separate group');
        $this->assertSame(3, ReferencePrice::query()->count());
    }

    public function test_ac24_missing_or_inconsistent_range_imports_the_average_with_a_warning(): void
    {
        $result = $this->import($this->fixture('ranges.csv'));

        $this->assertSame(2, $result->rowsImported);
        $this->assertSame(5, $result->rowsWithWarning);
        $this->assertSame(0, $result->rowsSkipped);

        $this->assertSame([
            4 => 'price_range_missing',
            5 => 'price_range_missing',
            6 => 'price_range_missing',
            7 => 'price_range_inconsistent',
            8 => 'price_range_inconsistent',
        ], $this->reasonsByLine($result));

        $this->assertSame('1.0000', $this->price('A', $this->bari)->price_min);
        $this->assertSame('3.0000', $this->price('A', $this->bari)->price_max);
        $this->assertSame('2.0000', $this->price('B', $this->bari)->price_min, 'min = avg = max is consistent');
        $this->assertSame('2.0000', $this->price('B', $this->bari)->price_max);

        foreach (['C', 'D', 'E', 'F', 'G'] as $name) {
            $price = $this->price($name, $this->bari);
            $this->assertSame('2.0000', $price->price_avg, $name);
            $this->assertNull($price->price_min, $name);
            $this->assertNull($price->price_max, $name);
        }
    }

    public function test_ac25_other_source_name_is_recorded_on_created_and_updated_prices(): void
    {
        $this->assertSame(0, $this->runImport($this->fixture('v1.csv'), 'Casa'));
        $this->assertSame(3, ReferencePrice::query()->where('source_name', 'Casa')->count());

        $this->travel(1)->days();
        $this->assertSame(0, $this->runImport($this->fixture('v2-newer.csv'), 'Altro listino'));

        $this->assertSame('Altro listino', $this->price('Banane', $this->bari)->source_name, 'updated');
        $this->assertSame('Altro listino', $this->price('Banane', $this->roma)->source_name, 'created');
        $this->assertSame('Casa', $this->price('Patate Comuni Lunghe', $this->bari)->source_name, 'not in the file');
        $this->assertSame('Casa', $this->price('Latte Fresco', $this->roma, 'l')->source_name);
    }

    public function test_ac25_without_source_option_the_configured_default_is_used(): void
    {
        $default = config('catalog.default_source_name');
        $this->assertIsString($default);
        $this->assertNotSame('', $default);

        $this->assertSame(0, $this->runImport($this->fixture('v1.csv'), null));

        $this->assertSame(3, ReferencePrice::query()->where('source_name', $default)->count());
    }

    /**
     * Second session on the testing database that holds the import's advisory lock key. It is a session
     * lock, so it stays held while the test's own connection sits in the RefreshDatabase transaction.
     */
    private function holdImportLockFromAnotherSession(): void
    {
        $this->assertSame('testing', config('database.connections.pgsql.database'), 'never point the lock holder at another database');

        config(['database.connections.pgsql_lock_holder' => config('database.connections.pgsql')]);
        $holder = DB::connection('pgsql_lock_holder');
        $this->assertSame('testing', $holder->selectOne('SELECT current_database() AS name')->name);
        $this->assertTrue($holder->selectOne("SELECT pg_try_advisory_lock(hashtextextended('starter_catalog_import', 0)) AS locked")->locked);

        $this->beforeApplicationDestroyed(function (): void {
            DB::connection('pgsql_lock_holder')->selectOne('SELECT pg_advisory_unlock_all()');
            DB::purge('pgsql_lock_holder');
        });
    }

    public function test_ac55_second_run_is_refused_before_reading(): void
    {
        $existing = CatalogProduct::factory()->kg()->create(['name' => 'Banane']);
        ReferencePrice::factory()->inProvince($this->bari)->create(['catalog_product_id' => $existing->id, 'price_avg' => '1.0000', 'price_min' => '0.5000', 'price_max' => '1.5000', 'reference_month' => '2026-09-01', 'source_name' => 'OLD']);
        $before = $this->snapshot();

        $this->holdImportLockFromAnotherSession();

        $missingFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'no-such-catalog-'.uniqid().'.csv';
        $exit = $this->runImport($missingFile);
        $output = $this->lastOutput();

        $message = __('catalog.import.another_running');
        $this->assertNotSame('catalog.import.another_running', $message, 'missing translation');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString($message, $output);
        $this->assertStringNotContainsString(__('catalog.import.file_unreadable'), $output, 'refused before the file is opened');
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_ac55_the_action_returns_a_refused_result_and_changes_nothing(): void
    {
        $this->holdImportLockFromAnotherSession();

        $result = $this->import($this->fixture('v1.csv'));

        $this->assertSame(ImportOutcome::Refused, $result->outcome);
        $this->assertSame(__('catalog.import.another_running'), $result->message);
        $this->assertSame(0, $result->rowsImported + $result->rowsSkipped + $result->rowsWithWarning + $result->productsCreated + $result->pricesCreated);
        $this->assertSame([], $result->issues);
        $this->assertSame(0, CatalogProduct::query()->count());
        $this->assertSame(0, ReferencePrice::query()->count());
    }

    public function test_ac55_import_runs_again_once_the_other_session_has_finished(): void
    {
        $this->holdImportLockFromAnotherSession();
        $this->assertSame(1, $this->runImport($this->fixture('v1.csv')));

        DB::connection('pgsql_lock_holder')->selectOne('SELECT pg_advisory_unlock_all()');

        $this->assertSame(0, $this->runImport($this->fixture('v1.csv')));
        $this->assertSame(3, ReferencePrice::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failures(): array
    {
        return [
            'missing file' => ['missing_file'],
            'missing required field' => ['missing_field'],
            'unexpected error' => ['unexpected_error'],
        ];
    }

    #[DataProvider('failures')]
    public function test_r8_failed_run_changes_nothing_and_exits_non_zero(string $scenario): void
    {
        $existing = CatalogProduct::factory()->kg()->create(['name' => 'Banane', 'category' => 'orto']);
        ReferencePrice::factory()->inProvince($this->bari)->create(['catalog_product_id' => $existing->id, 'price_avg' => '1.0000', 'price_min' => '0.5000', 'price_max' => '1.5000', 'reference_month' => '2026-09-01', 'source_name' => 'OLD']);
        $before = $this->snapshot();

        switch ($scenario) {
            case 'missing_file':
                $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'no-such-catalog-'.uniqid().'.csv';
                $expectedText = __('catalog.import.file_unreadable');
                break;
            case 'missing_field':
                $file = $this->fixture('missing-column.csv');
                $expectedText = __('catalog.import.missing_field', ['field' => 'price_max']);
                break;
            default:
                // The first price row updates the existing price, the second one hits the trigger: with chunks
                // of one row the first change is already applied when the error happens and must be undone.
                config(['catalog.import_chunk_size' => 1]);
                DB::unprepared(<<<'SQL'
                    CREATE FUNCTION fail_on_boom_price() RETURNS trigger AS $$
                    BEGIN
                        IF NEW.price_avg = 9.99 THEN
                            RAISE EXCEPTION 'boom-trigger';
                        END IF;
                        RETURN NEW;
                    END;
                    $$ LANGUAGE plpgsql
                    SQL);
                DB::unprepared('CREATE TRIGGER reference_prices_boom BEFORE INSERT ON reference_prices FOR EACH ROW EXECUTE FUNCTION fail_on_boom_price()');
                $file = $this->tempCsv([
                    '2026,10,orto,072,Banane (1000 Gr),1.4,3.0,2.0',
                    '2026,10,orto,072,Boom (1000 Gr),9,11,9.99',
                    '2026,10,orto,072,Mele (1000 Gr),1,3,2',
                ]);
                $expectedText = 'boom-trigger';
        }

        $exit = $this->runImport($file);
        $output = $this->lastOutput();

        $this->assertSame(1, $exit);
        $this->assertNotSame('', $expectedText);
        $this->assertStringContainsString($expectedText, $output);
        $this->assertEquals($before, $this->snapshot(), 'catalog exactly as before');
        $this->assertSame(1, CatalogProduct::query()->count());
        $this->assertSame(1, ReferencePrice::query()->count());
        $this->assertStringNotContainsString(__('catalog.import.rows_imported', ['count' => 0]), $output, 'no report of a completed run');
    }

    public function test_r8_failed_action_returns_a_failed_result_with_the_message(): void
    {
        $result = $this->import($this->fixture('missing-column.csv'));

        $this->assertSame(ImportOutcome::Failed, $result->outcome);
        $this->assertStringContainsString('price_max', (string) $result->message);
        $this->assertSame(0, $result->rowsImported + $result->rowsSkipped + $result->rowsWithWarning + $result->productsCreated + $result->pricesCreated + $result->pricesUpdated + $result->pricesUnchanged);
        $this->assertSame(0, CatalogProduct::query()->count());
    }
}
