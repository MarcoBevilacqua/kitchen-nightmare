<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SendPasswordResetCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;

class PasswordResetCodeController extends Controller
{
    public function store(ForgotPasswordRequest $request, SendPasswordResetCode $sendPasswordResetCode): JsonResponse
    {
        $sendPasswordResetCode($request->string('email')->toString());

        return new JsonResponse(['message' => __('passwords.sent_if_exists')], 202);
    }
}
