<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Enums\PackSizeUnit;
use App\Enums\QuantitySource;
use App\Enums\ReceiptLineKind;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use App\Receipts\Extraction\ExtractedReceipt;
use App\Receipts\Extraction\ExtractedReceiptNormalizer;
use App\Receipts\Extraction\LineDraft;
use App\Receipts\Extraction\NormalizedReceipt;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 plan section 3, `ExtractedReceiptNormalizer` (AC-9 to AC-12, AC-16 to AC-18, AC-22, R3 to R5, R12, bounds B2).
 *
 * Shapes assumed (the plan leaves them open, the tests fix them):
 * - `new ExtractedReceiptNormalizer(?DateTimeImmutable $now = null)`; `normalize(ExtractedReceipt): NormalizedReceipt`.
 *   `$now` is the injected clock so the unit stays pure (the header date bound is "today in Europe/Rome + 1 day").
 * - `ExtractedReceipt(bool $isReceipt, bool $legible, ?string $storeName, ?string $purchaseDate, ?string $printedTotal, array $lines)`.
 * - `ExtractedLine(ExtractedLineKind $kind, string $rawText, ?string $description, ?string $amount, ExtractedNotation $notation)`.
 * - `ExtractedNotation(string $type = 'none', ?int $count = null, ?string $size = null, ?string $sizeUnit = null,
 *   ?string $unitPrice = null, ?string $weight = null, ?string $weightUnit = null)`; type is none|pack|multi|weighed.
 * - `NormalizedReceipt` (readonly): `?string $storeName, ?string $purchaseDate, ?string $printedTotal, array $lines`.
 * - `LineDraft` (readonly): `ReceiptLineKind $kind, bool $isVoidOrReturn, string $rawText, string $description,
 *   ?string $quantity (3 dp), ?CatalogUnit $unit, QuantitySource $quantitySource, ?int $packCount, ?string $packSize (3 dp),
 *   ?PackSizeUnit $packSizeUnit, ?string $unitPrice (4 dp), ?string $linePrice (2 dp), string $discount (2 dp)`.
 */
class ExtractedReceiptNormalizerTest extends TestCase
{
    // ---- builders

    private function item(string $amount = '3.00', ?ExtractedNotation $notation = null, string $description = 'LATTE', string $raw = 'LATTE 3,00'): ExtractedLine
    {
        return new ExtractedLine(ExtractedLineKind::Item, $raw, $description, $amount, $notation ?? new ExtractedNotation);
    }

    private function line(ExtractedLineKind $kind, string $raw, ?string $amount = null, ?ExtractedNotation $notation = null, ?string $description = null): ExtractedLine
    {
        return new ExtractedLine($kind, $raw, $description, $amount, $notation ?? new ExtractedNotation);
    }

    private function pack(int $count, string $size, string $unit): ExtractedNotation
    {
        return new ExtractedNotation('pack', count: $count, size: $size, sizeUnit: $unit);
    }

    private function multi(int $count, string $unitPrice): ExtractedNotation
    {
        return new ExtractedNotation('multi', count: $count, unitPrice: $unitPrice);
    }

    private function weighed(string $weight, string $weightUnit, string $unitPrice): ExtractedNotation
    {
        return new ExtractedNotation('weighed', unitPrice: $unitPrice, weight: $weight, weightUnit: $weightUnit);
    }

    /**
     * @param  list<ExtractedLine>  $lines
     */
    private function normalize(array $lines, ?string $store = null, ?string $date = null, ?string $total = null): NormalizedReceipt
    {
        $now = new DateTimeImmutable('2026-12-14 12:00:00', new DateTimeZone('Europe/Rome'));

        return (new ExtractedReceiptNormalizer($now))->normalize(
            new ExtractedReceipt(true, true, $store, $date, $total, $lines),
        );
    }

    private function normalizeOne(ExtractedLine $line): LineDraft
    {
        $result = $this->normalize([$line]);
        $this->assertCount(1, $result->lines);

        return $result->lines[0];
    }

    // ---- assertions

    private function assertUnrecognised(LineDraft $draft): void
    {
        $this->assertSame(ReceiptLineKind::Unrecognised, $draft->kind);
        $this->assertNull($draft->quantity);
        $this->assertNull($draft->unit);
        $this->assertSame(QuantitySource::Unknown, $draft->quantitySource);
        $this->assertNull($draft->packCount);
        $this->assertNull($draft->packSize);
        $this->assertNull($draft->packSizeUnit);
        $this->assertNull($draft->unitPrice);
        $this->assertSame('0.00', $draft->discount);
    }

    /**
     * An item whose notation was dropped: still an item, quantity unknown, no pack, no unit price.
     */
    private function assertNotationDropped(LineDraft $draft, string $expectedLinePrice): void
    {
        $this->assertSame(ReceiptLineKind::Item, $draft->kind);
        $this->assertNull($draft->quantity);
        $this->assertNull($draft->unit);
        $this->assertSame(QuantitySource::Unknown, $draft->quantitySource);
        $this->assertNull($draft->packCount);
        $this->assertNull($draft->packSize);
        $this->assertNull($draft->packSizeUnit);
        $this->assertNull($draft->unitPrice);
        $this->assertSame($expectedLinePrice, $draft->linePrice);
    }

    // ---- header (AC-9)

    public function test_ac9_valid_header_values_are_kept(): void
    {
        $r = $this->normalize([], "  Coop   Roma \n Centro ", '2026-12-10', '45,30');

        $this->assertSame('Coop Roma Centro', $r->storeName);
        $this->assertSame('2026-12-10', $r->purchaseDate);
        $this->assertSame('45.30', $r->printedTotal);
        $this->assertSame([], $r->lines);
    }

    public function test_ac9_invalid_header_values_become_null(): void
    {
        foreach (['2026-02-30', '14/12/2026', '2026-12-16', '1999-12-31', 'ieri', ''] as $date) {
            $this->assertNull($this->normalize([], null, $date)->purchaseDate, "date '$date'");
        }

        foreach (['-1,00', '100000,00', '100000', 'abc', ''] as $total) {
            $this->assertNull($this->normalize([], null, null, $total)->printedTotal, "total '$total'");
        }
    }

    public function test_ac9_header_date_and_total_boundaries(): void
    {
        // 2000-01-01 and tomorrow (Europe/Rome) are kept; today is 2026-12-14
        $this->assertSame('2000-01-01', $this->normalize([], null, '2000-01-01')->purchaseDate);
        $this->assertSame('2026-12-15', $this->normalize([], null, '2026-12-15')->purchaseDate);

        $this->assertSame('0.00', $this->normalize([], null, null, '0')->printedTotal);
        $this->assertSame('99999.99', $this->normalize([], null, null, '99999,99')->printedTotal);
        $this->assertSame('1234.56', $this->normalize([], null, null, '1.234,56')->printedTotal);
        // more than 2 decimals: rounded half-up
        $this->assertSame('12.35', $this->normalize([], null, null, '12.345')->printedTotal);
    }

    public function test_ac9_store_name_is_squished_and_cut_to_200(): void
    {
        $r = $this->normalize([], str_repeat('a', 250));

        $this->assertSame(str_repeat('a', 200), $r->storeName);
    }

    // ---- notation (AC-10, AC-11, AC-12, R3, R4)

    public function test_ac10_pack_notation_keeps_count_and_size_and_totals_2_64_l(): void
    {
        $d = $this->normalizeOne($this->item('3.96', $this->pack(4, '660', 'ml'), 'ACQUA', 'ACQUA 4x660ml 3,96'));

        $this->assertSame(ReceiptLineKind::Item, $d->kind);
        $this->assertSame(4, $d->packCount);
        $this->assertSame('660.000', $d->packSize);
        $this->assertSame(PackSizeUnit::Ml, $d->packSizeUnit);
        $this->assertSame('2.640', $d->quantity);
        $this->assertSame(CatalogUnit::L, $d->unit);
        $this->assertSame(QuantitySource::Explicit, $d->quantitySource);
        $this->assertSame('3.96', $d->linePrice);
    }

    public function test_ac10_pack_totals_are_converted_to_kg_or_l(): void
    {
        $cl = $this->normalizeOne($this->item('2.00', $this->pack(6, '33', 'cl')));
        $this->assertSame('1.980', $cl->quantity);
        $this->assertSame(CatalogUnit::L, $cl->unit);
        $this->assertSame(PackSizeUnit::Cl, $cl->packSizeUnit);

        $g = $this->normalizeOne($this->item('2.00', $this->pack(3, '125', 'g')));
        $this->assertSame('0.375', $g->quantity);
        $this->assertSame(CatalogUnit::Kg, $g->unit);

        $hg = $this->normalizeOne($this->item('2.00', $this->pack(2, '5', 'hg')));
        $this->assertSame('1.000', $hg->quantity);
        $this->assertSame(CatalogUnit::Kg, $hg->unit);

        $l = $this->normalizeOne($this->item('2.00', $this->pack(6, '1.5', 'l')));
        $this->assertSame('9.000', $l->quantity);
        $this->assertSame(CatalogUnit::L, $l->unit);
    }

    public function test_ac11_multi_quantity_line_is_2_pieces_at_1_20_for_2_40(): void
    {
        $d = $this->normalizeOne($this->item('2.40', $this->multi(2, '1,20'), 'YOGURT', 'YOGURT 2 x 1,20 2,40'));

        $this->assertSame(ReceiptLineKind::Item, $d->kind);
        $this->assertSame('2.000', $d->quantity);
        $this->assertSame(CatalogUnit::Piece, $d->unit);
        $this->assertSame(QuantitySource::Explicit, $d->quantitySource);
        $this->assertSame('1.2000', $d->unitPrice);
        $this->assertSame('2.40', $d->linePrice);
        $this->assertNull($d->packCount);
    }

    public function test_ac11_multi_line_price_is_count_times_unit_price_rounded_half_up(): void
    {
        // 3 x 0.335 = 1.005 -> 1.01 (half-up, not banker's)
        $d = $this->normalizeOne($this->item('1.01', $this->multi(3, '0.335')));

        $this->assertSame('1.01', $d->linePrice);
        $this->assertSame('0.3350', $d->unitPrice);
        $this->assertSame('3.000', $d->quantity);
    }

    public function test_ac12_weighed_line_keeps_weight_and_stated_price(): void
    {
        $g = $this->normalizeOne($this->item('4.52', $this->weighed('350', 'g', '12,90'), 'PROSCIUTTO'));

        $this->assertSame('0.350', $g->quantity);
        $this->assertSame(CatalogUnit::Kg, $g->unit);
        $this->assertSame(QuantitySource::Explicit, $g->quantitySource);
        $this->assertSame('12.9000', $g->unitPrice);
        // the stated line amount is kept, not recomputed from weight x price
        $this->assertSame('4.52', $g->linePrice);

        $kg = $this->normalizeOne($this->item('2.50', $this->weighed('0.5', 'kg', '5.00')));
        $this->assertSame('0.500', $kg->quantity);
        $this->assertSame('5.0000', $kg->unitPrice);
        $this->assertSame('2.50', $kg->linePrice);
    }

    public function test_ac10_item_without_notation_has_unknown_quantity(): void
    {
        $d = $this->normalizeOne($this->item('1.50'));

        $this->assertSame(ReceiptLineKind::Item, $d->kind);
        $this->assertNull($d->quantity);
        $this->assertNull($d->unit);
        $this->assertSame(QuantitySource::Unknown, $d->quantitySource);
        $this->assertSame('1.50', $d->linePrice);
        $this->assertSame('0.00', $d->discount);
        $this->assertSame('LATTE', $d->description);
        $this->assertSame('LATTE 3,00', $d->rawText);
        $this->assertFalse($d->isVoidOrReturn);
    }

    public function test_ac10_amount_accepts_italian_formats(): void
    {
        $this->assertSame('1.50', $this->normalizeOne($this->item('1,50'))->linePrice);
        $this->assertSame('1234.50', $this->normalizeOne($this->item('1.234,50 €'))->linePrice);
    }

    public function test_ac10_inconsistent_notation_numbers_are_ignored(): void
    {
        foreach ([
            $this->pack(0, '660', 'ml'),
            $this->pack(-2, '660', 'ml'),
            $this->pack(4, '0', 'ml'),
            $this->pack(4, '-5', 'ml'),
            $this->pack(4, '660', 'oz'),
            $this->multi(0, '1.20'),
            $this->multi(2, '-1.20'),
            $this->weighed('0', 'g', '12.90'),
            $this->weighed('-1', 'kg', '12.90'),
            $this->weighed('350', 'lb', '12.90'),
        ] as $notation) {
            $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $notation)), '3.00');
        }
    }

    // ---- discounts (AC-16, R5)

    public function test_ac16_discount_reduces_the_preceding_item(): void
    {
        $r = $this->normalize([
            $this->item('3.00'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO -0,50', '-0,50'),
        ]);

        $this->assertCount(1, $r->lines);
        $this->assertSame(ReceiptLineKind::Item, $r->lines[0]->kind);
        $this->assertSame('3.00', $r->lines[0]->linePrice);
        $this->assertSame('0.50', $r->lines[0]->discount);
    }

    public function test_ac16_two_discounts_add_up_and_a_positive_sign_is_read_as_a_discount(): void
    {
        $r = $this->normalize([
            $this->item('3.00'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-0,50'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO 2', '0,25'),
        ]);

        $this->assertCount(1, $r->lines);
        $this->assertSame('0.75', $r->lines[0]->discount);
    }

    public function test_ac16_discount_applies_to_the_item_just_before_it(): void
    {
        $r = $this->normalize([
            $this->item('3.00', description: 'A'),
            $this->item('2.00', description: 'B'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-0,40'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertSame('0.00', $r->lines[0]->discount);
        $this->assertSame('0.40', $r->lines[1]->discount);
    }

    public function test_ac16_discount_larger_than_the_price_is_kept_as_printed_net_is_floored_by_the_database(): void
    {
        // R5: net price never below zero is enforced by the generated column, the draft keeps the discount
        $r = $this->normalize([
            $this->item('1.00'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-2,00'),
        ]);

        $this->assertSame('2.00', $r->lines[0]->discount);
    }

    public function test_ac16_a_leading_discount_becomes_unrecognised(): void
    {
        $r = $this->normalize([
            $this->line(ExtractedLineKind::Discount, 'SCONTO -0,50', '-0,50'),
            $this->item('3.00'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertUnrecognised($r->lines[0]);
        $this->assertSame('SCONTO -0,50', $r->lines[0]->rawText);
        $this->assertSame('0.00', $r->lines[1]->discount);
    }

    public function test_ac16_an_unparsable_discount_becomes_unrecognised_and_leaves_the_item_alone(): void
    {
        $r = $this->normalize([
            $this->item('3.00'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO ??', 'abc'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertSame('0.00', $r->lines[0]->discount);
        $this->assertUnrecognised($r->lines[1]);
        $this->assertSame('SCONTO ??', $r->lines[1]->rawText);
    }

    // ---- dropped, unclear, invalid (AC-17, AC-18, AC-22, R12)

    public function test_ac17_non_item_lines_are_not_recorded(): void
    {
        $r = $this->normalize([
            $this->line(ExtractedLineKind::NonItem, 'TOTALE 3,00', '3,00'),
            $this->item('3.00'),
            $this->line(ExtractedLineKind::NonItem, 'IVA 22%', '0,54'),
            $this->line(ExtractedLineKind::NonItem, 'GRAZIE'),
        ]);

        $this->assertCount(1, $r->lines);
        $this->assertSame(ReceiptLineKind::Item, $r->lines[0]->kind);
    }

    public function test_ac17_a_non_item_between_an_item_and_its_discount_does_not_break_the_chain(): void
    {
        $r = $this->normalize([
            $this->item('3.00'),
            $this->line(ExtractedLineKind::NonItem, 'PUNTI FEDELTA 12'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-0,50'),
        ]);

        $this->assertCount(1, $r->lines);
        $this->assertSame('0.50', $r->lines[0]->discount);
    }

    public function test_ac18_unclear_and_invalid_lines_are_unrecognised_with_raw_text(): void
    {
        $r = $this->normalize([
            $this->line(ExtractedLineKind::Unclear, 'XK#@ 1?,2', '1,20'),
            $this->item('abc', raw: 'MELE abc'),
            $this->item('-1,50', raw: 'MELE -1,50'),
        ]);

        $this->assertCount(3, $r->lines);
        $this->assertSame('XK#@ 1?,2', $r->lines[0]->rawText);
        $this->assertSame('MELE abc', $r->lines[1]->rawText);
        $this->assertSame('MELE -1,50', $r->lines[2]->rawText);
        foreach ($r->lines as $draft) {
            $this->assertUnrecognised($draft);
            $this->assertFalse($draft->isVoidOrReturn);
        }
    }

    public function test_ac18_unrecognised_drafts_drop_notation_and_discount_even_if_the_model_sent_them(): void
    {
        $r = $this->normalize([
            $this->line(ExtractedLineKind::Unclear, 'ACQUA 4x660ml ?', '3,96', $this->pack(4, '660', 'ml')),
            $this->item('-3.96', $this->weighed('350', 'g', '12.90'), 'PROSC', 'PROSC -3,96'),
            $this->item('abc', $this->multi(2, '1.20'), 'YOG', 'YOG abc'),
        ]);

        $this->assertCount(3, $r->lines);
        foreach ($r->lines as $draft) {
            $this->assertUnrecognised($draft);
        }
    }

    public function test_ac18_a_discount_never_attaches_to_an_unrecognised_line(): void
    {
        $r = $this->normalize([
            $this->line(ExtractedLineKind::Unclear, 'XK#@', '1,20'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-0,10'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertUnrecognised($r->lines[0]);
        $this->assertUnrecognised($r->lines[1]);
    }

    public function test_ac22_storno_and_reso_are_void_unrecognised_and_never_applied(): void
    {
        $r = $this->normalize([
            $this->item('2.40', description: 'YOGURT'),
            $this->line(ExtractedLineKind::VoidOrReturn, 'STORNO YOGURT -2,40', '-2,40', description: 'YOGURT'),
            $this->line(ExtractedLineKind::VoidOrReturn, 'RESO LATTE 1,20', '1,20', $this->weighed('350', 'g', '12.90')),
        ]);

        $this->assertCount(3, $r->lines);

        // the cancelled item is untouched: not removed, not discounted
        $this->assertSame(ReceiptLineKind::Item, $r->lines[0]->kind);
        $this->assertSame('2.40', $r->lines[0]->linePrice);
        $this->assertSame('0.00', $r->lines[0]->discount);
        $this->assertFalse($r->lines[0]->isVoidOrReturn);

        foreach ([$r->lines[1], $r->lines[2]] as $void) {
            $this->assertTrue($void->isVoidOrReturn);
            $this->assertUnrecognised($void);
        }
        $this->assertSame('STORNO YOGURT -2,40', $r->lines[1]->rawText);
        $this->assertSame('RESO LATTE 1,20', $r->lines[2]->rawText);
    }

    public function test_r12_item_prices_are_never_negative(): void
    {
        $d = $this->normalizeOne($this->item('-0,01'));

        $this->assertUnrecognised($d);
        $this->assertFalse($d->isVoidOrReturn);
    }

    public function test_r12_a_zero_price_item_is_valid(): void
    {
        $d = $this->normalizeOne($this->item('0,00'));

        $this->assertSame(ReceiptLineKind::Item, $d->kind);
        $this->assertSame('0.00', $d->linePrice);
    }

    public function test_drafts_keep_the_order_of_the_receipt(): void
    {
        $r = $this->normalize([
            $this->item('1.00', description: 'A', raw: 'A'),
            $this->line(ExtractedLineKind::Unclear, 'B?'),
            $this->item('3.00', description: 'C', raw: 'C'),
        ]);

        $this->assertSame(['A', 'B?', 'C'], array_map(fn (LineDraft $d) => $d->rawText, $r->lines));
    }

    // ---- bounds B2

    public function test_bound_raw_text_is_truncated_to_500(): void
    {
        $item = $this->normalizeOne($this->item('1.00', raw: str_repeat('x', 600)));
        $this->assertSame(ReceiptLineKind::Item, $item->kind);
        $this->assertSame(str_repeat('x', 500), $item->rawText);

        $exact = $this->normalizeOne($this->item('1.00', raw: str_repeat('y', 500)));
        $this->assertSame(str_repeat('y', 500), $exact->rawText);

        $unclear = $this->normalizeOne($this->line(ExtractedLineKind::Unclear, str_repeat('é', 700)));
        $this->assertSame(str_repeat('é', 500), $unclear->rawText);

        $void = $this->normalizeOne($this->line(ExtractedLineKind::VoidOrReturn, str_repeat('z', 501), '-1,00'));
        $this->assertSame(str_repeat('z', 500), $void->rawText);
    }

    public function test_bound_long_description_makes_the_line_unrecognised_truncated_to_200(): void
    {
        $d = $this->normalizeOne($this->item('1.00', description: str_repeat('d', 201), raw: 'LONG 1,00'));

        $this->assertUnrecognised($d);
        $this->assertSame(str_repeat('d', 200), $d->description);
        $this->assertSame('LONG 1,00', $d->rawText);
    }

    public function test_bound_description_is_measured_after_squish_and_200_is_allowed(): void
    {
        $ok = $this->normalizeOne($this->item('1.00', description: str_repeat('d', 200)));
        $this->assertSame(ReceiptLineKind::Item, $ok->kind);
        $this->assertSame(str_repeat('d', 200), $ok->description);

        // 250 raw characters, 199 after squish
        $squished = $this->normalizeOne($this->item('1.00', description: '  '.str_repeat('d', 99).str_repeat(' ', 50).str_repeat('e', 99).'  '));
        $this->assertSame(ReceiptLineKind::Item, $squished->kind);
        $this->assertSame(str_repeat('d', 99).' '.str_repeat('e', 99), $squished->description);

        // multibyte characters count as characters
        $multibyte = $this->normalizeOne($this->item('1.00', description: str_repeat('è', 200)));
        $this->assertSame(ReceiptLineKind::Item, $multibyte->kind);
    }

    public function test_bound_line_price_at_100000_makes_the_line_unrecognised(): void
    {
        $this->assertUnrecognised($this->normalizeOne($this->item('100000')));
        $this->assertUnrecognised($this->normalizeOne($this->item('100000,00')));
        $this->assertUnrecognised($this->normalizeOne($this->item('250000.50')));

        $max = $this->normalizeOne($this->item('99999.99'));
        $this->assertSame(ReceiptLineKind::Item, $max->kind);
        $this->assertSame('99999.99', $max->linePrice);
    }

    public function test_bound_line_price_is_compared_after_rounding_to_2_dp(): void
    {
        // 99999.995 rounds half-up to 100000.00, which is out of range
        $this->assertUnrecognised($this->normalizeOne($this->item('99999.995')));
        // 99999.994 rounds to 99999.99, in range
        $this->assertSame('99999.99', $this->normalizeOne($this->item('99999.994'))->linePrice);
    }

    public function test_bound_line_price_is_rounded_to_2_dp(): void
    {
        $this->assertSame('1.01', $this->normalizeOne($this->item('1.005'))->linePrice);
        $this->assertSame('1.00', $this->normalizeOne($this->item('1.004'))->linePrice);
        $this->assertSame('12.35', $this->normalizeOne($this->item('12,345'))->linePrice);
    }

    public function test_bound_unit_price_at_100000_drops_the_notation(): void
    {
        $this->assertNotationDropped($this->normalizeOne($this->item('2.40', $this->multi(2, '100000'))), '2.40');
        $this->assertNotationDropped($this->normalizeOne($this->item('2.40', $this->weighed('350', 'g', '100000'))), '2.40');
        // rounds half-up to 100000.0000 at 4 dp
        $this->assertNotationDropped($this->normalizeOne($this->item('2.40', $this->weighed('350', 'g', '99999.99995'))), '2.40');

        $ok = $this->normalizeOne($this->item('2.40', $this->weighed('350', 'g', '99999.9999')));
        $this->assertSame('99999.9999', $ok->unitPrice);
        $this->assertSame('0.350', $ok->quantity);
    }

    public function test_bound_unit_price_is_rounded_to_4_dp(): void
    {
        $d = $this->normalizeOne($this->item('4.52', $this->weighed('350', 'g', '12.34565')));

        $this->assertSame('12.3457', $d->unitPrice);
    }

    public function test_bound_pack_count_over_1000_drops_the_notation(): void
    {
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(1001, '1', 'g'))), '3.00');
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(0, '1', 'g'))), '3.00');

        $ok = $this->normalizeOne($this->item('3.00', $this->pack(1000, '1', 'g')));
        $this->assertSame(1000, $ok->packCount);
        $this->assertSame('1.000', $ok->quantity);

        $one = $this->normalizeOne($this->item('3.00', $this->pack(1, '1', 'kg')));
        $this->assertSame(1, $one->packCount);
    }

    public function test_bound_pack_size_out_of_range_drops_the_notation(): void
    {
        // numeric(10,3): below 10000000; the total (10000 l) is itself in range, so only the size bound applies
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(1, '10000000', 'ml'))), '3.00');
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(1, '0', 'ml'))), '3.00');
        // 3 dp rounding happens before the comparison: 0.0004 -> 0.000
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(1, '0.0004', 'ml'))), '3.00');

        $ok = $this->normalizeOne($this->item('3.00', $this->pack(1, '9999999.999', 'ml')));
        $this->assertSame('9999999.999', $ok->packSize);
        $this->assertSame('10000.000', $ok->quantity);
    }

    public function test_bound_pack_size_is_rounded_to_3_dp(): void
    {
        $d = $this->normalizeOne($this->item('3.00', $this->pack(2, '33.3335', 'cl')));

        $this->assertSame('33.334', $d->packSize);
    }

    public function test_bound_weight_out_of_range_drops_the_notation(): void
    {
        $this->assertNotationDropped($this->normalizeOne($this->item('2.50', $this->weighed('1000000', 'kg', '5'))), '2.50');
        $this->assertNotationDropped($this->normalizeOne($this->item('2.50', $this->weighed('1000000000', 'g', '5'))), '2.50');
        $this->assertNotationDropped($this->normalizeOne($this->item('2.50', $this->weighed('0', 'kg', '5'))), '2.50');
        // 0.4 g = 0.0004 kg rounds to 0.000 kg
        $this->assertNotationDropped($this->normalizeOne($this->item('2.50', $this->weighed('0.4', 'g', '5'))), '2.50');
        $this->assertNotationDropped($this->normalizeOne($this->item('2.50', $this->weighed('0.0004', 'kg', '5'))), '2.50');

        $ok = $this->normalizeOne($this->item('2.50', $this->weighed('999999.999', 'kg', '5')));
        $this->assertSame('999999.999', $ok->quantity);

        $min = $this->normalizeOne($this->item('2.50', $this->weighed('1', 'g', '5')));
        $this->assertSame('0.001', $min->quantity);
    }

    public function test_bound_pack_total_reaching_1000000_drops_the_notation(): void
    {
        // 1000 x 1000 kg = 1000000 kg
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->pack(1000, '1000', 'kg'))), '3.00');

        // 1000 x 999.999 kg = 999999 kg
        $ok = $this->normalizeOne($this->item('3.00', $this->pack(1000, '999.999', 'kg')));
        $this->assertSame('999999.000', $ok->quantity);
        $this->assertSame(1000, $ok->packCount);
    }

    public function test_bound_multi_count_reaching_1000000_drops_the_notation(): void
    {
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->multi(1000000, '0.0001'))), '3.00');
        $this->assertNotationDropped($this->normalizeOne($this->item('3.00', $this->multi(2000000, '0.0001'))), '3.00');

        $ok = $this->normalizeOne($this->item('100.00', $this->multi(999999, '0.0001')));
        $this->assertSame('999999.000', $ok->quantity);
        $this->assertSame(CatalogUnit::Piece, $ok->unit);
    }

    public function test_bound_multi_line_price_reaching_100000_drops_the_notation(): void
    {
        // 2 x 50000 = 100000.00, the printed amount is used as it is
        $this->assertNotationDropped($this->normalizeOne($this->item('90.00', $this->multi(2, '50000'))), '90.00');
        // 3 x 33333.3333 = 99999.9999 rounds half-up to 100000.00
        $this->assertNotationDropped($this->normalizeOne($this->item('90.00', $this->multi(3, '33333.3333'))), '90.00');

        $ok = $this->normalizeOne($this->item('99999.98', $this->multi(2, '49999.99')));
        $this->assertSame('99999.98', $ok->linePrice);
        $this->assertSame('49999.9900', $ok->unitPrice);
        $this->assertSame('2.000', $ok->quantity);
    }

    public function test_bound_summed_discount_reaching_100000_makes_that_discount_unrecognised(): void
    {
        $r = $this->normalize([
            $this->item('99999.99'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO A', '-60000'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO B', '-40000'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO C', '-39999,99'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertSame(ReceiptLineKind::Item, $r->lines[0]->kind);
        // 60000 kept, B (sum would be 100000) rejected, C (sum 99999.99) accepted
        $this->assertSame('99999.99', $r->lines[0]->discount);
        $this->assertUnrecognised($r->lines[1]);
        $this->assertSame('SCONTO B', $r->lines[1]->rawText);
    }

    public function test_bound_a_single_discount_of_100000_or_more_is_unrecognised(): void
    {
        $r = $this->normalize([
            $this->item('5.00'),
            $this->line(ExtractedLineKind::Discount, 'SCONTO', '-100000'),
        ]);

        $this->assertCount(2, $r->lines);
        $this->assertSame('0.00', $r->lines[0]->discount);
        $this->assertUnrecognised($r->lines[1]);
    }
}
