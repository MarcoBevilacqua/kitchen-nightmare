<?php

namespace Tests\Feature\Actions;

use App\Actions\Receipts\ApplyExtraction;
use App\Enums\QuantitySource;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsExtractions;
use Tests\TestCase;

/**
 * Spec 002 task A4, plan section 3: `ApplyExtraction::__invoke(Receipt $receipt, ExtractedReceipt $extracted): void`
 * (resolved from the container) and the S4 rule that each transition is one UPDATE writing every dependent column.
 */
class ApplyExtractionTest extends TestCase
{
    use BuildsExtractions, RefreshDatabase;

    public function test_s4_processing_to_review_writes_the_whole_row_in_one_update(): void
    {
        $receipt = Receipt::factory()->create();
        $original = $receipt->fresh()->getAttributes();

        DB::enableQueryLog();
        // The unclear line is the reason for review (R16.2); without it A11 would confirm the Receipt in a second UPDATE.
        $unclear = new ExtractedLine(ExtractedLineKind::Unclear, 'XXX ???', null, null, new ExtractedNotation);
        app(ApplyExtraction::class)($receipt, $this->extraction([$this->itemLine('Latte', '1.50'), $unclear], 'Coop', '2026-12-05', '1.50'));
        $updates = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_starts_with(strtolower($q['query']), 'update "receipts"'));
        DB::disableQueryLog();

        $this->assertCount(1, $updates, 'status and header are written by a single UPDATE');
        $row = DB::table('receipts')->where('id', $receipt->id)->first();
        $this->assertSame('to_review', $row->status);
        $this->assertNull($row->failure_reason);
        $this->assertSame('Coop', $row->store_name);
        $this->assertSame('2026-12-05', $row->purchase_date);
        $this->assertSame('1.50', $row->printed_total);
        $this->assertNotNull($row->extracted_at);
        $this->assertNull($row->confirmed_at);
        $this->assertNull($row->file_deleted_at);
        foreach (['id', 'public_id', 'user_id', 'file_path', 'file_mime_type', 'file_size', 'created_at'] as $untouched) {
            $this->assertEquals($original[$untouched], $row->{$untouched}, "{$untouched} is not touched");
        }
    }

    public function test_apply_ignores_a_receipt_that_is_no_longer_processing_even_with_a_stale_model(): void
    {
        $receipt = Receipt::factory()->create();
        Receipt::query()->whereKey($receipt->id)->update(['status' => ReceiptStatus::ToReview->value, 'store_name' => 'Owner edit']);

        app(ApplyExtraction::class)($receipt, $this->extraction([$this->itemLine('Latte', '1.50')], 'Model store'));

        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review', 'store_name' => 'Owner edit']);
        $this->assertDatabaseCount('receipt_lines', 0);
    }

    public function test_ac15_ac13_remembered_links_and_effective_prices_use_one_query_each(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $receipt = Receipt::factory()->for($user)->create();
        foreach (['Uno', 'Due', 'Tre'] as $name) {
            $this->rememberLink($user, $name, $this->productWithProvincePrice($province, '1.0000'));
        }

        DB::enableQueryLog();
        app(ApplyExtraction::class)($receipt, $this->extraction([
            $this->itemLine('Uno', '1.00'), $this->itemLine('Due', '2.00'), $this->itemLine('Tre', '3.00'),
        ]));
        $queries = collect(DB::getQueryLog())->pluck('query')->map('strtolower');
        DB::disableQueryLog();

        $this->assertSame(1, $queries->filter(fn (string $q): bool => str_starts_with($q, 'select') && str_contains($q, 'from "receipt_description_links"'))->count());
        $this->assertSame(1, $queries->filter(fn (string $q): bool => str_starts_with($q, 'select') && str_contains($q, 'reference_prices as "rr"') || str_contains($q, '"reference_prices" as "rr"'))->count());
        $this->assertSame(['1.000', '2.000', '3.000'], $receipt->refresh()->lines->pluck('quantity')->all());
    }

    public function test_ac51_automatic_links_use_one_query_for_links_candidates_and_prices(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $receipt = Receipt::factory()->for($user)->create();
        foreach (['Zucchine Chiare', 'Melanzane Tonde', 'Peperoni Gialli'] as $name) {
            $this->productWithProvincePrice($province, '1.0000')->forceFill(['name' => $name])->save();
        }

        DB::enableQueryLog();
        app(ApplyExtraction::class)($receipt, $this->extraction([
            $this->itemLine('Zucchine Chiare', '1.00'), $this->itemLine('Melanzane Tonde', '2.00'), $this->itemLine('Peperoni Gialli', '3.00'),
        ]));
        $queries = collect(DB::getQueryLog())->pluck('query')->map('strtolower');
        DB::disableQueryLog();

        $selects = $queries->filter(fn (string $q): bool => str_starts_with($q, 'select'));
        $this->assertSame(1, $selects->filter(fn (string $q): bool => str_contains($q, 'from "receipt_description_links"'))->count(), 'links');
        $this->assertSame(1, $selects->filter(fn (string $q): bool => str_contains($q, 'from "catalog_products" where') && ! str_contains($q, 'receipt_description_links') && ! str_contains($q, '"rr"'))->count(), 'candidates');
        $this->assertSame(1, $selects->filter(fn (string $q): bool => str_contains($q, '"reference_prices" as "rr"') || str_contains($q, 'reference_prices as "rr"'))->count(), 'prices');
        $this->assertSame(['1.000', '2.000', '3.000'], $receipt->refresh()->lines->pluck('quantity')->all());
    }

    public function test_n8_out_of_range_estimate_becomes_unknown(): void
    {
        [$user, $province] = $this->userWithProvinces();
        // 99999.99 / 0.0001 = 999,999,900 kg: far beyond the quantity column range.
        $product = $this->productWithProvincePrice($province, '0.0001');
        $this->rememberLink($user, 'Pepe', $product);
        $receipt = Receipt::factory()->for($user)->create();

        app(ApplyExtraction::class)($receipt, $this->extraction([$this->itemLine('Pepe', '99999.99')]));

        $this->assertSame(ReceiptStatus::ToReview, $receipt->refresh()->status, 'the job does not fail');
        $line = $receipt->lines->sole();
        $this->assertSame($product->id, $line->catalog_product_id);
        $this->assertNull($line->quantity);
        $this->assertNull($line->unit);
        $this->assertSame(QuantitySource::Unknown, $line->quantity_source);
    }
}
