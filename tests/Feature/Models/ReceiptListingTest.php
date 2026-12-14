<?php

namespace Tests\Feature\Models;

use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 002 AC-42 (list order), R5/R6 (computed total) and plan section 3: `Receipt::forListing()` adds
 * `items_count` and `computed_total` as sub-selects over item lines only, so they can never drift.
 */
class ReceiptListingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function receipt(User $user, array $attributes = []): Receipt
    {
        return Receipt::factory()->toReview()->create(['user_id' => $user->id] + $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(Receipt $receipt, int $position, array $attributes = []): ReceiptLine
    {
        return ReceiptLine::factory()->create(['receipt_id' => $receipt->id, 'position' => $position] + $attributes);
    }

    private function listed(User $user, Receipt $receipt): Receipt
    {
        return Receipt::query()->where('user_id', $user->id)->forListing()->findOrFail($receipt->id);
    }

    public function test_ac42_order_and_computed_columns(): void
    {
        $user = User::factory()->create();

        $a = $this->receipt($user, ['purchase_date' => '2026-12-10', 'created_at' => '2026-12-01 10:00:00']);
        // No purchase date: the upload day in Europe/Rome. 23:30 UTC on 12-12 is 00:30 on 12-13 in Rome.
        $b = $this->receipt($user, ['purchase_date' => null, 'created_at' => '2026-12-12 23:30:00']);
        $c = $this->receipt($user, ['purchase_date' => null, 'created_at' => '2026-12-10 12:00:00']);
        // 23:30 UTC on 12-09 is 00:30 on 12-10 in Rome: same day as A and C, uploaded after A, before C.
        $e = $this->receipt($user, ['purchase_date' => null, 'created_at' => '2026-12-09 23:30:00']);
        $f = $this->receipt($user, ['purchase_date' => '2026-12-05', 'created_at' => '2026-12-14 08:00:00']);
        $otherUsers = $this->receipt(User::factory()->create(), ['purchase_date' => '2026-12-20']);

        $listed = Receipt::query()->where('user_id', $user->id)->forListing()->get();

        $this->assertSame(
            [$b->id, $c->id, $e->id, $a->id, $f->id],
            $listed->pluck('id')->all(),
            'purchase date, else upload date in Europe/Rome, newest first, then upload time, then id',
        );
        $this->assertNotContains($otherUsers->id, $listed->pluck('id')->all());
    }

    public function test_ac42_same_day_and_same_upload_time_falls_back_to_newest_id_first(): void
    {
        $user = User::factory()->create();
        $first = $this->receipt($user, ['purchase_date' => '2026-12-10', 'created_at' => '2026-12-10 12:00:00']);
        $second = $this->receipt($user, ['purchase_date' => '2026-12-10', 'created_at' => '2026-12-10 12:00:00']);

        $listed = Receipt::query()->where('user_id', $user->id)->forListing()->pluck('id')->all();

        $this->assertSame([$second->id, $first->id], $listed);
    }

    public function test_ac42_items_count_and_computed_total_count_item_lines_only(): void
    {
        $user = User::factory()->create();
        $receipt = $this->receipt($user);
        $this->item($receipt, 1, ['line_price' => '3.00', 'discount' => '0.50']);
        $this->item($receipt, 2, ['line_price' => '1.00', 'discount' => '0.00']);
        ReceiptLine::factory()->unrecognised()->create(['receipt_id' => $receipt->id, 'position' => 3, 'line_price' => '5.00']);
        $empty = $this->receipt($user);

        $listed = $this->listed($user, $receipt);

        $this->assertSame(2, (int) $listed->items_count);
        $this->assertSame('3.50', (string) $listed->computed_total);
        $this->assertSame(0, (int) $this->listed($user, $empty)->items_count);
        $this->assertSame('0.00', (string) $this->listed($user, $empty)->computed_total);
    }

    public function test_r5_computed_total_uses_the_net_price_never_below_zero(): void
    {
        $user = User::factory()->create();
        $receipt = $this->receipt($user);
        $this->item($receipt, 1, ['line_price' => '2.00', 'discount' => '5.00']);
        $this->item($receipt, 2, ['line_price' => '4.00', 'discount' => '1.00']);

        $this->assertSame('3.00', (string) $this->listed($user, $receipt)->computed_total);
    }

    public function test_r6_line_without_price_adds_nothing_to_the_computed_total(): void
    {
        $user = User::factory()->create();
        $receipt = $this->receipt($user);
        $this->item($receipt, 1, ['line_price' => '2.00', 'discount' => '0.00']);
        $this->item($receipt, 2, ['line_price' => null, 'discount' => '1.00']);

        $listed = $this->listed($user, $receipt);

        $this->assertNull(ReceiptLine::query()->where('receipt_id', $receipt->id)->where('position', 2)->value('net_price'));
        $this->assertSame('2.00', (string) $listed->computed_total);
        $this->assertSame(2, (int) $listed->items_count, 'the unpriced item is still an item');
    }

    public function test_r6_receipt_whose_only_line_has_no_price_has_a_zero_computed_total(): void
    {
        $user = User::factory()->create();
        $receipt = $this->receipt($user);
        $this->item($receipt, 1, ['line_price' => null]);

        $listed = $this->listed($user, $receipt);

        $this->assertSame('0.00', (string) $listed->computed_total);
        $this->assertSame(1, (int) $listed->items_count);
    }
}
