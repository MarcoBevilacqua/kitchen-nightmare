<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Exceptions\Auth\TooManyAttemptsException;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\EmailChangeRequestedNotification;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ChangeEmail
{
    public function __construct(private readonly IssueAuthCode $issueAuthCode) {}

    /**
     * Unverified users get the address corrected at once; verified users keep their current
     * address until the code sent to the new one is confirmed (spec 000, AC-25, AC-33).
     *
     * @throws TooManyAttemptsException when a code was sent less than 60 seconds ago (nothing changes)
     */
    public function __invoke(User $user, string $newEmail): User
    {
        $wasVerified = $user->email_verified_at !== null;

        $code = DB::transaction(function () use ($user, $newEmail, $wasVerified): string {
            if (! $wasVerified) {
                $user->forceFill(['email' => $newEmail])->save();
            }

            $code = ($this->issueAuthCode)($user, AuthCodePurpose::EmailVerification, $newEmail);

            if ($code === null) {
                $row = AuthCode::query()
                    ->where('user_id', $user->id)
                    ->where('purpose', AuthCodePurpose::EmailVerification->value)
                    ->first();

                throw new TooManyAttemptsException(max(1, $row?->secondsUntilResend() ?? AuthCode::RESEND_SECONDS));
            }

            return $code;
        });

        Notification::route('mail', $newEmail)->notify(new VerificationCodeNotification($code));

        if ($wasVerified) {
            $user->notify(new EmailChangeRequestedNotification($newEmail));
        }

        return $user;
    }
}
