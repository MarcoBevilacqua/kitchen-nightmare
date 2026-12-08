<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\NewSessionResource;
use Illuminate\Http\JsonResponse;

class SessionController extends Controller
{
    public function store(LoginRequest $request, SignIn $signIn): JsonResponse
    {
        /** @var array{email: string, password: string, device_name: string} $validated */
        $validated = $request->validated();

        $session = $signIn(
            $validated['email'],
            $validated['password'],
            $validated['device_name'],
            (string) $request->ip(),
        );

        return (new NewSessionResource($session))->response();
    }
}
