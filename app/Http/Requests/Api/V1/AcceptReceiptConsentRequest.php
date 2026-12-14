<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /api/v1/receipt-consent (spec 002 AC-50).
 */
class AcceptReceiptConsentRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return ['accepted' => ['required', 'accepted']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accepted.required' => __('receipts.consent_accept'),
            'accepted.accepted' => __('receipts.consent_accept'),
        ];
    }
}
