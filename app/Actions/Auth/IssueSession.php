<?php

namespace App\Actions\Auth;

use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

class IssueSession
{
    public function __invoke(User $user, string $deviceName): NewAccessToken
    {
        return $user->createToken(
            $deviceName,
            ['*'],
            now()->addMinutes((int) config('sanctum.expiration')),
        );
    }
}
