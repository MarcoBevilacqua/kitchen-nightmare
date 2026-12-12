<?php

namespace App\Actions\Catalog;

use App\Models\CatalogProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets or changes the User's Override on a Catalog product (AC-3, AC-7) and returns the product priced for them.
 */
class SetPriceOverride
{
    /**
     * @param  string  $price  a validated decimal string
     */
    public function __invoke(User $user, CatalogProduct $product, string $price): CatalogProduct
    {
        return DB::transaction(function () use ($user, $product, $price): CatalogProduct {
            $now = now()->format('Y-m-d H:i:s.uP');

            // A row is only written when the price actually changes, so updated_at stays truthful.
            DB::statement(
                'INSERT INTO price_overrides (user_id, catalog_product_id, price, created_at, updated_at)'
                .' VALUES (?, ?, ?, ?, ?)'
                .' ON CONFLICT (user_id, catalog_product_id) DO UPDATE'
                .' SET price = EXCLUDED.price, updated_at = EXCLUDED.updated_at'
                .' WHERE price_overrides.price IS DISTINCT FROM EXCLUDED.price',
                [$user->id, $product->id, $price, $now, $now],
            );

            return CatalogProduct::query()->withPricesFor($user)->whereKey($product->getKey())->firstOrFail();
        });
    }
}
