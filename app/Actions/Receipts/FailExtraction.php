<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use Illuminate\Support\Facades\DB;

/**
 * Moves a `processing` Receipt to `failed` with a reason (AC-21). Any other status is left untouched.
 */
class FailExtraction
{
    public function __invoke(Receipt $receipt, ReceiptFailureReason $reason): void
    {
        DB::transaction(function () use ($receipt, $reason): void {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== ReceiptStatus::Processing) {
                return;
            }

            $locked->forceFill([
                'status' => ReceiptStatus::Failed,
                'failure_reason' => $reason,
                'extracted_at' => now(),
            ])->save();

            $receipt->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
