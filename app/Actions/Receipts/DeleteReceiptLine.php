<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptStatus;
use App\Exceptions\Receipts\ReceiptNotEditableException;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Support\Facades\DB;

/**
 * Deletes one line of a Receipt in `to_review` (AC-25, AC-26). Remaining positions are not renumbered.
 */
class DeleteReceiptLine
{
    /**
     * @throws ReceiptNotEditableException
     */
    public function __invoke(Receipt $receipt, ReceiptLine $line): Receipt
    {
        DB::transaction(function () use ($receipt, $line): void {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ReceiptStatus::ToReview) {
                throw new ReceiptNotEditableException;
            }

            $line->delete();
        });

        return $receipt;
    }
}
