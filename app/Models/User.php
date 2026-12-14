<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property string $terms_version
 * @property Carbon $terms_accepted_at
 * @property int|null $province_id
 * @property string|null $receipt_consent_provider
 * @property Carbon|null $receipt_consent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'terms_version', 'terms_accepted_at', 'province_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'terms_accepted_at' => 'datetime',
            'receipt_consent_at' => 'immutable_datetime',
        ];
    }

    /**
     * Store the email trimmed and lowercased (second line of defence behind the Form Requests).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::lower(trim($value)));
    }

    /**
     * Null only for accounts created before spec 001 (R6).
     *
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function hasProvince(): bool
    {
        return $this->province_id !== null;
    }

    /**
     * @return HasMany<PriceOverride, $this>
     */
    public function priceOverrides(): HasMany
    {
        return $this->hasMany(PriceOverride::class);
    }

    /**
     * @return HasMany<Receipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /**
     * @return HasMany<ReceiptDescriptionLink, $this>
     */
    public function receiptDescriptionLinks(): HasMany
    {
        return $this->hasMany(ReceiptDescriptionLink::class);
    }

    /**
     * True when the User accepted the notice for the provider currently configured (AC-50).
     */
    public function hasReceiptConsent(): bool
    {
        return $this->receipt_consent_provider !== null
            && $this->receipt_consent_provider === config('receipts.provider.key');
    }

    /**
     * @return HasMany<AuthCode, $this>
     */
    public function authCodes(): HasMany
    {
        return $this->hasMany(AuthCode::class);
    }

    /**
     * The address of an unused email verification code that differs from the current email,
     * even when that code has expired or run out of attempts (a resend can still reach it).
     */
    public function pendingEmail(): ?string
    {
        return $this->authCodes()->pendingChange($this->email)->value('email');
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
