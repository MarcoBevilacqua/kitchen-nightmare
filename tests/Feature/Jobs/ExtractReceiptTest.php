<?php

namespace Tests\Feature\Jobs;

use App\Contracts\ReceiptExtractor;
use App\Enums\CatalogUnit;
use App\Enums\QuantitySource;
use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptLineKind;
use App\Enums\ReceiptStatus;
use App\Jobs\ExtractReceipt;
use App\Models\CatalogProduct;
use App\Models\Province;
use App\Models\Receipt;
use App\Models\ReferencePrice;
use App\Models\User;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\BuildsExtractions;
use Tests\Fakes\FakeReceiptExtractor;
use Tests\TestCase;

/**
 * Spec 002 task A4: the `ExtractReceipt` job with the fake extractor (AC-8, AC-9, AC-13, AC-14, AC-15, AC-20, AC-21, R13, B2).
 *
 * API assumed: `new ExtractReceipt(Receipt $receipt)`; `handle(ReceiptExtractor, ApplyExtraction, FailExtraction): void`
 * resolved through the container; `failed(Throwable): void`; public `$tries`, `$timeout`, `$deleteWhenMissingModels`, `backoff()`.
 */
class ExtractReceiptTest extends TestCase
{
    use BuildsExtractions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function run_(Receipt $receipt, FakeReceiptExtractor $fake): void
    {
        $this->app->instance(ReceiptExtractor::class, $fake);

        $this->app->call([new ExtractReceipt($receipt), 'handle']);
    }

    public function test_job_configuration_matches_the_plan(): void
    {
        $job = new ExtractReceipt(Receipt::factory()->create());

        $this->assertSame(3, $job->tries);
        $this->assertSame([15, 60], $job->backoff());
        $this->assertSame(80, $job->timeout);
        $this->assertTrue($job->deleteWhenMissingModels);
    }

    public function test_ac8_success_sets_to_review_with_one_line_per_item(): void
    {
        $receipt = Receipt::factory()->create(['file_mime_type' => 'application/pdf']);
        $fake = FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('Latte', '1.50'),
            $this->itemLine('Pane', '2.00'),
            new ExtractedLine(ExtractedLineKind::Unclear, 'XXX ???', null, null, new ExtractedNotation),
        ]));

        $this->run_($receipt, $fake);

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::ToReview, $receipt->status);
        $this->assertNull($receipt->failure_reason);
        $this->assertNotNull($receipt->extracted_at);
        $this->assertSame([1, 2, 3], $receipt->lines->pluck('position')->all());
        $this->assertSame(['Latte', 'Pane', ''], $receipt->lines->pluck('description')->all());
        $this->assertSame(
            [ReceiptLineKind::Item, ReceiptLineKind::Item, ReceiptLineKind::Unrecognised],
            $receipt->lines->pluck('kind')->all(),
        );
        $this->assertSame(1, $fake->callCount());
        $this->assertSame(Storage::disk('local')->path($receipt->file_path), $fake->calls[0]['path']);
        $this->assertSame('application/pdf', $fake->calls[0]['mime_type']);
    }

    public function test_ac9_store_date_and_total_are_filled_or_left_empty(): void
    {
        $filled = Receipt::factory()->create();
        $this->run_($filled, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50')], '  Coop   Roma ', '2026-12-05', '1,50')));

        $filled->refresh();
        $this->assertSame('Coop Roma', $filled->store_name);
        $this->assertSame('2026-12-05', $filled->purchase_date->toDateString());
        $this->assertSame('1.50', $filled->printed_total);

        $empty = Receipt::factory()->create();
        $this->run_($empty, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50')], null, null, null)));

        $empty->refresh();
        $this->assertSame(ReceiptStatus::ToReview, $empty->status);
        $this->assertNull($empty->store_name);
        $this->assertNull($empty->purchase_date);
        $this->assertNull($empty->printed_total);
    }

    public function test_ac13_linked_line_without_quantity_is_estimated_from_the_effective_price(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $receipt = Receipt::factory()->for($user)->create();

        // Override (1.50) wins over the Province price (9.00): 3.00 / 1.50 = 2.000 kg.
        $withOverride = $this->productWithProvincePrice($province, '9.0000');
        $this->overridePrice($user, $withOverride, '1.5000');
        // Province price (1.20) wins over Roma (5.00): 3.00 / 1.20 = 2.500 kg.
        $withProvince = $this->productWithProvincePrice($province, '1.2000');
        // Roma price only (1.00): 3.00 / 1.00 = 3.000 kg.
        $roma = Province::query()->where('istat_code', Province::ROMA_ISTAT_CODE)->firstOrFail();
        $withRoma = CatalogProduct::factory()->create();
        ReferencePrice::factory()->inProvince($roma)->create(['catalog_product_id' => $withRoma->id, 'price_avg' => '1.0000', 'price_min' => '1.0000', 'price_max' => '1.0000']);
        // Piece product at 1.00: 2.60 / 1.00 = 2.6 rounds to 3 pieces (minimum 1).
        $piece = $this->productWithProvincePrice($province, '1.0000', CatalogUnit::Piece);

        foreach (['Mele override' => $withOverride, 'Mele provincia' => $withProvince, 'Mele roma' => $withRoma, 'Uova' => $piece] as $printed => $product) {
            $this->rememberLink($user, $printed, $product);
        }

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('Mele override', '3.00'),
            $this->itemLine('Mele provincia', '3.00'),
            $this->itemLine('Mele roma', '3.00'),
            $this->itemLine('Uova', '2.60'),
        ])));

        $lines = $receipt->refresh()->lines->keyBy('description');
        foreach ([['Mele override', '2.000', CatalogUnit::Kg], ['Mele provincia', '2.500', CatalogUnit::Kg], ['Mele roma', '3.000', CatalogUnit::Kg], ['Uova', '3.000', CatalogUnit::Piece]] as [$name, $quantity, $unit]) {
            $this->assertSame(QuantitySource::Estimated, $lines[$name]->quantity_source, $name);
            $this->assertSame($quantity, $lines[$name]->quantity, $name);
            $this->assertSame($unit, $lines[$name]->unit, $name);
        }
        $this->assertSame($withOverride->id, $lines['Mele override']->catalog_product_id);
    }

    public function test_ac13_printed_quantity_is_never_overwritten_by_an_estimate(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $product = $this->productWithProvincePrice($province, '1.0000');
        $this->rememberLink($user, 'Acqua', $product);
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('Acqua', '5.00', new ExtractedNotation(type: 'weighed', weight: '350', weightUnit: 'g')),
        ])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertSame(QuantitySource::Explicit, $line->quantity_source);
        $this->assertSame('0.350', $line->quantity);
        $this->assertSame($product->id, $line->catalog_product_id);
    }

    public function test_ac14_unlinked_or_unavailable_line_has_unknown_quantity(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $receipt = Receipt::factory()->for($user)->create();
        // Unlinked: no remembered link. "Linked but unavailable" is the R13 test below.
        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Sconosciuto', '3.00')])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertNull($line->catalog_product_id);
        $this->assertNull($line->quantity);
        $this->assertNull($line->unit);
        $this->assertSame(QuantitySource::Unknown, $line->quantity_source);
    }

    public function test_ac15_remembered_description_links_the_line(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $product = $this->productWithProvincePrice($province, '1.5000');
        $this->rememberLink($user, 'latte intero', $product);
        $otherUser = User::factory()->create(['province_id' => $province->id]);
        $other = $this->productWithProvincePrice($province, '1.5000');
        $this->rememberLink($otherUser, 'pane', $other);

        $receipt = Receipt::factory()->for($user)->create();
        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('LATTE   Intero', '3.00'),
            $this->itemLine('Pane', '1.00'),
        ])));

        $lines = $receipt->refresh()->lines->keyBy('description');
        $this->assertSame($product->id, $lines['LATTE Intero']->catalog_product_id);
        $this->assertNull($lines['Pane']->catalog_product_id, "another User's remembered link is never applied");
    }

    public function test_r13_remembered_link_to_a_product_no_longer_available_is_ignored(): void
    {
        [$user] = $this->userWithProvinces();
        $hidden = CatalogProduct::factory()->create(); // no Override, no price for the Province or Roma
        $this->rememberLink($user, 'Latte', $hidden);
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '3.00')])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertNull($line->catalog_product_id);
        $this->assertSame(QuantitySource::Unknown, $line->quantity_source);
        $this->assertDatabaseHas('receipt_description_links', ['user_id' => $user->id, 'catalog_product_id' => $hidden->id]);
    }

    public function test_ac20_no_items_found_sets_to_review_without_lines(): void
    {
        $receipt = Receipt::factory()->create();
        $nonItem = new ExtractedLine(ExtractedLineKind::NonItem, 'TOTALE 3,00', null, '3.00', new ExtractedNotation);

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$nonItem], 'Coop', null, '3.00')));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::ToReview, $receipt->status);
        $this->assertNull($receipt->failure_reason);
        $this->assertSame('Coop', $receipt->store_name);
        $this->assertCount(0, $receipt->lines);

        $none = Receipt::factory()->create();
        $this->run_($none, FakeReceiptExtractor::returning($this->extraction([])));
        $this->assertSame(ReceiptStatus::ToReview, $none->refresh()->status);
        $this->assertCount(0, $none->lines);
    }

    public function test_ac21_unreadable_file_sets_failed(): void
    {
        foreach ([$this->extraction([], isReceipt: false), $this->extraction([], legible: false)] as $result) {
            $receipt = Receipt::factory()->create();

            $this->run_($receipt, FakeReceiptExtractor::returning($result));

            $receipt->refresh();
            $this->assertSame(ReceiptStatus::Failed, $receipt->status);
            $this->assertSame(ReceiptFailureReason::Unreadable, $receipt->failure_reason);
            $this->assertNotNull($receipt->extracted_at);
            $this->assertCount(0, $receipt->lines);
        }
    }

    public function test_ac21_permanent_error_sets_failed_and_reports(): void
    {
        Exceptions::fake();
        $receipt = Receipt::factory()->create();

        $this->run_($receipt, FakeReceiptExtractor::throwing(new PermanentExtractionException(ReceiptFailureReason::ExtractionFailed, 'refused')));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Failed, $receipt->status);
        $this->assertSame(ReceiptFailureReason::ExtractionFailed, $receipt->failure_reason);
        $this->assertNotNull($receipt->extracted_at);
        Exceptions::assertReported(PermanentExtractionException::class);

        $unreadable = Receipt::factory()->create();
        $this->run_($unreadable, FakeReceiptExtractor::throwing(new PermanentExtractionException(ReceiptFailureReason::Unreadable)));
        $this->assertSame(ReceiptFailureReason::Unreadable, $unreadable->refresh()->failure_reason);
    }

    public function test_ac21_transient_errors_are_retried_then_fail(): void
    {
        $receipt = Receipt::factory()->create();
        $job = new ExtractReceipt($receipt);
        $this->app->instance(ReceiptExtractor::class, FakeReceiptExtractor::throwing(new TransientExtractionException('overloaded')));

        try {
            $this->app->call([$job, 'handle']);
            $this->fail('A transient error must be rethrown so the queue retries.');
        } catch (TransientExtractionException) {
            // rethrown: the queue retries with backoff
        }

        $this->assertSame(ReceiptStatus::Processing, $receipt->refresh()->status, 'still processing between attempts');

        $job->failed(new TransientExtractionException('overloaded'));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Failed, $receipt->status);
        $this->assertSame(ReceiptFailureReason::ExtractionFailed, $receipt->failure_reason);
    }

    public function test_ac21_unexpected_error_in_failed_hook_sets_extraction_failed(): void
    {
        $receipt = Receipt::factory()->create();

        (new ExtractReceipt($receipt))->failed(new RuntimeException('boom'));

        $this->assertSame(ReceiptFailureReason::ExtractionFailed, $receipt->refresh()->failure_reason);
    }

    public function test_a_receipt_no_longer_processing_is_left_untouched(): void
    {
        foreach ([Receipt::factory()->confirmed(), Receipt::factory()->toReview(), Receipt::factory()->failed(ReceiptFailureReason::Unreadable)] as $factory) {
            $receipt = $factory->create();
            $before = $receipt->fresh()->getAttributes();
            $fake = FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50')], 'Altro'));

            $this->run_($receipt, $fake);
            (new ExtractReceipt($receipt))->failed(new RuntimeException('late failure'));

            $this->assertSame(0, $fake->callCount());
            $this->assertSame($before, $receipt->fresh()->getAttributes());
            $this->assertCount(0, $receipt->lines);
        }
    }

    public function test_a_deleted_account_makes_the_job_a_no_op(): void
    {
        $receipt = Receipt::factory()->create();
        $fake = FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50')]));
        $this->app->instance(ReceiptExtractor::class, $fake);
        $receipt->user->delete();

        ExtractReceipt::dispatch($receipt); // sync queue: unserialising the missing model deletes the job

        $this->assertSame(0, $fake->callCount());
        $this->assertDatabaseMissing('receipts', ['id' => $receipt->id]);
    }

    public function test_out_of_range_model_values_never_fail_the_receipt(): void
    {
        $receipt = Receipt::factory()->create();
        $lines = [
            $this->itemLine('Enorme', '99999999.99'),
            $this->itemLine(str_repeat('a', 300), '1.00'),
            $this->itemLine('Negativo', '-4.00'),
            $this->itemLine('Pacco', '1.00', new ExtractedNotation(type: 'pack', count: 1000, size: '99999999', sizeUnit: 'kg')),
            $this->itemLine('Normale', '2.00'),
        ];

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction($lines, str_repeat('x', 300), '1999-01-01', '100000000.00')));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::ToReview, $receipt->status);
        $this->assertNull($receipt->purchase_date);
        $this->assertNull($receipt->printed_total);
        $this->assertSame(200, mb_strlen((string) $receipt->store_name));
        $this->assertCount(5, $receipt->lines);
        $this->assertSame(ReceiptLineKind::Item, $receipt->lines->firstWhere('description', 'Normale')->kind);
        $this->assertSame(ReceiptLineKind::Unrecognised, $receipt->lines->firstWhere('description', 'Enorme')->kind);
    }
}
