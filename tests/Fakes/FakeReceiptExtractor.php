<?php

namespace Tests\Fakes;

use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\ExtractedReceipt;
use Throwable;

/**
 * Test double for the extraction provider: returns a canned result or throws, and records every call.
 */
class FakeReceiptExtractor implements ReceiptExtractor
{
    /**
     * @var list<array{path: string, mime_type: string}>
     */
    public array $calls = [];

    public function __construct(private ExtractedReceipt|Throwable|null $outcome = null) {}

    public static function returning(ExtractedReceipt $result): self
    {
        return new self($result);
    }

    public static function throwing(Throwable $exception): self
    {
        return new self($exception);
    }

    public function extract(string $absolutePath, string $mimeType): ExtractedReceipt
    {
        $this->calls[] = ['path' => $absolutePath, 'mime_type' => $mimeType];

        if ($this->outcome instanceof Throwable) {
            throw $this->outcome;
        }

        return $this->outcome ?? new ExtractedReceipt(isReceipt: true, legible: true, storeName: null, purchaseDate: null, printedTotal: null, lines: []);
    }

    public function callCount(): int
    {
        return count($this->calls);
    }
}
