<?php

namespace Tests\Feature\Database;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 001 plan section 2: named CHECKs, keys and FK behaviour of the catalog tables.
 * Each test provokes at most one violation (it aborts the surrounding transaction).
 */
class CatalogSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function provinceRow(array $overrides = []): array
    {
        return array_merge([
            'istat_code' => '058',
            'name' => 'Roma',
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    private function assertViolates(string $constraint, callable $insert): void
    {
        try {
            $insert();
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }

        $this->fail("Expected the statement to violate {$constraint}.");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badCodes(): array
    {
        return [
            'two digits' => ['58'],
            'letters' => ['abc'],
            'empty' => [''],
            'blank' => ['   '],
        ];
    }

    #[DataProvider('badCodes')]
    public function test_ac29_provinces_istat_code_check_rejects_bad_code(string $code): void
    {
        $this->assertViolates('provinces_istat_code_check', fn () => DB::table('provinces')->insert($this->provinceRow(['istat_code' => $code])));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badNames(): array
    {
        return [
            'empty' => [''],
            'leading space' => [' Roma'],
            'trailing space' => ['Roma '],
        ];
    }

    #[DataProvider('badNames')]
    public function test_ac29_provinces_name_check_rejects_bad_name(string $name): void
    {
        $this->assertViolates('provinces_name_check', fn () => DB::table('provinces')->insert($this->provinceRow(['name' => $name])));
    }

    public function test_ac29_provinces_istat_code_is_unique(): void
    {
        DB::table('provinces')->insert($this->provinceRow());

        $this->assertViolates('provinces_istat_code_unique', fn () => DB::table('provinces')->insert($this->provinceRow(['name' => 'Altra'])));
    }

    public function test_ac29_two_provinces_may_share_a_name(): void
    {
        DB::table('provinces')->insert($this->provinceRow(['istat_code' => '058', 'name' => 'Sud Sardegna']));
        DB::table('provinces')->insert($this->provinceRow(['istat_code' => '111', 'name' => 'Sud Sardegna']));

        $this->assertSame(2, DB::table('provinces')->where('name', 'Sud Sardegna')->count());
    }

    public function test_ac29_a_valid_row_is_accepted(): void
    {
        DB::table('provinces')->insert($this->provinceRow(['name' => 'Bolzano/Bozen']));

        $this->assertDatabaseHas('provinces', ['istat_code' => '058', 'name' => 'Bolzano/Bozen']);
    }

    public function test_r6_users_province_id_is_nullable(): void
    {
        $user = User::factory()->withoutProvince()->create();

        $this->assertNull($user->fresh()->province_id);
    }

    public function test_r6_a_province_with_users_cannot_be_deleted(): void
    {
        $province = Province::factory()->create();
        User::factory()->create(['province_id' => $province->id]);

        $this->assertViolates('users_province_id_foreign', fn () => DB::table('provinces')->where('id', $province->id)->delete());
    }

    public function test_r6_users_province_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'users')->where('indexname', 'users_province_id_index')->exists(),
        );
    }

    private const PUBLIC_ID = '01jfa0000000000000000000aa';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function productRow(array $overrides = []): array
    {
        return array_merge([
            'public_id' => self::PUBLIC_ID,
            'name' => 'Latte intero',
            'name_key' => 'latte intero',
            'unit' => 'l',
            'category' => null,
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function referencePriceRow(int $productId, int $provinceId, array $overrides = []): array
    {
        return array_merge([
            'catalog_product_id' => $productId,
            'province_id' => $provinceId,
            'price_avg' => '2.0000',
            'price_min' => '1.0000',
            'price_max' => '3.0000',
            'reference_month' => '2026-10-01',
            'source_name' => 'MIMIT',
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function overrideRow(int $userId, int $productId, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $userId,
            'catalog_product_id' => $productId,
            'price' => '1.5000',
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    public function test_r5_a_valid_product_row_is_accepted(): void
    {
        DB::table('catalog_products')->insert($this->productRow(['category' => 'orto']));

        $this->assertDatabaseHas('catalog_products', ['name_key' => 'latte intero', 'unit' => 'l']);
    }

    public function test_r5_catalog_products_public_id_is_unique(): void
    {
        DB::table('catalog_products')->insert($this->productRow());

        $this->assertViolates('catalog_products_public_id_unique', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['name_key' => 'altro', 'name' => 'Altro']),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badPublicIds(): array
    {
        return [
            'too short' => ['01jfa'],
            'uppercase' => ['01JFA0000000000000000000AA'],
            'symbol' => ['01jfa000000000000000000-aa'],
        ];
    }

    #[DataProvider('badPublicIds')]
    public function test_r5_catalog_products_public_id_check_rejects_bad_ulid(string $publicId): void
    {
        $this->assertViolates('catalog_products_public_id_check', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['public_id' => $publicId]),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badProductNames(): array
    {
        return [
            'empty' => [''],
            'leading space' => [' Latte'],
            'trailing space' => ['Latte '],
        ];
    }

    #[DataProvider('badProductNames')]
    public function test_r5_catalog_products_name_check_rejects_bad_name(string $name): void
    {
        $this->assertViolates('catalog_products_name_check', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['name' => $name]),
        ));
    }

    #[DataProvider('badProductNames')]
    public function test_r5_catalog_products_name_key_check_rejects_bad_key(string $key): void
    {
        $this->assertViolates('catalog_products_name_key_check', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['name_key' => $key]),
        ));
    }

    public function test_r5_catalog_products_name_key_has_no_length_bound(): void
    {
        DB::table('catalog_products')->insert($this->productRow(['name_key' => str_repeat('a', 500)]));

        $this->assertSame(1, DB::table('catalog_products')->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badUnits(): array
    {
        return [
            'grams' => ['g'],
            'uppercase' => ['KG'],
            'empty' => [''],
        ];
    }

    #[DataProvider('badUnits')]
    public function test_r4_catalog_products_unit_check_rejects_unknown_unit(string $unit): void
    {
        $this->assertViolates('catalog_products_unit_check', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['unit' => $unit]),
        ));
    }

    public function test_r5_catalog_products_name_key_and_unit_are_unique_together(): void
    {
        DB::table('catalog_products')->insert($this->productRow());

        $this->assertViolates('catalog_products_name_key_unit_unique', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['public_id' => '01jfa0000000000000000000bb', 'name' => 'LATTE INTERO']),
        ));
    }

    public function test_r5_same_name_key_with_another_unit_is_a_different_product(): void
    {
        DB::table('catalog_products')->insert($this->productRow());
        DB::table('catalog_products')->insert($this->productRow(['public_id' => '01jfa0000000000000000000bb', 'unit' => 'kg']));

        $this->assertSame(2, DB::table('catalog_products')->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badCategories(): array
    {
        return [
            'empty' => [''],
            'leading space' => [' orto'],
            'trailing space' => ['orto '],
        ];
    }

    #[DataProvider('badCategories')]
    public function test_r5_catalog_products_category_check_rejects_bad_category(string $category): void
    {
        $this->assertViolates('catalog_products_category_check', fn () => DB::table('catalog_products')->insert(
            $this->productRow(['category' => $category]),
        ));
    }

    public function test_r8_a_valid_reference_price_is_accepted_with_or_without_range(): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();
        $other = Province::factory()->create();

        DB::table('reference_prices')->insert($this->referencePriceRow($product->id, $province->id));
        DB::table('reference_prices')->insert($this->referencePriceRow($product->id, $other->id, ['price_min' => null, 'price_max' => null]));

        $this->assertSame(2, DB::table('reference_prices')->count());
    }

    public function test_r8_reference_prices_are_unique_per_product_and_province(): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();
        DB::table('reference_prices')->insert($this->referencePriceRow($product->id, $province->id));

        $this->assertViolates('reference_prices_catalog_product_id_province_id_unique', fn () => DB::table('reference_prices')->insert(
            $this->referencePriceRow($product->id, $province->id, ['price_avg' => '2.5000']),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badAverages(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1'],
            'one hundred thousand' => ['100000'],
        ];
    }

    #[DataProvider('badAverages')]
    public function test_ac11_reference_prices_price_avg_check_rejects_out_of_bounds(string $avg): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();

        $this->assertViolates('reference_prices_price_avg_check', fn () => DB::table('reference_prices')->insert(
            $this->referencePriceRow($product->id, $province->id, ['price_avg' => $avg, 'price_min' => null, 'price_max' => null]),
        ));
    }

    /**
     * @return array<string, array{string|null, string|null}>
     */
    public static function badRanges(): array
    {
        return [
            'min without max' => ['1.0000', null],
            'max without min' => [null, '3.0000'],
            'min above avg' => ['2.5000', '3.0000'],
            'max below avg' => ['1.0000', '1.5000'],
            'min zero' => ['0', '3.0000'],
            'max at one hundred thousand' => ['1.0000', '100000'],
        ];
    }

    #[DataProvider('badRanges')]
    public function test_ac24_reference_prices_range_check_rejects_bad_range(?string $min, ?string $max): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();

        $this->assertViolates('reference_prices_range_check', fn () => DB::table('reference_prices')->insert(
            $this->referencePriceRow($product->id, $province->id, ['price_min' => $min, 'price_max' => $max]),
        ));
    }

    public function test_ac24_range_may_equal_the_average(): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();

        DB::table('reference_prices')->insert($this->referencePriceRow($product->id, $province->id, ['price_min' => '2.0000', 'price_max' => '2.0000']));

        $this->assertSame(1, DB::table('reference_prices')->count());
    }

    public function test_ac9_reference_prices_reference_month_check_requires_first_of_month(): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();

        $this->assertViolates('reference_prices_reference_month_check', fn () => DB::table('reference_prices')->insert(
            $this->referencePriceRow($product->id, $province->id, ['reference_month' => '2026-10-15']),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badSourceNames(): array
    {
        return [
            'empty' => [''],
            'leading space' => [' MIMIT'],
            'trailing space' => ['MIMIT '],
            'over 200 characters' => [str_repeat('x', 201)],
        ];
    }

    #[DataProvider('badSourceNames')]
    public function test_ac10_reference_prices_source_name_check_rejects_bad_source(string $source): void
    {
        $product = CatalogProduct::factory()->create();
        $province = Province::factory()->create();

        $this->assertViolates('reference_prices_source_name_check', fn () => DB::table('reference_prices')->insert(
            $this->referencePriceRow($product->id, $province->id, ['source_name' => $source]),
        ));
    }

    public function test_r8_reference_prices_province_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'reference_prices')->where('indexname', 'reference_prices_province_id_index')->exists(),
        );
    }

    public function test_r8_a_product_with_reference_prices_cannot_be_deleted(): void
    {
        $product = CatalogProduct::factory()->create();
        ReferencePrice::factory()->create(['catalog_product_id' => $product->id]);

        $this->assertViolates('reference_prices_catalog_product_id_foreign', fn () => DB::table('catalog_products')->where('id', $product->id)->delete());
    }

    public function test_r6_a_province_with_reference_prices_cannot_be_deleted(): void
    {
        $province = Province::factory()->create();
        ReferencePrice::factory()->create(['province_id' => $province->id]);

        $this->assertViolates('reference_prices_province_id_foreign', fn () => DB::table('provinces')->where('id', $province->id)->delete());
    }

    public function test_ac3_a_valid_override_row_is_accepted(): void
    {
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create();

        DB::table('price_overrides')->insert($this->overrideRow($user->id, $product->id));

        $this->assertDatabaseHas('price_overrides', ['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '1.5000']);
    }

    public function test_ac3_overrides_are_unique_per_user_and_product(): void
    {
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create();
        DB::table('price_overrides')->insert($this->overrideRow($user->id, $product->id));

        $this->assertViolates('price_overrides_user_id_catalog_product_id_unique', fn () => DB::table('price_overrides')->insert(
            $this->overrideRow($user->id, $product->id, ['price' => '2.0000']),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badOverridePrices(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-0.5'],
            'one hundred thousand' => ['100000'],
        ];
    }

    #[DataProvider('badOverridePrices')]
    public function test_ac3_price_overrides_price_check_rejects_out_of_bounds(string $price): void
    {
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create();

        $this->assertViolates('price_overrides_price_check', fn () => DB::table('price_overrides')->insert(
            $this->overrideRow($user->id, $product->id, ['price' => $price]),
        ));
    }

    public function test_ac3_price_overrides_catalog_product_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'price_overrides')->where('indexname', 'price_overrides_catalog_product_id_index')->exists(),
        );
    }

    public function test_ac3_a_product_with_overrides_cannot_be_deleted(): void
    {
        $product = CatalogProduct::factory()->create();
        PriceOverride::factory()->create(['catalog_product_id' => $product->id]);

        $this->assertViolates('price_overrides_catalog_product_id_foreign', fn () => DB::table('catalog_products')->where('id', $product->id)->delete());
    }

    public function test_ac16_deleting_a_user_cascades_to_their_overrides_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $product = CatalogProduct::factory()->create();
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id]);
        PriceOverride::factory()->create(['user_id' => $other->id, 'catalog_product_id' => $product->id]);

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertDatabaseMissing('price_overrides', ['user_id' => $user->id]);
        $this->assertDatabaseHas('price_overrides', ['user_id' => $other->id]);
        $this->assertDatabaseHas('catalog_products', ['id' => $product->id]);
    }
}
