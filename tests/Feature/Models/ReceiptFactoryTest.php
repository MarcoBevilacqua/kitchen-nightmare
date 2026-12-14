<?php

namespace Tests\Feature\Models;

use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: the `pdf()` and `heic()` states used alone must resolve the default file path (found in A4).
 */
class ReceiptFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_and_heic_states_work_alone(): void
    {
        $pdf = Receipt::factory()->pdf()->create();
        $heic = Receipt::factory()->heic()->create();

        $this->assertSame('application/pdf', $pdf->file_mime_type);
        $this->assertStringEndsWith('.pdf', (string) $pdf->file_path);
        $this->assertSame('image/heic', $heic->file_mime_type);
        $this->assertStringEndsWith('.heic', (string) $heic->file_path);
        $this->assertStringStartsWith("users/{$pdf->user_id}/receipts/", (string) $pdf->file_path);
    }
}
