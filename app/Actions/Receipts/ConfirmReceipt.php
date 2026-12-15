<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptStatus;
use App\Exceptions\Receipts\ReceiptNotConfirmableException;
use App\Exceptions\Receipts\ReceiptNotEditableException;
use App\Models\Receipt;
use App\Receipts\Confirmation\ConfirmationLineChecker;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a Receipt in `to_review` (AC-30 to AC-32, AC-36): every line must be a valid item.
 * Status and `confirmed_at` are written in one UPDATE (plan S4).
 */
class ConfirmReceipt
{
    public function __construct(
        private readonly ConfirmationLineChecker $checker,
        private readonly MarkReceiptConfirmed $markConfirmed,
    ) {}

    /**
     * @throws ReceiptNotEditableException
     * @throws ReceiptNotConfirmableException
     */
    public function __invoke(Receipt $receipt): Receipt
    {
        DB::transaction(function () use ($receipt): void {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReceiptStatus::ToReview) {
                throw new ReceiptNotEditableException;
            }

            $errors = $this->checker->errors($locked->lines()->get());

            if ($errors !== []) {
                throw new ReceiptNotConfirmableException($errors);
            }

            ($this->markConfirmed)($locked, now());
        });

        return $receipt;
    }
}
