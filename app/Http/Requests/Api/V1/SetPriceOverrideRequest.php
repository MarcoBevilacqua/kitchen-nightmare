<?php

namespace App\Http\Requests\Api\V1;

use App\Concerns\NormalizesDecimalInput;
use App\Concerns\PriceValidationRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * PUT /api/v1/catalog-products/{catalogProduct}/override (spec 001 AC-3, AC-7, AC-40).
 */
class SetPriceOverrideRequest extends FormRequest
{
    use NormalizesDecimalInput, PriceValidationRules;

    /**
     * Authorised here, before validation, so a product the User cannot see answers 404 whatever the
     * body is (a 422 would reveal that the product exists, AC-40).
     */
    public function authorize(): Response
    {
        return Gate::inspect('manageOverride', $this->route('catalogProduct'));
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return ['price' => $this->priceRules()];
    }

    /**
     * The validated price as a decimal string (a JSON number is formatted with four decimals).
     */
    public function price(): string
    {
        /** @var int|float|string $price */
        $price = $this->validated('price');

        return is_string($price) ? $price : number_format((float) $price, 4, '.', '');
    }
}
