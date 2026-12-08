<?php

namespace App\Http\Requests\Api\V1;

use App\Concerns\NormalizesEmail;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * PUT /api/v1/me/email: correct (unverified) or request a change of (verified) the email (spec 000 AC-25, AC-33, AC-35).
 */
class ChangeEmailRequest extends FormRequest
{
    use NormalizesEmail, ProfileValidationRules;

    /**
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'email' => [
                ...$this->emailRules($this->user()?->getAuthIdentifier()),
                // The current address is not a new one (AC-25, AC-35); emails are already normalised here.
                Rule::notIn([$this->user()?->email]),
            ],
            'current_password' => ['required', 'string', 'current_password:sanctum'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('auth.email_taken'),
            'email.not_in' => __('auth.email_unchanged'),
        ];
    }
}
