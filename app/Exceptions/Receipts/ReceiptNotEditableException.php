<?php

namespace App\Exceptions\Receipts;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * The Receipt is not in `to_review`: it can neither be edited nor confirmed (409).
 */
class ReceiptNotEditableException extends Exception
{
    public function __construct()
    {
        parent::__construct(__('receipts.not_editable'));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => 'receipt_not_editable'], 409);
    }
}
