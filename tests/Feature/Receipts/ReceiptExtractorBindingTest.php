<?php

namespace Tests\Feature\Receipts;

use Anthropic\Client;
use Anthropic\Core\BaseClient;
use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\Claude\ClaudeReceiptExtractor;
use InvalidArgumentException;
use ReflectionProperty;
use Tests\Fakes\FakeReceiptExtractor;
use Tests\TestCase;

/**
 * Spec 002 R14 replaceability: the container picks the `ReceiptExtractor` from `config('receipts.extractor')` (plan 4b, 3).
 *
 * Assumed: 'claude' binds ClaudeReceiptExtractor; any other configured value that is not a known driver throws
 * InvalidArgumentException on resolution. There is no 'fake' driver in production code (Tests\Fakes is autoload-dev):
 * tests swap the contract with `$this->app->instance(ReceiptExtractor::class, $fake)`, which must win over the config.
 */
class ReceiptExtractorBindingTest extends TestCase
{
    public function test_r14_claude_is_bound_when_configured(): void
    {
        config(['receipts.extractor' => 'claude']);

        $this->assertInstanceOf(ClaudeReceiptExtractor::class, $this->app->make(ReceiptExtractor::class));
    }

    public function test_r14_an_instance_bound_by_a_test_wins_over_the_config(): void
    {
        config(['receipts.extractor' => 'claude']);
        $fake = new FakeReceiptExtractor;
        $this->app->instance(ReceiptExtractor::class, $fake);

        $this->assertSame($fake, $this->app->make(ReceiptExtractor::class));
    }

    public function test_r14_an_unknown_extractor_name_is_refused(): void
    {
        config(['receipts.extractor' => 'does-not-exist']);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(ReceiptExtractor::class);
    }

    public function test_r14_the_sdk_client_uses_the_configured_key_and_timeout(): void
    {
        config(['services.anthropic.key' => 'sk-config-key', 'receipts.claude.timeout_seconds' => 42]);

        $client = $this->app->make(Client::class);

        $this->assertSame('sk-config-key', $client->apiKey);

        $options = (new ReflectionProperty(BaseClient::class, 'options'))->getValue($client);
        $this->assertSame(42.0, (float) $options->timeout);
    }
}
