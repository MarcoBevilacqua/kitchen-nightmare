<?php

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\JsonResponse;

class TooManyAttemptsException extends Exception
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(__('auth.throttle', ['seconds' => $retryAfter]));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(
            ['message' => $this->getMessage(), 'retry_after' => $this->retryAfter],
            429,
            ['Retry-After' => $this->retryAfter],
        );
    }
}
