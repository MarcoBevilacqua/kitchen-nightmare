<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Enums\ReceiptStatus;
use App\Jobs\ExtractReceipt;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesReceiptFixtures;
use Tests\TestCase;

/**
 * Spec 002, AC-1 to AC-5 on `POST /api/v1/receipts` (plan sections 3, 4 and 6).
 */
class ReceiptUploadTest extends TestCase
{
    use RefreshDatabase;
    use UsesReceiptFixtures;

    private const URL = '/api/v1/receipts';

    private const FORMAT_MESSAGE = 'Formato non supportato. Formati accettati: JPG, PNG, WebP, PDF.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
    }

    private function upload(User $user, UploadedFile $file): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson(self::URL, ['file' => $file]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function acceptedFormats(): array
    {
        return [
            'jpg' => ['receipt.jpg', 'image/jpeg', 'jpg'],
            'png' => ['receipt.png', 'image/png', 'png'],
            'webp' => ['receipt.webp', 'image/webp', 'webp'],
            'one-page pdf' => ['one-page.pdf', 'application/pdf', 'pdf'],
        ];
    }

    #[DataProvider('acceptedFormats')]
    public function test_ac1_accepted_formats_create_a_processing_receipt_and_queue_extraction(string $fixture, string $mime, string $extension): void
    {
        $user = $this->consentedUser();
        $size = (int) filesize(base_path("tests/Fixtures/Receipts/{$fixture}"));

        $response = $this->upload($user, $this->fixtureUpload($fixture));

        $response->assertCreated()
            ->assertJsonStructure(['data' => [
                'id', 'status', 'failure_reason', 'store_name', 'purchase_date', 'printed_total', 'computed_total',
                'items_count', 'uploaded_at', 'confirmed_at', 'file' => ['available', 'mime_type', 'size'], 'lines',
            ]])
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.failure_reason', null)
            ->assertJsonPath('data.store_name', null)
            ->assertJsonPath('data.purchase_date', null)
            ->assertJsonPath('data.printed_total', null)
            ->assertJsonPath('data.computed_total', '0.00')
            ->assertJsonPath('data.items_count', 0)
            ->assertJsonPath('data.confirmed_at', null)
            ->assertJsonPath('data.file', ['available' => true, 'mime_type' => $mime, 'size' => $size])
            ->assertJsonPath('data.lines', []);

        $receipt = Receipt::query()->where('user_id', $user->id)->sole();
        $this->assertSame($receipt->public_id, $response->json('data.id'));
        $this->assertSame(ReceiptStatus::Processing, $receipt->status);
        $this->assertSame($mime, $receipt->file_mime_type);
        $this->assertSame($size, $receipt->file_size);
        $this->assertSame("users/{$user->id}/receipts/{$receipt->public_id}.{$extension}", $receipt->file_path);
        Storage::disk('local')->assertExists($receipt->file_path);
        $this->assertSame($size, Storage::disk('local')->size($receipt->file_path));

        Queue::assertPushed(ExtractReceipt::class, 1);
        Queue::assertPushed(ExtractReceipt::class, fn (ExtractReceipt $job): bool => $job->receipt->is($receipt));
    }

    /**
     * HEIC is out of the MVP (spec 002 R8, task P11).
     *
     * @return array<string, array{string, string|null}>
     */
    public static function heicFormats(): array
    {
        return [
            'heic' => ['receipt.heic', null],
            'heif' => ['receipt.heic', 'receipt.heif'],
            'heic-sequence' => ['heic-sequence.heic', null],
            'heif-sequence' => ['heif-sequence.heif', null],
        ];
    }

    #[DataProvider('heicFormats')]
    public function test_ac2_heic_and_heif_are_rejected_in_the_mvp(string $fixture, ?string $asName): void
    {
        $this->upload($this->consentedUser(), $this->fixtureUpload($fixture, $asName))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', [self::FORMAT_MESSAGE]);

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function rejectedFormats(): array
    {
        return [
            'gif' => ['receipt.gif', null],
            'text file' => ['not-a-receipt.txt', null],
            'text named .jpg' => ['text-named.jpg', null],
            'text sent as a pdf' => ['not-a-receipt.txt', 'receipt.pdf'],
        ];
    }

    #[DataProvider('rejectedFormats')]
    public function test_ac2_other_formats_are_rejected_listing_the_accepted_ones(string $fixture, ?string $asName): void
    {
        $user = $this->consentedUser();

        $this->upload($user, $this->fixtureUpload($fixture, $asName))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', [self::FORMAT_MESSAGE]);

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_ac2_a_pdf_that_cannot_be_read_is_an_unsupported_format(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rcpt');
        file_put_contents($path, "%PDF-1.4\nthis is not really a pdf\n%%EOF\n");

        $this->upload($this->consentedUser(), new UploadedFile($path, 'broken.pdf', null, null, true))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', [self::FORMAT_MESSAGE]);

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ac3_files_over_5_mb_are_rejected(): void
    {
        $user = $this->consentedUser();

        $this->upload($user, $this->jpegOfSize(5 * 1024 * 1024))
            ->assertCreated()
            ->assertJsonPath('data.file.size', 5 * 1024 * 1024);

        $this->upload($user, $this->jpegOfSize(5 * 1024 * 1024 + 1024))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', ['Il file supera il limite di 5 MB.']);

        $this->assertSame(1, Receipt::query()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_ac4_multi_page_pdf_is_rejected(): void
    {
        $this->upload($this->consentedUser(), $this->fixtureUpload('two-pages.pdf'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', ['Sono accettati solo PDF di una pagina.']);

        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_ac5_missing_file_is_required(): void
    {
        Sanctum::actingAs($this->consentedUser());

        $this->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', ['Seleziona un file.']);

        $this->postJson(self::URL, ['file' => 'not a file'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, Receipt::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_upload_over_the_limiter_gets_429(): void
    {
        $user = $this->consentedUser();

        for ($i = 0; $i < 20; $i++) {
            $this->upload($user, $this->fixtureUpload('receipt.jpg'))->assertCreated();
        }

        $this->upload($user, $this->fixtureUpload('receipt.jpg'))->assertTooManyRequests();
        $this->assertSame(20, Receipt::query()->count());

        $this->upload($this->consentedUser(), $this->fixtureUpload('receipt.jpg'))->assertCreated();
    }
}
