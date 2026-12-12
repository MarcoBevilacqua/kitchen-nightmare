<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 000, AC-1 to AC-5 (registration) and AC-18 (the code sent is 6 digits and stored hashed).
 *
 * The notification's plain code is read from its public `code` property (plan section 3).
 */
class RegistrationTest extends TestCase
{
    use CreatesProvinces, RefreshDatabase;

    private const URL = '/api/v1/auth/register';

    protected function setUp(): void
    {
        parent::setUp();

        $this->roma();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mario Rossi',
            'email' => 'mario.rossi@example.it',
            'password' => 'qZ7!mK2p-unique',
            'password_confirmation' => 'qZ7!mK2p-unique',
            'terms_accepted' => true,
            'device_name' => 'Pixel 8',
            'province' => '058',
        ], $overrides);
    }

    public function test_ac1_guest_registers_as_unverified_user_with_token_and_verification_code(): void
    {
        Notification::fake();

        $response = $this->postJson(self::URL, $this->payload());

        $response->assertCreated()
            ->assertJsonStructure(['data' => [
                'token', 'expires_at',
                'user' => ['id', 'name', 'email', 'email_verified', 'email_verified_at', 'pending_email', 'created_at'],
            ]])
            ->assertJsonPath('data.user.name', 'Mario Rossi')
            ->assertJsonPath('data.user.email', 'mario.rossi@example.it')
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.email_verified_at', null)
            ->assertJsonPath('data.user.pending_email', null)
            ->assertJsonMissingPath('data.user.password');

        $user = User::query()->where('email', 'mario.rossi@example.it')->sole();
        $this->assertNull($user->email_verified_at);
        $this->assertSame($user->id, $response->json('data.user.id'));
        $this->assertNotSame('qZ7!mK2p-unique', $user->password);

        $token = PersonalAccessToken::findToken($response->json('data.token'));
        $this->assertNotNull($token);
        $this->assertTrue($token->tokenable->is($user));
        $this->assertSame('Pixel 8', $token->name);
        $this->assertEqualsWithDelta(
            now()->addMinutes(config('sanctum.expiration'))->getTimestamp(),
            $token->expires_at->getTimestamp(),
            5,
        );

        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'mario.rossi@example.it'
                && $channels === ['mail']
                && preg_match('/^\d{6}$/', $n->code) === 1,
        );
    }

    public function test_ac27_registration_stores_the_chosen_province(): void
    {
        Notification::fake();
        $bari = $this->bari();

        $this->postJson(self::URL, $this->payload(['province' => '072']))
            ->assertCreated()
            ->assertJsonPath('data.user.province', ['code' => '072', 'name' => 'Bari']);

        $user = User::query()->where('email', 'mario.rossi@example.it')->sole();
        $this->assertSame($bari->id, $user->province_id);
        Notification::assertSentOnDemandTimes(VerificationCodeNotification::class, 1);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidProvinces(): array
    {
        return [
            'missing' => [['province' => null]],
            'empty' => [['province' => '']],
            'unknown code' => [['province' => '999']],
            'name instead of code' => [['province' => 'Roma']],
            'not a string' => [['province' => ['058']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidProvinces')]
    public function test_ac28_missing_or_unknown_province_is_rejected_without_user_or_email(array $overrides): void
    {
        Notification::fake();

        $this->postJson(self::URL, $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['province'])
            ->assertJsonMissingPath('email_taken');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('auth_codes', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_ac28_province_error_comes_together_with_the_other_field_errors(): void
    {
        Notification::fake();

        $this->postJson(self::URL, $this->payload(['name' => '', 'province' => '999']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'province']);

        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_ac28_province_message_names_the_field_in_italian(): void
    {
        $response = $this->postJson(self::URL, $this->payload(['province' => null]))->assertUnprocessable();

        $this->assertStringContainsString('provincia', $response->json('errors.province.0'));
    }

    public function test_ac1_the_issued_token_authenticates_against_me(): void
    {
        Notification::fake();

        $token = $this->postJson(self::URL, $this->payload())->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'mario.rossi@example.it')
            ->assertJsonPath('data.email_verified', false);
    }

    public function test_ac18_registration_stores_the_sent_code_hashed_for_the_new_address(): void
    {
        Notification::fake();

        $this->postJson(self::URL, $this->payload())->assertCreated();

        $user = User::query()->where('email', 'mario.rossi@example.it')->sole();
        $row = AuthCode::query()->where('user_id', $user->id)->sole();
        $this->assertSame(AuthCodePurpose::EmailVerification, $row->purpose);
        $this->assertSame('mario.rossi@example.it', $row->email);
        $this->assertSame(0, $row->failed_attempts);
        $this->assertNull($row->used_at);
        $this->assertTrue($row->isUsable());

        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn (VerificationCodeNotification $n): bool => hash_equals(AuthCode::hashCode($n->code), $row->code_hash),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidRegistrations(): array
    {
        return [
            'empty name' => [['name' => ''], 'name'],
            'missing name' => [['name' => null], 'name'],
            '256 character name' => [['name' => str_repeat('a', 256)], 'name'],
            'empty email' => [['email' => ''], 'email'],
            'malformed email' => [['email' => 'not-an-email'], 'email'],
            'non-ascii email' => [['email' => 'città@example.it'], 'email'],
            'password of 7 characters' => [['password' => 'Abcdef7', 'password_confirmation' => 'Abcdef7'], 'password'],
            'password of 129 characters' => [['password' => str_repeat('a', 129), 'password_confirmation' => str_repeat('a', 129)], 'password'],
            'missing password' => [['password' => null, 'password_confirmation' => null], 'password'],
            'confirmation mismatch' => [['password_confirmation' => 'something else entirely'], 'password_confirmation'],
            'missing confirmation' => [['password_confirmation' => null], 'password_confirmation'],
            'terms not accepted' => [['terms_accepted' => false], 'terms_accepted'],
            'terms missing' => [['terms_accepted' => null], 'terms_accepted'],
            'missing device name' => [['device_name' => null], 'device_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidRegistrations')]
    public function test_ac2_invalid_registration_is_rejected_per_field(array $overrides, string $field): void
    {
        Notification::fake();

        $this->postJson(self::URL, $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field])
            ->assertJsonMissingPath('email_taken');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('auth_codes', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_ac2_mismatch_is_reported_on_the_confirmation_field_not_on_password(): void
    {
        $this->postJson(self::URL, $this->payload(['password_confirmation' => 'different']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password_confirmation'])
            ->assertJsonMissingValidationErrors(['password']);
    }

    public function test_ac2_breached_password_is_rejected_on_the_password_field(): void
    {
        Notification::fake();
        $password = 'correct horse battery staple';
        $suffix = substr(strtoupper(sha1($password)), 5);
        $this->fakeBreachApi(Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n{$suffix}:12345\r\n", 200));

        $this->postJson(self::URL, $this->payload(['password' => $password, 'password_confirmation' => $password]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.pwnedpasswords.com/range/'.substr(strtoupper(sha1($password)), 0, 5));
        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_ac2_every_invalid_field_gets_its_own_message(): void
    {
        $this->postJson(self::URL, [
            'name' => '',
            'email' => 'nope',
            'password' => 'short',
            'password_confirmation' => 'other',
            'terms_accepted' => false,
            'device_name' => 'Pixel 8',
            'province' => '058',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'password_confirmation', 'terms_accepted']);
    }

    public function test_ac3_taken_email_is_rejected_with_email_taken_flag(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'mario.rossi@example.it']);

        $this->postJson(self::URL, $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('email_taken', true);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_ac3_taken_email_is_detected_in_any_case_and_with_surrounding_spaces(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'mario.rossi@example.it']);

        $this->postJson(self::URL, $this->payload(['email' => '  Mario.ROSSI@Example.IT ']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('email_taken', true);

        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_ac3_other_validation_failures_do_not_carry_the_email_taken_flag(): void
    {
        User::factory()->create(['email' => 'someone.else@example.it']);

        $this->postJson(self::URL, $this->payload(['name' => '']))
            ->assertUnprocessable()
            ->assertJsonMissingPath('email_taken');
    }

    public function test_ac4_terms_version_and_acceptance_time_are_recorded(): void
    {
        Notification::fake();
        config(['auth.terms_version' => '2030-01-01']);
        $this->travelTo(now()->startOfSecond());

        $this->postJson(self::URL, $this->payload())->assertCreated();

        $user = User::query()->where('email', 'mario.rossi@example.it')->sole();
        $this->assertSame('2030-01-01', $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertEqualsWithDelta(now()->getTimestamp(), $user->terms_accepted_at->getTimestamp(), 5);
    }

    public function test_ac5_registration_stores_trimmed_lowercase_email(): void
    {
        Notification::fake();

        $this->postJson(self::URL, $this->payload(['email' => '  Mario.ROSSI@Example.IT  ']))
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'mario.rossi@example.it');

        $this->assertDatabaseHas('users', ['email' => 'mario.rossi@example.it']);
        $this->assertDatabaseMissing('users', ['email' => 'Mario.ROSSI@Example.IT']);
        Notification::assertSentOnDemand(
            VerificationCodeNotification::class,
            fn ($n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'mario.rossi@example.it',
        );
    }
}
