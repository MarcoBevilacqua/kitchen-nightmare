<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Exceptions\Auth\InvalidAuthCodeException;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VerifyEmail
{
    public function __construct(private readonly ConsumeAuthCode $consumeAuthCode) {}

    public function __invoke(User $user, string $code): User
    {
        $check = ($this->consumeAuthCode)(
            $user,
            AuthCodePurpose::EmailVerification,
            $code,
            function (AuthCode $row) use ($user): void {
                $taken = User::query()
                    ->where('email', $row->email)
                    ->whereKeyNot($user->id)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages(['email' => __('auth.email_taken')]);
                }

                $user->forceFill(['email' => $row->email, 'email_verified_at' => now()])->save();
            },
        );

        if (! $check->isOk()) {
            throw new InvalidAuthCodeException($check->status, $check->attemptsLeft);
        }

        return $user;
    }
}
