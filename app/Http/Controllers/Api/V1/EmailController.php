<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangeEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangeEmailRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;

class EmailController extends Controller
{
    public function update(ChangeEmailRequest $request, ChangeEmail $changeEmail): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{email: string} $validated */
        $validated = $request->validated();

        return new UserResource($changeEmail($user, $validated['email']));
    }
}
