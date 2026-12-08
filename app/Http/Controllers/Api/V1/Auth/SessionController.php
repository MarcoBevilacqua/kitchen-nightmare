<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\NewSessionResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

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

    /**
     * Sign out on this device only: deletes the token used for this request (AC-16).
     */
    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();
        $token->delete();

        return response()->noContent();
    }
}
