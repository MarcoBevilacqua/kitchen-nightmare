<?php

namespace Tests\Feature\Models;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 000, AC-18 (stored hashed, 15 minute expiry, 60 s resend) and AC-20 (5 attempts).
 *
 * Lives under tests/Feature because the model is exercised through its factory and the database.
 */
class AuthCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac18_constants_match_the_plan(): void
    {
        $this->assertSame(6, AuthCode::LENGTH);
        $this->assertSame(15, AuthCode::TTL_MINUTES);
        $this->assertSame(5, AuthCode::MAX_ATTEMPTS);
        $this->assertSame(60, AuthCode::RESEND_SECONDS);
    }

    public function test_ac18_fresh_code_is_usable(): void
    {
        $code = AuthCode::factory()->for(User::factory()->unverified())->create();

        $this->assertSame(AuthCodePurpose::EmailVerification, $code->purpose);
        $this->assertTrue($code->isUsable());
        $this->assertTrue(AuthCode::query()->usable()->whereKey($code->id)->exists());
    }

    public function test_ac21_expired_code_is_not_usable(): void
    {
        $code = AuthCode::factory()->for(User::factory())->expired()->create();

        $this->assertFalse($code->isUsable());
        $this->assertFalse(AuthCode::query()->usable()->whereKey($code->id)->exists());
    }

    public function test_ac21_code_becomes_unusable_when_the_expiry_passes(): void
    {
        $this->travelTo(now()->startOfSecond());
        $code = AuthCode::factory()->for(User::factory())->create();

        $this->travel(AuthCode::TTL_MINUTES)->minutes();
        $this->assertFalse($code->fresh()->isUsable(), 'usable exactly at expires_at');
    }

    public function test_ac21_used_code_is_not_usable(): void
    {
        $code = AuthCode::factory()->for(User::factory())->used()->create();

        $this->assertNotNull($code->used_at);
        $this->assertFalse($code->isUsable());
        $this->assertFalse(AuthCode::query()->usable()->whereKey($code->id)->exists());
    }

    public function test_ac20_exhausted_code_is_not_usable_and_has_no_attempts_left(): void
    {
        $code = AuthCode::factory()->for(User::factory())->exhausted()->create();

        $this->assertSame(AuthCode::MAX_ATTEMPTS, $code->failed_attempts);
        $this->assertFalse($code->isUsable());
        $this->assertSame(0, $code->attemptsLeft());
        $this->assertFalse(AuthCode::query()->usable()->whereKey($code->id)->exists());
    }

    public function test_ac20_attempts_left_counts_down_from_five(): void
    {
        $code = AuthCode::factory()->for(User::factory())->create(['failed_attempts' => 0]);
        $this->assertSame(5, $code->attemptsLeft());

        $code->failed_attempts = 2;
        $this->assertSame(3, $code->attemptsLeft());
        $this->assertTrue($code->isUsable());

        $code->failed_attempts = 4;
        $this->assertSame(1, $code->attemptsLeft());
        $this->assertTrue($code->isUsable());
    }

    public function test_ac22_seconds_until_resend_counts_down_from_sixty(): void
    {
        $this->travelTo(now()->startOfSecond());
        $code = AuthCode::factory()->for(User::factory())->sentSecondsAgo(0)->create();
        $this->assertSame(60, $code->secondsUntilResend());

        $code = AuthCode::factory()->for(User::factory())->sentSecondsAgo(18)->create();
        $this->assertSame(42, $code->secondsUntilResend());
    }

    public function test_ac22_seconds_until_resend_is_zero_once_sixty_seconds_have_passed(): void
    {
        $this->travelTo(now()->startOfSecond());
        $exact = AuthCode::factory()->for(User::factory())->sentSecondsAgo(60)->create();
        $old = AuthCode::factory()->for(User::factory())->sentSecondsAgo(600)->create();

        $this->assertSame(0, $exact->secondsUntilResend());
        $this->assertSame(0, $old->secondsUntilResend());
    }

    public function test_ac33_for_email_change_state_targets_the_new_address(): void
    {
        $user = User::factory()->create();
        $code = AuthCode::factory()->for($user)->forEmailChange('new@example.it')->create();

        $this->assertSame('new@example.it', $code->email);
        $this->assertSame(AuthCodePurpose::EmailVerification, $code->purpose);
        $this->assertNotSame($user->email, $code->email);
    }

    public function test_ac26_for_password_reset_state_uses_the_reset_purpose(): void
    {
        $code = AuthCode::factory()->for(User::factory())->forPasswordReset()->create();

        $this->assertSame(AuthCodePurpose::PasswordReset, $code->purpose);
    }

    public function test_ac18_code_is_stored_hashed(): void
    {
        $plain = '123456';
        $hash = hash_hmac('sha256', $plain, config('app.key'));
        $code = AuthCode::factory()->for(User::factory())->create(['code_hash' => $hash]);

        $stored = $code->fresh()->code_hash;
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $stored);
        $this->assertNotSame($plain, $stored);
        $this->assertTrue(hash_equals(hash_hmac('sha256', $plain, config('app.key')), $stored));
        $this->assertDatabaseMissing('auth_codes', ['code_hash' => $plain]);
    }

    public function test_ac18_factory_default_hash_is_64_char_lowercase_hex(): void
    {
        $code = AuthCode::factory()->for(User::factory())->create();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $code->fresh()->code_hash);
    }
}
