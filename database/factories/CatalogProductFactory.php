<?php

namespace Database\Factories;

use App\Enums\CatalogUnit;
use App\Models\CatalogProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogProduct>
 */
class CatalogProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'unit' => CatalogUnit::Kg,
            'category' => null,
        ];
    }

    public function kg(): static
    {
        return $this->state(['unit' => CatalogUnit::Kg]);
    }

    public function litre(): static
    {
        return $this->state(['unit' => CatalogUnit::L]);
    }

    public function piece(): static
    {
        return $this->state(['unit' => CatalogUnit::Piece]);
    }

    public function category(string $category): static
    {
        return $this->state(['category' => $category]);
    }
}
