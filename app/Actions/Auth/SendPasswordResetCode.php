<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\User;
use App\Notifications\Auth\PasswordResetCodeNotification;
use Illuminate\Support\Facades\Notification;

class SendPasswordResetCode
{
    public function __construct(private readonly IssueAuthCode $issueAuthCode) {}

    /**
     * Send a reset code to a known email. Unknown emails and repeats within 60 s do nothing,
     * so the caller can always answer with the same response (AC-26, AC-30).
     */
    public function __invoke(string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return;
        }

        $code = ($this->issueAuthCode)($user, AuthCodePurpose::PasswordReset, $user->email);

        if ($code === null) {
            return;
        }

        Notification::route('mail', $user->email)->notify(new PasswordResetCodeNotification($code));
    }
}
