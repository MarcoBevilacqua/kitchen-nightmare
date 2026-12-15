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
 * POST /api/v1/receipts/{receipt}/confirm (v1.receipts.confirm).
 */
class ReceiptConfirmTest extends TestCase
{
    use RefreshDatabase;

    private function url(Receipt $receipt): string
    {
        return "/api/v1/receipts/{$receipt->public_id}/confirm";
    }

    public function test_ac30_valid_receipt_is_confirmed_and_listed(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $first = ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '1.50']);
        ReceiptLine::factory()->for($receipt)->create(['position' => 2, 'line_price' => '2.00', 'quantity' => '1.500', 'unit' => 'kg', 'quantity_source' => 'user_entered']);
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))
            ->assertOk()
            ->assertJsonPath('data.id', $receipt->public_id)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.computed_total', '3.50')
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.lines.0.id', $first->public_id)
            ->assertJsonStructure(['data' => ['id', 'status', 'confirmed_at', 'lines' => ['*' => ['id', 'kind', 'description']]]]);

        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame('confirmed', $row->status->value);
        $this->assertNotNull($row->confirmed_at);
        $this->assertNull($row->failure_reason);

        $this->getJson('/api/v1/receipts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $receipt->public_id)
            ->assertJsonPath('data.0.status', 'confirmed');
    }

    public function test_ac30_receipt_without_lines_can_be_confirmed(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonCount(0, 'data.lines');
    }

    public function test_ac30_unknown_quantity_is_allowed(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->unknownQuantity()->create();
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    public function test_ac31_unrecognised_lines_block_with_an_error_per_line(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        $unrecognised = ReceiptLine::factory()->for($receipt)->unrecognised()->create(['position' => 2]);
        $void = ReceiptLine::factory()->for($receipt)->voidOrReturn()->create(['position' => 3]);
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Correggi le righe evidenziate.')
            ->assertJsonValidationErrors([
                "lines.{$unrecognised->public_id}.kind" => 'Riga non riconosciuta: eliminala.',
                "lines.{$void->public_id}.kind" => 'Riga non riconosciuta: eliminala.',
            ]);

        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review', 'confirmed_at' => null]);

        $unrecognised->delete();
        $void->delete();
        $this->postJson($this->url($receipt))->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidItemLines(): array
    {
        return [
            'empty description' => [['description' => '   '], 'description', 'La descrizione è obbligatoria.'],
            'null price' => [['line_price' => null], 'line_price', 'Il prezzo è obbligatorio.'],
            'null price with a discount set' => [['line_price' => null, 'discount' => '0.50'], 'line_price', 'Il prezzo è obbligatorio.'],
            'zero quantity' => [['quantity' => '0.000', 'unit' => 'kg', 'quantity_source' => 'user_entered'], 'quantity', 'La quantità deve essere maggiore di zero.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('invalidItemLines')]
    public function test_ac32_invalid_item_lines_block_with_an_error_per_line(array $attributes, string $field, string $message): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        $valid = ReceiptLine::factory()->for($receipt)->create(['position' => 1]);
        $invalid = ReceiptLine::factory()->for($receipt)->create(['position' => 2, ...$attributes]);
        Sanctum::actingAs($user);

        $response = $this->postJson($this->url($receipt))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Correggi le righe evidenziate.')
            ->assertJsonValidationErrors(["lines.{$invalid->public_id}.{$field}" => $message]);

        $this->assertSame(["lines.{$invalid->public_id}.{$field}"], array_keys($response->json('errors')));
        $this->assertNotSame($valid->public_id, $invalid->public_id);
        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review', 'confirmed_at' => null]);
    }

    public function test_ac36_confirms_without_purchase_date(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->withoutDate()->create();
        ReceiptLine::factory()->for($receipt)->create();
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.purchase_date', null);
    }

    public function test_confirming_twice_is_409(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->for($user)->toReview()->create();
        Sanctum::actingAs($user);

        $this->postJson($this->url($receipt))->assertOk();
        $confirmedAt = Receipt::query()->findOrFail($receipt->id)->confirmed_at;

        $this->postJson($this->url($receipt))
            ->assertStatus(409)
            ->assertJsonPath('code', 'receipt_not_editable');

        $this->assertEquals($confirmedAt, Receipt::query()->findOrFail($receipt->id)->confirmed_at);
    }

    public function test_processing_or_failed_receipt_cannot_be_confirmed(): void
    {
        $user = User::factory()->create();
        $processing = Receipt::factory()->for($user)->processing()->create();
        $failed = Receipt::factory()->for($user)->failed()->create();
        Sanctum::actingAs($user);

        $this->postJson($this->url($processing))->assertStatus(409)->assertJsonPath('code', 'receipt_not_editable');
        $this->postJson($this->url($failed))->assertStatus(409)->assertJsonPath('code', 'receipt_not_editable');
    }

    public function test_ac48_confirming_another_users_receipt_is_404(): void
    {
        $receipt = Receipt::factory()->toReview()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson($this->url($receipt))->assertNotFound();
        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review']);
    }

    public function test_guest_gets_401(): void
    {
        $receipt = Receipt::factory()->toReview()->create();

        $this->postJson($this->url($receipt))->assertUnauthorized();
    }
}
