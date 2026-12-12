<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            // Address awaiting confirmation (AC-33).
            'pending_email' => $this->pendingEmail(),
            'province' => $this->province === null ? null : [
                'code' => $this->province->istat_code,
                'name' => $this->province->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
