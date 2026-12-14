<?php

namespace Tests\Feature\Api\V1\Receipt;

use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * DELETE /api/v1/receipts/{receipt}/lines/{line} (v1.receipts.lines.destroy).
 *
 * Positions of the remaining lines are not renumbered: gaps are allowed (plan section 2, S2).
 */
class ReceiptLineTest extends TestCase
{
    use RefreshDatabase;

    private function url(Receipt $receipt, ReceiptLine $line): string
    {
        return "/api/v1/receipts/{$receipt->public_id}/lines/{$line->public_id}";
    }

    public function test_ac25_owner_deletes_a_line(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $first = ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'description' => 'LATTE', 'line_price' => '1.50']);
        $second = ReceiptLine::factory()->for($receipt)->create(['position' => 2, 'description' => 'PANE', 'line_price' => '2.00']);
        $third = ReceiptLine::factory()->for($receipt)->create(['position' => 3, 'description' => 'MELE', 'line_price' => '3.00']);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $second))
            ->assertOk()
            ->assertJsonPath('data.id', $receipt->public_id)
            ->assertJsonPath('data.status', 'to_review')
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.lines.0.id', $first->public_id)
            ->assertJsonPath('data.lines.1.id', $third->public_id)
            ->assertJsonPath('data.computed_total', '4.50')
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonStructure(['data' => ['id', 'status', 'computed_total', 'lines' => ['*' => ['id', 'position', 'kind', 'description']]]]);

        $this->assertDatabaseMissing('receipt_lines', ['id' => $second->id]);
        $this->assertDatabaseHas('receipt_lines', ['id' => $first->id, 'position' => 1]);
        // Gaps are allowed: the remaining positions are not renumbered.
        $this->assertDatabaseHas('receipt_lines', ['id' => $third->id, 'position' => 3]);
    }

    public function test_ac26_unrecognised_and_void_lines_can_be_discarded(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '3.00']);
        $unrecognised = ReceiptLine::factory()->for($receipt)->unrecognised()->create(['position' => 2, 'line_price' => '7.00']);
        $void = ReceiptLine::factory()->for($receipt)->voidOrReturn()->create(['position' => 3, 'line_price' => '1.00']);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $unrecognised))
            ->assertOk()
            ->assertJsonCount(2, 'data.lines');
        $this->deleteJson($this->url($receipt, $void))
            ->assertOk()
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.computed_total', '3.00');

        $this->assertDatabaseMissing('receipt_lines', ['id' => $unrecognised->id]);
        $this->assertDatabaseMissing('receipt_lines', ['id' => $void->id]);
    }

    public function test_ac33_deleted_line_stays_deleted_and_the_receipt_stays_to_review(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 2]);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $line))->assertOk();

        $this->getJson("/api/v1/receipts/{$receipt->public_id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'to_review')
            ->assertJsonCount(1, 'data.lines');
        $this->assertSame('to_review', $receipt->fresh()->status->value);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notEditableStates(): array
    {
        return [
            'processing' => ['processing'],
            'confirmed' => ['confirmed'],
            'failed' => ['failed'],
        ];
    }

    #[DataProvider('notEditableStates')]
    public function test_ac25_confirmed_or_processing_receipt_is_not_editable(string $state): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->{$state}()->create();
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $line))
            ->assertStatus(409)
            ->assertJsonPath('code', 'receipt_not_editable')
            ->assertJsonPath('message', 'Lo scontrino non è modificabile in questo stato.');

        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id]);
    }

    public function test_ac48_a_line_of_another_receipt_is_404(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $other = Receipt::factory()->for($user)->toReview()->create();
        $foreignLine = ReceiptLine::factory()->for($other)->create(['position' => 1]);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $foreignLine))->assertNotFound();

        $this->assertDatabaseHas('receipt_lines', ['id' => $foreignLine->id]);
    }

    public function test_ac48_deleting_a_line_of_another_users_receipt_is_404(): void
    {
        $receipt = Receipt::factory()->toReview()->create();
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson($this->url($receipt, $line))
            ->assertNotFound()
            ->assertJsonMissingPath('data');

        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id]);
    }

    public function test_ac48_not_editable_status_is_not_revealed_to_a_non_owner(): void
    {
        $receipt = Receipt::factory()->confirmed()->create();
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson($this->url($receipt, $line))->assertNotFound();
    }

    public function test_ac48_guest_gets_401_and_the_line_is_kept(): void
    {
        $receipt = Receipt::factory()->toReview()->create();
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);

        $this->deleteJson($this->url($receipt, $line))->assertUnauthorized();

        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id]);
    }

    public function test_ac48_unverified_user_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $line = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        Sanctum::actingAs($user);

        $this->deleteJson($this->url($receipt, $line))
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified');

        $this->assertDatabaseHas('receipt_lines', ['id' => $line->id]);
    }
}
