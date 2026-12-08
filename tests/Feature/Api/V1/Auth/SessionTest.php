<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Spec 000, AC-11, AC-12 and AC-14: bearer-token sessions and GET /api/v1/me.
 */
class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac11_authenticated_endpoints_refuse_requests_without_token(): void
    {
        $response = $this->getJson('/api/v1/me');

        $response->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_ac11_garbage_bearer_token_is_refused_without_user_data(): void
    {
        $user = User::factory()->create();

        $this->withHeader('Authorization', 'Bearer 999|not-a-real-token')
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonMissing(['email' => $user->email])
            ->assertJsonMissingPath('data');
    }

    public function test_ac12_valid_token_returns_the_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-device')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/me');

        $response->assertOk()
            ->assertJsonStructure(['data' => [
                'id', 'name', 'email', 'email_verified', 'email_verified_at', 'pending_email', 'created_at',
            ]])
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', $user->name)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.pending_email', null);
        $this->assertNotNull($response->json('data.email_verified_at'));
        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    public function test_ac12_unverified_user_is_returned_with_unverified_flags(): void
    {
        $user = User::factory()->unverified()->create();
        $token = $user->createToken('test-device')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.email_verified_at', null);
    }

    public function test_ac12_sanctum_accepts_bearer_tokens_only(): void
    {
        $this->assertSame([], config('sanctum.guard'));
    }

    private function signIn(): string
    {
        User::factory()->create(['email' => 'mario@example.it']);

        return $this->postJson('/api/v1/auth/login', [
            'email' => 'mario@example.it',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ])->assertOk()->json('data.token');
    }

    public function test_ac14_token_is_refused_30_days_after_sign_in_even_if_used(): void
    {
        $token = $this->signIn();

        $this->travel(29)->days();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_ac14_using_the_token_does_not_extend_it(): void
    {
        $token = $this->signIn();
        $before = PersonalAccessToken::query()->firstOrFail()->expires_at;

        $this->travel(10)->days();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/me')->assertOk();

        $after = PersonalAccessToken::query()->firstOrFail()->expires_at;
        $this->assertTrue($before->equalTo($after));
    }
}
