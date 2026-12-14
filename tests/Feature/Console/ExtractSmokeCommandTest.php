<?php

namespace Tests\Feature\Console;

use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\ExtractedReceipt;
use Illuminate\Support\Facades\Artisan;
use Tests\Fakes\FakeReceiptExtractor;
use Tests\TestCase;

/**
 * Spec 002 plan 4b: `receipts:extract-smoke {file}` is the manual check of the real Claude call. It runs only in the
 * local environment (it sends a file to a paid external service) and never touches the network in tests.
 *
 * Assumed: it resolves ReceiptExtractor from the container, guesses the mime type from the file content, prints the
 * extracted receipt, and returns a non-zero exit code when refused or when the file is missing.
 */
class ExtractSmokeCommandTest extends TestCase
{
    private function fixture(string $name): string
    {
        return base_path("tests/Fixtures/Receipts/{$name}");
    }

    private function environment(string $name): void
    {
        $this->app->detectEnvironment(fn () => $name);
    }

    public function test_r14_it_refuses_to_run_outside_the_local_environment(): void
    {
        $fake = new FakeReceiptExtractor;
        $this->app->instance(ReceiptExtractor::class, $fake);

        foreach (['production', 'testing', 'staging'] as $environment) {
            $this->environment($environment);

            $exit = Artisan::call('receipts:extract-smoke', ['file' => $this->fixture('receipt.jpg')]);

            $this->assertNotSame(0, $exit, $environment);
            $this->assertStringContainsString('local', Artisan::output(), $environment);
        }

        $this->assertSame(0, $fake->callCount(), 'nothing may be sent outside local');
    }

    public function test_r14_in_local_it_sends_the_file_with_its_detected_type_and_prints_the_result(): void
    {
        $this->environment('local');
        $fake = FakeReceiptExtractor::returning($this->extractionFor('ESSELUNGA SPA'));
        $this->app->instance(ReceiptExtractor::class, $fake);

        $exit = Artisan::call('receipts:extract-smoke', ['file' => $this->fixture('receipt.png')]);

        $this->assertSame(0, $exit);
        $this->assertSame(1, $fake->callCount());
        $this->assertSame('image/png', $fake->calls[0]['mime_type']);
        $this->assertSame($this->fixture('receipt.png'), $fake->calls[0]['path']);
        $this->assertStringContainsString('ESSELUNGA SPA', Artisan::output());
    }

    public function test_r14_a_missing_file_fails_without_calling_the_extractor(): void
    {
        $this->environment('local');
        $fake = new FakeReceiptExtractor;
        $this->app->instance(ReceiptExtractor::class, $fake);

        $exit = Artisan::call('receipts:extract-smoke', ['file' => $this->fixture('nope.jpg')]);

        $this->assertNotSame(0, $exit);
        $this->assertSame(0, $fake->callCount());
    }

    private function extractionFor(string $store): ExtractedReceipt
    {
        return new ExtractedReceipt(true, true, $store, '2026-12-05', '1.00', []);
    }
}
