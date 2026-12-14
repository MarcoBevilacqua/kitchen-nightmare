<?php

namespace App\Console\Commands;

use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('receipts:extract-smoke {file : Receipt photo or one-page PDF to send to the configured extractor}')]
#[Description('Manual check of the real extraction call (local environment only: it sends the file to a paid external service)')]
class ExtractSmokeCommand extends Command
{
    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('This command only runs in the local environment: it sends the file to an external service.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');
        $mimeType = is_file($file) ? mime_content_type($file) : false;

        if ($mimeType === false) {
            $this->error("Cannot read the file [{$file}].");

            return self::FAILURE;
        }

        try {
            $receipt = app(ReceiptExtractor::class)->extract($file, $mimeType);
        } catch (TransientExtractionException|PermanentExtractionException $e) {
            $this->error(class_basename($e).': '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line((string) json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
