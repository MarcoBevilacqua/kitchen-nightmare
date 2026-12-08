<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\PasswordResetCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 000, AC-26 to AC-30 (forgot-password and reset-password, plan sections 3 and 4).
 *
 * Codes are seeded through AuthCode::hashCode(). Expiry uses factory states because the
 * database clock (now()) drives it, not Carbon's test clock.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const FORGOT_URL = '/api/v1/auth/forgot-password';

    private const RESET_URL = '/api/v1/auth/reset-password';

    private const CODE = '123456';

    private const WRONG_CODE = '654321';

    private const OLD_PASSWORD = 'old-password-1';

    private const NEW_PASSWORD = 'qZ7!mK2p-new';

    private function userWithResetCode(bool $verified = true): User
    {
        $factory = $verified ? User::factory() : User::factory()->unverified();
        $user = $factory->create(['password' => Hash::make(self::OLD_PASSWORD)]);

        AuthCode::factory()->for($user)->forPasswordReset()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        return $user;
    }

    private function row(User $user): AuthCode
    {
        return AuthCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', AuthCodePurpose::PasswordReset->value)
            ->sole();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function resetPayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'email' => $user->email,
            'code' => self::CODE,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
            'device_name' => 'Pixel 8',
        ], $overrides);
    }

    private function assertPasswordUnchanged(User $user): void
    {
        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->fresh()->password));
    }

    // ---------------------------------------------------------------- AC-26

    public function test_ac26_same_202_message_for_known_and_unknown_email_and_code_only_to_known(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson(self::FORGOT_URL, ['email' => $user->email])
            ->assertStatus(202)
            ->assertJsonPath('message', __('passwords.sent_if_exists'));

        $unknown = $this->postJson(self::FORGOT_URL, ['email' => 'nobody@example.it'])
            ->assertStatus(202)
            ->assertJsonPath('message', __('passwords.sent_if_exists'));

        $this->assertSame($known->json(), $unknown->json());

        Notification::assertSentOnDemandTimes(PasswordResetCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            PasswordResetCodeNotification::class,
            fn (PasswordResetCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $user->email
                && preg_match('/^\d{6}$/', $n->code) === 1
                && hash_equals(AuthCode::hashCode($n->code), $this->row($user)->code_hash),
        );
        $this->assertSame(1, AuthCode::query()->count());
    }

    public function test_ac26_email_is_matched_ignoring_case_and_surrounding_spaces(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'mario.rossi@example.it']);

        $this->postJson(self::FORGOT_URL, ['email' => '  Mario.Rossi@EXAMPLE.it '])
            ->assertStatus(202)
            ->assertJsonPath('message', __('passwords.sent_if_exists'));

        Notification::assertSentOnDemand(
            PasswordResetCodeNotification::class,
            fn (PasswordResetCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'mario.rossi@example.it',
        );
        $this->assertNotNull($this->row($user));
    }

    public function test_ac26_missing_or_malformed_email_is_a_422(): void
    {
        Notification::fake();

        $this->postJson(self::FORGOT_URL, [])->assertJsonValidationErrors(['email']);
        $this->postJson(self::FORGOT_URL, ['email' => 'not-an-email'])->assertJsonValidationErrors(['email']);

        Notification::assertNothingSent();
    }

    public function test_ac26_forgot_password_is_limited_per_ip(): void
    {
        Notification::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson(self::FORGOT_URL, ['email' => "nobody{$i}@example.it"])->assertStatus(202);
        }

        $this->postJson(self::FORGOT_URL, ['email' => 'nobody@example.it'])->assertStatus(429);
    }

    // ---------------------------------------------------------------- AC-30

    public function test_ac30_second_request_within_60_seconds_sends_nothing_and_gives_the_same_message(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $first = $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertStatus(202);
        $hash = $this->row($user)->code_hash;

        $second = $this->postJson(self::FORGOT_URL, ['email' => $user->email])
            ->assertStatus(202)
            ->assertJsonPath('message', __('passwords.sent_if_exists'));

        $this->assertSame($first->json(), $second->json());
        Notification::assertSentOnDemandTimes(PasswordResetCodeNotification::class, 1);
        $this->assertSame($hash, $this->row($user)->code_hash, 'the live code is not replaced');
    }

    public function test_ac30_a_code_sent_20_seconds_ago_is_kept_and_nothing_is_sent(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forPasswordReset()->sentSecondsAgo(20)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])
            ->assertStatus(202)
            ->assertJsonPath('message', __('passwords.sent_if_exists'));

        Notification::assertNothingSent();
        $this->assertSame(AuthCode::hashCode(self::CODE), $this->row($user)->code_hash);
    }

    public function test_ac30_after_60_seconds_a_new_code_replaces_the_old_one(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AuthCode::factory()->for($user)->forPasswordReset()->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE), 'failed_attempts' => 3]);

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertStatus(202);

        Notification::assertSentOnDemandTimes(PasswordResetCodeNotification::class, 1);
        $row = $this->row($user);
        $this->assertNotSame(AuthCode::hashCode(self::CODE), $row->code_hash);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertSame(1, AuthCode::query()->where('user_id', $user->id)->count());
    }

    // ---------------------------------------------------------------- AC-27

    public function test_ac27_valid_code_sets_password_ends_all_sessions_verifies_email_and_signs_in(): void
    {
        $user = $this->userWithResetCode(verified: false);
        $user->createToken('phone');
        $user->createToken('tablet');
        $this->assertSame(2, $user->tokens()->count());

        $response = $this->postJson(self::RESET_URL, $this->resetPayload($user))
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['id', 'name', 'email', 'email_verified', 'email_verified_at', 'pending_email']]])
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email_verified', true);

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->password));
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNotNull($this->row($user)->used_at);

        // Only the token issued for this device remains.
        $tokens = $fresh->tokens()->get();
        $this->assertCount(1, $tokens);
        $this->assertSame('Pixel 8', $tokens->first()->name);
        $this->assertSame($tokens->first()->id, (int) explode('|', $response->json('data.token'))[0]);
    }

    public function test_ac27_email_is_matched_ignoring_case_and_spaces_on_reset(): void
    {
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['email' => '  '.strtoupper($user->email).' ']))
            ->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_ac27_the_code_cannot_be_reused_after_a_successful_reset(): void
    {
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, $this->resetPayload($user))->assertOk();

        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user, ['password' => 'another-Pass-9', 'password_confirmation' => 'another-Pass-9'])));

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_ac27_other_users_tokens_are_untouched(): void
    {
        $user = $this->userWithResetCode();
        $other = User::factory()->create();
        $other->createToken('phone');

        $this->postJson(self::RESET_URL, $this->resetPayload($user))->assertOk();

        $this->assertSame(1, $other->tokens()->count());
    }

    public function test_ac27_required_fields_are_validated(): void
    {
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, [])
            ->assertJsonValidationErrors(['email', 'code', 'password', 'password_confirmation', 'device_name']);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => '12345']))
            ->assertJsonValidationErrors(['code']);
        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => 'abcdef']))
            ->assertJsonValidationErrors(['code']);

        $this->assertSame(0, $this->row($user)->failed_attempts);
        $this->assertPasswordUnchanged($user);
    }

    // ---------------------------------------------------------------- AC-28

    /**
     * AC-28 and R7: every code rejection on reset is the same 422, with no attempts_left.
     */
    private function assertCodeRejected(TestResponse $response): TestResponse
    {
        $response
            ->assertUnprocessable()
            ->assertJsonPath('code_status', 'rejected')
            ->assertJsonPath('errors.code', [__('auth.code_rejected')])
            ->assertJsonMissingPath('attempts_left')
            ->assertJsonStructure(['message', 'errors' => ['code'], 'code_status']);

        $keys = array_keys($response->json());
        sort($keys);
        $this->assertSame(['code_status', 'errors', 'message'], $keys);

        return $response;
    }

    public function test_ac28_rejection_message_is_a_real_translation(): void
    {
        $this->assertNotSame('auth.code_rejected', __('auth.code_rejected'));
    }

    public function test_ac28_wrong_code_is_rejected_without_attempts_left_but_still_counted(): void
    {
        $user = $this->userWithResetCode();

        foreach ([1, 2, 3, 4] as $count) {
            $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => self::WRONG_CODE])));
            $this->assertSame($count, $this->row($user)->failed_attempts, 'failed attempts are committed despite the 422');
        }

        // The fifth wrong attempt looks the same as the others.
        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => self::WRONG_CODE])));
        $this->assertSame(5, $this->row($user)->failed_attempts);

        // The correct code no longer works after the fifth failure.
        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user)));

        $this->assertSame(5, $this->row($user)->failed_attempts);
        $this->assertPasswordUnchanged($user);
    }

    public function test_ac28_correct_code_after_some_wrong_attempts_still_works(): void
    {
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => self::WRONG_CODE]))->assertUnprocessable();

        $this->postJson(self::RESET_URL, $this->resetPayload($user))->assertOk();
    }

    public function test_ac28_expired_used_or_exhausted_code_is_refused(): void
    {
        $expired = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);
        $expiredRow = AuthCode::factory()->for($expired)->forPasswordReset()->expired()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $used = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);
        AuthCode::factory()->for($used)->forPasswordReset()->used()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $exhausted = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);
        AuthCode::factory()->for($exhausted)->forPasswordReset()->exhausted()
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        foreach ([$expired, $used, $exhausted] as $user) {
            $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user)));

            $this->assertPasswordUnchanged($user);
        }

        $this->assertSame(0, $expiredRow->fresh()->failed_attempts, 'an expired code is not counted');
    }

    public function test_ac28_no_code_at_all_is_reported_as_expired(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);

        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user)));

        $this->assertPasswordUnchanged($user);
    }

    public function test_ac28_an_email_verification_code_cannot_reset_a_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);
        AuthCode::factory()->for($user)->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user)));

        $this->assertPasswordUnchanged($user);
    }

    public function test_ac28_a_code_of_another_user_is_never_consumed(): void
    {
        $other = $this->userWithResetCode();
        $me = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);

        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($me)));

        $this->assertNull($this->row($other)->used_at);
        $this->assertSame(0, $this->row($other)->failed_attempts);
        $this->assertPasswordUnchanged($other);
    }

    public function test_ac28_a_code_replaced_by_a_newer_one_is_invalid_with_the_old_plain_code(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);
        AuthCode::factory()->for($user)->forPasswordReset()->sentSecondsAgo(61)
            ->create(['code_hash' => AuthCode::hashCode(self::CODE)]);

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertStatus(202);

        $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($user)));

        $this->assertPasswordUnchanged($user);
    }

    public function test_ac28_the_emailed_code_resets_the_password_end_to_end(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => Hash::make(self::OLD_PASSWORD)]);

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertStatus(202);

        $sent = null;
        Notification::assertSentOnDemand(
            PasswordResetCodeNotification::class,
            function (PasswordResetCodeNotification $n) use (&$sent): bool {
                $sent = $n->code;

                return true;
            },
        );

        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => $sent]))->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    // ------------------------------------- unknown email (plan section 3, ResetPassword)

    public function test_unknown_email_gets_the_same_response_as_an_account_without_a_live_code(): void
    {
        $withoutCode = User::factory()->create();

        $unknown = $this->assertCodeRejected(
            $this->postJson(self::RESET_URL, $this->resetPayload($withoutCode, ['email' => 'nobody@example.it'])),
        );

        $known = $this->assertCodeRejected($this->postJson(self::RESET_URL, $this->resetPayload($withoutCode)));

        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame(0, AuthCode::query()->count());
    }

    public function test_r7_unknown_email_and_wrong_code_get_identical_response(): void
    {
        $user = $this->userWithResetCode();

        $wrong = $this->postJson(self::RESET_URL, $this->resetPayload($user, ['code' => self::WRONG_CODE]));
        $unknown = $this->postJson(self::RESET_URL, $this->resetPayload($user, ['email' => 'nobody@example.it', 'code' => self::WRONG_CODE]));

        $this->assertCodeRejected($wrong);
        $this->assertCodeRejected($unknown);
        $this->assertSame($wrong->status(), $unknown->status());
        $this->assertSame($wrong->json(), $unknown->json());
    }

    public function test_unknown_email_does_not_issue_a_session(): void
    {
        $this->postJson(self::RESET_URL, $this->resetPayload(User::factory()->make(), ['email' => 'nobody@example.it']))
            ->assertUnprocessable()
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    // ---------------------------------------------------------------- AC-29

    /**
     * @return array<string, array{0: array<string, string>, 1: list<string>}>
     */
    public static function invalidPasswordProvider(): array
    {
        return [
            'too short' => [['password' => 'Abcdef7', 'password_confirmation' => 'Abcdef7'], ['password']],
            'too long' => [['password' => str_repeat('a', 129), 'password_confirmation' => str_repeat('a', 129)], ['password']],
            'empty' => [['password' => '', 'password_confirmation' => ''], ['password']],
            'confirmation mismatch' => [['password_confirmation' => 'something-else-9'], ['password_confirmation']],
            'missing confirmation' => [['password_confirmation' => ''], ['password_confirmation']],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @param  list<string>  $errorFields
     */
    #[DataProvider('invalidPasswordProvider')]
    public function test_ac29_invalid_new_password_keeps_password_and_code_without_counting_an_attempt(array $overrides, array $errorFields): void
    {
        $user = $this->userWithResetCode();
        $user->createToken('phone');

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorFields)
            ->assertJsonMissingValidationErrors(['code'])
            ->assertJsonMissingPath('code_status');

        $this->assertPasswordUnchanged($user);
        $row = $this->row($user);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertNull($row->used_at);
        $this->assertSame(1, $user->tokens()->count(), 'no session is ended');

        // The same code still works afterwards.
        $this->postJson(self::RESET_URL, $this->resetPayload($user))->assertOk();
    }

    public function test_ac29_breached_new_password_is_rejected_and_the_code_stays_usable(): void
    {
        $password = 'correct horse battery staple';
        $suffix = substr(strtoupper(sha1($password)), 5);
        $this->fakeBreachApi(Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n{$suffix}:12345\r\n", 200));
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, ['password' => $password, 'password_confirmation' => $password]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password'])
            ->assertJsonMissingPath('code_status');

        $this->assertPasswordUnchanged($user);
        $this->assertSame(0, $this->row($user)->failed_attempts);
        $this->assertNull($this->row($user)->used_at);
    }

    public function test_ac29_password_is_validated_before_the_code_so_a_wrong_code_is_not_counted(): void
    {
        $user = $this->userWithResetCode();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, [
            'code' => self::WRONG_CODE,
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password'])
            ->assertJsonMissingPath('code_status');

        $this->assertSame(0, $this->row($user)->failed_attempts);
    }
}
