<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use App\Http\Resources\Api\V1\NewSessionResource;

class NewPasswordController extends Controller
{
    public function store(ResetPasswordRequest $request, ResetPassword $resetPassword): NewSessionResource
    {
        /** @var array{email: string, code: string, password: string, device_name: string} $validated */
        $validated = $request->validated();

        return new NewSessionResource($resetPassword(
            $validated['email'],
            $validated['code'],
            $validated['password'],
            $validated['device_name'],
        ));
    }
}
