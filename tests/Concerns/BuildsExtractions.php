<?php

namespace Tests\Concerns;

use App\Enums\CatalogUnit;
use App\Models\CatalogProduct;
use App\Models\PriceOverride;
use App\Models\Province;
use App\Models\ReceiptDescriptionLink;
use App\Models\ReferencePrice;
use App\Models\User;
use App\Receipts\Extraction\ExtractedLine;
use App\Receipts\Extraction\ExtractedLineKind;
use App\Receipts\Extraction\ExtractedNotation;
use App\Receipts\Extraction\ExtractedReceipt;

/**
 * Builders for canned extractions and for the catalog data the extraction step reads (spec 002, task A4).
 */
trait BuildsExtractions
{
    protected function itemLine(string $description, string $amount, ?ExtractedNotation $notation = null): ExtractedLine
    {
        return new ExtractedLine(ExtractedLineKind::Item, strtoupper($description).'  '.$amount, $description, $amount, $notation ?? new ExtractedNotation);
    }

    protected function extraction(array $lines, ?string $store = 'Esselunga', ?string $date = '2026-12-05', ?string $total = '10.00', bool $isReceipt = true, bool $legible = true): ExtractedReceipt
    {
        return new ExtractedReceipt($isReceipt, $legible, $store, $date, $total, $lines);
    }

    /**
     * A User in a fresh Province, with the Roma Province present for the national fallback.
     *
     * @return array{0: User, 1: Province, 2: Province} user, user's province, Roma
     */
    protected function userWithProvinces(): array
    {
        $roma = Province::factory()->roma()->create();
        $province = Province::factory()->create();

        return [User::factory()->create(['province_id' => $province->id]), $province, $roma];
    }

    protected function productWithProvincePrice(Province $province, string $price, CatalogUnit $unit = CatalogUnit::Kg): CatalogProduct
    {
        $product = CatalogProduct::factory()->create(['unit' => $unit]);
        ReferencePrice::factory()->inProvince($province)->create(['catalog_product_id' => $product->id, 'price_avg' => $price, 'price_min' => $price, 'price_max' => $price]);

        return $product;
    }

    protected function rememberLink(User $user, string $printed, CatalogProduct $product): ReceiptDescriptionLink
    {
        return ReceiptDescriptionLink::factory()->create([
            'user_id' => $user->id,
            'description' => $printed,
            'description_key' => ReceiptDescriptionLink::key($printed),
            'catalog_product_id' => $product->id,
        ]);
    }

    protected function overridePrice(User $user, CatalogProduct $product, string $price): PriceOverride
    {
        return PriceOverride::factory()->create(['user_id' => $user->id, 'catalog_product_id' => $product->id, 'price' => $price]);
    }
}
