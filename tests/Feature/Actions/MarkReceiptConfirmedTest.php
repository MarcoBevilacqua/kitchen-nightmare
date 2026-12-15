<?php

namespace Tests\Feature\Actions;

use App\Actions\Receipts\ApplyExtraction;
use App\Actions\Receipts\ConfirmReceipt;
use App\Actions\Receipts\MarkReceiptConfirmed;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsExtractions;
use Tests\TestCase;

/**
 * Spec 002 task A11, plan section 12.3: `MarkReceiptConfirmed(Receipt $locked, CarbonInterface $at): void` is the only
 * writer of `to_review -> confirmed` (AC-60, AC-30 amended, S4).
 */
class MarkReceiptConfirmedTest extends TestCase
{
    use BuildsExtractions, RefreshDatabase;

    private function mark(Receipt $receipt, Carbon $at): void
    {
        DB::transaction(function () use ($receipt, $at): void {
            $locked = Receipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            app(MarkReceiptConfirmed::class)($locked, $at);
        });
    }

    public function test_ac60_writes_status_and_confirmed_at_in_one_update(): void
    {
        $receipt = Receipt::factory()->toReview()->create();
        $at = Carbon::parse('2026-12-15 10:30:00.123456');

        DB::enableQueryLog();
        $this->mark($receipt, $at);
        $updates = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_starts_with(strtolower($q['query']), 'update "receipts"'));
        DB::disableQueryLog();

        $this->assertCount(1, $updates, 'status and confirmed_at are written by a single UPDATE');
        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::Confirmed, $row->status);
        $this->assertTrue($row->confirmed_at->equalTo($at));
        $this->assertNull($row->failure_reason);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notToReview(): array
    {
        return ['processing' => ['processing'], 'confirmed' => ['confirmed'], 'failed' => ['failed']];
    }

    #[DataProvider('notToReview')]
    public function test_ac60_a_receipt_not_in_to_review_is_refused_and_left_untouched(string $state): void
    {
        $receipt = Receipt::factory()->{$state}()->create();
        $before = $receipt->fresh()->getAttributes();

        try {
            $this->mark($receipt, Carbon::parse('2026-12-15 10:30:00'));
            $this->fail('A Receipt that is not in to_review must not be marked confirmed.');
        } catch (LogicException) {
            // refused: callers check the status first
        }

        $this->assertSame($before, $receipt->fresh()->getAttributes());
    }

    public function test_ac60_manual_and_automatic_confirmation_write_the_same_row(): void
    {
        Carbon::setTestNow('2026-12-15 10:30:00');

        // Manual: a to_review Receipt with the same header and lines, confirmed through ConfirmReceipt.
        $manual = Receipt::factory()->toReview()->withHeader('Coop Roma', '2026-12-05', '3.50')->create(['extracted_at' => now()]);
        ReceiptLine::factory()->for($manual)->create(['position' => 1, 'line_price' => '1.50']);
        ReceiptLine::factory()->for($manual)->create(['position' => 2, 'line_price' => '2.00']);
        app(ConfirmReceipt::class)($manual);

        // Automatic: the same Receipt through ApplyExtraction.
        $automatic = Receipt::factory()->create();
        app(ApplyExtraction::class)($automatic, $this->extraction([$this->itemLine('Latte', '1.50'), $this->itemLine('Pane', '2.00')], 'Coop Roma', '2026-12-05', '3.50'));

        $columns = ['status', 'failure_reason', 'store_name', 'purchase_date', 'printed_total', 'file_deleted_at', 'extracted_at', 'confirmed_at'];
        $manualRow = collect(DB::table('receipts')->where('id', $manual->id)->first())->only($columns)->all();
        $automaticRow = collect(DB::table('receipts')->where('id', $automatic->id)->first())->only($columns)->all();

        $this->assertSame('confirmed', $automaticRow['status']);
        $this->assertSame($manualRow, $automaticRow);
        $this->assertNull($automaticRow['failure_reason']);

        Carbon::setTestNow();
    }
}
