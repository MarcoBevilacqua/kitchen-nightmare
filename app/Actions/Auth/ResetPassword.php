<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Enums\AuthCodeStatus;
use App\Exceptions\Auth\InvalidAuthCodeException;
use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

class ResetPassword
{
    public function __construct(
        private readonly ConsumeAuthCode $consumeAuthCode,
        private readonly IssueSession $issueSession,
    ) {}

    /**
     * @return array{0: User, 1: NewAccessToken}
     */
    public function __invoke(string $email, string $code, string $password, string $deviceName): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            throw new InvalidAuthCodeException(AuthCodeStatus::Rejected);
        }

        $token = null;

        $check = ($this->consumeAuthCode)(
            $user,
            AuthCodePurpose::PasswordReset,
            $code,
            function () use ($user, $password, $deviceName, &$token): void {
                $user->forceFill(['password' => $password]);

                if ($user->email_verified_at === null) {
                    $user->forceFill(['email_verified_at' => now()]);
                }

                $user->save();
                $user->tokens()->delete();

                $token = ($this->issueSession)($user, $deviceName);
            },
        );

        if (! $check->isOk() || $token === null) {
            // Every rejection looks the same, so the response reveals neither the account nor the code state.
            throw new InvalidAuthCodeException(AuthCodeStatus::Rejected);
        }

        return [$user, $token];
    }
}
