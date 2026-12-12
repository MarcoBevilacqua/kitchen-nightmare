<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\NewSessionResource;
use Illuminate\Http\JsonResponse;

class RegisteredUserController extends Controller
{
    public function store(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, province: string, device_name: string} $validated */
        $validated = $request->validated();

        [$user, $token] = $registerUser($validated, $validated['device_name']);

        return (new NewSessionResource([$user, $token]))
            ->response()
            ->setStatusCode(201);
    }
}
