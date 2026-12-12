<?php

namespace App\Http\Requests\Api\V1;

use App\Concerns\NormalizesEmail;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Concerns\ProvinceValidationRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

class RegisterRequest extends FormRequest
{
    use NormalizesEmail, PasswordValidationRules, ProfileValidationRules, ProvinceValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'password_confirmation' => $this->passwordConfirmationRules(),
            'province' => $this->provinceRules(),
            'terms_accepted' => ['required', 'accepted'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('auth.email_taken'),
        ];
    }

    /**
     * Add the `email_taken` flag when the only reason for the email failure is uniqueness (AC-3).
     */
    protected function failedValidation(Validator $validator): void
    {
        $failed = $validator->failed();
        $emailTaken = isset($failed['email']['Unique']);

        $body = [
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors()->messages(),
        ];

        if ($emailTaken) {
            $body['email_taken'] = true;
        }

        throw new HttpResponseException(new JsonResponse($body, 422));
    }
}
