<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptLineKind;
use App\Enums\ReceiptStatus;
use App\Exceptions\Receipts\ReceiptNotConfirmableException;
use App\Exceptions\Receipts\ReceiptNotEditableException;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a Receipt in `to_review` (AC-30 to AC-32, AC-36): every line must be a valid item.
 * Status and `confirmed_at` are written in one UPDATE (plan S4).
 */
class ConfirmReceipt
{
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

            $errors = $this->lineErrors($locked);

            if ($errors !== []) {
                throw new ReceiptNotConfirmableException($errors);
            }

            $locked->forceFill(['status' => ReceiptStatus::Confirmed, 'confirmed_at' => now()])->save();
        });

        return $receipt;
    }

    /**
     * @return array<string, list<string>>
     */
    private function lineErrors(Receipt $receipt): array
    {
        $errors = [];

        /** @var ReceiptLine $line */
        foreach ($receipt->lines()->get() as $line) {
            $key = "lines.{$line->public_id}";

            if ($line->kind !== ReceiptLineKind::Item) {
                $errors["{$key}.kind"] = [__('receipts.confirm.unrecognised')];

                continue;
            }

            if (trim($line->description) === '') {
                $errors["{$key}.description"] = [__('receipts.confirm.description')];
            }

            if ($line->line_price === null) {
                $errors["{$key}.line_price"] = [__('receipts.confirm.price')];
            }

            if ($line->quantity !== null && (float) $line->quantity <= 0.0) {
                $errors["{$key}.quantity"] = [__('receipts.confirm.quantity')];
            }
        }

        return $errors;
    }
}
