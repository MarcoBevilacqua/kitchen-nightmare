<?php

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\JsonResponse;

class NothingToVerifyException extends Exception
{
    public function __construct()
    {
        parent::__construct(__('auth.nothing_to_verify'));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => 'nothing_to_verify'], 409);
    }
}
