<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptLineKind;
use App\Models\Receipt;
use App\Receipts\Confirmation\ConfirmationLineChecker;
use App\Receipts\Confirmation\TotalMismatch;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a freshly extracted Receipt without the User when R16 holds (AC-57, AC-58, AC-62 to AC-64).
 * Runs inside the `ApplyExtraction` transaction, on the locked `to_review` row.
 */
class ConfirmReceiptAutomatically
{
    public function __construct(
        private readonly ConfirmationLineChecker $checker,
        private readonly MarkReceiptConfirmed $markConfirmed,
    ) {}

    public function __invoke(Receipt $locked, CarbonInterface $at): bool
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtextextended('receipts.auto-confirm.' || ?, 0))", [(string) $locked->user_id]);

        $lines = $locked->lines()->get();

        if (! $lines->contains(fn ($line): bool => $line->kind === ReceiptLineKind::Item)) {
            return false;
        }

        if ($this->checker->errors($lines) !== []) {
            return false;
        }

        if ($locked->printed_total !== null) {
            $computed = Receipt::query()->withComputedTotal()->whereKey($locked->id)->value('computed_total');

            if (TotalMismatch::exceeds((string) $locked->printed_total, (string) $computed)) {
                return false;
            }
        }

        if (Receipt::query()->possibleDuplicatesOf($locked)->exists()) {
            return false;
        }

        ($this->markConfirmed)($locked, $at);

        return true;
    }
}
