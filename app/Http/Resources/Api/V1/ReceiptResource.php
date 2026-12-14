<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Receipt. Select it through `Receipt::forListing()` (it reads `items_count` and `computed_total`); `lines`
 * appear only when the relation is loaded (the list leaves them out).
 *
 * @mixin Receipt
 */
class ReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'status' => $this->status->value,
            'failure_reason' => $this->failure_reason?->value,
            'store_name' => $this->store_name,
            'purchase_date' => $this->purchase_date?->format('Y-m-d'),
            'printed_total' => $this->printed_total,
            'computed_total' => $this->computed_total ?? '0.00',
            'items_count' => $this->items_count ?? 0,
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'file' => [
                'available' => $this->hasFile(),
                'mime_type' => $this->file_mime_type,
                'size' => $this->file_size,
            ],
            'lines' => $this->whenLoaded('lines', fn () => ReceiptLineResource::collection($this->lines)),
        ];
    }
}
