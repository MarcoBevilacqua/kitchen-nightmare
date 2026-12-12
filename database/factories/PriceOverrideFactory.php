<?php

namespace Database\Factories;

use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceOverride>
 */
class PriceOverrideFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'catalog_product_id' => CatalogProduct::factory(),
            'price' => '1.5000',
        ];
    }
}
