<?php

namespace App\Http\Requests\Api\V1;

use App\Concerns\NormalizesEmail;
use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    use NormalizesEmail, PasswordValidationRules;

    /**
     * Everything is validated before the code is checked, so a 422 never counts as an attempt.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => $this->passwordRules(),
            'password_confirmation' => $this->passwordConfirmationRules(),
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
