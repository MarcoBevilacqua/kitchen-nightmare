<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ReceiptLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One Receipt line. Load `catalogProduct` first: this resource never runs a query.
 *
 * @mixin ReceiptLine
 */
class ReceiptLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'position' => $this->position,
            'kind' => $this->kind->value,
            'is_void_or_return' => $this->is_void_or_return,
            'raw_text' => $this->raw_text,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit' => $this->unit?->value,
            'quantity_source' => $this->quantity_source->value,
            'pack' => $this->pack_count === null ? null : [
                'count' => $this->pack_count,
                'size' => $this->pack_size,
                'size_unit' => $this->pack_size_unit?->value,
            ],
            'unit_price' => $this->unit_price,
            'line_price' => $this->line_price,
            'discount' => $this->discount,
            'net_price' => $this->net_price,
            'catalog_product' => $this->catalogProduct === null ? null : [
                'id' => $this->catalogProduct->public_id,
                'name' => $this->catalogProduct->name,
                'unit' => $this->catalogProduct->unit->value,
            ],
        ];
    }
}
