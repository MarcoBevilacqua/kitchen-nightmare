<?php

namespace Database\Factories;

use App\Models\CatalogProduct;
use App\Models\Province;
use App\Models\ReferencePrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferencePrice>
 */
class ReferencePriceFactory extends Factory
{
    /**
     * The default range satisfies every CHECK: min <= avg <= max.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_product_id' => CatalogProduct::factory(),
            'province_id' => Province::factory(),
            'price_avg' => '2.0000',
            'price_min' => '1.0000',
            'price_max' => '3.0000',
            'reference_month' => '2026-10-01',
            'source_name' => 'MIMIT',
        ];
    }

    public function withoutRange(): static
    {
        return $this->state(['price_min' => null, 'price_max' => null]);
    }

    public function inProvince(Province $province): static
    {
        return $this->state(['province_id' => $province->id]);
    }

    public function month(int $year, int $month): static
    {
        return $this->state(['reference_month' => sprintf('%04d-%02d-01', $year, $month)]);
    }

    public function source(string $name): static
    {
        return $this->state(['source_name' => $name]);
    }
}
