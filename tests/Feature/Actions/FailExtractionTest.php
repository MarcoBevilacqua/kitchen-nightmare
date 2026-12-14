<?php

namespace Tests\Feature\Actions;

use App\Actions\Receipts\FailExtraction;
use App\Enums\ReceiptFailureReason;
use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Spec 002 task A4, plan section 3: `FailExtraction::__invoke(Receipt $receipt, ReceiptFailureReason $reason): void`,
 * only from `processing`, one UPDATE (S4, AC-21).
 */
class FailExtractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_s4_processing_to_failed_writes_the_whole_row_in_one_update(): void
    {
        $receipt = Receipt::factory()->create();
        $original = $receipt->fresh()->getAttributes();

        DB::enableQueryLog();
        app(FailExtraction::class)($receipt, ReceiptFailureReason::Unreadable);
        $updates = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_starts_with(strtolower($q['query']), 'update "receipts"'));
        DB::disableQueryLog();

        $this->assertCount(1, $updates);
        $row = DB::table('receipts')->where('id', $receipt->id)->first();
        $this->assertSame('failed', $row->status);
        $this->assertSame('unreadable', $row->failure_reason);
        $this->assertNotNull($row->extracted_at);
        $this->assertNull($row->confirmed_at);
        $this->assertNull($row->store_name);
        $this->assertNull($row->purchase_date);
        $this->assertNull($row->printed_total);
        foreach (['id', 'public_id', 'user_id', 'file_path', 'file_mime_type', 'file_size', 'file_deleted_at', 'created_at'] as $untouched) {
            $this->assertEquals($original[$untouched], $row->{$untouched}, "{$untouched} is not touched");
        }
    }

    public function test_fail_only_acts_from_processing_even_with_a_stale_model(): void
    {
        $receipt = Receipt::factory()->create();
        Receipt::query()->whereKey($receipt->id)->update(['status' => 'to_review']);

        app(FailExtraction::class)($receipt, ReceiptFailureReason::ExtractionFailed);

        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review', 'failure_reason' => null]);
    }
}
