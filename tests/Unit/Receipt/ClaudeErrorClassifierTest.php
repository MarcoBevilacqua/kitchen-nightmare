<?php

namespace Tests\Unit\Receipt;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Claude\ClaudeErrorClassifier;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Spec 002 plan 4b "Errors" / AC-21. Assumed API: `ClaudeErrorClassifier::classify(Throwable): TransientExtractionException|PermanentExtractionException`
 * returns (does not throw) the exception to throw, with the original as `getPrevious()`.
 */
class ClaudeErrorClassifierTest extends TestCase
{
    private function request(): Request
    {
        return new Request('POST', 'https://api.anthropic.com/v1/messages');
    }

    private function statusError(int $status, string $type): APIStatusException
    {
        $body = json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'boom']], JSON_THROW_ON_ERROR);

        return APIStatusException::from($this->request(), new Response($status, ['content-type' => 'application/json'], $body));
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function transientStatuses(): array
    {
        return [
            'rate limit' => [429, 'rate_limit_error'],
            'overloaded' => [529, 'overloaded_error'],
            'api error 500' => [500, 'api_error'],
            'bad gateway' => [502, 'api_error'],
            'unavailable' => [503, 'api_error'],
            'gateway timeout' => [504, 'timeout_error'],
        ];
    }

    #[DataProvider('transientStatuses')]
    public function test_ac21_rate_limit_overload_and_server_errors_are_transient(int $status, string $type): void
    {
        $original = $this->statusError($status, $type);

        $result = (new ClaudeErrorClassifier)->classify($original);

        $this->assertInstanceOf(TransientExtractionException::class, $result);
        $this->assertSame($original, $result->getPrevious());
    }

    public function test_ac21_timeouts_and_connection_failures_are_transient(): void
    {
        $classifier = new ClaudeErrorClassifier;

        $this->assertInstanceOf(TransientExtractionException::class, $classifier->classify(new APITimeoutException($this->request())));
        $this->assertInstanceOf(TransientExtractionException::class, $classifier->classify(new APIConnectionException($this->request(), message: 'Connection refused')));
    }

    public function test_ac21_invalid_request_is_permanent_unreadable(): void
    {
        $original = $this->statusError(400, 'invalid_request_error');

        $result = (new ClaudeErrorClassifier)->classify($original);

        $this->assertInstanceOf(PermanentExtractionException::class, $result);
        $this->assertSame(ReceiptFailureReason::Unreadable, $result->reason);
        $this->assertSame($original, $result->getPrevious());
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function operatorProblems(): array
    {
        return [
            'authentication' => [401, 'authentication_error'],
            'permission' => [403, 'permission_error'],
            'not found (model)' => [404, 'not_found_error'],
            'request too large' => [413, 'request_too_large'],
            'billing' => [402, 'billing_error'],
            'unknown type' => [418, 'something_new'],
        ];
    }

    #[DataProvider('operatorProblems')]
    public function test_ac21_auth_permission_and_other_errors_are_permanent_extraction_failed(int $status, string $type): void
    {
        $original = $this->statusError($status, $type);

        $result = (new ClaudeErrorClassifier)->classify($original);

        $this->assertInstanceOf(PermanentExtractionException::class, $result);
        $this->assertSame(ReceiptFailureReason::ExtractionFailed, $result->reason);
        $this->assertSame($original, $result->getPrevious());
    }

    public function test_ac21_an_unknown_throwable_is_permanent_extraction_failed(): void
    {
        $original = new RuntimeException('unexpected');

        $result = (new ClaudeErrorClassifier)->classify($original);

        $this->assertInstanceOf(PermanentExtractionException::class, $result);
        $this->assertSame(ReceiptFailureReason::ExtractionFailed, $result->reason);
    }

    public function test_r14_the_exception_message_does_not_leak_the_api_key_or_the_file(): void
    {
        $request = (new Request('POST', 'https://api.anthropic.com/v1/messages', ['x-api-key' => 'sk-secret']))->withBody(Utils::streamFor('BASE64PAYLOAD'));
        $original = APIStatusException::from($request, new Response(500, [], '{"error":{"type":"api_error","message":"x"}}'));

        $result = (new ClaudeErrorClassifier)->classify($original);

        $this->assertInstanceOf(Throwable::class, $result);
        $this->assertStringNotContainsString('sk-secret', $result->getMessage());
        $this->assertStringNotContainsString('BASE64PAYLOAD', $result->getMessage());
    }
}
