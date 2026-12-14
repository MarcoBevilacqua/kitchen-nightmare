<?php

namespace App\Receipts\Extraction\Claude;

use Anthropic\Client;
use Anthropic\Messages\TextBlock;
use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\ExtractedReceipt;
use Throwable;

/**
 * Reads a receipt with the Claude API (plan 4b). Failures leave as the extractor contract's exceptions.
 */
class ClaudeReceiptExtractor implements ReceiptExtractor
{
    public function __construct(
        private readonly Client $client,
        private readonly ReceiptImagePreparer $preparer,
        private readonly ClaudeRequestBuilder $builder,
        private readonly ClaudeResponseMapper $mapper,
        private readonly ClaudeErrorClassifier $classifier,
    ) {}

    public function extract(string $absolutePath, string $mimeType): ExtractedReceipt
    {
        // Preparation errors are already permanent extraction exceptions.
        $prepared = $this->preparer->prepare($absolutePath, $mimeType);

        try {
            // The builder's array is plain data; the SDK's phpdoc wants its own exact array shapes.
            /** @phpstan-ignore argument.type */
            $message = $this->client->messages->create(...$this->builder->build($prepared));

            $text = '';
            foreach ($message->content as $block) {
                if ($block instanceof TextBlock) {
                    $text = $block->text;
                    break;
                }
            }

            return $this->mapper->map($message->stopReason, $text);
        } catch (PermanentExtractionException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw $this->classifier->classify($e);
        }
    }
}
