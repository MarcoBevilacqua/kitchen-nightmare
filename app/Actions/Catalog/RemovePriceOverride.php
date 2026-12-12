<?php

namespace App\Actions\Catalog;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\User;

/**
 * Removes the User's Override on a Catalog product (AC-8). Idempotent: no Override is not an error.
 */
class RemovePriceOverride
{
    public function __invoke(User $user, CatalogProduct $product): void
    {
        PriceOverride::query()
            ->where('user_id', $user->id)
            ->where('catalog_product_id', $product->id)
            ->delete();
    }
}
