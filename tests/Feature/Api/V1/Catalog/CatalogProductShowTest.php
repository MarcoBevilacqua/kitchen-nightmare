<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001, AC-39 (a product the User cannot see is not found) and AC-45's visibility rule on `show`.
 */
class CatalogProductShowTest extends TestCase
{
    use CreatesProvinces;
    use RefreshDatabase;

    public function test_ac39_hidden_product_is_404(): void
    {
        $this->roma();
        $user = User::factory()->create();
        $hidden = CatalogProduct::factory()->create();
        ReferencePrice::factory()->inProvince(Province::factory()->create())->create(['catalog_product_id' => $hidden->id]);
        Sanctum::actingAs($user);

        $hiddenBody = $this->getJson("/api/v1/catalog-products/{$hidden->public_id}")
            ->assertNotFound()
            ->assertExactJson(['message' => __('catalog.not_found')])
            ->getContent();
        $unknownBody = $this->getJson('/api/v1/catalog-products/01jf8z6q0t3w5y7a9c1e3g5j7k')
            ->assertNotFound()
            ->getContent();

        $this->assertSame($unknownBody, $hiddenBody);
    }

    public function test_show_returns_an_override_only_product_with_null_catalog_price(): void
    {
        $this->roma();
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create();
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '2.0000']);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/catalog-products/{$product->public_id}")
            ->assertOk()
            ->assertJsonPath('data.price', '2.0000')
            ->assertJsonPath('data.user_price', '2.0000')
            ->assertJsonPath('data.is_overridden', true)
            ->assertJsonPath('data.catalog_price', null);
    }
}
