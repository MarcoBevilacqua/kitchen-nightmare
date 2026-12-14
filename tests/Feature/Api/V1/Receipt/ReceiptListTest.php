<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/v1/receipts (v1.receipts.index): the owner's list, no lines, unpaginated.
 */
class ReceiptListTest extends TestCase
{
    use RefreshDatabase;

    public function test_ac42_lists_only_own_receipts_with_fields(): void
    {
        $user = User::factory()->create();
        $mine = Receipt::factory()->for($user)->toReview()->withHeader('Esselunga', '2026-12-05', '8.60')->create();
        ReceiptLine::factory()->for($mine)->create(['position' => 1, 'line_price' => '3.00']);
        ReceiptLine::factory()->for($mine)->create(['position' => 2, 'line_price' => '2.00', 'discount' => '0.50']);
        ReceiptLine::factory()->for($mine)->unrecognised()->create(['position' => 3, 'line_price' => '9.00']);
        Receipt::factory()->toReview()->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/receipts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => ['*' => [
                'id', 'status', 'failure_reason', 'store_name', 'purchase_date', 'printed_total',
                'computed_total', 'items_count', 'uploaded_at', 'confirmed_at', 'file' => ['available', 'mime_type', 'size'],
            ]]])
            ->assertJsonMissingPath('data.0.lines')
            ->assertJsonPath('data.0.id', $mine->public_id)
            ->assertJsonPath('data.0.status', 'to_review')
            ->assertJsonPath('data.0.store_name', 'Esselunga')
            ->assertJsonPath('data.0.purchase_date', '2026-12-05')
            ->assertJsonPath('data.0.items_count', 2)
            ->assertJsonPath('data.0.computed_total', '4.50');
    }

    public function test_ac42_sorted_by_purchase_date_then_upload_date(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $user = User::factory()->create();
        $old = Receipt::factory()->for($user)->toReview()->withHeader('Old', '2026-11-01', null)->create();
        $new = Receipt::factory()->for($user)->toReview()->withHeader('New', '2026-12-05', null)->create();
        // No purchase date: sorted by its upload date (today), so newest of all.
        $undated = Receipt::factory()->for($user)->toReview()->withoutDate()->create(['store_name' => 'Undated']);

        Sanctum::actingAs($user);

        $ids = collect($this->getJson('/api/v1/receipts')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$undated->public_id, $new->public_id, $old->public_id], $ids);
    }

    public function test_ac43_no_receipts_returns_an_empty_list(): void
    {
        Receipt::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/receipts')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }
}
