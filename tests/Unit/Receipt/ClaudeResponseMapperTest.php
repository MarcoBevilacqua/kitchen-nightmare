<?php

namespace Tests\Unit\Receipt;

use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Claude\ClaudeResponseMapper;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\ExtractedLineKind;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 plan 4b. Assumed API: `ClaudeResponseMapper::map(?string $stopReason, string $json): ExtractedReceipt`
 * (pure, no constructor arguments). Canned answers in tests/Fixtures/Receipts/claude/*.json.
 */
class ClaudeResponseMapperTest extends TestCase
{
    private function canned(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/Receipts/claude/{$name}.json");
    }

    private function assertFailsWith(ReceiptFailureReason $reason, ?string $stopReason, string $json): void
    {
        try {
            (new ClaudeResponseMapper)->map($stopReason, $json);
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_r14_a_valid_answer_maps_to_the_extracted_receipt(): void
    {
        $receipt = (new ClaudeResponseMapper)->map('end_turn', $this->canned('receipt-valid'));

        $this->assertTrue($receipt->isReceipt);
        $this->assertTrue($receipt->legible);
        $this->assertSame('ESSELUNGA SPA', $receipt->storeName);
        $this->assertSame('2026-12-05', $receipt->purchaseDate);
        $this->assertSame('17.38', $receipt->printedTotal);
        $this->assertCount(7, $receipt->lines);

        $this->assertSame(
            [ExtractedLineKind::NonItem, ExtractedLineKind::Item, ExtractedLineKind::Discount, ExtractedLineKind::Item, ExtractedLineKind::Item, ExtractedLineKind::VoidOrReturn, ExtractedLineKind::Unclear],
            array_map(fn ($line) => $line->kind, $receipt->lines),
        );

        $pack = $receipt->lines[1];
        $this->assertSame('ACQUA NAT 4X660ML 2,64', $pack->rawText);
        $this->assertSame('ACQUA NAT', $pack->description);
        $this->assertSame('2.64', $pack->amount);
        $this->assertSame('pack', $pack->notation->type);
        $this->assertSame(4, $pack->notation->count);
        $this->assertSame('660', $pack->notation->size);
        $this->assertSame('ml', $pack->notation->sizeUnit);

        $this->assertSame('-0.40', $receipt->lines[2]->amount);
        $this->assertNull($receipt->lines[2]->description);

        $weighed = $receipt->lines[3]->notation;
        $this->assertSame('weighed', $weighed->type);
        $this->assertSame('0.350', $weighed->weight);
        $this->assertSame('kg', $weighed->weightUnit);
        $this->assertSame('12.90', $weighed->unitPrice);

        $multi = $receipt->lines[4]->notation;
        $this->assertSame('multi', $multi->type);
        $this->assertSame(2, $multi->count);
        $this->assertSame('1.20', $multi->unitPrice);

        $this->assertSame('none', $receipt->lines[0]->notation->type);
        $this->assertNull($receipt->lines[0]->notation->count);
    }

    public function test_ac8_not_a_receipt_is_mapped_not_failed(): void
    {
        $receipt = (new ClaudeResponseMapper)->map('end_turn', $this->canned('not-a-receipt'));

        $this->assertFalse($receipt->isReceipt);
        $this->assertSame([], $receipt->lines);
    }

    public function test_ac21_refusal_and_max_tokens_are_permanent(): void
    {
        $this->assertFailsWith(ReceiptFailureReason::Unreadable, 'refusal', '');
        $this->assertFailsWith(ReceiptFailureReason::Unreadable, 'refusal', $this->canned('receipt-valid'));
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'max_tokens', $this->canned('receipt-valid'));
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'max_tokens', '{"lines": [');
    }

    public function test_ac21_invalid_json_is_extraction_failed(): void
    {
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', '');
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', 'Sorry, I cannot read this.');
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', '{"is_receipt": true,');
    }

    public function test_ac21_json_that_does_not_match_the_schema_is_extraction_failed(): void
    {
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', '[]');
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', '"text"');
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', $this->canned('missing-lines'));
        $this->assertFailsWith(ReceiptFailureReason::ExtractionFailed, 'end_turn', $this->canned('lines-not-a-list'));
    }

    public function test_ac21_a_missing_stop_reason_is_treated_like_a_normal_end(): void
    {
        $receipt = (new ClaudeResponseMapper)->map(null, $this->canned('receipt-valid'));

        $this->assertCount(7, $receipt->lines);
    }
}
