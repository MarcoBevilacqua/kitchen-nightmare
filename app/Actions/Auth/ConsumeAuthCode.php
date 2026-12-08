<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodePurpose;
use App\Enums\AuthCodeStatus;
use App\Models\AuthCode;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

class ConsumeAuthCode
{
    /**
     * Check a code under a row lock (spec 000, plan 2b).
     *
     * A bad code never throws here: the result is returned so the attempt increment commits.
     * `$onSuccess` runs in the same transaction, so an exception from it rolls the consume back.
     *
     * @param  Closure(AuthCode): mixed  $onSuccess
     */
    public function __invoke(User $user, AuthCodePurpose $purpose, string $code, Closure $onSuccess): AuthCodeCheck
    {
        return DB::transaction(function () use ($user, $purpose, $code, $onSuccess): AuthCodeCheck {
            $row = AuthCode::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose->value)
                ->lockForUpdate()
                ->first();

            if ($row === null || ! $row->isUsable()) {
                return new AuthCodeCheck(AuthCodeStatus::Expired);
            }

            if (! hash_equals($row->code_hash, AuthCode::hashCode($code))) {
                return $this->countFailedAttempt($row);
            }

            // GREATEST guards auth_codes_used_at_check against clock skew between PHP and PostgreSQL.
            $consumed = DB::affectingStatement(
                'UPDATE auth_codes SET used_at = GREATEST(now(), sent_at), updated_at = now()
                  WHERE id = ? AND used_at IS NULL AND failed_attempts < ? AND expires_at > now()',
                [$row->id, AuthCode::MAX_ATTEMPTS],
            );

            if ($consumed !== 1) {
                return new AuthCodeCheck(AuthCodeStatus::Expired);
            }

            $onSuccess($row);

            return new AuthCodeCheck(AuthCodeStatus::Ok);
        });
    }

    private function countFailedAttempt(AuthCode $row): AuthCodeCheck
    {
        $updated = DB::select(
            'UPDATE auth_codes SET failed_attempts = failed_attempts + 1, updated_at = now()
              WHERE id = ? AND failed_attempts < ? AND used_at IS NULL
          RETURNING failed_attempts',
            [$row->id, AuthCode::MAX_ATTEMPTS],
        );

        $attempts = $updated === [] ? AuthCode::MAX_ATTEMPTS : (int) $updated[0]->failed_attempts;

        if ($attempts >= AuthCode::MAX_ATTEMPTS) {
            return new AuthCodeCheck(AuthCodeStatus::Exhausted, 0);
        }

        return new AuthCodeCheck(AuthCodeStatus::Invalid, AuthCode::MAX_ATTEMPTS - $attempts);
    }
}
