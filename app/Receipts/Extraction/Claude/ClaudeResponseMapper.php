<?php

namespace App\Receipts\Extraction\Claude;

use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use App\Receipts\Extraction\ExtractedReceipt;
use JsonException;

/**
 * Turns Claude's answer into an `ExtractedReceipt`. Only a wrong top-level shape fails the receipt; a bad line
 * degrades to `unclear` and the normaliser handles the rest.
 */
class ClaudeResponseMapper
{
    public function map(?string $stopReason, string $json): ExtractedReceipt
    {
        if ($stopReason === 'refusal') {
            throw new PermanentExtractionException(ReceiptFailureReason::Unreadable, 'The model refused to read the file.');
        }

        if ($stopReason === 'max_tokens') {
            throw new PermanentExtractionException(ReceiptFailureReason::ExtractionFailed, 'The answer was cut off.');
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw $this->invalid('The answer is not valid JSON.', $e);
        }

        if (! is_array($data) || array_is_list($data) || ! is_bool($data['is_receipt'] ?? null) || ! is_bool($data['legible'] ?? null)
            || ! is_array($data['lines'] ?? null) || ! array_is_list($data['lines'])) {
            throw $this->invalid('The answer does not match the expected shape.');
        }

        return new ExtractedReceipt(
            isReceipt: $data['is_receipt'],
            legible: $data['legible'],
            storeName: $this->string($data['store_name'] ?? null),
            purchaseDate: $this->string($data['purchase_date'] ?? null),
            printedTotal: $this->string($data['printed_total'] ?? null),
            lines: array_map($this->line(...), $data['lines']),
        );
    }

    private function line(mixed $line): ExtractedLine
    {
        if (! is_array($line)) {
            return new ExtractedLine(ExtractedLineKind::Unclear, '', null, null, new ExtractedNotation);
        }

        $notation = is_array($line['notation'] ?? null) ? $line['notation'] : [];

        return new ExtractedLine(
            kind: is_string($line['kind'] ?? null) ? (ExtractedLineKind::tryFrom($line['kind']) ?? ExtractedLineKind::Unclear) : ExtractedLineKind::Unclear,
            rawText: $this->string($line['raw_text'] ?? null) ?? '',
            description: $this->string($line['description'] ?? null),
            amount: $this->string($line['amount'] ?? null),
            notation: new ExtractedNotation(
                type: $this->string($notation['type'] ?? null) ?? 'none',
                count: is_int($notation['count'] ?? null) ? $notation['count'] : null,
                size: $this->string($notation['size'] ?? null),
                sizeUnit: $this->string($notation['size_unit'] ?? null),
                unitPrice: $this->string($notation['unit_price'] ?? null),
                weight: $this->string($notation['weight'] ?? null),
                weightUnit: $this->string($notation['weight_unit'] ?? null),
            ),
        );
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function invalid(string $message, ?JsonException $previous = null): PermanentExtractionException
    {
        return new PermanentExtractionException(ReceiptFailureReason::ExtractionFailed, $message, $previous);
    }
}
