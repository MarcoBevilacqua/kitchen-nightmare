<?php

namespace Tests\Feature\Actions;

use App\Actions\Auth\IssueAuthCode;
use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 000, AC-18 (6 digits, 15 minutes, replaces the previous code, stored hashed)
 * and AC-22 (60 second resend limit), plan section 2b (single conditional upsert).
 *
 * The upsert uses the database clock (now()), so "time passes" is simulated by backdating
 * sent_at through the factory rather than with Carbon::travel().
 */
class IssueAuthCodeTest extends TestCase
{
    use RefreshDatabase;

    private function issue(User $user, AuthCodePurpose $purpose = AuthCodePurpose::EmailVerification, ?string $email = null): ?string
    {
        return app(IssueAuthCode::class)($user, $purpose, $email ?? $user->email);
    }

    public function test_ac18_fresh_issue_returns_a_six_digit_code_and_stores_only_its_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $code = $this->issue($user);

        $this->assertNotNull($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $row = AuthCode::query()->where('user_id', $user->id)->sole();
        $this->assertSame(AuthCodePurpose::EmailVerification, $row->purpose);
        $this->assertSame($user->email, $row->email);
        $this->assertSame(AuthCode::hashCode($code), $row->code_hash);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertNull($row->used_at);
        $this->assertDatabaseMissing('auth_codes', ['code_hash' => $code]);
    }

    public function test_ac18_code_expires_fifteen_minutes_after_it_was_sent(): void
    {
        $user = User::factory()->unverified()->create();

        $this->issue($user);

        $row = AuthCode::query()->where('user_id', $user->id)->sole();
        $this->assertSame(AuthCode::TTL_MINUTES * 60, (int) $row->sent_at->diffInSeconds($row->expires_at, true));
        $this->assertTrue($row->isUsable());
    }

    public function test_ac22_issuing_again_within_sixty_seconds_returns_null_and_changes_nothing(): void
    {
        $user = User::factory()->unverified()->create();
        $first = AuthCode::factory()->for($user)->sentSecondsAgo(30)->create(['failed_attempts' => 2]);
        $before = $first->fresh()->getAttributes();

        $result = $this->issue($user, AuthCodePurpose::EmailVerification, 'other@example.it');

        $this->assertNull($result);
        $this->assertSame(1, AuthCode::query()->where('user_id', $user->id)->count());
        $this->assertSame($before, $first->fresh()->getAttributes());
    }

    public function test_ac22_second_issue_right_after_the_first_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $first = $this->issue($user);
        $hash = AuthCode::query()->where('user_id', $user->id)->value('code_hash');
        $second = $this->issue($user);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame($hash, AuthCode::query()->where('user_id', $user->id)->value('code_hash'));
    }

    public function test_ac18_after_sixty_seconds_every_column_is_overwritten(): void
    {
        $user = User::factory()->unverified()->create();
        $old = AuthCode::factory()->for($user)->sentSecondsAgo(61)->used()->create([
            'failed_attempts' => 3,
            'email' => 'old-target@example.it',
        ]);
        $oldHash = $old->code_hash;

        $code = $this->issue($user, AuthCodePurpose::EmailVerification, 'new-target@example.it');

        $this->assertNotNull($code);
        $this->assertSame(1, AuthCode::query()->where('user_id', $user->id)->count());

        $row = $old->fresh();
        $this->assertSame($old->id, $row->id);
        $this->assertNull($row->used_at);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertSame('new-target@example.it', $row->email);
        $this->assertNotSame($oldHash, $row->code_hash);
        $this->assertSame(AuthCode::hashCode($code), $row->code_hash);
        $this->assertSame(AuthCode::TTL_MINUTES * 60, (int) $row->sent_at->diffInSeconds($row->expires_at, true));
        $this->assertTrue($row->sent_at->greaterThan(now()->subMinute()));
        $this->assertTrue($row->isUsable());
    }

    public function test_ac18_exhausted_and_expired_rows_become_a_fresh_code(): void
    {
        $user = User::factory()->unverified()->create();
        $row = AuthCode::factory()->for($user)->expired()->exhausted()->create();

        $code = $this->issue($user);

        $this->assertNotNull($code);
        $this->assertTrue($row->fresh()->isUsable());
        $this->assertSame(0, $row->fresh()->failed_attempts);
    }

    public function test_ac18_use_code_then_request_a_new_one_and_it_works(): void
    {
        $user = User::factory()->unverified()->create();
        $row = AuthCode::factory()->for($user)->sentSecondsAgo(120)->used()->create();
        $this->assertFalse($row->isUsable());

        $code = $this->issue($user);

        $this->assertNotNull($code);
        $row = $row->fresh();
        $this->assertTrue($row->isUsable());
        $this->assertTrue(hash_equals(AuthCode::hashCode($code), $row->code_hash));
    }

    public function test_ac18_purposes_are_independent_for_the_same_user(): void
    {
        $user = User::factory()->create();

        $verification = $this->issue($user, AuthCodePurpose::EmailVerification);
        $reset = $this->issue($user, AuthCodePurpose::PasswordReset);

        $this->assertNotNull($verification);
        $this->assertNotNull($reset);
        $this->assertSame(2, AuthCode::query()->where('user_id', $user->id)->count());
    }

    public function test_ac22_other_users_are_not_rate_limited_by_each_other(): void
    {
        $a = User::factory()->unverified()->create();
        $b = User::factory()->unverified()->create();

        $this->assertNotNull($this->issue($a));
        $this->assertNotNull($this->issue($b));
    }
}
