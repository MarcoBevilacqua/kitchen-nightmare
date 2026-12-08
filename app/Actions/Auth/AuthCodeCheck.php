<?php

namespace App\Actions\Auth;

use App\Enums\AuthCodeStatus;

/**
 * Outcome of checking a code. Returned (never thrown) so the attempt counter commits.
 */
final readonly class AuthCodeCheck
{
    public function __construct(
        public AuthCodeStatus $status,
        public ?int $attemptsLeft = null,
    ) {}

    public function isOk(): bool
    {
        return $this->status === AuthCodeStatus::Ok;
    }
}
