<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CatalogProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Reads the computed columns of `CatalogProduct::withPricesFor()`; it never runs a query.
 *
 * @mixin CatalogProduct
 */
class CatalogProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'unit' => $this->unit->value,
            'category' => $this->category,
            // Effective reference price (R1).
            'price' => $this->effective_price,
            'user_price' => $this->override_price,
            'is_overridden' => $this->override_price !== null,
            // Null only when the product is shown because of the User's Override (AC-45).
            'catalog_price' => $this->catalog_price === null ? null : [
                'average' => $this->catalog_price,
                'min' => $this->catalog_price_min,
                'max' => $this->catalog_price_max,
                'reference_month' => $this->catalog_reference_month?->format('Y-m'),
                'source_name' => $this->catalog_source_name,
                'is_roma_price' => $this->is_roma_price,
            ],
        ];
    }
}
