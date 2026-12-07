<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Spec 000, AC-23: unverified users get a JSON 403 `email_unverified` on verified routes.
 */
class VerifiedAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'verified'])
            ->get('/api/v1/_test/verified-only', fn () => response()->json(['ok' => true]));
    }

    private function bearer(User $user): string
    {
        return 'Bearer '.$user->createToken('test-device')->plainTextToken;
    }

    public function test_ac23_unverified_user_gets_json_403_on_verified_routes(): void
    {
        $user = User::factory()->unverified()->create();

        $this->withHeader('Authorization', $this->bearer($user))
            ->getJson('/api/v1/_test/verified-only')
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified')
            ->assertJsonPath('message', __('auth.unverified'));
    }

    public function test_ac23_unverified_user_gets_json_403_even_without_accept_json_header(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->withHeader('Authorization', $this->bearer($user))
            ->get('/api/v1/_test/verified-only');

        $response->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');
    }

    public function test_ac23_verified_user_reaches_verified_routes(): void
    {
        $user = User::factory()->create();

        $this->withHeader('Authorization', $this->bearer($user))
            ->getJson('/api/v1/_test/verified-only')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_ac23_guest_gets_401_not_403_on_verified_routes(): void
    {
        $this->getJson('/api/v1/_test/verified-only')->assertUnauthorized();
    }
}
