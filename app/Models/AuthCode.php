<?php

namespace App\Models;

use App\Enums\AuthCodePurpose;
use Database\Factories\AuthCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property AuthCodePurpose $purpose
 * @property string $email
 * @property string $code_hash
 * @property int $failed_attempts
 * @property Carbon $sent_at
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'purpose', 'email', 'code_hash', 'failed_attempts', 'sent_at', 'expires_at', 'used_at'])]
class AuthCode extends Model
{
    /** @use HasFactory<AuthCodeFactory> */
    use HasFactory;

    public const LENGTH = 6;

    public const TTL_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    /**
     * Hash a plain code. The only place that knows the algorithm.
     */
    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AuthCodePurpose::class,
            'failed_attempts' => 'integer',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A code is usable when it is unused, has attempts left and has not expired.
     */
    public function isUsable(): bool
    {
        return $this->used_at === null
            && $this->failed_attempts < self::MAX_ATTEMPTS
            && $this->expires_at->isFuture();
    }

    public function attemptsLeft(): int
    {
        return max(0, self::MAX_ATTEMPTS - $this->failed_attempts);
    }

    public function secondsUntilResend(): int
    {
        $elapsed = (int) $this->sent_at->diffInSeconds(now(), true);

        return max(0, self::RESEND_SECONDS - $elapsed);
    }

    /**
     * An unused code that targets an address other than the user's current one, whatever its expiry or attempts.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePendingChange(Builder $query, string $currentEmail): Builder
    {
        return $query->whereNull('used_at')
            ->where('purpose', AuthCodePurpose::EmailVerification)
            ->where('email', '<>', $currentEmail);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('used_at')
            ->where('failed_attempts', '<', self::MAX_ATTEMPTS)
            ->where('expires_at', '>', now());
    }
}
