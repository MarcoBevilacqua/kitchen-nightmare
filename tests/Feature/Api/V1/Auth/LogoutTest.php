<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Spec 000, AC-14, AC-16 and AC-17: sign-out and token housekeeping.
 */
class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/logout';

    private function bearer(string $token): static
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_ac16_sign_out_deletes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $tokenA = $user->createToken('phone')->plainTextToken;
        $tokenB = $user->createToken('tablet')->plainTextToken;

        $this->bearer($tokenA)->postJson(self::URL)->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame('tablet', PersonalAccessToken::query()->firstOrFail()->name);

        $this->app['auth']->forgetGuards();
        $this->bearer($tokenA)->getJson('/api/v1/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->bearer($tokenB)->getJson('/api/v1/me')->assertOk();
    }

    public function test_ac17_signed_out_token_is_refused(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('phone')->plainTextToken;

        $this->bearer($token)->postJson(self::URL)->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->bearer($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_ac16_sign_out_without_token_is_refused(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
    }

    public function test_ac14_expired_tokens_are_pruned_by_the_scheduler(): void
    {
        $commands = collect($this->app->make(Schedule::class)->events())
            ->map(fn (Event $event): string => $event->command ?? '');

        $this->assertTrue(
            $commands->contains(fn (string $c): bool => str_contains($c, 'sanctum:prune-expired')),
            'sanctum:prune-expired is not scheduled.',
        );
    }
}
