<?php

namespace App\Exceptions\Receipts;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Some lines of the Receipt block the confirmation (422, AC-31, AC-32). Keys are `lines.{line public id}.{field}`.
 */
class ReceiptNotConfirmableException extends Exception
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(__('receipts.confirm.fix_lines'));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'errors' => $this->errors], 422);
    }
}
