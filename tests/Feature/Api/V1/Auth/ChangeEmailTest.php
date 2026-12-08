<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\EmailChangeRequestedNotification;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 000, AC-25 and AC-33 to AC-35 (email correction and change, plan sections 3, 4 and 6).
 *
 * The factory password is "password". The notice for the old address is expected to be
 * notified to the User (whose email is still the old address); the code goes on demand to the new one.
 */
class ChangeEmailTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/me/email';

    private const VERIFY_URL = '/api/v1/email/verify';

    private const PASSWORD = 'password';

    private const NEW_EMAIL = 'nuovo@example.it';

    private const CODE = '123456';

    private const WRONG_CODE = '654321';

    private function row(User $user): AuthCode
    {
        return AuthCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', AuthCodePurpose::EmailVerification->value)
            ->sole();
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $email = self::NEW_EMAIL, string $password = self::PASSWORD): array
    {
        return ['email' => $email, 'current_password' => $password];
    }

    private function assertNoEmailSent(): void
    {
        Notification::assertNothingSent();
    }

    public function test_ac25_unverified_user_correction_replaces_email_and_sends_a_new_code(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $oldEmail = $user->email;
        AuthCode::factory()->for($user)->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload())
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', self::NEW_EMAIL)
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.pending_email', null);

        $this->assertSame(self::NEW_EMAIL, $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);

        // The old code is cancelled: one row, new hash, aimed at the new address.
        $row = $this->row($user);
        $this->assertNotSame(AuthCode::hashCode(self::CODE), $row->code_hash);
        $this->assertSame(self::NEW_EMAIL, $row->email);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertNull($row->used_at);

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === self::NEW_EMAIL
                && hash_equals(AuthCode::hashCode($n->code), $this->row($user)->code_hash),
        );
        $this->assertNotSame($oldEmail, self::NEW_EMAIL);
        Notification::assertNotSentTo($user, EmailChangeRequestedNotification::class);

        // The earlier code no longer works.
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'invalid');
    }

    public function test_ac25_invalid_or_taken_correction_keeps_the_current_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $oldEmail = $user->email;
        User::factory()->create(['email' => 'taken@example.it']);
        AuthCode::factory()->for($user)->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload('not-an-email'))->assertJsonValidationErrors(['email']);
        $this->putJson(self::URL, $this->payload('taken@example.it'))->assertJsonValidationErrors(['email']);
        $this->putJson(self::URL, $this->payload('  TAKEN@Example.IT '))->assertJsonValidationErrors(['email']);

        $this->assertSame($oldEmail, $user->fresh()->email);
        $this->assertSame(AuthCode::hashCode(self::CODE), $this->row($user)->code_hash, 'the current code is untouched');
        $this->assertNoEmailSent();
    }

    public function test_ac25_current_password_is_required_also_for_unverified_users(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $oldEmail = $user->email;
        Sanctum::actingAs($user);

        $this->putJson(self::URL, ['email' => self::NEW_EMAIL])
            ->assertJsonValidationErrors(['current_password']);
        $this->putJson(self::URL, $this->payload(self::NEW_EMAIL, 'wrong-password'))
            ->assertJsonValidationErrors(['current_password']);

        $this->assertSame($oldEmail, $user->fresh()->email);
        $this->assertNoEmailSent();
    }

    public function test_ac33_verified_user_change_sends_code_to_new_and_notice_to_old_and_keeps_old_for_sign_in(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $oldEmail = $user->email;
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload())
            ->assertOk()
            ->assertJsonPath('data.email', $oldEmail)
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.pending_email', self::NEW_EMAIL);

        $fresh = $user->fresh();
        $this->assertSame($oldEmail, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);

        $row = $this->row($user);
        $this->assertSame(self::NEW_EMAIL, $row->email);
        $this->assertTrue($row->isUsable());

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === self::NEW_EMAIL
                && hash_equals(AuthCode::hashCode($n->code), $this->row($user)->code_hash),
        );

        Notification::assertSentToTimes($user, EmailChangeRequestedNotification::class, 1);
        Notification::assertSentTo(
            $user,
            EmailChangeRequestedNotification::class,
            fn (EmailChangeRequestedNotification $n, array $channels): bool => $channels === ['mail'],
        );
        $this->assertSame($oldEmail, $user->fresh()->email, 'the old address still signs in');
    }

    public function test_ac34_code_replaces_email_and_keeps_it_verified(): void
    {
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertOk()
            ->assertJsonPath('data.email', self::NEW_EMAIL)
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.pending_email', null);

        $fresh = $user->fresh();
        $this->assertSame(self::NEW_EMAIL, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNotNull($this->row($user)->used_at);
    }

    public function test_ac34_wrong_and_expired_codes_follow_ac20_to_ac22(): void
    {
        $user = User::factory()->create();
        $oldEmail = $user->email;
        $row = AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        // AC-20: wrong code reports the attempts left; the fifth failure exhausts the code.
        foreach ([4, 3, 2, 1] as $left) {
            $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])
                ->assertUnprocessable()
                ->assertJsonPath('code_status', 'invalid')
                ->assertJsonPath('attempts_left', $left);
        }
        $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'exhausted');
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');

        // AC-21: an expired code.
        $row->forceFill([
            'failed_attempts' => 0,
            'sent_at' => now()->subMinutes(AuthCode::TTL_MINUTES + 1),
            'expires_at' => now()->subMinute(),
        ])->save();
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');

        $this->assertSame($oldEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Repeated use of a consumed code.
        $row->forceFill([
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(AuthCode::TTL_MINUTES),
            'used_at' => now(),
        ])->save();
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');
        $this->assertSame($oldEmail, $user->fresh()->email);
    }

    public function test_ac34_correct_code_cannot_be_used_twice(): void
    {
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])->assertOk();
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');
    }

    public function test_ac34_new_address_taken_meanwhile_is_rejected(): void
    {
        $user = User::factory()->create();
        $oldEmail = $user->email;
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        User::factory()->create(['email' => self::NEW_EMAIL]);
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $fresh = $user->fresh();
        $this->assertSame($oldEmail, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNull($this->row($user)->used_at, 'the code is not consumed');
    }

    public function test_ac35_wrong_password_invalid_or_taken_email_is_rejected_and_sends_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $oldEmail = $user->email;
        User::factory()->create(['email' => 'taken@example.it']);
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload(self::NEW_EMAIL, 'wrong-password'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password'])
            ->assertJsonMissingValidationErrors(['email']);

        $this->putJson(self::URL, ['email' => self::NEW_EMAIL])
            ->assertJsonValidationErrors(['current_password']);

        $this->putJson(self::URL, $this->payload('not-an-email'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingValidationErrors(['current_password']);

        $this->putJson(self::URL, [])
            ->assertJsonValidationErrors(['email', 'current_password']);

        foreach (['taken@example.it', 'TAKEN@EXAMPLE.IT', ' Taken@Example.It '] as $taken) {
            $this->putJson(self::URL, $this->payload($taken))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['email']);
        }

        $fresh = $user->fresh();
        $this->assertSame($oldEmail, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertDatabaseMissing('auth_codes', ['user_id' => $user->id]);
        $this->assertNoEmailSent();
    }

    public function test_ac35_guests_get_401(): void
    {
        $this->putJson(self::URL, $this->payload())->assertUnauthorized();
    }

    public function test_ac33_second_change_request_within_60_seconds_returns_429(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload())->assertOk();
        $hash = $this->row($user)->code_hash;

        $response = $this->putJson(self::URL, $this->payload('altro@example.it'))
            ->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertEqualsWithDelta(60, $response->json('retry_after'), 3);
        $this->assertSame($hash, $this->row($user)->code_hash);
        $this->assertSame(self::NEW_EMAIL, $this->row($user)->email);
        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentToTimes($user, EmailChangeRequestedNotification::class, 1);
    }

    public function test_ac25_second_correction_within_60_seconds_returns_429_and_keeps_the_first(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->putJson(self::URL, $this->payload())->assertOk();

        $this->putJson(self::URL, $this->payload('altro@example.it'))->assertStatus(429);

        $this->assertSame(self::NEW_EMAIL, $user->fresh()->email);
        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
    }

    /**
     * Regression: the current address is not a "new address" (AC-25, AC-35). Without this, a Verified
     * User would get a pending change to their own address, and both kinds of user could skip the resend cooldown.
     */
    public function test_ac35_current_address_is_rejected_as_new_address(): void
    {
        foreach ([true, false] as $isVerified) {
            Notification::fake();
            $factory = User::factory();
            $user = ($isVerified ? $factory : $factory->unverified())->create();
            Sanctum::actingAs($user);

            $this->putJson(self::URL, $this->payload('  '.strtoupper($user->email).' '))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['email' => __('auth.email_unchanged')])
                ->assertJsonMissingValidationErrors(['current_password']);

            $fresh = $user->fresh();
            $this->assertSame($user->email, $fresh?->email);
            $this->assertNull($fresh?->pendingEmail());
            $this->assertNoEmailSent();
        }
    }

    private const RESEND_URL = '/api/v1/email/verification-code';

    /**
     * AC-34 (post-review B1): a pending change survives an expired or exhausted code.
     *
     * @return array<string, array{0: string}>
     */
    public static function deadCodeProvider(): array
    {
        return ['expired' => ['expired'], 'exhausted' => ['exhausted']];
    }

    #[DataProvider('deadCodeProvider')]
    public function test_ac34_dead_code_keeps_the_pending_email_and_resend_goes_to_the_new_address(string $state): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $oldEmail = $user->email;
        $factory = AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL);
        $factory = $state === 'expired' ? $factory->expired() : $factory->sentSecondsAgo(61)->exhausted();
        $old = $factory->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', $oldEmail)
            ->assertJsonPath('data.pending_email', self::NEW_EMAIL);

        $this->postJson(self::RESEND_URL)
            ->assertStatus(202)
            ->assertJsonStructure(['message', 'resend_available_in']);

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === self::NEW_EMAIL
                && hash_equals(AuthCode::hashCode($n->code), $this->row($user)->code_hash),
        );
        Notification::assertNotSentTo($user, VerificationCodeNotification::class);

        $row = $this->row($user);
        $this->assertSame(self::NEW_EMAIL, $row->email);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertNotSame($old->code_hash, $row->code_hash);
        $this->assertTrue($row->isUsable());
        $this->assertSame($oldEmail, $user->fresh()->email);
    }

    public function test_ac34_code_sent_on_demand_after_expiry_confirms_the_change_and_ends_the_pending_state(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)->expired()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);

        $sent = null;
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            function (VerificationCodeNotification $n) use (&$sent): bool {
                $sent = $n->code;

                return true;
            },
        );

        $this->postJson(self::VERIFY_URL, ['code' => $sent])
            ->assertOk()
            ->assertJsonPath('data.email', self::NEW_EMAIL)
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.pending_email', null);

        $this->assertSame(self::NEW_EMAIL, $user->fresh()->email);
        $this->assertNotNull($this->row($user)->used_at);

        $this->getJson('/api/v1/me')->assertJsonPath('data.pending_email', null);
        $this->postJson(self::RESEND_URL)->assertStatus(409);
    }

    public function test_ac34_resend_with_a_dead_pending_code_still_respects_the_60_second_cooldown(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)->exhausted()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(429);
        Notification::assertNothingSent();
    }

    public function test_ac34_consumed_change_is_not_pending_and_resend_is_409(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forEmailChange(self::NEW_EMAIL)->used()->expired()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')->assertJsonPath('data.pending_email', null);
        $this->postJson(self::RESEND_URL)->assertStatus(409);
        Notification::assertNothingSent();
    }
}
