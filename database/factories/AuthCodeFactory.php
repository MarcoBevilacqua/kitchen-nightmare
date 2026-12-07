<?php

namespace Database\Factories;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuthCode>
 */
class AuthCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'purpose' => AuthCodePurpose::EmailVerification,
            'email' => fn (array $attributes): string => User::query()->whereKey($attributes['user_id'])->value('email') ?? fake()->unique()->safeEmail(),
            'code_hash' => AuthCode::hashCode(str_pad((string) random_int(0, 999999), AuthCode::LENGTH, '0', STR_PAD_LEFT)),
            'failed_attempts' => 0,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(AuthCode::TTL_MINUTES),
            'used_at' => null,
        ];
    }

    public function forPasswordReset(): static
    {
        return $this->state(['purpose' => AuthCodePurpose::PasswordReset]);
    }

    public function forEmailChange(string $email): static
    {
        return $this->state([
            'purpose' => AuthCodePurpose::EmailVerification,
            'email' => $email,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'sent_at' => now()->subMinutes(AuthCode::TTL_MINUTES + 1),
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function used(): static
    {
        return $this->state(fn () => ['used_at' => now()]);
    }

    public function exhausted(): static
    {
        return $this->state(['failed_attempts' => AuthCode::MAX_ATTEMPTS]);
    }

    public function sentSecondsAgo(int $seconds): static
    {
        return $this->state(fn () => [
            'sent_at' => now()->subSeconds($seconds),
            'expires_at' => now()->subSeconds($seconds)->addMinutes(AuthCode::TTL_MINUTES),
        ]);
    }
}
