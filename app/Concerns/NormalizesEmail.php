<?php

namespace App\Http\Requests\Concerns;

trait NormalizesEmail
{
    /**
     * Trim and lowercase the email before validation (spec 000, AC-5).
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }
}
