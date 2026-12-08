<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Permanently deletes a user (spec 000 AC-39, AC-40, AC-42).
 *
 * Tokens are deleted explicitly, then the user; foreign key cascades remove auth_codes and later
 * the user-owned rows of specs 001-003. The users_delete_tokens trigger is a second guarantee for
 * tokens. Files under users/{id} are removed only after the transaction commits.
 *
 * Known limitation: queued notifications already in flight for a deleted user may still be sent.
 */
class DeleteAccount
{
    public function __invoke(User $user): void
    {
        $id = $user->getKey();

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        Storage::disk('local')->deleteDirectory("users/{$id}");
    }
}
