<?php

namespace Tests\Feature\Jobs;

use App\Actions\Receipts\ApplyExtraction;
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
use App\Models\ReceiptLine;
use App\Models\ReferencePrice;
use App\Models\User;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use App\Receipts\Extraction\ExtractedReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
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
        // The unclear line is the reason for review (R16.2), so the Receipt stays in `to_review` after A11.
        $this->run_($filled, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50'), $this->unclearLine()], '  Coop   Roma ', '2026-12-05', '1,50')));

        $filled->refresh();
        $this->assertSame('Coop Roma', $filled->store_name);
        $this->assertSame('2026-12-05', $filled->purchase_date->toDateString());
        $this->assertSame('1.50', $filled->printed_total);

        $empty = Receipt::factory()->create();
        $this->run_($empty, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Latte', '1.50'), $this->unclearLine()], null, null, null)));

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

    /**
     * A product visible to the User (Province price) whose name is the given text.
     */
    private function namedProduct(Province $province, string $name, string $price = '1.0000', CatalogUnit $unit = CatalogUnit::Kg): CatalogProduct
    {
        $product = $this->productWithProvincePrice($province, $price, $unit);
        $product->forceFill(['name' => $name])->save();

        return $product;
    }

    public function test_ac51_item_line_is_linked_by_text_matching(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $product = $this->namedProduct($province, 'Zucchine Chiare', '2.0000');
        $this->namedProduct($province, 'Latte Intero Fresco');
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('ZUCCHINE CHIARE', '3.00')])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertSame(ReceiptLineKind::Item, $line->kind);
        $this->assertSame($product->id, $line->catalog_product_id);
        $this->assertSame(QuantitySource::Estimated, $line->quantity_source);
        $this->assertSame('1.500', $line->quantity);
        $this->assertSame(CatalogUnit::Kg, $line->unit);
        $this->assertSame('3.00', $line->line_price);
        $this->assertSame('ZUCCHINE CHIARE', $line->description);
    }

    public function test_ac52_remembered_link_wins_over_text_matching(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $remembered = $this->namedProduct($province, 'Mele Rosse');
        $textMatch = $this->namedProduct($province, 'Zucchine Chiare');
        $this->rememberLink($user, 'Zucchine Chiare', $remembered);
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Zucchine Chiare', '3.00')])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertSame($remembered->id, $line->catalog_product_id);
        $this->assertNotSame($textMatch->id, $line->catalog_product_id);
    }

    public function test_ac52_remembered_link_to_an_unavailable_product_falls_back_to_matching(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $hidden = CatalogProduct::factory()->create(['name' => 'Altro Prodotto']); // not visible to the User
        $textMatch = $this->namedProduct($province, 'Zucchine Chiare');
        $this->rememberLink($user, 'Zucchine Chiare', $hidden);
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Zucchine Chiare', '3.00')])));

        $this->assertSame($textMatch->id, $receipt->refresh()->lines->sole()->catalog_product_id);
    }

    public function test_ac53_products_not_visible_are_never_candidates(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $hiddenBetter = CatalogProduct::factory()->create(['name' => 'Pomodori Datterini']); // exact name, not visible
        $visible = $this->namedProduct($province, 'Pomodori Datterini Rossi');
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Pomodori Datterini', '3.00')])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertSame($visible->id, $line->catalog_product_id, 'D8: the best visible product is linked');
        $this->assertNotSame($hiddenBetter->id, $line->catalog_product_id);

        $onlyHidden = Receipt::factory()->for(User::factory()->create(['province_id' => $province->id]))->create();
        CatalogProduct::factory()->create(['name' => 'Peperoni Gialli']);
        $this->run_($onlyHidden, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Peperoni Gialli', '3.00')])));

        $line = $onlyHidden->refresh()->lines->sole();
        $this->assertNull($line->catalog_product_id);
        $this->assertSame(QuantitySource::Unknown, $line->quantity_source);
    }

    public function test_ac53_unit_incompatible_best_match_stays_unlinked(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $this->namedProduct($province, 'Zucchine Chiare', '2.0000', CatalogUnit::Piece);
        $receipt = Receipt::factory()->for($user)->create();

        // 350 g is converted to kg by the normaliser: kg is not the product's unit (piece).
        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('Zucchine Chiare', '3.00', new ExtractedNotation(type: 'weighed', weight: '350', weightUnit: 'g')),
        ])));

        $line = $receipt->refresh()->lines->sole();
        $this->assertNull($line->catalog_product_id);
        $this->assertSame(QuantitySource::Explicit, $line->quantity_source);
        $this->assertSame('0.350', $line->quantity);
        $this->assertSame(CatalogUnit::Kg, $line->unit);
    }

    public function test_ac54_automatically_linked_line_without_quantity_is_estimated(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $product = $this->namedProduct($province, 'Zucchine Chiare', '1.2000');
        $this->overridePrice($user, $product, '1.5000');
        $piece = $this->namedProduct($province, 'Uova Fresche', '1.0000', CatalogUnit::Piece);
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([
            $this->itemLine('Zucchine Chiare', '3.00'),
            $this->itemLine('Uova Fresche', '2.60'),
        ])));

        $lines = $receipt->refresh()->lines->keyBy('description');
        $this->assertSame($product->id, $lines['Zucchine Chiare']->catalog_product_id);
        $this->assertSame(QuantitySource::Estimated, $lines['Zucchine Chiare']->quantity_source);
        $this->assertSame('2.000', $lines['Zucchine Chiare']->quantity, 'the override price is the effective price');
        $this->assertSame(CatalogUnit::Kg, $lines['Zucchine Chiare']->unit);
        $this->assertSame($piece->id, $lines['Uova Fresche']->catalog_product_id);
        $this->assertSame('3.000', $lines['Uova Fresche']->quantity);
        $this->assertSame(CatalogUnit::Piece, $lines['Uova Fresche']->unit);
    }

    public function test_ac56_automatic_links_are_not_remembered(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $product = $this->namedProduct($province, 'Zucchine Chiare');
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction([$this->itemLine('Zucchine Chiare', '3.00')])));

        $this->assertSame($product->id, $receipt->refresh()->lines->sole()->catalog_product_id);
        $this->assertDatabaseCount('receipt_description_links', 0);
    }

    private function unclearLine(): ExtractedLine
    {
        return new ExtractedLine(ExtractedLineKind::Unclear, 'XXX ???', null, null, new ExtractedNotation);
    }

    /**
     * Two items (1.50 + 2.00) whose printed total matches: meets every R16 condition unless the header says otherwise.
     */
    private function confirmable(?string $store = 'Coop Roma', ?string $date = '2026-12-05', ?string $total = '3.50'): ExtractedReceipt
    {
        return $this->extraction([$this->itemLine('Latte', '1.50'), $this->itemLine('Pane', '2.00')], $store, $date, $total);
    }

    public function test_ac57_receipt_meeting_r16_is_confirmed_automatically(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->confirmable()));

        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::Confirmed, $row->status);
        $this->assertNull($row->failure_reason);
        $this->assertNotNull($row->extracted_at);
        $this->assertNotNull($row->confirmed_at);
        $this->assertTrue($row->confirmed_at->equalTo($row->extracted_at), 'confirmed_at equals extracted_at');
        $this->assertSame('Coop Roma', $row->store_name);
        $this->assertSame('2026-12-05', $row->purchase_date->toDateString());
        $this->assertSame('3.50', $row->printed_total);
        $this->assertNull($row->file_deleted_at);
        $this->assertCount(2, $row->lines);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/receipts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $receipt->public_id)
            ->assertJsonPath('data.0.status', 'confirmed');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function r16FailingConditions(): array
    {
        return [
            'unrecognised line' => ['unrecognised'],
            'void line' => ['void'],
            'item with empty description' => ['empty_description'],
            'total mismatch' => ['mismatch'],
            'no item lines' => ['no_items'],
        ];
    }

    #[DataProvider('r16FailingConditions')]
    public function test_ac58_receipt_failing_r16_goes_to_review(string $condition): void
    {
        $receipt = Receipt::factory()->create();
        $extraction = match ($condition) {
            'unrecognised' => $this->extraction([$this->itemLine('Latte', '1.50'), $this->unclearLine()], 'Coop Roma', '2026-12-05', '1.50'),
            'void' => $this->extraction([$this->itemLine('Latte', '1.50'), new ExtractedLine(ExtractedLineKind::VoidOrReturn, 'STORNO PANE -2,00', 'STORNO PANE', '-2.00', new ExtractedNotation)], 'Coop Roma', '2026-12-05', '1.50'),
            'empty_description' => $this->extraction([$this->itemLine('Latte', '1.50'), $this->itemLine('', '2.00')], 'Coop Roma', '2026-12-05', '3.50'),
            'mismatch' => $this->confirmable(total: '3.52'),
            'no_items' => $this->extraction([], 'Coop Roma', '2026-12-05', null),
        };

        $this->run_($receipt, FakeReceiptExtractor::returning($extraction));

        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::ToReview, $row->status, $condition);
        $this->assertNull($row->confirmed_at, $condition);
        $this->assertNotNull($row->extracted_at, $condition);
    }

    public function test_ac58_possible_duplicate_goes_to_review(): void
    {
        $user = User::factory()->create();
        Receipt::factory()->for($user)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50')->create();
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->confirmable()));

        $this->assertSame(ReceiptStatus::ToReview, $receipt->refresh()->status);
        $this->assertNull($receipt->confirmed_at);
    }

    public function test_r16_unlinked_items_do_not_block_automatic_confirmation(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $this->namedProduct($province, 'Zucchine Chiare');
        $receipt = Receipt::factory()->for($user)->create();

        $this->run_($receipt, FakeReceiptExtractor::returning($this->extraction(
            [$this->itemLine('Articolo Misterioso', '1.50'), $this->itemLine('Altra Cosa Strana', '2.00')],
            'Coop Roma', '2026-12-05', '3.50',
        )));

        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::Confirmed, $row->status);
        $this->assertSame([null, null], $row->lines->pluck('catalog_product_id')->all());
        $this->assertSame([QuantitySource::Unknown, QuantitySource::Unknown], $row->lines->pluck('quantity_source')->all());
    }

    public function test_ac60_automatically_confirmed_receipt_is_read_only_and_listed(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->create();
        $this->run_($receipt, FakeReceiptExtractor::returning($this->confirmable()));
        $line = $receipt->refresh()->lines->first();
        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/receipts/{$receipt->public_id}/lines/{$line->public_id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'receipt_not_editable');
        $this->postJson("/api/v1/receipts/{$receipt->public_id}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('code', 'receipt_not_editable');

        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id]);
        $this->assertCount(2, $receipt->lines()->get());
        $this->assertTrue(Receipt::query()->findOrFail($receipt->id)->confirmed_at->equalTo($receipt->extracted_at));
        $this->getJson('/api/v1/receipts')->assertOk()->assertJsonPath('data.0.status', 'confirmed');
        $this->getJson("/api/v1/receipts/{$receipt->public_id}")->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonCount(2, 'data.lines');
    }

    public function test_ac61_extraction_finishing_twice_confirms_once(): void
    {
        $receipt = Receipt::factory()->create();
        $this->run_($receipt, FakeReceiptExtractor::returning($this->confirmable()));
        $first = Receipt::query()->findOrFail($receipt->id);
        $lineIds = $first->lines->pluck('id')->all();

        // The same result applied again (a duplicated delivery): nothing is written.
        app(ApplyExtraction::class)($receipt, $this->confirmable());
        // The job run again after confirmation: the provider is not called.
        $again = FakeReceiptExtractor::returning($this->confirmable());
        $this->run_($receipt, $again);

        $second = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::Confirmed, $second->status);
        $this->assertSame(0, $again->callCount());
        $this->assertTrue($first->confirmed_at->equalTo($second->confirmed_at), 'confirmed_at unchanged');
        $this->assertTrue($first->extracted_at->equalTo($second->extracted_at), 'extracted_at unchanged');
        $this->assertSame($lineIds, $second->lines->pluck('id')->all(), 'lines not duplicated');
    }

    public function test_ac62_no_items_is_not_confirmed_automatically(): void
    {
        $nonItem = new ExtractedLine(ExtractedLineKind::NonItem, 'TOTALE', null, '3.00', new ExtractedNotation);
        $cases = [
            'zero lines' => $this->extraction([], 'Coop Roma', '2026-12-05', null),
            'only unrecognised lines' => $this->extraction([$this->unclearLine(), $this->unclearLine()], 'Coop Roma', '2026-12-05', null),
            'only non-item lines' => $this->extraction([$nonItem], 'Coop Roma', '2026-12-05', null),
        ];

        foreach ($cases as $name => $extraction) {
            $receipt = Receipt::factory()->create();

            $this->run_($receipt, FakeReceiptExtractor::returning($extraction));

            $row = Receipt::query()->findOrFail($receipt->id);
            $this->assertSame(ReceiptStatus::ToReview, $row->status, $name);
            $this->assertNull($row->confirmed_at, $name);
        }
    }

    public function test_ac63_possible_duplicate_is_not_confirmed_automatically(): void
    {
        $cases = [
            'other to_review, store in another case' => [fn (User $u) => Receipt::factory()->for($u)->toReview()->withHeader('COOP roma', '2026-12-05', '3.50'), $this->confirmable(), ReceiptStatus::ToReview],
            'other confirmed' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(), ReceiptStatus::ToReview],
            'other failed' => [fn (User $u) => Receipt::factory()->for($u)->failed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(), ReceiptStatus::Confirmed],
            'different date' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-04', '3.50'), $this->confirmable(), ReceiptStatus::Confirmed],
            'different store' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Conad', '2026-12-05', '3.50'), $this->confirmable(), ReceiptStatus::Confirmed],
            'different total' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.60'), $this->confirmable(), ReceiptStatus::Confirmed],
            'this receipt has no store' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(store: null), ReceiptStatus::Confirmed],
            'this receipt has no date' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(date: null), ReceiptStatus::Confirmed],
            'this receipt has no total' => [fn (User $u) => Receipt::factory()->for($u)->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(total: null), ReceiptStatus::Confirmed],
            "another user's receipt" => [fn (User $u) => Receipt::factory()->confirmed()->withHeader('Coop Roma', '2026-12-05', '3.50'), $this->confirmable(), ReceiptStatus::Confirmed],
        ];

        foreach ($cases as $name => [$other, $extraction, $expected]) {
            $user = User::factory()->create();
            $other($user)->create();
            $receipt = Receipt::factory()->for($user)->create();

            $this->run_($receipt, FakeReceiptExtractor::returning($extraction));

            $this->assertSame($expected, Receipt::query()->findOrFail($receipt->id)->status, $name);
        }
    }

    public function test_ac63_duplicate_check_runs_under_the_per_user_lock(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->create();

        DB::enableQueryLog();
        $this->run_($receipt, FakeReceiptExtractor::returning($this->confirmable()));
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        $lockAt = $queries->search(fn (array $q): bool => str_contains(strtolower($q['query']), 'pg_advisory_xact_lock'));
        $duplicateAt = $queries->search(fn (array $q): bool => str_starts_with(strtolower($q['query']), 'select')
            && str_contains(strtolower($q['query']), 'from "receipts"')
            && str_contains(strtolower($q['query']), 'lower('));

        $this->assertNotFalse($lockAt, 'the per-User advisory lock is taken');
        $this->assertNotFalse($duplicateAt, 'the duplicate query runs');
        $this->assertLessThan($duplicateAt, $lockAt, 'the lock comes before the duplicate query');
        $this->assertContains((string) $user->id, array_map('strval', $queries[$lockAt]['bindings']), 'the lock is per User');
    }

    public function test_ac64_total_mismatch_is_not_confirmed_automatically(): void
    {
        $discount = new ExtractedLine(ExtractedLineKind::Discount, 'SCONTO -1,00', null, '-1.00', new ExtractedNotation);
        $withDiscount = fn (?string $total): ExtractedReceipt => $this->extraction([$this->itemLine('Latte', '3.00'), $discount], 'Coop Roma', '2026-12-05', $total);
        $cases = [
            'difference 0.02 above' => [$this->confirmable(total: '3.52'), ReceiptStatus::ToReview],
            'difference 0.02 below' => [$this->confirmable(total: '3.48'), ReceiptStatus::ToReview],
            'difference exactly 0.01 above' => [$this->confirmable(total: '3.51'), ReceiptStatus::Confirmed],
            'difference exactly 0.01 below' => [$this->confirmable(total: '3.49'), ReceiptStatus::Confirmed],
            'total not read' => [$this->confirmable(total: null), ReceiptStatus::Confirmed],
            'discount counted net, equal' => [$withDiscount('2.00'), ReceiptStatus::Confirmed],
            'discount ignored by the printed total' => [$withDiscount('3.00'), ReceiptStatus::ToReview],
        ];

        foreach ($cases as $name => [$extraction, $expected]) {
            $receipt = Receipt::factory()->create();

            $this->run_($receipt, FakeReceiptExtractor::returning($extraction));

            $this->assertSame($expected, Receipt::query()->findOrFail($receipt->id)->status, $name);
        }
    }

    public function test_ac68_receipt_already_to_review_is_never_confirmed_automatically(): void
    {
        $receipt = Receipt::factory()->toReview()->withHeader('Coop Roma', '2026-12-05', '3.50')->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '1.50']);
        ReceiptLine::factory()->for($receipt)->create(['position' => 2, 'line_price' => '2.00']);
        $before = $receipt->fresh()->getAttributes();
        $fake = FakeReceiptExtractor::returning($this->confirmable());

        $this->run_($receipt, $fake);
        app(ApplyExtraction::class)($receipt, $this->confirmable());

        $this->assertSame(0, $fake->callCount());
        $this->assertSame($before, $receipt->fresh()->getAttributes());
        $this->assertNull($receipt->fresh()->confirmed_at);
        $this->assertCount(2, $receipt->lines()->get());
    }

    public function test_ac69_unrecognised_and_void_lines_are_never_linked(): void
    {
        [$user, $province] = $this->userWithProvinces();
        $remembered = $this->namedProduct($province, 'Mele Rosse');
        $this->namedProduct($province, 'Coca Cola Zero');
        $this->rememberLink($user, 'STORNO COCA COLA', $remembered);
        $this->rememberLink($user, 'Mele Rosse', $remembered);
        $receipt = Receipt::factory()->for($user)->create();
        $fake = FakeReceiptExtractor::returning($this->extraction([
            new ExtractedLine(ExtractedLineKind::VoidOrReturn, 'STORNO COCA COLA -1,50', 'STORNO COCA COLA', '-1.50', new ExtractedNotation),
            $this->itemLine('Mele Rosse', '-4.00'), // invalid price: becomes an unrecognised line that keeps the description
            new ExtractedLine(ExtractedLineKind::Unclear, 'COCA COLA ZERO', 'Coca Cola Zero', null, new ExtractedNotation),
        ]));

        $this->run_($receipt, $fake);

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::ToReview, $receipt->status);
        $this->assertSame(1, $fake->callCount());
        $this->assertCount(3, $receipt->lines);
        foreach ($receipt->lines as $line) {
            $this->assertSame(ReceiptLineKind::Unrecognised, $line->kind);
            $this->assertNull($line->catalog_product_id);
            $this->assertNull($line->quantity);
            $this->assertSame(QuantitySource::Unknown, $line->quantity_source);
        }
        $this->assertTrue($receipt->lines->first()->is_void_or_return);
    }
}
