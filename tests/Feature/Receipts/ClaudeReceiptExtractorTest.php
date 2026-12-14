<?php

namespace Tests\Feature\Receipts;

use Anthropic\Client;
use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Claude\ClaudeReceiptExtractor;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use App\Receipts\Extraction\ExtractedLineKind;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

/**
 * Spec 002 plan 4b: `ClaudeReceiptExtractor` end to end through a Guzzle MockHandler passed as the SDK transporter
 * (`new Anthropic\Client(apiKey: ..., requestOptions: ['transporter' => $guzzle, 'maxRetries' => 0])`). Never the network.
 *
 * Assumed: resolved with `app()->make(ClaudeReceiptExtractor::class, ['client' => $client])`; the other constructor
 * arguments (preparer, builder, mapper, classifier) are resolved by the container. `extract()` does not call report():
 * the job already reports every PermanentExtractionException.
 */
class ClaudeReceiptExtractorTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $history = [];

    private function extractor(MockHandler $mock): ClaudeReceiptExtractor
    {
        $this->history = [];
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        $client = new Client(
            apiKey: 'sk-test-key',
            baseUrl: 'https://anthropic.test',
            requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack, 'http_errors' => false]), 'maxRetries' => 0],
        );

        return $this->app->make(ClaudeReceiptExtractor::class, ['client' => $client]);
    }

    private function fixture(string $name): string
    {
        return base_path("tests/Fixtures/Receipts/{$name}");
    }

    private function messageResponse(string $text, string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['content-type' => 'application/json'], json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 20],
        ], JSON_THROW_ON_ERROR));
    }

    private function errorResponse(int $status, string $type): Response
    {
        return new Response($status, ['content-type' => 'application/json'], json_encode([
            'type' => 'error', 'error' => ['type' => $type, 'message' => 'boom'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function sentBody(): array
    {
        $this->assertCount(1, $this->history, 'exactly one HTTP request');

        return json_decode((string) $this->history[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_r14_a_photo_is_read_into_an_extracted_receipt(): void
    {
        $canned = (string) file_get_contents($this->fixture('claude/receipt-valid.json'));
        $extractor = $this->extractor(new MockHandler([$this->messageResponse($canned)]));

        $receipt = $extractor->extract($this->fixture('receipt.png'), 'image/png');

        $this->assertSame('ESSELUNGA SPA', $receipt->storeName);
        $this->assertCount(7, $receipt->lines);
        $this->assertSame(ExtractedLineKind::Discount, $receipt->lines[2]->kind);
    }

    public function test_r14_the_request_sent_has_only_the_jpeg_and_the_fixed_instructions(): void
    {
        config(['receipts.claude.model' => 'claude-test-model', 'receipts.claude.effort' => 'low', 'receipts.claude.max_tokens' => 4321]);
        $extractor = $this->extractor(new MockHandler([$this->messageResponse('{}')]));

        try {
            $extractor->extract($this->fixture('receipt.png'), 'image/png');
        } catch (PermanentExtractionException) {
            // `{}` does not match the schema; only the request matters here.
        }

        $request = $this->history[0]['request'];
        $body = $this->sentBody();

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        $this->assertSame('claude-test-model', $body['model']);
        $this->assertSame(4321, $body['max_tokens']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertIsArray($body['output_config']['format']['schema']);

        foreach (['thinking', 'system', 'metadata', 'tools', 'tool_choice'] as $key) {
            $this->assertArrayNotHasKey($key, $body);
        }

        $this->assertCount(1, $body['messages']);
        $this->assertSame('user', $body['messages'][0]['role']);
        [$file, $text] = $body['messages'][0]['content'];
        $this->assertSame('image', $file['type']);
        $this->assertSame('image/jpeg', $file['source']['media_type'], 'PNG is re-encoded to JPEG before sending');
        $this->assertStringStartsWith("\xFF\xD8", (string) base64_decode($file['source']['data'], true));
        $this->assertStringNotContainsString("\n", $file['source']['data']);
        $this->assertSame((string) file_get_contents(resource_path('receipts/extraction-instructions.txt')), $text['text']);
    }

    public function test_r14_a_pdf_is_sent_as_a_document_with_the_original_bytes(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->messageResponse('{}')]));

        try {
            $extractor->extract($this->fixture('one-page.pdf'), 'application/pdf');
        } catch (PermanentExtractionException) {
            //
        }

        $file = $this->sentBody()['messages'][0]['content'][0];

        $this->assertSame('document', $file['type']);
        $this->assertSame('application/pdf', $file['source']['media_type']);
        $this->assertSame(file_get_contents($this->fixture('one-page.pdf')), base64_decode($file['source']['data'], true));
    }

    public function test_ac21_rate_limit_and_overload_are_transient(): void
    {
        foreach ([[429, 'rate_limit_error'], [529, 'overloaded_error'], [500, 'api_error']] as [$status, $type]) {
            $extractor = $this->extractor(new MockHandler([$this->errorResponse($status, $type)]));

            try {
                $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
                $this->fail("{$status} should be transient");
            } catch (TransientExtractionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ac21_a_connection_failure_is_transient(): void
    {
        $extractor = $this->extractor(new MockHandler([
            new ConnectException('Connection refused', new Request('POST', 'https://anthropic.test/v1/messages')),
        ]));

        $this->expectException(TransientExtractionException::class);

        $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
    }

    public function test_ac21_an_invalid_request_is_permanent_unreadable(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->errorResponse(400, 'invalid_request_error')]));

        try {
            $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::Unreadable, $e->reason);
        }
    }

    public function test_ac21_an_authentication_error_is_permanent_extraction_failed(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->errorResponse(401, 'authentication_error')]));

        try {
            $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::ExtractionFailed, $e->reason);
        }
    }

    public function test_ac21_a_refusal_is_permanent_unreadable(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->messageResponse('', 'refusal')]));

        try {
            $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::Unreadable, $e->reason);
        }
    }

    public function test_ac21_truncated_output_is_permanent_extraction_failed(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->messageResponse('{"is_receipt": true, "lines": [', 'max_tokens')]));

        try {
            $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::ExtractionFailed, $e->reason);
        }
    }

    public function test_ac21_a_non_json_answer_is_permanent_extraction_failed(): void
    {
        $extractor = $this->extractor(new MockHandler([$this->messageResponse('I could not read this receipt.')]));

        try {
            $extractor->extract($this->fixture('receipt.jpg'), 'image/jpeg');
            $this->fail('Expected PermanentExtractionException');
        } catch (PermanentExtractionException $e) {
            $this->assertSame(ReceiptFailureReason::ExtractionFailed, $e->reason);
        }
    }
}
