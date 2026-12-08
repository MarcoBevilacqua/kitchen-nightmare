<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DeleteAccountRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user);
    }

    /**
     * Only the caller's own profile can change: there is no route that names another user (AC-43).
     */
    public function update(UpdateProfileRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string} $validated */
        $validated = $request->validated();

        $user->update(['name' => $validated['name']]);

        return new UserResource($user);
    }

    /**
     * Deletes the caller's own account; no route names another user (AC-43).
     */
    public function destroy(DeleteAccountRequest $request, DeleteAccount $deleteAccount): Response
    {
        /** @var User $user */
        $user = $request->user();

        $deleteAccount($user);

        return response()->noContent();
    }
}
