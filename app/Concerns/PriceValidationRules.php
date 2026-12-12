<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

trait PriceValidationRules
{
    /**
     * Rules for a unit price: greater than zero, below 100000, at most four decimals (AC-3).
     *
     * @return array<int, ValidationRule|string>
     */
    protected function priceRules(): array
    {
        return ['required', 'numeric', 'decimal:0,4', 'gt:0', 'lt:100000'];
    }
}
