<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Exceptions\Auth\TooManyAttemptsException;
use App\Models\AuthCode;
use App\Models\Province;
use App\Models\User;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\NewAccessToken;

class RegisterUser
{
    public function __construct(
        private readonly IssueAuthCode $issueAuthCode,
        private readonly IssueSession $issueSession,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, province: string}  $validated
     * @return array{User, NewAccessToken}
     */
    public function __invoke(array $validated, string $deviceName): array
    {
        [$user, $token, $code] = DB::transaction(function () use ($validated, $deviceName): array {
            $provinceId = Province::query()->where('istat_code', $validated['province'])->value('id');

            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'province_id' => $provinceId,
                'terms_version' => (string) config('auth.terms_version'),
                'terms_accepted_at' => now(),
            ]);

            $code = ($this->issueAuthCode)($user, AuthCodePurpose::EmailVerification, $user->email);

            if ($code === null) {
                throw new TooManyAttemptsException(AuthCode::RESEND_SECONDS);
            }

            return [$user, ($this->issueSession)($user, $deviceName), $code];
        });

        Notification::route('mail', $user->email)->notify(new VerificationCodeNotification($code));

        return [$user, $token];
    }
}
