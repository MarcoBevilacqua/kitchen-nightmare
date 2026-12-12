<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReferencePrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 001, AC-5, AC-6, AC-9, AC-38, AC-39 on `GET /api/v1/catalog-products` and `GET /catalog-products/{id}`.
 */
class CatalogProductListTest extends TestCase
{
    use CreatesProvinces;
    use RefreshDatabase;

    private const URL = '/api/v1/catalog-products';

    private Province $roma;

    private Province $bari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roma = $this->roma();
        $this->bari = $this->bari();
    }

    private function price(CatalogProduct $product, Province $province, string $avg = '2.0000', bool $range = false): ReferencePrice
    {
        $factory = ReferencePrice::factory()->inProvince($province);

        if (! $range) {
            $factory = $factory->withoutRange();
        }

        return $factory->create(['catalog_product_id' => $product->id, 'price_avg' => $avg]);
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return array_column($this->getJson(self::URL)->assertOk()->json('data'), 'name');
    }

    public function test_ac5_lists_visible_products_with_province_price_unit_and_override_labels(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $provincial = CatalogProduct::factory()->kg()->category('orto')->create(['name' => 'Patate']);
        $this->price($provincial, $this->bari, '1.0000');
        $this->price($provincial, $this->roma, '9.0000');
        $overridden = CatalogProduct::factory()->litre()->create(['name' => 'Latte']);
        $this->price($overridden, $this->bari, '1.2000');
        PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $overridden->id, 'price' => '1.5000']);
        Sanctum::actingAs($user);

        $response = $this->getJson(self::URL)->assertOk();

        $response->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => ['*' => [
                'id', 'name', 'unit', 'category', 'price', 'user_price', 'is_overridden',
                'catalog_price' => ['average', 'min', 'max', 'reference_month', 'source_name', 'is_roma_price'],
            ]]])
            ->assertJsonPath('data.0.id', $overridden->public_id)
            ->assertJsonPath('data.0.name', 'Latte')
            ->assertJsonPath('data.0.unit', 'l')
            ->assertJsonPath('data.0.price', '1.5000')
            ->assertJsonPath('data.0.user_price', '1.5000')
            ->assertJsonPath('data.0.is_overridden', true)
            ->assertJsonPath('data.0.catalog_price.average', '1.2000')
            ->assertJsonPath('data.1.id', $provincial->public_id)
            ->assertJsonPath('data.1.unit', 'kg')
            ->assertJsonPath('data.1.category', 'orto')
            ->assertJsonPath('data.1.price', '1.0000')
            ->assertJsonPath('data.1.user_price', null)
            ->assertJsonPath('data.1.is_overridden', false)
            ->assertJsonPath('data.1.catalog_price.average', '1.0000')
            ->assertJsonPath('data.1.catalog_price.is_roma_price', false);
    }

    public function test_ac5_list_runs_one_query_and_is_ordered(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        Sanctum::actingAs($user);

        $make = function (int $count) use ($user): void {
            foreach (range(1, $count) as $i) {
                $product = CatalogProduct::factory()->create();
                $this->price($product, $this->bari);
                PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id]);
            }
        };

        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();
            $log = DB::getQueryLog();
            DB::disableQueryLog();

            $this->assertCount(1, array_filter($log, fn (array $q): bool => str_contains($q['query'], 'from "catalog_products"')));

            return count($log);
        };

        $make(1);
        $withOne = $countQueries();
        $make(49);
        $withFifty = $countQueries();

        $this->assertSame($withOne, $withFifty, 'no N+1');
        $this->assertCount(50, $this->getJson(self::URL)->json('data'));
    }

    public function test_ac5_list_orders_by_name_key_then_unit_then_id_with_qualified_columns(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        Sanctum::actingAs($user);
        $litre = CatalogProduct::factory()->litre()->create(['name' => 'Acqua']);
        $kg = CatalogProduct::factory()->kg()->create(['name' => 'acqua']);
        $piece = CatalogProduct::factory()->piece()->create(['name' => 'Zucchina']);
        foreach ([$litre, $kg, $piece] as $product) {
            $this->price($product, $this->bari);
        }

        $response = $this->getJson(self::URL)->assertOk();

        $this->assertSame(
            [$kg->public_id, $litre->public_id, $piece->public_id],
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_ac5_list_uses_italian_order(): void
    {
        Sanctum::actingAs(User::factory()->create(['province_id' => $this->bari->id]));

        foreach (['caffettiera', 'caffè', 'caffe'] as $name) {
            $this->price(CatalogProduct::factory()->create(['name' => $name]), $this->bari);
        }

        $this->assertSame(['caffe', 'caffè', 'caffettiera'], $this->names());
    }

    public function test_ac6_new_user_sees_prices_of_the_province_chosen_at_registration(): void
    {
        $product = CatalogProduct::factory()->create(['name' => 'Patate']);
        $this->price($product, $this->bari, '1.1000');
        $this->price($product, $this->roma, '9.0000');

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Mario Rossi',
            'email' => 'mario.rossi@example.it',
            'password' => 'qZ7!mK2p-unique',
            'password_confirmation' => 'qZ7!mK2p-unique',
            'terms_accepted' => true,
            'device_name' => 'Pixel 8',
            'province' => '072',
        ])->assertCreated();

        User::query()->whereKey($register->json('data.user.id'))->update(['email_verified_at' => now()]);

        $this->withToken($register->json('data.token'))
            ->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.price', '1.1000')
            ->assertJsonPath('data.0.catalog_price.is_roma_price', false);
    }

    public function test_ac9_catalog_price_has_source_month_and_range(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $withRange = CatalogProduct::factory()->create(['name' => 'Con range']);
        ReferencePrice::factory()->inProvince($this->bari)->month(2026, 10)->source('MIMIT – Osservatorio prezzi e tariffe')->create([
            'catalog_product_id' => $withRange->id,
            'price_avg' => '2.0000', 'price_min' => '1.4000', 'price_max' => '3.0000',
        ]);
        $without = CatalogProduct::factory()->create(['name' => 'Senza range']);
        $this->price($without, $this->bari);
        Sanctum::actingAs($user);

        $expected = [
            'average' => '2.0000',
            'min' => '1.4000',
            'max' => '3.0000',
            'reference_month' => '2026-10',
            'source_name' => 'MIMIT – Osservatorio prezzi e tariffe',
            'is_roma_price' => false,
        ];

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.catalog_price', $expected)
            ->assertJsonPath('data.1.catalog_price.min', null)
            ->assertJsonPath('data.1.catalog_price.max', null);

        $this->getJson(self::URL.'/'.$withRange->public_id)->assertOk()
            ->assertJsonPath('data.id', $withRange->public_id)
            ->assertJsonPath('data.catalog_price', $expected);
    }

    public function test_ac38_roma_price_is_used_and_flagged_when_the_province_has_none(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $product = CatalogProduct::factory()->create();
        $this->price($product, $this->roma, '3.0000');
        Sanctum::actingAs($user);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.price', '3.0000')
            ->assertJsonPath('data.0.catalog_price.is_roma_price', true);

        $this->getJson(self::URL.'/'.$product->public_id)->assertOk()
            ->assertJsonPath('data.catalog_price.is_roma_price', true);
    }

    public function test_ac38_a_roma_user_sees_no_roma_label(): void
    {
        $user = User::factory()->create(['province_id' => $this->roma->id]);
        $product = CatalogProduct::factory()->create();
        $this->price($product, $this->roma, '3.0000');
        Sanctum::actingAs($user);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.catalog_price.is_roma_price', false);
    }

    public function test_ac39_products_priced_in_neither_province_are_hidden(): void
    {
        $user = User::factory()->create(['province_id' => $this->bari->id]);
        $other = Province::factory()->create();
        $hidden = CatalogProduct::factory()->create(['name' => 'Nascosto']);
        $this->price($hidden, $other);
        CatalogProduct::factory()->create(['name' => 'Senza prezzi']);
        $visible = CatalogProduct::factory()->create(['name' => 'Visibile']);
        $this->price($visible, $this->roma);
        Sanctum::actingAs($user);

        $this->assertSame(['Visibile'], $this->names());
    }

    public function test_mvp_user_without_province_sees_roma_prices_only(): void
    {
        $user = User::factory()->withoutProvince()->create();
        $romaOnly = CatalogProduct::factory()->create(['name' => 'Roma']);
        $this->price($romaOnly, $this->roma, '3.0000');
        $bariOnly = CatalogProduct::factory()->create(['name' => 'Bari']);
        $this->price($bariOnly, $this->bari);
        Sanctum::actingAs($user);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Roma')
            ->assertJsonPath('data.0.catalog_price.is_roma_price', true);
    }
}
