<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/v1/receipts/{receipt}/file (v1.receipts.file.show): the original upload, streamed from the private disk.
 */
class ReceiptFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac44_owner_gets_the_original_bytes_and_type(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $bytes = (string) file_get_contents(base_path('tests/Fixtures/Receipts/receipt.jpg'));
        Storage::disk('local')->put($receipt->file_path, $bytes);

        Sanctum::actingAs($user);

        $response = $this->get("/api/v1/receipts/{$receipt->public_id}/file");

        $response->assertOk();
        $this->assertSame($bytes, $response->streamedContent());
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertSame(
            'inline; filename="scontrino-'.$receipt->public_id.'.jpg"',
            $response->headers->get('Content-Disposition'),
        );
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_ac44_pdf_is_served_with_its_stored_content_type(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->pdf()->toReview()->create();
        Storage::disk('local')->put($receipt->file_path, (string) file_get_contents(base_path('tests/Fixtures/Receipts/one-page.pdf')));

        Sanctum::actingAs($user);

        $response = $this->get("/api/v1/receipts/{$receipt->public_id}/file")->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringEndsWith('.pdf"', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_ac49_only_the_owner_can_download(): void
    {
        Storage::fake('local');
        $receipt = Receipt::factory()->toReview()->create();
        Storage::disk('local')->put($receipt->file_path, 'secret-bytes');

        Sanctum::actingAs(User::factory()->create());

        $response = $this->get("/api/v1/receipts/{$receipt->public_id}/file");

        $response->assertNotFound();
        $this->assertStringNotContainsString('secret-bytes', $response->getContent() ?: '');
    }

    public function test_ac49_files_are_not_on_a_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        Storage::disk('local')->put($receipt->file_path, 'bytes');

        $this->assertSame('local', config('receipts.disk', 'local'));
        $this->assertFalse(Storage::disk('public')->exists($receipt->file_path));
        $this->assertNotSame(
            realpath(config('filesystems.disks.public.root')) ?: config('filesystems.disks.public.root'),
            realpath(config('filesystems.disks.local.root')) ?: config('filesystems.disks.local.root'),
        );
        $this->assertFalse((bool) config('filesystems.disks.local.url'), 'private disk has no public URL');
    }
}
