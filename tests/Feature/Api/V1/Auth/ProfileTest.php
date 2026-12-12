<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Spec 000, AC-23, AC-31, AC-32 and AC-43: profile name and own-account-only access.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac31_me_returns_name_and_email(): void
    {
        $user = User::factory()->create(['name' => 'Mario Rossi', 'email' => 'mario@example.it']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Mario Rossi')
            ->assertJsonPath('data.email', 'mario@example.it');
    }

    public function test_me_includes_the_province_or_null(): void
    {
        $province = Province::factory()->bari()->create();
        $withProvince = User::factory()->create(['province_id' => $province->id]);
        $legacy = User::factory()->withoutProvince()->create();

        Sanctum::actingAs($withProvince);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.province', ['code' => '072', 'name' => 'Bari']);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($legacy);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.province', null);
    }

    public function test_ac32_valid_name_is_saved_and_trimmed(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['name' => '  Luigi Verdi  '])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Luigi Verdi');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Luigi Verdi']);
    }

    public function test_ac32_name_of_255_characters_is_saved(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $name = str_repeat('a', 255);

        $this->patchJson('/api/v1/me', ['name' => $name])
            ->assertOk()
            ->assertJsonPath('data.name', $name);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $name]);
    }

    public function test_ac32_single_character_name_is_saved(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['name' => 'M'])
            ->assertOk()
            ->assertJsonPath('data.name', 'M');
    }

    public function test_ac32_empty_or_too_long_name_is_rejected(): void
    {
        $user = User::factory()->create(['name' => 'Keep Me']);
        Sanctum::actingAs($user);

        foreach (['', '   ', str_repeat('a', 256)] as $name) {
            $this->patchJson('/api/v1/me', ['name' => $name])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('name');
        }

        $this->patchJson('/api/v1/me', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Keep Me']);
    }

    public function test_ac23_unverified_user_gets_403_email_unverified_on_patch_me(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Keep Me']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['name' => 'New Name'])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Keep Me']);
    }

    public function test_ac43_patch_me_ignores_id_and_email_and_only_changes_caller_name(): void
    {
        $caller = User::factory()->create(['name' => 'Caller', 'email' => 'caller@example.it']);
        $other = User::factory()->create(['name' => 'Other', 'email' => 'other@example.it']);
        Sanctum::actingAs($caller);

        $this->patchJson('/api/v1/me', [
            'id' => $other->id,
            'user_id' => $other->id,
            'email' => 'hijack@example.it',
            'name' => 'Changed',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $caller->id)
            ->assertJsonPath('data.name', 'Changed')
            ->assertJsonPath('data.email', 'caller@example.it');

        $this->assertDatabaseHas('users', ['id' => $caller->id, 'name' => 'Changed', 'email' => 'caller@example.it']);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => 'Other', 'email' => 'other@example.it']);
    }

    public function test_ac43_no_route_addresses_another_user_by_id(): void
    {
        $caller = User::factory()->create();
        $other = User::factory()->create(['name' => 'Other']);
        Sanctum::actingAs($caller);

        foreach (["/api/v1/users/{$other->id}", "/api/v1/me/{$other->id}"] as $url) {
            $this->getJson($url)->assertNotFound();
            $this->patchJson($url, ['name' => 'Hacked'])->assertNotFound();
        }

        $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => 'Other']);
    }

    public function test_ac43_guests_are_refused_on_patch_me(): void
    {
        $this->patchJson('/api/v1/me', ['name' => 'Anon'])
            ->assertUnauthorized();
    }
}
