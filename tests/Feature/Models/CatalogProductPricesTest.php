<?php

namespace Tests\Feature\Models;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001 R1 (Effective reference price), AC-7, AC-8, AC-38, AC-39 and the AC-45 visibility rule:
 * `CatalogProduct::withPricesFor(User)` and `visibleTo(User)` are the single source of truth.
 */
class CatalogProductPricesTest extends TestCase
{
    use CreatesProvinces;
    use RefreshDatabase;

    private function price(CatalogProduct $product, Province $province, string $avg): ReferencePrice
    {
        return ReferencePrice::factory()->withoutRange()->inProvince($province)->create([
            'catalog_product_id' => $product->id,
            'price_avg' => $avg,
        ]);
    }

    private function override(User $user, CatalogProduct $product, string $price): PriceOverride
    {
        return PriceOverride::factory()->create([
            'user_id' => $user->id,
            'catalog_product_id' => $product->id,
            'price' => $price,
        ]);
    }

    private function priced(User $user, CatalogProduct $product): ?CatalogProduct
    {
        return CatalogProduct::query()->withPricesFor($user)->whereKey($product->id)->first();
    }

    public function test_r1_override_wins(): void
    {
        $roma = $this->roma();
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $bari, '2.0000');
        $this->price($product, $roma, '3.0000');
        $this->override($user, $product, '1.2500');

        $row = $this->priced($user, $product);

        $this->assertSame('1.2500', $row->effective_price);
        $this->assertSame('1.2500', $row->override_price);
        $this->assertSame('2.0000', $row->catalog_price);
        $this->assertFalse($row->is_roma_price);
        $this->assertTrue($product->isVisibleTo($user));
    }

    public function test_r1_province_price_before_roma(): void
    {
        $roma = $this->roma();
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $bari, '2.0000');
        $this->price($product, $roma, '3.0000');

        $row = $this->priced($user, $product);

        $this->assertSame('2.0000', $row->effective_price);
        $this->assertSame('2.0000', $row->catalog_price);
        $this->assertNull($row->override_price);
        $this->assertFalse($row->is_roma_price);
    }

    public function test_r1_roma_fallback(): void
    {
        $roma = $this->roma();
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '3.0000');

        $row = $this->priced($user, $product);

        $this->assertSame('3.0000', $row->effective_price);
        $this->assertSame('3.0000', $row->catalog_price);
        $this->assertTrue($row->is_roma_price);
        $this->assertTrue($product->isVisibleTo($user));
    }

    public function test_r1_roma_user_is_not_flagged_as_roma(): void
    {
        $roma = $this->roma();
        $user = User::factory()->create(['province_id' => $roma->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '3.0000');

        $row = $this->priced($user, $product);

        $this->assertSame('3.0000', $row->effective_price);
        $this->assertFalse($row->is_roma_price);
    }

    public function test_r1_unavailable_without_any_price(): void
    {
        $this->roma();
        $bari = $this->bari();
        $other = Province::factory()->create();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $other, '4.0000');

        $this->assertNull($this->priced($user, $product));
        $this->assertFalse($product->isVisibleTo($user));
        $this->assertNotContains($product->id, CatalogProduct::query()->visibleTo($user)->pluck('catalog_products.id')->all());
    }

    public function test_r1_override_keeps_an_unavailable_product_visible(): void
    {
        $this->roma();
        $bari = $this->bari();
        $other = Province::factory()->create();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $other, '4.0000');
        $this->override($user, $product, '5.5000');

        $row = $this->priced($user, $product);

        $this->assertNotNull($row);
        $this->assertSame('5.5000', $row->effective_price);
        $this->assertNull($row->catalog_price);
        $this->assertFalse($row->is_roma_price);
        $this->assertTrue($product->isVisibleTo($user));
        $this->assertContains($product->id, CatalogProduct::query()->visibleTo($user)->pluck('catalog_products.id')->all());
    }

    public function test_r1_no_roma_province_row_means_only_province_prices_and_overrides(): void
    {
        $this->assertNull(Province::roma());
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $local = CatalogProduct::factory()->kg()->create();
        $overridden = CatalogProduct::factory()->litre()->create();
        $nothing = CatalogProduct::factory()->piece()->create();
        $this->price($local, $bari, '2.0000');
        $this->override($user, $overridden, '1.0000');

        $ids = CatalogProduct::query()->withPricesFor($user)->pluck('catalog_products.id')->all();

        $this->assertEqualsCanonicalizing([$local->id, $overridden->id], $ids);
        $this->assertNotContains($nothing->id, $ids);
        $this->assertSame('2.0000', $this->priced($user, $local)->effective_price);
        $this->assertSame('1.0000', $this->priced($user, $overridden)->effective_price);
    }

    public function test_ac38_other_users_overrides_never_apply(): void
    {
        $roma = $this->roma();
        $user = User::factory()->create(['province_id' => $roma->id]);
        $other = User::factory()->create(['province_id' => $roma->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '3.0000');
        $this->override($other, $product, '9.0000');

        $row = $this->priced($user, $product);

        $this->assertSame('3.0000', $row->effective_price);
        $this->assertNull($row->override_price);
    }

    public function test_ac7_override_applies_whatever_the_province(): void
    {
        $roma = $this->roma();
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $roma->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '3.0000');
        $this->override($user, $product, '1.0000');

        $user->update(['province_id' => $bari->id]);

        $row = $this->priced($user->fresh(), $product);
        $this->assertSame('1.0000', $row->effective_price);
        $this->assertSame('1.0000', $row->override_price);
    }

    public function test_ac8_removing_the_override_restores_the_catalog_price(): void
    {
        $roma = $this->roma();
        $user = User::factory()->create(['province_id' => $roma->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '3.0000');
        $override = $this->override($user, $product, '1.0000');

        $override->delete();

        $row = $this->priced($user, $product);
        $this->assertSame('3.0000', $row->effective_price);
        $this->assertNull($row->override_price);
    }

    public function test_ac39_user_without_province_sees_roma_prices_only(): void
    {
        $roma = $this->roma();
        $other = Province::factory()->create();
        $user = User::factory()->withoutProvince()->create();
        $inRoma = CatalogProduct::factory()->kg()->create();
        $elsewhere = CatalogProduct::factory()->litre()->create();
        $this->price($inRoma, $roma, '3.0000');
        $this->price($elsewhere, $other, '4.0000');

        $rows = CatalogProduct::query()->withPricesFor($user)->get();

        $this->assertSame([$inRoma->id], $rows->pluck('id')->all());
        $this->assertTrue($rows->first()->is_roma_price);
    }

    public function test_r1_catalog_range_and_source_follow_the_applicable_price(): void
    {
        $roma = $this->roma();
        $bari = $this->bari();
        $user = User::factory()->create(['province_id' => $bari->id]);
        $product = CatalogProduct::factory()->kg()->create();
        ReferencePrice::factory()->inProvince($roma)->month(2026, 10)->source('Fonte Roma')->create([
            'catalog_product_id' => $product->id,
            'price_avg' => '3.0000', 'price_min' => '2.0000', 'price_max' => '4.0000',
        ]);

        $row = $this->priced($user, $product);

        $this->assertSame('2.0000', $row->catalog_price_min);
        $this->assertSame('4.0000', $row->catalog_price_max);
        $this->assertSame('2026-10-01', $row->catalog_reference_month->toDateString());
        $this->assertSame('Fonte Roma', $row->catalog_source_name);
    }

    public function test_scope_keeps_the_computed_columns_when_the_caller_selects_columns_first(): void
    {
        $roma = $this->roma();
        $user = User::factory()->create(['province_id' => $roma->id]);
        $product = CatalogProduct::factory()->kg()->create();
        $this->price($product, $roma, '2.0000');

        $row = CatalogProduct::query()->select('catalog_products.id')->withPricesFor($user)->first();

        $this->assertSame('2.0000', $row->effective_price);
        $this->assertArrayNotHasKey('name', $row->getAttributes());
        $this->assertSame(
            ['2.0000'],
            CatalogProduct::query()->withPricesFor($user)->orderBy('catalog_products.id')->get()->pluck('effective_price')->all(),
        );
        $this->assertSame('2.0000', CatalogProduct::query()->withPricesFor($user)->value('effective_price'));
    }
}
