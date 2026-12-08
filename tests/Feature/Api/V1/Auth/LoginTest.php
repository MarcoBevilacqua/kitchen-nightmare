<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery;
use Tests\TestCase;

/**
 * Spec 000, AC-6 to AC-10: sign-in with email and password.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/login';

    private const PASSWORD = 'password';

    private const IP_A = '10.0.0.1';

    private const IP_B = '10.0.0.2';

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('mario@example.it|'.self::IP_A);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'mario@example.it',
            'password' => self::PASSWORD,
            'device_name' => 'Pixel 8',
        ], $overrides);
    }

    private function loginFrom(string $ip, array $overrides = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(self::URL, $this->payload($overrides));
    }

    private function failFrom(string $ip, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->loginFrom($ip, ['password' => 'wrong-password'])->assertUnprocessable();
        }
    }

    public function test_ac6_verified_user_signs_in_with_new_token(): void
    {
        $user = User::factory()->create(['email' => 'mario@example.it', 'name' => 'Mario Rossi']);

        $response = $this->loginFrom(self::IP_A);

        $response->assertOk()
            ->assertJsonStructure(['data' => [
                'token', 'expires_at',
                'user' => ['id', 'name', 'email', 'email_verified', 'email_verified_at', 'pending_email', 'created_at'],
            ]])
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email_verified', true)
            ->assertJsonMissingPath('data.user.password');

        $token = PersonalAccessToken::findToken($response->json('data.token'));
        $this->assertNotNull($token);
        $this->assertTrue($token->tokenable->is($user));
        $this->assertSame('Pixel 8', $token->name);
        $this->assertEqualsWithDelta(
            now()->addMinutes(config('sanctum.expiration'))->getTimestamp(),
            $token->expires_at->getTimestamp(),
            5,
        );
    }

    public function test_ac6_unverified_user_signs_in_with_email_verified_false(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'mario@example.it']);

        $this->loginFrom(self::IP_A)
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.email_verified_at', null)
            ->assertJsonStructure(['data' => ['token', 'expires_at']]);

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_ac6_email_is_matched_ignoring_case_and_surrounding_spaces(): void
    {
        $user = User::factory()->create(['email' => 'mario@example.it']);

        $this->loginFrom(self::IP_A, ['email' => '  Mario@Example.IT '])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_ac7_unknown_email_and_wrong_password_get_identical_error_and_no_token(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $unknown = $this->loginFrom(self::IP_A, ['email' => 'nobody@example.it']);
        $wrong = $this->loginFrom(self::IP_A, ['password' => 'wrong-password']);

        $unknown->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $wrong->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertSame(trans('auth.failed'), $unknown->json('errors.email.0'));
        $this->assertSame($unknown->json('message'), $wrong->json('message'));
        $this->assertSame($unknown->json('errors'), $wrong->json('errors'));
        $this->assertJsonMissingToken($unknown);
        $this->assertJsonMissingToken($wrong);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    /**
     * AC-7, R7: the dummy hash for unknown emails is cached, not recomputed per request.
     * The first failed login may seed the cache; after that no Hash::make is allowed, while
     * Hash::check still runs for real (one check per unknown-email attempt).
     */
    public function test_r7_unknown_email_does_not_compute_a_new_hash(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->loginFrom(self::IP_A, ['email' => 'nobody@example.it'])->assertUnprocessable();

        $hash = Mockery::mock(Hash::getFacadeRoot())->makePartial();
        Hash::swap($hash);
        $hash->shouldReceive('make')->never();
        $hash->shouldReceive('check')->twice()->passthru();

        $first = $this->loginFrom(self::IP_A, ['email' => 'nobody@example.it']);
        $second = $this->loginFrom(self::IP_A, ['email' => 'other-nobody@example.it']);

        foreach ([$first, $second] as $response) {
            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['email'])
                ->assertJsonPath('errors.email.0', trans('auth.failed'));
        }
    }

    private function assertJsonMissingToken($response): void
    {
        $this->assertNull($response->json('data.token'));
    }

    public function test_ac8_five_failures_block_same_email_and_ip_even_with_correct_password(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->failFrom(self::IP_A, 5);

        $response = $this->loginFrom(self::IP_A);

        $response->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after']);
        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertLessThanOrEqual(60, $response->json('retry_after'));
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_ac8_four_failures_do_not_block_yet(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->failFrom(self::IP_A, 4);

        $this->loginFrom(self::IP_A)->assertOk();
    }

    public function test_ac8_block_lifts_after_a_minute(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->failFrom(self::IP_A, 5);
        $this->loginFrom(self::IP_A)->assertStatus(429);

        $this->travel(61)->seconds();

        $this->loginFrom(self::IP_A)->assertOk();
    }

    public function test_ac8_other_ip_is_not_blocked(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->failFrom(self::IP_A, 5);

        $this->loginFrom(self::IP_B)->assertOk();
    }

    public function test_ac8_other_email_from_same_ip_is_not_blocked(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);
        User::factory()->create(['email' => 'anna@example.it']);

        $this->failFrom(self::IP_A, 5);

        $this->loginFrom(self::IP_A, ['email' => 'anna@example.it'])->assertOk();
    }

    public function test_ac8_blocked_email_is_matched_ignoring_case(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->failFrom(self::IP_A, 5);

        $this->loginFrom(self::IP_A, ['email' => 'MARIO@example.it'])->assertStatus(429);
    }

    public function test_ac8_successful_logins_do_not_count_as_failures(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        for ($i = 0; $i < 7; $i++) {
            $this->loginFrom(self::IP_A)->assertOk();
        }

        $this->failFrom(self::IP_A, 4);
        $this->loginFrom(self::IP_A)->assertOk();
    }

    public function test_ac8_unknown_email_failures_are_limited_too(): void
    {
        $this->failFromEmail('ghost@example.it', 5);

        $this->loginFrom(self::IP_A, ['email' => 'ghost@example.it'])->assertStatus(429);
    }

    private function failFromEmail(string $email, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->loginFrom(self::IP_A, ['email' => $email, 'password' => 'x'])->assertUnprocessable();
        }
    }

    public function test_ac9_signing_in_on_a_second_device_keeps_the_first_session(): void
    {
        $user = User::factory()->create(['email' => 'mario@example.it']);

        $first = $this->loginFrom(self::IP_A, ['device_name' => 'Pixel 8'])->assertOk()->json('data.token');
        $second = $this->loginFrom(self::IP_A, ['device_name' => 'iPhone 15'])->assertOk()->json('data.token');

        $this->assertNotSame($first, $second);
        $this->assertSame(2, $user->tokens()->count());
        $this->assertNotNull(PersonalAccessToken::findToken($first));
        $this->assertNotNull(PersonalAccessToken::findToken($second));

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_ac10_password_alone_signs_in_and_no_two_factor_code_is_asked_or_used(): void
    {
        User::factory()->create(['email' => 'mario@example.it']);

        $this->loginFrom(self::IP_A)
            ->assertOk()
            ->assertJsonMissingPath('data.two_factor')
            ->assertJsonMissingPath('two_factor');

        $this->app['auth']->forgetGuards();

        $this->loginFrom(self::IP_A, ['code' => '123456', 'two_factor_code' => '123456', 'recovery_code' => 'abc'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_ac10_user_with_leftover_two_factor_data_is_not_asked_for_a_second_factor(): void
    {
        // The two_factor_* columns are dropped (T1), so a leftover user is simply a user with a password.
        $user = User::factory()->create(['email' => 'mario@example.it']);

        $this->loginFrom(self::IP_A)
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_ac10_no_passkey_or_social_sign_in_routes_exist(): void
    {
        foreach (['auth/passkey', 'auth/passkeys', 'auth/two-factor-challenge', 'auth/social/google', 'auth/google'] as $path) {
            $this->postJson('/api/v1/'.$path, $this->payload())->assertNotFound();
        }
    }

    public function test_login_requires_email_password_and_device_name(): void
    {
        $this->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'device_name']);
    }
}
