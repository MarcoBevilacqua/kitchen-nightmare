<?php

namespace App\Exceptions\Auth;

use App\Enums\AuthCodeStatus;
use Exception;
use Illuminate\Http\JsonResponse;

class InvalidAuthCodeException extends Exception
{
    public function __construct(public readonly AuthCodeStatus $status, public readonly ?int $attemptsLeft = null)
    {
        parent::__construct(__('auth.code_'.$status->value));
    }

    public function render(): JsonResponse
    {
        $attemptsLeft = $this->status === AuthCodeStatus::Invalid ? $this->attemptsLeft : null;

        $detail = $attemptsLeft === null
            ? $this->getMessage()
            : $this->getMessage().' '.__('auth.code_attempts_left', ['count' => $attemptsLeft]);

        return new JsonResponse([
            'message' => $this->getMessage(),
            'errors' => ['code' => [$detail]],
            'code_status' => $this->status->value,
            'attempts_left' => $attemptsLeft,
        ], 422);
    }
}
