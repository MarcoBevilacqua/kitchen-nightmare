<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SendVerificationCode;
use App\Http\Controllers\Controller;
use App\Models\AuthCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationCodeController extends Controller
{
    public function store(Request $request, SendVerificationCode $sendVerificationCode): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $sendVerificationCode($user);

        return new JsonResponse([
            'message' => __('auth.code_sent'),
            'resend_available_in' => AuthCode::RESEND_SECONDS,
        ], 202);
    }
}
