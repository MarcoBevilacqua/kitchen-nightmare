<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\VerifyEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyEmailRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;

class EmailVerificationController extends Controller
{
    public function store(VerifyEmailRequest $request, VerifyEmail $verifyEmail): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($verifyEmail($user, $request->string('code')->toString()));
    }
}
