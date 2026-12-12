<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Notifications\Auth\PasswordResetCodeNotification;
use App\Notifications\Auth\VerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesProvinces;
use Tests\TestCase;

/**
 * Spec 000, AC-5: every entry point that takes an email trims it and ignores case (R4, plan section 4).
 *
 * The factory password is "password".
 */
class EmailNormalisationTest extends TestCase
{
    use CreatesProvinces, RefreshDatabase;

    private const MIXED_CASE = "  Mario.Rossi@Example.IT \t";

    private const NORMALISED = 'mario.rossi@example.it';

    public function test_ac5_register_stores_trimmed_lowercase_email(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Mario Rossi',
            'email' => self::MIXED_CASE,
            'password' => 'qZ7!mK2p-unique',
            'password_confirmation' => 'qZ7!mK2p-unique',
            'terms_accepted' => true,
            'device_name' => 'Pixel 8',
            'province' => $this->roma()->istat_code,
        ])
            ->assertCreated()
            ->assertJsonPath('data.user.email', self::NORMALISED);

        $this->assertDatabaseHas('users', ['email' => self::NORMALISED]);
    }

    public function test_ac5_login_matches_mixed_case_email(): void
    {
        User::factory()->create(['email' => self::NORMALISED]);

        $this->postJson('/api/v1/auth/login', [
            'email' => self::MIXED_CASE,
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', self::NORMALISED);
    }

    public function test_ac5_forgot_password_matches_mixed_case_email(): void
    {
        Notification::fake();
        User::factory()->create(['email' => self::NORMALISED]);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => self::MIXED_CASE])
            ->assertStatus(202);

        Notification::assertSentOnDemand(
            PasswordResetCodeNotification::class,
            fn (PasswordResetCodeNotification $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === self::NORMALISED,
        );
    }

    public function test_ac5_change_email_is_normalised(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/me/email', [
            'email' => self::MIXED_CASE,
            'current_password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('data.email', self::NORMALISED);

        $this->assertSame(self::NORMALISED, $user->fresh()?->email);
        Notification::assertSentOnDemand(VerificationCodeNotification::class);
    }

    public function test_ac5_mixed_case_duplicate_is_rejected(): void
    {
        Notification::fake();
        User::factory()->create(['email' => self::NORMALISED]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Altro Mario',
            'email' => 'MARIO.ROSSI@example.it',
            'password' => 'qZ7!mK2p-unique',
            'password_confirmation' => 'qZ7!mK2p-unique',
            'terms_accepted' => true,
            'device_name' => 'Pixel 8',
            'province' => $this->roma()->istat_code,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame(1, User::query()->count());
    }
}
