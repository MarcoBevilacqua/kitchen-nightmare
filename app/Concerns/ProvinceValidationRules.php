<?php

namespace App\Concerns;

use App\Models\Province;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProvinceValidationRules
{
    /**
     * Rules for a Province given as its ISTAT code (AC-28).
     *
     * @return array<int, ValidationRule|string|object>
     */
    protected function provinceRules(): array
    {
        return ['required', 'string', Rule::exists(Province::class, 'istat_code')];
    }
}
