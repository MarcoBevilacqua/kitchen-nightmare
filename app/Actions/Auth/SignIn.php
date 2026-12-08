<?php

namespace App\Actions\Auth;

use App\Exceptions\Auth\TooManyAttemptsException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class SignIn
{
    private const MAX_FAILURES = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(private readonly IssueSession $issueSession) {}

    /**
     * Sign in with email and password. Only failures count towards the limiter.
     *
     * @return array{0: User, 1: NewAccessToken}
     *
     * @throws TooManyAttemptsException
     * @throws ValidationException
     */
    public function __invoke(string $email, string $password, string $deviceName, string $ip): array
    {
        $key = $email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES)) {
            throw new TooManyAttemptsException(RateLimiter::availableIn($key));
        }

        $user = User::query()->where('email', $email)->first();

        // Check a dummy hash for unknown emails so response timing does not reveal them.
        if (! $user instanceof User) {
            Hash::check($password, $this->dummyHash());
        }

        if (! $user instanceof User || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        return [$user, ($this->issueSession)($user, $deviceName)];
    }

    /**
     * A bcrypt hash to check against for unknown emails.
     *
     * It is cached (not built per request, as PHP-FPM keeps no state between requests) so an unknown
     * email costs exactly one Hash::check, like a known one. The key includes driver and cost so a
     * config change produces a fresh hash with the same cost as real ones.
     */
    private function dummyHash(): string
    {
        $key = 'auth.dummy_hash:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds');

        return Cache::rememberForever($key, fn (): string => Hash::make('dummy-password'));
    }
}
