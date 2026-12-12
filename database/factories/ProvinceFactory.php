<?php

namespace Database\Factories;

use App\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Province>
 */
class ProvinceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Codes 200 to 999 never clash with Roma (058) or Bari (072).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'istat_code' => (string) fake()->unique()->numberBetween(200, 999),
            'name' => fake()->city(),
        ];
    }

    public function roma(): static
    {
        return $this->state(['istat_code' => Province::ROMA_ISTAT_CODE, 'name' => 'Roma']);
    }

    public function bari(): static
    {
        return $this->state(['istat_code' => '072', 'name' => 'Bari']);
    }
}
