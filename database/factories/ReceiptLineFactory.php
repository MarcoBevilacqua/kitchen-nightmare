<?php

namespace Database\Factories;

use App\Enums\CatalogUnit;
use App\Enums\PackSizeUnit;
use App\Enums\QuantitySource;
use App\Enums\ReceiptLineKind;
use App\Models\CatalogProduct;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use BcMath\Number;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptLine>
 */
class ReceiptLineFactory extends Factory
{
    /**
     * A priced item with an unknown quantity.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $description = fake()->unique()->lexify('????? ?????');

        return [
            'receipt_id' => Receipt::factory(),
            'position' => 1,
            'kind' => ReceiptLineKind::Item,
            'is_void_or_return' => false,
            'raw_text' => strtoupper($description).'   1,50',
            'description' => $description,
            'quantity' => null,
            'unit' => null,
            'quantity_source' => QuantitySource::Unknown,
            'pack_count' => null,
            'pack_size' => null,
            'pack_size_unit' => null,
            'unit_price' => null,
            'line_price' => '1.50',
            'discount' => '0.00',
            'catalog_product_id' => null,
        ];
    }

    public function item(): static
    {
        return $this->state(['kind' => ReceiptLineKind::Item, 'is_void_or_return' => false]);
    }

    /**
     * A line the owner still has to resolve: keeps raw text, description and the amount read, nothing else (N3).
     */
    public function unrecognised(): static
    {
        return $this->state([
            'kind' => ReceiptLineKind::Unrecognised,
            'is_void_or_return' => false,
            'quantity' => null,
            'unit' => null,
            'quantity_source' => QuantitySource::Unknown,
            'pack_count' => null,
            'pack_size' => null,
            'pack_size_unit' => null,
            'unit_price' => null,
            'discount' => '0.00',
            'catalog_product_id' => null,
        ]);
    }

    public function voidOrReturn(): static
    {
        return $this->unrecognised()->state(['is_void_or_return' => true]);
    }

    /**
     * A pack such as 4 x 660 ml: the quantity is the converted total (2.640 l).
     */
    /**
     * @param  numeric-string  $size
     */
    public function pack(int $count, string $size, PackSizeUnit $sizeUnit): static
    {
        [$unit, $factor] = $sizeUnit->toBase();
        $quantity = (new Number($size))->mul($count)->mul($factor)->round(3);

        return $this->state([
            'pack_count' => $count,
            'pack_size' => $size,
            'pack_size_unit' => $sizeUnit,
            'quantity' => (string) $quantity,
            'unit' => $unit,
            'quantity_source' => QuantitySource::Explicit,
        ]);
    }

    /**
     * N pieces at a unit price (AC-11): line price = N x price rounded half-up to cents.
     */
    /**
     * @param  numeric-string  $unitPrice
     */
    public function multi(int $count, string $unitPrice): static
    {
        return $this->state([
            'quantity' => (string) new Number($count),
            'unit' => CatalogUnit::Piece,
            'quantity_source' => QuantitySource::Explicit,
            'unit_price' => $unitPrice,
            'line_price' => (string) (new Number($unitPrice))->mul($count)->round(2),
        ]);
    }

    /**
     * A weighed item (AC-12): kg and the price per kg.
     */
    /**
     * @param  numeric-string  $kg
     * @param  numeric-string  $pricePerKg
     */
    public function weighed(string $kg, string $pricePerKg): static
    {
        return $this->state([
            'quantity' => $kg,
            'unit' => CatalogUnit::Kg,
            'quantity_source' => QuantitySource::Explicit,
            'unit_price' => $pricePerKg,
            'line_price' => (string) (new Number($kg))->mul($pricePerKg)->round(2),
        ]);
    }

    public function estimated(CatalogProduct $product, string $quantity): static
    {
        return $this->state([
            'catalog_product_id' => $product->id,
            'quantity' => $quantity,
            'unit' => $product->unit,
            'quantity_source' => QuantitySource::Estimated,
        ]);
    }

    public function unknownQuantity(): static
    {
        return $this->state(['quantity' => null, 'unit' => null, 'quantity_source' => QuantitySource::Unknown]);
    }

    public function userEntered(string $quantity, CatalogUnit $unit): static
    {
        return $this->state([
            'quantity' => $quantity,
            'unit' => $unit,
            'quantity_source' => QuantitySource::UserEntered,
        ]);
    }

    public function linkedTo(CatalogProduct $product): static
    {
        return $this->state(['catalog_product_id' => $product->id]);
    }

    public function withDiscount(string $discount): static
    {
        return $this->state(['discount' => $discount]);
    }
}
