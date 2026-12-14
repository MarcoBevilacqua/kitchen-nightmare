<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Enums\CatalogUnit;
use App\Models\CatalogProduct;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/v1/receipts/{receipt} (v1.receipts.show): the owner's Receipt with its lines.
 */
class ReceiptShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac8_extracted_receipt_shows_one_line_per_item_in_position_order(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->withHeader('Esselunga', '2026-12-05', '5.00')->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 2, 'description' => 'LATTE', 'line_price' => '1.50']);
        ReceiptLine::factory()->for($receipt)->weighed('0.500', '2.00')->create(['position' => 1, 'description' => 'MELE']);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/receipts/{$receipt->public_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $receipt->public_id)
            ->assertJsonPath('data.status', 'to_review')
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.lines.0.description', 'MELE')
            ->assertJsonPath('data.lines.0.quantity', '0.500')
            ->assertJsonPath('data.lines.0.unit', 'kg')
            ->assertJsonPath('data.lines.0.quantity_source', 'explicit')
            ->assertJsonPath('data.lines.0.line_price', '1.00')
            ->assertJsonPath('data.lines.1.description', 'LATTE')
            ->assertJsonStructure(['data' => ['lines' => ['*' => [
                'id', 'position', 'kind', 'is_void_or_return', 'raw_text', 'description', 'quantity', 'unit',
                'quantity_source', 'pack', 'unit_price', 'line_price', 'discount', 'net_price', 'catalog_product',
            ]]]]);
    }

    public function test_ac18_unrecognised_lines_are_left_out_of_the_computed_total(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '3.00']);
        ReceiptLine::factory()->for($receipt)->unrecognised()->create(['position' => 2, 'line_price' => '7.00', 'raw_text' => 'XYZ 7,00']);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/receipts/{$receipt->public_id}")
            ->assertOk()
            ->assertJsonPath('data.computed_total', '3.00')
            ->assertJsonPath('data.items_count', 1)
            ->assertJsonPath('data.lines.1.kind', 'unrecognised')
            ->assertJsonPath('data.lines.1.raw_text', 'XYZ 7,00');
    }

    public function test_ac35_quantity_source_is_returned_for_every_line(): void
    {
        $user = User::factory()->create();
        $product = CatalogProduct::factory()->create(['unit' => CatalogUnit::Kg]);
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->weighed('1.000', '2.00')->create(['position' => 1]);
        ReceiptLine::factory()->for($receipt)->estimated($product, '0.250')->create(['position' => 2]);
        ReceiptLine::factory()->for($receipt)->userEntered('3.000', CatalogUnit::Piece)->create(['position' => 3]);
        ReceiptLine::factory()->for($receipt)->unknownQuantity()->create(['position' => 4]);

        Sanctum::actingAs($user);

        $response = $this->getJson("/api/v1/receipts/{$receipt->public_id}")->assertOk();

        $this->assertSame(
            ['explicit', 'estimated', 'user_entered', 'unknown'],
            collect($response->json('data.lines'))->pluck('quantity_source')->all(),
        );
        $response->assertJsonPath('data.lines.1.catalog_product.id', $product->public_id)
            ->assertJsonPath('data.lines.3.quantity', null);
    }

    public function test_ac44_confirmed_receipt_has_lines_and_file(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->confirmed()->create(['file_mime_type' => 'image/jpeg', 'file_size' => 1234]);
        ReceiptLine::factory()->for($receipt)->create(['position' => 1]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/receipts/{$receipt->public_id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.file', ['available' => true, 'mime_type' => 'image/jpeg', 'size' => 1234]);
    }
}
