<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Enums\QuantitySource;
use App\Receipts\Extraction\LineQuantityResolver;
use App\Receipts\Extraction\LineQuantityState;
use App\Receipts\Extraction\ResolvedQuantity;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 plan section 3, `LineQuantityResolver` rules 1 to 3 (AC-13, AC-14, AC-27, AC-28, AC-29).
 *
 * Shapes assumed (the plan leaves them open, the tests fix them):
 * - `LineQuantityState` (readonly): `?string $quantity, ?CatalogUnit $unit, QuantitySource $source, ?string $netPrice, ?string $catalogProductId`
 *   (`netPrice` = max(line price - discount, 0) or null; `catalogProductId` is only compared, never looked up).
 * - `(new LineQuantityResolver)->resolve(?LineQuantityState $before, LineQuantityState $after, bool $quantityTyped,
 *   ?CatalogUnit $productUnit, ?string $effectivePrice): ResolvedQuantity`
 *   `$before` is null at extraction (counts as "changed"). `$after` holds the line after the edit; when `$quantityTyped`
 *   is true its `quantity`/`unit` are what the owner typed (`quantity` null = cleared). `$productUnit` and
 *   `$effectivePrice` describe the linked product and are null when the line is unlinked, the product is not visible
 *   to the User, or it has no Effective price.
 * - `ResolvedQuantity` (readonly): `?string $quantity, ?CatalogUnit $unit, QuantitySource $source`.
 */
class LineQuantityResolverTest extends TestCase
{
    private function state(
        ?string $quantity = null,
        ?CatalogUnit $unit = null,
        QuantitySource $source = QuantitySource::Unknown,
        ?string $netPrice = '3.00',
        ?string $product = null,
    ): LineQuantityState {
        return new LineQuantityState($quantity, $unit, $source, $netPrice, $product);
    }

    private function resolve(
        ?LineQuantityState $before,
        LineQuantityState $after,
        bool $typed = false,
        ?CatalogUnit $productUnit = null,
        ?string $effective = null,
    ): ResolvedQuantity {
        return (new LineQuantityResolver)->resolve($before, $after, $typed, $productUnit, $effective);
    }

    private function assertResolved(ResolvedQuantity $r, ?string $quantity, ?CatalogUnit $unit, QuantitySource $source): void
    {
        $this->assertSame($quantity, $r->quantity);
        $this->assertSame($unit, $r->unit);
        $this->assertSame($source, $r->source);
    }

    // ---- rule 1: typed quantity

    public function test_ac29_typed_quantity_is_user_entered(): void
    {
        $before = $this->state();
        $after = $this->state('2.000', CatalogUnit::Kg);

        $this->assertResolved($this->resolve($before, $after, true), '2.000', CatalogUnit::Kg, QuantitySource::UserEntered);
    }

    public function test_ac29_typed_quantity_overrides_explicit_and_estimated_even_when_equal(): void
    {
        $explicit = $this->state('2.640', CatalogUnit::L, QuantitySource::Explicit);
        $this->assertResolved(
            $this->resolve($explicit, $this->state('2.640', CatalogUnit::L), true),
            '2.640', CatalogUnit::L, QuantitySource::UserEntered,
        );

        $estimated = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $this->assertResolved(
            $this->resolve($estimated, $this->state('2.000', CatalogUnit::Kg, product: 'p1'), true, CatalogUnit::Kg, '1.50'),
            '2.000', CatalogUnit::Kg, QuantitySource::UserEntered,
        );
    }

    public function test_ac29_typed_quantity_wins_over_a_simultaneous_link_or_price_change(): void
    {
        $before = $this->state(netPrice: '3.00');
        $after = $this->state('5.000', CatalogUnit::Kg, netPrice: '4.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, true, CatalogUnit::Kg, '1.00'), '5.000', CatalogUnit::Kg, QuantitySource::UserEntered);
    }

    public function test_ac29_clearing_the_quantity_without_a_priced_product_makes_it_unknown(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::UserEntered);
        $after = $this->state();

        $this->assertResolved($this->resolve($before, $after, true), null, null, QuantitySource::Unknown);
    }

    public function test_ac29_clearing_the_quantity_of_a_linked_priced_line_re_estimates_it(): void
    {
        // tasks.md A2: "cleared -> estimate or unknown" (plan rule 1 says unknown; see report)
        $before = $this->state('9.000', CatalogUnit::Kg, QuantitySource::UserEntered, '3.00', 'p1');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, true, CatalogUnit::Kg, '1.50'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);
    }

    // ---- rule 2: estimate on link / price change / extraction

    public function test_ac13_linking_a_line_without_quantity_estimates_it_in_the_product_unit(): void
    {
        $before = $this->state(netPrice: '3.00');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '1.5000'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);
    }

    public function test_ac13_estimate_is_in_whole_pieces_for_a_piece_product(): void
    {
        $before = $this->state(netPrice: '3.00');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $r = $this->resolve($before, $after, false, CatalogUnit::Piece, '1.2000');

        $this->assertSame(QuantitySource::Estimated, $r->source);
        $this->assertSame(CatalogUnit::Piece, $r->unit);
        $this->assertSame(0, bccomp('3', (string) $r->quantity, 3));
    }

    public function test_ac13_at_extraction_a_linked_priced_line_is_estimated(): void
    {
        $after = $this->state(netPrice: '1.50', product: 'p1');

        $this->assertResolved($this->resolve(null, $after, false, CatalogUnit::Kg, '1.00'), '1.500', CatalogUnit::Kg, QuantitySource::Estimated);
    }

    public function test_ac14_at_extraction_an_unlinked_line_stays_unknown(): void
    {
        $this->assertResolved($this->resolve(null, $this->state(), false), null, null, QuantitySource::Unknown);
    }

    public function test_ac14_at_extraction_an_explicit_quantity_is_kept(): void
    {
        $after = $this->state('2.640', CatalogUnit::L, QuantitySource::Explicit, '3.96', 'p1');

        $this->assertResolved($this->resolve(null, $after, false, CatalogUnit::L, '1.50'), '2.640', CatalogUnit::L, QuantitySource::Explicit);
    }

    public function test_ac28_price_change_recomputes_an_estimated_quantity(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $after = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '4.50', 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '1.5000'), '3.000', CatalogUnit::Kg, QuantitySource::Estimated);
    }

    public function test_ac28_price_change_estimates_an_unknown_quantity_when_linked_and_priced(): void
    {
        $before = $this->state(netPrice: null, product: 'p1');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '1.5000'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);
    }

    public function test_ac28_link_change_to_a_product_in_another_unit_changes_the_unit(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $after = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p2');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::L, '1.0000'), '3.000', CatalogUnit::L, QuantitySource::Estimated);
    }

    public function test_ac14_unlinking_an_estimated_line_makes_it_unknown(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $after = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', null);

        $this->assertResolved($this->resolve($before, $after, false), null, null, QuantitySource::Unknown);
    }

    public function test_ac14_removing_the_price_of_an_estimated_line_makes_it_unknown(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $after = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, null, 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '1.50'), null, null, QuantitySource::Unknown);
    }

    public function test_ac14_a_product_without_a_visible_effective_price_leaves_the_quantity_unknown(): void
    {
        $before = $this->state(netPrice: '3.00');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, null), null, null, QuantitySource::Unknown);
        $this->assertResolved($this->resolve($before, $after, false, null, null), null, null, QuantitySource::Unknown);
    }

    public function test_ac14_a_zero_effective_price_does_not_divide_by_zero(): void
    {
        $before = $this->state(netPrice: '3.00');
        $after = $this->state(netPrice: '3.00', product: 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '0.0000'), null, null, QuantitySource::Unknown);
    }

    // ---- rule 3: nothing else changes

    public function test_ac27_explicit_quantity_is_never_overwritten_by_a_link_or_price_change(): void
    {
        $before = $this->state('2.640', CatalogUnit::L, QuantitySource::Explicit, '3.96', null);
        $linked = $this->state('2.640', CatalogUnit::L, QuantitySource::Explicit, '3.96', 'p1');
        $repriced = $this->state('2.640', CatalogUnit::L, QuantitySource::Explicit, '1.00', 'p1');

        $this->assertResolved($this->resolve($before, $linked, false, CatalogUnit::Kg, '1.00'), '2.640', CatalogUnit::L, QuantitySource::Explicit);
        $this->assertResolved($this->resolve($linked, $repriced, false, CatalogUnit::Kg, '1.00'), '2.640', CatalogUnit::L, QuantitySource::Explicit);
    }

    public function test_ac27_user_entered_quantity_is_never_overwritten_by_a_link_or_price_change(): void
    {
        $before = $this->state('5.000', CatalogUnit::Kg, QuantitySource::UserEntered, '3.00', 'p1');
        $changedProduct = $this->state('5.000', CatalogUnit::Kg, QuantitySource::UserEntered, '3.00', 'p2');
        $changedPrice = $this->state('5.000', CatalogUnit::Kg, QuantitySource::UserEntered, '9.00', 'p1');

        $this->assertResolved($this->resolve($before, $changedProduct, false, CatalogUnit::L, '1.00'), '5.000', CatalogUnit::Kg, QuantitySource::UserEntered);
        $this->assertResolved($this->resolve($before, $changedPrice, false, CatalogUnit::Kg, '1.00'), '5.000', CatalogUnit::Kg, QuantitySource::UserEntered);
    }

    public function test_ac28_an_edit_that_changes_neither_product_nor_price_never_re_estimates(): void
    {
        // e.g. only the description or the unit text was edited
        $estimated = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $this->assertResolved($this->resolve($estimated, $estimated, false, CatalogUnit::Kg, '1.00'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);

        // even when the effective price moved meanwhile (spec 001 price changes are a later task)
        $this->assertResolved($this->resolve($estimated, $estimated, false, CatalogUnit::Kg, '5.00'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);

        // an unknown quantity on a linked, priced line is not estimated by an unrelated edit either
        $unknown = $this->state(netPrice: '3.00', product: 'p1');
        $this->assertResolved($this->resolve($unknown, $unknown, false, CatalogUnit::Kg, '1.50'), null, null, QuantitySource::Unknown);
    }

    public function test_ac28_equal_decimal_strings_count_as_an_unchanged_price(): void
    {
        $before = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');
        $after = $this->state('2.000', CatalogUnit::Kg, QuantitySource::Estimated, '3.00', 'p1');

        $this->assertResolved($this->resolve($before, $after, false, CatalogUnit::Kg, '2.00'), '2.000', CatalogUnit::Kg, QuantitySource::Estimated);
    }
}
