<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The notice state of the User for the configured provider (AC-50).
 *
 * @mixin User
 */
class ReceiptConsentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $accepted = $this->hasReceiptConsent();

        return [
            'provider' => config('receipts.provider.name'),
            'accepted' => $accepted,
            'accepted_at' => $accepted ? $this->receipt_consent_at?->toIso8601String() : null,
        ];
    }
}
