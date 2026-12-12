<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001, AC-1 (Guests are refused), AC-16 (no route views another User's Override) and
 * AC-17 (the catalog cannot be written).
 */
class CatalogAccessTest extends TestCase
{
    use CreatesProvinces;
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function catalogRoutes(): array
    {
        return [
            'list' => ['GET', '/api/v1/catalog-products'],
            'show' => ['GET', '/api/v1/catalog-products/01jf8z6q0t3w5y7a9c1e3g5j7k'],
            'set override' => ['PUT', '/api/v1/catalog-products/01jf8z6q0t3w5y7a9c1e3g5j7k/override'],
            'remove override' => ['DELETE', '/api/v1/catalog-products/01jf8z6q0t3w5y7a9c1e3g5j7k/override'],
        ];
    }

    #[DataProvider('catalogRoutes')]
    public function test_ac1_guest_gets_401_and_no_data_on_every_catalog_route(string $method, string $uri): void
    {
        $this->json($method, $uri, ['price' => '2'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    #[DataProvider('catalogRoutes')]
    public function test_unverified_user_gets_403_email_unverified_on_every_catalog_route(string $method, string $uri): void
    {
        Sanctum::actingAs(User::factory()->unverified()->create());

        $this->json($method, $uri, ['price' => '2'])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');
    }

    public function test_ac17_catalog_products_and_reference_prices_cannot_be_written(): void
    {
        $roma = $this->roma();
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create();
        ReferencePrice::factory()->inProvince($roma)->create(['catalog_product_id' => $product->id]);
        Sanctum::actingAs($user);

        $attempts = [
            ['POST', '/api/v1/catalog-products'],
            ['PUT', '/api/v1/catalog-products'],
            ['PATCH', '/api/v1/catalog-products'],
            ['DELETE', '/api/v1/catalog-products'],
            ['POST', "/api/v1/catalog-products/{$product->public_id}"],
            ['PUT', "/api/v1/catalog-products/{$product->public_id}"],
            ['PATCH', "/api/v1/catalog-products/{$product->public_id}"],
            ['DELETE', "/api/v1/catalog-products/{$product->public_id}"],
        ];

        foreach ($attempts as [$method, $uri]) {
            $this->json($method, $uri, ['name' => 'Hacked', 'price' => '9'])
                ->assertStatus(405);
        }

        $this->assertDatabaseCount('catalog_products', 1);
        $this->assertDatabaseHas('catalog_products', ['id' => $product->id, 'name' => $product->name]);
        $this->assertDatabaseCount('reference_prices', 1);
        $this->assertDatabaseHas('reference_prices', ['catalog_product_id' => $product->id, 'price_avg' => '2.0000']);
    }

    public function test_ac16_no_route_views_an_override_on_its_own(): void
    {
        $roma = $this->roma();
        $product = CatalogProduct::factory()->create();
        ReferencePrice::factory()->inProvince($roma)->create(['catalog_product_id' => $product->id]);
        PriceOverride::factory()->create(['catalog_product_id' => $product->id]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/catalog-products/{$product->public_id}/override")->assertStatus(405);
    }
}
