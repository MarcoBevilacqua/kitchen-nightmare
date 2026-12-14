<?php

namespace App\Jobs;

use App\Actions\Receipts\ApplyExtraction;
use App\Actions\Receipts\FailExtraction;
use App\Contracts\ReceiptExtractor;
use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads the uploaded file of a Receipt and fills it in (AC-8, AC-21). No transaction is open during the provider call.
 */
class ExtractReceipt implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** Below the queue's `retry_after` (90). */
    public int $timeout = 80;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Receipt $receipt) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(ReceiptExtractor $extractor, ApplyExtraction $apply, FailExtraction $fail): void
    {
        if ($this->receipt->status !== ReceiptStatus::Processing || $this->receipt->file_path === null) {
            return;
        }

        try {
            $extracted = $extractor->extract(
                Storage::disk('local')->path($this->receipt->file_path),
                $this->receipt->file_mime_type,
            );
        } catch (PermanentExtractionException $e) {
            report($e);
            $fail($this->receipt, $e->reason);

            return;
        }

        $apply($this->receipt, $extracted);
    }

    public function failed(Throwable $exception): void
    {
        app(FailExtraction::class)($this->receipt, ReceiptFailureReason::ExtractionFailed);
    }
}
