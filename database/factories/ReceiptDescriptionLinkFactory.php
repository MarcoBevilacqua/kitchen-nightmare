<?php

namespace Database\Factories;

use App\Models\CatalogProduct;
use App\Models\ReceiptDescriptionLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptDescriptionLink>
 */
class ReceiptDescriptionLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $description = fake()->unique()->lexify('????? ????? ?????');

        return [
            'user_id' => User::factory(),
            'description' => $description,
            'description_key' => ReceiptDescriptionLink::key($description),
            'catalog_product_id' => CatalogProduct::factory(),
        ];
    }
}
