<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class IssueAuthCode
{
    /**
     * Issue a fresh code with one conditional upsert (spec 000, plan 2b).
     *
     * Returns the plain code, or null when the last code was sent less than 60 seconds ago.
     */
    public function __invoke(User $user, AuthCodePurpose $purpose, string $email): ?string
    {
        $code = str_pad((string) random_int(0, 10 ** AuthCode::LENGTH - 1), AuthCode::LENGTH, '0', STR_PAD_LEFT);

        $affected = DB::affectingStatement(
            'INSERT INTO auth_codes (user_id, purpose, email, code_hash, failed_attempts, sent_at, expires_at, used_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, now(), now() + make_interval(mins => ?), NULL, now(), now())
             ON CONFLICT (user_id, purpose) DO UPDATE
                SET email = EXCLUDED.email, code_hash = EXCLUDED.code_hash, failed_attempts = 0, used_at = NULL,
                    sent_at = EXCLUDED.sent_at, expires_at = EXCLUDED.expires_at, updated_at = EXCLUDED.updated_at
              WHERE auth_codes.sent_at <= now() - make_interval(secs => ?)',
            [$user->id, $purpose->value, $email, AuthCode::hashCode($code), AuthCode::TTL_MINUTES, AuthCode::RESEND_SECONDS],
        );

        return $affected === 1 ? $code : null;
    }
}
