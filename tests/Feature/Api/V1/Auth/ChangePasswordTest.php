<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 000, AC-36, AC-37 (change password), AC-23 and AC-43 (PUT /me/password, plan sections 3 and 4).
 *
 * Real tokens are used so that the current one can be told apart from the others.
 * The factory password is "password".
 */
class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/me/password';

    private const OLD_PASSWORD = 'password';

    private const NEW_PASSWORD = 'qZ7!mK2p-unique';

    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'current_password' => self::OLD_PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    private function tokenCount(User $user): int
    {
        return PersonalAccessToken::query()
            ->where('tokenable_id', $user->id)
            ->count();
    }

    public function test_ac36_password_changes_and_only_other_sessions_end(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $current = $user->createToken('phone')->plainTextToken;
        $second = $user->createToken('tablet')->plainTextToken;
        $third = $user->createToken('laptop')->plainTextToken;
        $otherToken = $other->createToken('phone')->plainTextToken;
        $otherPasswordHash = $other->password;

        $this->bearer($current)->putJson(self::URL, $this->payload())->assertNoContent();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertFalse(Hash::check(self::OLD_PASSWORD, $user->fresh()->password));

        $this->assertSame(1, $this->tokenCount($user));
        $this->assertSame(1, $this->tokenCount($other));
        $this->assertSame($otherPasswordHash, $other->fresh()->password);

        $this->bearer($current)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->bearer($second)->getJson('/api/v1/me')->assertUnauthorized();
        $this->bearer($third)->getJson('/api/v1/me')->assertUnauthorized();
        $this->bearer($otherToken)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $other->id);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: bool}>
     */
    public static function invalidInputProvider(): array
    {
        return [
            'wrong current password' => [['current_password' => 'not-my-password'], 'current_password', false],
            'new password too short' => [['password' => 'Ab1!xyz', 'password_confirmation' => 'Ab1!xyz'], 'password', false],
            'new password too long' => [['password' => str_repeat('a', 129), 'password_confirmation' => str_repeat('a', 129)], 'password', false],
            'new password breached' => [['password' => 'correct horse battery staple', 'password_confirmation' => 'correct horse battery staple'], 'password', true],
            'confirmation mismatch' => [['password_confirmation' => 'something else entirely'], 'password_confirmation', false],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('invalidInputProvider')]
    public function test_ac37_invalid_input_changes_nothing_and_ends_no_session(array $overrides, string $field, bool $breached): void
    {
        if ($breached) {
            $suffix = substr(strtoupper(sha1('correct horse battery staple')), 5);
            $this->fakeBreachApi(Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n{$suffix}:12345\r\n", 200));
        }

        $user = User::factory()->create();
        $current = $user->createToken('phone')->plainTextToken;
        $user->createToken('tablet');
        $oldHash = $user->password;

        $this->bearer($current)->putJson(self::URL, $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertSame(2, $this->tokenCount($user));
        $this->bearer($current)->getJson('/api/v1/me')->assertOk();
    }

    public function test_ac37_missing_fields_are_rejected(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('phone')->plainTextToken;

        $this->bearer($current)->putJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password', 'password']);

        $this->assertSame(1, $this->tokenCount($user));
    }

    public function test_ac23_unverified_user_gets_403_email_unverified(): void
    {
        $user = User::factory()->unverified()->create();
        $current = $user->createToken('phone')->plainTextToken;
        $user->createToken('tablet');
        $oldHash = $user->password;

        $this->bearer($current)->putJson(self::URL, $this->payload())
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');

        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertSame(2, $this->tokenCount($user));
    }

    public function test_ac43_guest_is_refused_and_nothing_changes(): void
    {
        $user = User::factory()->create();
        $user->createToken('phone');
        $oldHash = $user->password;

        $this->putJson(self::URL, $this->payload())->assertUnauthorized();

        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertSame(1, $this->tokenCount($user));
    }

    public function test_ac43_only_the_callers_password_changes(): void
    {
        $caller = User::factory()->create();
        $victim = User::factory()->create();
        $callerToken = $caller->createToken('phone')->plainTextToken;
        $victim->createToken('phone');
        $victimHash = $victim->password;

        $this->bearer($callerToken)->putJson(self::URL, $this->payload())->assertNoContent();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $caller->fresh()->password));
        $this->assertSame($victimHash, $victim->fresh()->password);
        $this->assertSame(1, $this->tokenCount($victim));
    }
}
