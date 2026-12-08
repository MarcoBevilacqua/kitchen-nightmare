<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Spec 000, AC-18 to AC-22 and AC-24 (email verification endpoints, plan sections 2b, 3 and 4).
 *
 * Codes are compared through AuthCode::hashCode(), so tests seed rows with a known plain code.
 * Time-dependent states use factory states because the database clock (now()) drives expiry.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFY_URL = '/api/v1/email/verify';

    private const RESEND_URL = '/api/v1/email/verification-code';

    private const CODE = '123456';

    private const WRONG_CODE = '654321';

    private function unverifiedUserWithCode(string $code = self::CODE): User
    {
        $user = User::factory()->unverified()->create();
        AuthCode::factory()->for($user)->create(['code_hash' => AuthCode::hashCode($code)]);

        return $user;
    }

    private function row(User $user): AuthCode
    {
        return AuthCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', AuthCodePurpose::EmailVerification->value)
            ->sole();
    }

    public function test_ac19_correct_code_verifies_the_email(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.pending_email', null);

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNotNull($this->row($user)->used_at);
    }

    public function test_ac19_a_used_code_cannot_verify_again(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])->assertOk();

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');
    }

    public function test_ac19_code_must_be_six_digits(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, [])->assertJsonValidationErrors(['code']);
        $this->postJson(self::VERIFY_URL, ['code' => '12345'])->assertJsonValidationErrors(['code']);
        $this->postJson(self::VERIFY_URL, ['code' => 'abcdef'])->assertJsonValidationErrors(['code']);

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(0, $this->row($user)->failed_attempts);
    }

    public function test_ac20_wrong_code_reports_attempts_left_and_fifth_failure_kills_the_code(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        foreach ([4, 3, 2, 1] as $left) {
            $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])
                ->assertUnprocessable()
                ->assertJsonPath('code_status', 'invalid')
                ->assertJsonPath('attempts_left', $left)
                ->assertJsonValidationErrors(['code']);
        }

        $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'exhausted')
            ->assertJsonPath('attempts_left', null);

        // After the fifth wrong attempt the code is simply no longer valid (plan §4, AC-21).
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(5, $this->row($user)->failed_attempts);
    }

    public function test_ac20_failed_attempt_is_committed_despite_the_422(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])->assertUnprocessable();

        $this->assertSame(1, $this->row($user)->failed_attempts);
        $this->assertNull($this->row($user)->used_at);

        $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])->assertUnprocessable();

        $this->assertSame(2, $this->row($user)->failed_attempts);
    }

    public function test_ac20_correct_code_after_some_wrong_attempts_still_works(): void
    {
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])->assertUnprocessable();

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);
    }

    public function test_ac21_expired_used_or_replaced_code_is_no_longer_valid(): void
    {
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        // Expired.
        $expired = AuthCode::factory()->for($user)->expired()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired')
            ->assertJsonPath('attempts_left', null);

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(0, $expired->fresh()->failed_attempts, 'an expired code is not counted');

        // Used.
        $expired->forceFill([
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(15),
            'used_at' => now(),
        ])->save();

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');
    }

    public function test_ac21_no_code_at_all_is_reported_as_expired(): void
    {
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_ac21_a_code_replaced_by_a_newer_one_is_invalid_with_the_old_plain_code(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        AuthCode::factory()->for($user)->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'invalid')
            ->assertJsonPath('attempts_left', 4);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_ac22_resend_sends_a_new_code(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)
            ->assertStatus(202)
            ->assertJsonPath('resend_available_in', 60)
            ->assertJsonStructure(['message', 'resend_available_in']);

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $user->email
                && preg_match('/^\d{6}$/', $n->code) === 1
                && hash_equals(AuthCode::hashCode($n->code), $this->row($user)->code_hash),
        );
    }

    public function test_ac22_resend_within_60_seconds_returns_429_and_sends_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        AuthCode::factory()->for($user)->sentSecondsAgo(20)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $response = $this->postJson(self::RESEND_URL)
            ->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertEqualsWithDelta(40, $response->json('retry_after'), 3);
        Notification::assertNothingSent();
        $this->assertSame(AuthCode::hashCode(self::CODE), $this->row($user)->code_hash);
    }

    public function test_ac22_second_resend_right_after_the_first_returns_429(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);
        $this->postJson(self::RESEND_URL)
            ->assertStatus(429)
            ->assertJsonStructure(['retry_after']);

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
    }

    public function test_ac22_resend_for_an_already_verified_user_returns_409(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)
            ->assertStatus(409)
            ->assertJsonPath('code', 'nothing_to_verify');

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('auth_codes', ['user_id' => $user->id]);
    }

    public function test_ac18_new_code_cancels_the_old_one_and_resets_attempts(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        AuthCode::factory()->for($user)->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE), 'failed_attempts' => 3]);
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);

        $row = $this->row($user);
        $this->assertNotSame(AuthCode::hashCode(self::CODE), $row->code_hash);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertSame(1, AuthCode::query()->where('user_id', $user->id)->count());
        $this->assertEqualsWithDelta(AuthCode::TTL_MINUTES * 60, $row->expires_at->getTimestamp() - $row->sent_at->getTimestamp(), 1);
    }

    public function test_ac18_new_code_can_be_used_to_verify(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);

        $newCode = null;
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            function (VerificationCodeNotification $n) use (&$newCode): bool {
                $newCode = $n->code;

                return true;
            },
        );

        $this->postJson(self::VERIFY_URL, ['code' => $newCode])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);
    }

    public function test_ac18_used_code_then_new_request_gives_a_working_code(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        AuthCode::factory()->for($user)->used()->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);
        Sanctum::actingAs($user);

        $this->postJson(self::RESEND_URL)->assertStatus(202);

        $row = $this->row($user);
        $this->assertNull($row->used_at);
        $this->assertTrue($row->isUsable());

        $newCode = null;
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            function (VerificationCodeNotification $n) use (&$newCode): bool {
                $newCode = $n->code;

                return true;
            },
        );

        $this->postJson(self::VERIFY_URL, ['code' => $newCode])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);
    }

    public function test_ac18_r11_code_emails_are_italian_without_sign_in_links(): void
    {
        $html = (string) (new VerificationCodeNotification('012345'))->toMail((object) [])->render();

        $this->assertStringContainsString('012345', $html);
        $this->assertStringContainsString('Il tuo codice di verifica', $html);
        $this->assertStringContainsString('Se non hai richiesto tu questo codice', $html);
        $this->assertStringContainsString('Il codice scade tra', $html);
        // The default mail layout links its header to the app root; nothing else may be linked.
        preg_match_all('/href="([^"]*)"/i', $html, $matches);
        foreach ($matches[1] as $href) {
            $this->assertSame(rtrim((string) config('app.url'), '/'), rtrim($href, '/'), 'only the layout header links to the app root');
        }
        $this->assertStringNotContainsStringIgnoringCase('login', $html);
        $this->assertStringNotContainsStringIgnoringCase('accedi', $html);
    }

    public function test_ac24_unverified_user_can_use_the_verification_endpoints(): void
    {
        Notification::fake();
        $user = $this->unverifiedUserWithCode();
        Sanctum::actingAs($user);

        $this->assertNotSame(403, $this->postJson(self::VERIFY_URL, ['code' => self::WRONG_CODE])->status());
        $this->assertNotSame(403, $this->postJson(self::RESEND_URL)->status());
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])->assertOk();
    }

    public function test_ac24_guests_get_401_on_both_endpoints(): void
    {
        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])->assertUnauthorized();
        $this->postJson(self::RESEND_URL)->assertUnauthorized();
    }

    public function test_ac24_a_code_of_another_user_is_never_consumed(): void
    {
        $other = $this->unverifiedUserWithCode();
        $me = User::factory()->unverified()->create();
        Sanctum::actingAs($me);

        $this->postJson(self::VERIFY_URL, ['code' => self::CODE])
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'expired');

        $this->assertNull($other->fresh()->email_verified_at);
        $this->assertNull($this->row($other)->used_at);
        $this->assertSame(0, $this->row($other)->failed_attempts);
    }
}
