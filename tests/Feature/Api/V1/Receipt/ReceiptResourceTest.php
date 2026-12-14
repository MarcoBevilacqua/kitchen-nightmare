<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Enums\CatalogUnit;
use App\Enums\PackSizeUnit;
use App\Http\Resources\Api\V1\ReceiptResource;
use App\Models\CatalogProduct;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Plan section 4: the full JSON shapes of `ReceiptResource` and `ReceiptLineResource`.
 */
class ReceiptResourceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function render(Receipt $receipt, bool $withLines = true): array
    {
        $query = Receipt::query()->forListing()->whereKey($receipt->id);
        if ($withLines) {
            $query->with('lines.catalogProduct');
        }

        /** @var array{data: array<string, mixed>} $json */
        $json = (new ReceiptResource($query->firstOrFail()))->response(Request::create('/'))->getData(true);

        return $json['data'];
    }

    public function test_receipt_shape_with_lines_in_position_order(): void
    {
        $product = CatalogProduct::factory()->create(['name' => 'Coca Cola', 'unit' => CatalogUnit::L]);
        $receipt = Receipt::factory()->toReview()->withHeader('Esselunga', '2026-12-05', '8.60')->create(['file_size' => 1832211]);
        ReceiptLine::factory()->for($receipt)->pack(4, '660', PackSizeUnit::Ml)->linkedTo($product)->withDiscount('0.50')
            ->create(['position' => 2, 'raw_text' => 'COCA COLA 4X660ML      3,96', 'description' => 'COCA COLA 4X660ML', 'line_price' => '3.96']);
        ReceiptLine::factory()->for($receipt)->unrecognised()->create(['position' => 1, 'line_price' => null, 'raw_text' => '???']);

        $data = $this->render($receipt);

        $this->assertSame([
            'id', 'status', 'failure_reason', 'store_name', 'purchase_date', 'printed_total', 'computed_total', 'items_count',
            'uploaded_at', 'confirmed_at', 'file', 'lines',
        ], array_keys($data));
        $this->assertSame($receipt->public_id, $data['id']);
        $this->assertSame('to_review', $data['status']);
        $this->assertSame('Esselunga', $data['store_name']);
        $this->assertSame('2026-12-05', $data['purchase_date']);
        $this->assertSame('8.60', $data['printed_total']);
        $this->assertSame('3.46', $data['computed_total']);
        $this->assertSame(1, $data['items_count']);
        $this->assertSame(['available' => true, 'mime_type' => 'image/jpeg', 'size' => 1832211], $data['file']);
        $this->assertNotNull($data['uploaded_at']);

        /** @var list<array<string, mixed>> $lines */
        $lines = $data['lines'];
        $this->assertCount(2, $lines);
        $this->assertSame('unrecognised', $lines[0]['kind']);
        $this->assertNull($lines[0]['line_price']);
        $this->assertNull($lines[0]['net_price']);
        $this->assertNull($lines[0]['pack']);
        $this->assertNull($lines[0]['catalog_product']);

        $this->assertSame([
            'id', 'position', 'kind', 'is_void_or_return', 'raw_text', 'description', 'quantity', 'unit', 'quantity_source',
            'pack', 'unit_price', 'line_price', 'discount', 'net_price', 'catalog_product',
        ], array_keys($lines[1]));
        $this->assertSame(2, $lines[1]['position']);
        $this->assertSame('item', $lines[1]['kind']);
        $this->assertFalse($lines[1]['is_void_or_return']);
        $this->assertSame('2.640', $lines[1]['quantity']);
        $this->assertSame('l', $lines[1]['unit']);
        $this->assertSame('explicit', $lines[1]['quantity_source']);
        $this->assertSame(['count' => 4, 'size' => '660.000', 'size_unit' => 'ml'], $lines[1]['pack']);
        $this->assertSame('3.96', $lines[1]['line_price']);
        $this->assertSame('0.50', $lines[1]['discount']);
        $this->assertSame('3.46', $lines[1]['net_price']);
        $this->assertSame(['id' => $product->public_id, 'name' => 'Coca Cola', 'unit' => 'l'], $lines[1]['catalog_product']);
    }

    public function test_receipt_without_loaded_lines_omits_the_lines_key(): void
    {
        $receipt = Receipt::factory()->failed()->create();

        $data = $this->render($receipt, withLines: false);

        $this->assertArrayNotHasKey('lines', $data);
        $this->assertSame('failed', $data['status']);
        $this->assertSame('extraction_failed', $data['failure_reason']);
        $this->assertSame('0.00', $data['computed_total']);
        $this->assertSame(0, $data['items_count']);
    }
}
