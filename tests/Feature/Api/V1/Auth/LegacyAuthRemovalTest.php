<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Spec 000, AC-10: only email and password sign-in; leftover 2FA/passkey data is not used.
 */
class LegacyAuthRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac10_users_table_has_no_two_factor_columns(): void
    {
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $column) {
            $this->assertFalse(Schema::hasColumn('users', $column), "users.{$column} should not exist");
        }
    }

    public function test_ac10_passkeys_table_does_not_exist(): void
    {
        $this->assertFalse(Schema::hasTable('passkeys'));
    }

    public function test_ac10_password_reset_tokens_table_does_not_exist(): void
    {
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }

    public function test_ac10_sessions_table_does_not_exist(): void
    {
        $this->assertFalse(Schema::hasTable('sessions'));
    }

    public function test_ac10_user_model_does_not_use_two_factor_or_passkey_traits(): void
    {
        $traits = class_uses_recursive(User::class);

        $this->assertArrayNotHasKey('Laravel\Fortify\TwoFactorAuthenticatable', $traits);
        $this->assertArrayNotHasKey('Laravel\Fortify\PasskeyAuthenticatable', $traits);
    }

    public function test_ac10_user_model_does_not_implement_passkey_user_contract(): void
    {
        $this->assertArrayNotHasKey('Laravel\Fortify\Contracts\PasskeyUser', class_implements(User::class));
    }

    public function test_ac10_user_factory_has_no_with_two_factor_state(): void
    {
        $this->assertFalse(method_exists(UserFactory::class, 'withTwoFactor'));
    }
}
