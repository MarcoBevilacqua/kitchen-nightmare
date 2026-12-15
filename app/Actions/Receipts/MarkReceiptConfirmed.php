<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use Carbon\CarbonInterface;
use LogicException;

/**
 * The one place where `to_review` becomes `confirmed` (AC-30, AC-60, S4). Status and `confirmed_at` go out in one UPDATE.
 * Preconditions: an open transaction and a locked row, checked by the caller. Spec 004 adds the Pantry update here.
 */
class MarkReceiptConfirmed
{
    public function __invoke(Receipt $locked, CarbonInterface $at): void
    {
        if ($locked->status !== ReceiptStatus::ToReview) {
            throw new LogicException('Only a Receipt in to_review can be confirmed.');
        }

        // The model's date format drops microseconds; the column keeps them, so the instant is written as given.
        Receipt::query()->whereKey($locked->getKey())->update([
            'status' => ReceiptStatus::Confirmed->value,
            'confirmed_at' => $at->format('Y-m-d H:i:s.uP'),
        ]);

        $locked->forceFill(['status' => ReceiptStatus::Confirmed, 'confirmed_at' => $at])->syncOriginal();
    }
}
