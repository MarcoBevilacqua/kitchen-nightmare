<?php

namespace Tests\Unit\Receipt;

use App\Enums\CatalogUnit;
use App\Receipts\Extraction\QuantityEstimator;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 R1 and plan section 3: `QuantityEstimator::estimate(string $netPrice, string $effectivePrice, CatalogUnit $unit): string`.
 * kg and l: net / effective rounded half-up to 3 decimals (returned with 3 decimals, e.g. "1.500").
 * piece: rounded half-up to a whole number, minimum 1 (returned as a decimal string; 3 decimals or none are both accepted here).
 */
class QuantityEstimatorTest extends TestCase
{
    private function estimate(string $net, string $effective, CatalogUnit $unit): string
    {
        return (new QuantityEstimator)->estimate($net, $effective, $unit);
    }

    private function assertPieces(string $expected, string $actual): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 3), "expected $expected pieces, got $actual");
    }

    public function test_ac13_r1_estimate_and_rounding(): void
    {
        // AC-13: 1,50 EUR at 1,00 EUR/kg is 1.500 kg
        $this->assertSame('1.500', $this->estimate('1.50', '1.00', CatalogUnit::Kg));
        $this->assertSame('2.083', $this->estimate('2.50', '1.20', CatalogUnit::Kg));
        $this->assertSame('0.333', $this->estimate('1.00', '3.00', CatalogUnit::L));
        $this->assertSame('0.667', $this->estimate('2.00', '3.00', CatalogUnit::Kg));
        $this->assertSame('2.000', $this->estimate('3.00', '1.5000', CatalogUnit::L));
    }

    public function test_ac13_r1_kg_and_l_round_half_up_at_the_third_decimal(): void
    {
        // 0.01 / 20 = 0.0005 exactly: half-up gives 0.001 (not banker's 0.000)
        $this->assertSame('0.001', $this->estimate('0.01', '20.0000', CatalogUnit::Kg));
        // 0.01 / 16 = 0.000625 -> 0.001; 0.01 / 40 = 0.00025 -> 0.000
        $this->assertSame('0.001', $this->estimate('0.01', '16', CatalogUnit::L));
        $this->assertSame('0.000', $this->estimate('0.01', '40', CatalogUnit::L));
        // 5.00 / 8.00 = 0.625 exact
        $this->assertSame('0.625', $this->estimate('5.00', '8.00', CatalogUnit::Kg));
    }

    public function test_ac13_r1_pieces_are_rounded_to_the_nearest_whole_number_half_up(): void
    {
        $this->assertPieces('4', $this->estimate('5.00', '1.2000', CatalogUnit::Piece));   // 4.1667
        $this->assertPieces('3', $this->estimate('3.00', '1.2000', CatalogUnit::Piece));   // 2.5 exactly
        $this->assertPieces('2', $this->estimate('1.80', '1.2000', CatalogUnit::Piece));   // 1.5 exactly
        $this->assertPieces('2', $this->estimate('2.40', '1.2000', CatalogUnit::Piece));   // 2
    }

    public function test_ac13_r1_pieces_have_a_minimum_of_1(): void
    {
        $this->assertPieces('1', $this->estimate('0.10', '1.2000', CatalogUnit::Piece));   // 0.083
        $this->assertPieces('1', $this->estimate('0.00', '1.2000', CatalogUnit::Piece));
        $this->assertPieces('1', $this->estimate('0.60', '1.2000', CatalogUnit::Piece));   // 0.5 -> 1
    }

    public function test_ac13_r1_uses_a_precise_division_before_rounding(): void
    {
        // BcMath keeps large quotients exact
        $this->assertSame('1000000000.000', $this->estimate('100000.00', '0.0001', CatalogUnit::Kg));
        // 1.00 / 2000.0010 = 0.00049999...: rounds to 0.000, not 0.001
        $this->assertSame('0.000', $this->estimate('1.00', '2000.0010', CatalogUnit::Kg));
    }
}
