<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001, AC-3, AC-7, AC-8, AC-16, AC-37, AC-40 on `PUT|DELETE /api/v1/catalog-products/{id}/override`.
 */
class PriceOverrideTest extends TestCase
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

    private function url(CatalogProduct|string $product): string
    {
        $id = $product instanceof CatalogProduct ? $product->public_id : $product;

        return "/api/v1/catalog-products/{$id}/override";
    }

    private function product(Province $province, string $avg = '2.0000'): CatalogProduct
    {
        $product = CatalogProduct::factory()->kg()->create();
        ReferencePrice::factory()->withoutRange()->inProvince($province)->create([
            'catalog_product_id' => $product->id,
            'price_avg' => $avg,
        ]);

        return $product;
    }

    private function overrideRows(User $user, CatalogProduct $product): int
    {
        return PriceOverride::query()->where('user_id', $user->id)->where('catalog_product_id', $product->id)->count();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPrices(): array
    {
        return [
            'empty string' => [''],
            'zero' => ['0'],
            'negative' => ['-1'],
            'not numeric' => ['abc'],
            'too many decimals' => ['1,23456'],
            'upper bound' => ['100000'],
            'array' => [['1']],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function test_ac3_invalid_price_is_rejected_and_previous_price_kept(mixed $price): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari);
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '1.5000']);
        Sanctum::actingAs($user);

        $this->putJson($this->url($product), ['price' => $price])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');

        $this->assertDatabaseHas('price_overrides', ['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '1.5000']);
    }

    public function test_ac3_missing_price_is_rejected(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari);
        Sanctum::actingAs($user);

        $this->putJson($this->url($product))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');

        $this->assertSame(0, $this->overrideRows($user, $product));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function acceptedPrices(): array
    {
        return [
            'italian decimal' => ['2,00', '2.0000'],
            'euro sign' => ['1,50 €', '1.5000'],
            'dot decimal' => ['2.5', '2.5000'],
            'surrounding spaces' => ['  3  ', '3.0000'],
            'thousands separator' => ['1.234,5', '1234.5000'],
            'json number' => [2.5, '2.5000'],
            'four decimals' => ['0,0001', '0.0001'],
        ];
    }

    #[DataProvider('acceptedPrices')]
    public function test_ac7_accepts_italian_and_dot_decimals_and_returns_the_full_resource(mixed $input, string $stored): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari, '1.0000');
        Sanctum::actingAs($user);

        $this->putJson($this->url($product), ['price' => $input])
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'id', 'name', 'unit', 'category', 'price', 'user_price', 'is_overridden',
                'catalog_price' => ['average', 'min', 'max', 'reference_month', 'source_name', 'is_roma_price'],
            ]])
            ->assertJsonPath('data.id', $product->public_id)
            ->assertJsonPath('data.price', $stored)
            ->assertJsonPath('data.user_price', $stored)
            ->assertJsonPath('data.is_overridden', true)
            ->assertJsonPath('data.catalog_price.average', '1.0000');

        $this->assertDatabaseHas('price_overrides', ['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => $stored]);
    }

    public function test_ac7_override_is_the_users_effective_price_only(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $other = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari, '1.0000');
        Sanctum::actingAs($user);

        $this->putJson($this->url($product), ['price' => '2,00'])->assertOk();
        $this->getJson('/api/v1/catalog-products')->assertOk()
            ->assertJsonPath('data.0.price', '2.0000')
            ->assertJsonPath('data.0.is_overridden', true);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/catalog-products')->assertOk()
            ->assertJsonPath('data.0.price', '1.0000')
            ->assertJsonPath('data.0.user_price', null)
            ->assertJsonPath('data.0.is_overridden', false);
    }

    public function test_ac7_override_applies_whatever_the_province(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->roma, '3.0000');
        Sanctum::actingAs($user);

        $this->putJson($this->url($product), ['price' => '2'])->assertOk();

        $user->forceFill(['province_id' => Province::factory()->create()->id])->save();

        $this->getJson("/api/v1/catalog-products/{$product->public_id}")->assertOk()
            ->assertJsonPath('data.price', '2.0000')
            ->assertJsonPath('data.user_price', '2.0000');
    }

    public function test_ac7_setting_again_updates_one_row_and_an_unchanged_price_touches_nothing(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari);
        Sanctum::actingAs($user);

        $this->putJson($this->url($product), ['price' => '2'])->assertOk();
        $this->putJson($this->url($product), ['price' => '3'])->assertOk()->assertJsonPath('data.user_price', '3.0000');
        $this->assertSame(1, $this->overrideRows($user, $product));

        $before = PriceOverride::query()->where('user_id', $user->id)->sole()->updated_at;
        $this->travel(5)->minutes();
        $this->putJson($this->url($product), ['price' => '3,0000'])->assertOk()->assertJsonPath('data.user_price', '3.0000');

        $this->assertTrue($before->equalTo(PriceOverride::query()->where('user_id', $user->id)->sole()->updated_at));
    }

    public function test_ac8_removing_restores_the_province_price(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari, '1.0000');
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '2.0000']);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($product))->assertNoContent();

        $this->assertSame(0, $this->overrideRows($user, $product));
        $this->getJson("/api/v1/catalog-products/{$product->public_id}")->assertOk()
            ->assertJsonPath('data.price', '1.0000')
            ->assertJsonPath('data.user_price', null)
            ->assertJsonPath('data.is_overridden', false);
    }

    public function test_ac8_removing_restores_the_roma_price_when_the_province_has_none(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->roma, '3.0000');
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => '2.0000']);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($product))->assertNoContent();

        $this->getJson("/api/v1/catalog-products/{$product->public_id}")->assertOk()
            ->assertJsonPath('data.price', '3.0000')
            ->assertJsonPath('data.is_overridden', false)
            ->assertJsonPath('data.catalog_price.is_roma_price', true);
    }

    public function test_ac8_removing_a_missing_override_is_harmless(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($product))->assertNoContent();
        $this->deleteJson($this->url($product))->assertNoContent();
    }

    public function test_ac16_overrides_are_per_user(): void
    {
        $owner = User::factory()->create(['province_id' => $this->bari->id]);
        $intruder = User::factory()->create(['province_id' => $this->bari->id]);
        $product = $this->product($this->bari, '1.0000');
        PriceOverride::factory()->create(['user_id' => $owner->id, 'catalog_product_id' => $product->id, 'price' => '5.0000']);
        Sanctum::actingAs($intruder);

        $this->putJson($this->url($product), ['price' => '7'])->assertOk()->assertJsonPath('data.user_price', '7.0000');
        $this->deleteJson($this->url($product))->assertNoContent();

        $this->assertDatabaseHas('price_overrides', ['user_id' => $owner->id, 'catalog_product_id' => $product->id, 'price' => '5.0000']);
        $this->assertSame(0, $this->overrideRows($intruder, $product));
        $this->getJson("/api/v1/catalog-products/{$product->public_id}")->assertOk()
            ->assertJsonPath('data.price', '1.0000')
            ->assertJsonPath('data.is_overridden', false);
    }

    public function test_ac37_unknown_product_id_is_404_and_nothing_saved(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson($this->url('01jf8z6q0t3w5y7a9c1e3g5j7k'), ['price' => '2'])
            ->assertNotFound()
            ->assertExactJson(['message' => __('catalog.not_found')]);
        $this->deleteJson($this->url('01jf8z6q0t3w5y7a9c1e3g5j7k'))
            ->assertNotFound()
            ->assertExactJson(['message' => __('catalog.not_found')]);

        $this->assertDatabaseCount('price_overrides', 0);
    }

    public function test_ac40_override_on_an_unavailable_product_is_404_and_nothing_saved(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $unavailable = $this->product(Province::factory()->create());
        $withoutPrices = CatalogProduct::factory()->create();
        Sanctum::actingAs($user);

        $unknown = $this->putJson($this->url('01jf8z6q0t3w5y7a9c1e3g5j7k'), ['price' => '2'])->getContent();

        foreach ([$unavailable, $withoutPrices] as $product) {
            $response = $this->putJson($this->url($product), ['price' => '2'])->assertNotFound();
            $this->assertSame($unknown, $response->getContent());
            $this->deleteJson($this->url($product))->assertNotFound();
            // Not-found wins over validation, so existence is not revealed by a 422.
            $this->putJson($this->url($product), ['price' => 'abc'])->assertNotFound();
        }

        $this->assertDatabaseCount('price_overrides', 0);
    }
}
