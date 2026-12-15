<?php

namespace Tests\Feature\Actions;

use App\Actions\Receipts\ConfirmReceiptAutomatically;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 002 task A11: R16 conditions 2 and 3 on rows the extraction cannot produce (AC-31, AC-32 rules shared with
 * manual confirmation), and the no-items rule (AC-62). `ConfirmReceiptAutomatically(Receipt $locked, CarbonInterface $at): bool`.
 */
class ConfirmReceiptAutomaticallyTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(Receipt $receipt): bool
    {
        return DB::transaction(function () use ($receipt): bool {
            $locked = Receipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            return app(ConfirmReceiptAutomatically::class)($locked, Carbon::parse('2026-12-15 10:30:00'));
        });
    }

    private function reviewReceipt(): Receipt
    {
        return Receipt::factory()->toReview()->withHeader('Coop Roma', '2026-12-05', '1.50')->create();
    }

    public function test_ac57_valid_receipt_is_confirmed_and_returns_true(): void
    {
        $receipt = $this->reviewReceipt();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '1.50']);

        $this->assertTrue($this->attempt($receipt));

        $row = Receipt::query()->findOrFail($receipt->id);
        $this->assertSame(ReceiptStatus::Confirmed, $row->status);
        $this->assertTrue($row->confirmed_at->equalTo(Carbon::parse('2026-12-15 10:30:00')));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function failingLines(): array
    {
        return [
            'empty description (AC-32)' => [['description' => '   '], 'item'],
            'null price (AC-32)' => [['line_price' => null], 'item'],
            'zero quantity (AC-32)' => [['quantity' => '0.000', 'unit' => 'kg', 'quantity_source' => 'user_entered'], 'item'],
            'unrecognised line (AC-31)' => [[], 'unrecognised'],
            'void line (AC-31)' => [[], 'void'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('failingLines')]
    public function test_ac58_a_line_failing_the_confirmation_checks_keeps_the_receipt_in_review(array $attributes, string $kind): void
    {
        $receipt = $this->reviewReceipt();
        ReceiptLine::factory()->for($receipt)->create(['position' => 1, 'line_price' => '1.50']);
        $factory = ReceiptLine::factory()->for($receipt);
        $factory = match ($kind) {
            'unrecognised' => $factory->unrecognised(),
            'void' => $factory->voidOrReturn(),
            default => $factory,
        };
        $factory->create(['position' => 2, ...$attributes]);

        $this->assertFalse($this->attempt($receipt));

        $this->assertDatabaseHas('receipts', ['id' => $receipt->id, 'status' => 'to_review', 'confirmed_at' => null]);
    }

    public function test_ac62_a_receipt_without_item_lines_is_not_confirmed(): void
    {
        $empty = $this->reviewReceipt();

        $this->assertFalse($this->attempt($empty));
        $this->assertDatabaseHas('receipts', ['id' => $empty->id, 'status' => 'to_review', 'confirmed_at' => null]);

        // Manual confirmation (AC-30) still accepts an empty Receipt: the rule is automatic-only.
    }

    public function test_r16_unlinked_item_with_unknown_quantity_passes(): void
    {
        $receipt = $this->reviewReceipt();
        ReceiptLine::factory()->for($receipt)->unknownQuantity()->create(['position' => 1, 'line_price' => '1.50']);

        $this->assertTrue($this->attempt($receipt));
    }
}
