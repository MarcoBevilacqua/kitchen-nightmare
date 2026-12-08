<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sets a new password, keeps the current session and ends every other one (spec 000 AC-36).
 */
class ChangePassword
{
    public function __invoke(User $user, string $newPassword, PersonalAccessToken $currentToken): void
    {
        DB::transaction(function () use ($user, $newPassword, $currentToken): void {
            $user->forceFill(['password' => $newPassword])->save();

            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        });
    }
}
