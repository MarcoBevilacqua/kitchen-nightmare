<?php

namespace App\Receipts\Confirmation;

use App\Enums\ReceiptLineKind;
use App\Models\ReceiptLine;

/**
 * The line rules shared by manual and automatic confirmation (AC-31, AC-32, R16.2, R16.3).
 */
class ConfirmationLineChecker
{
    /**
     * @param  iterable<ReceiptLine>  $lines
     * @return array<string, list<string>>
     */
    public function errors(iterable $lines): array
    {
        $errors = [];

        foreach ($lines as $line) {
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
