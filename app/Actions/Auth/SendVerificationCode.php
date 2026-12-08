<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Exceptions\Auth\NothingToVerifyException;
use App\Exceptions\Auth\TooManyAttemptsException;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Support\Facades\Notification;

class SendVerificationCode
{
    public function __construct(private readonly IssueAuthCode $issueAuthCode) {}

    public function __invoke(User $user): void
    {
        $row = AuthCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', AuthCodePurpose::EmailVerification->value)
            ->first();

        $pendingTarget = $row !== null && $row->isUsable() && $row->email !== $user->email
            ? $row->email
            : null;

        if ($user->email_verified_at !== null && $pendingTarget === null) {
            throw new NothingToVerifyException;
        }

        $target = $pendingTarget ?? $user->email;

        $code = ($this->issueAuthCode)($user, AuthCodePurpose::EmailVerification, $target);

        if ($code === null) {
            $seconds = $row?->secondsUntilResend() ?? AuthCode::RESEND_SECONDS;

            throw new TooManyAttemptsException(max(1, $seconds));
        }

        Notification::route('mail', $target)->notify(new VerificationCodeNotification($code));
    }
}
