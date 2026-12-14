<?php

namespace App\Actions\Receipts;

use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptStatus;
use App\Models\CatalogProduct;
use App\Models\Receipt;
use App\Models\ReceiptDescriptionLink;
use App\Models\ReceiptLine;
use App\Receipts\Extraction\ExtractedReceipt;
use App\Receipts\Extraction\ExtractedReceiptNormalizer;
use App\Receipts\Extraction\LineQuantityResolver;
use App\Receipts\Extraction\LineQuantityState;
use Illuminate\Support\Facades\DB;

/**
 * Writes the result of an extraction on a `processing` Receipt: header, lines and the move to `to_review`,
 * or to `failed`/`unreadable` when the file is not a legible receipt (AC-8, AC-9, AC-13, AC-14, AC-15, AC-20, AC-21).
 */
class ApplyExtraction
{
    public function __construct(
        private readonly FailExtraction $failExtraction,
        private readonly ExtractedReceiptNormalizer $normalizer,
        private readonly LineQuantityResolver $resolver,
    ) {}

    public function __invoke(Receipt $receipt, ExtractedReceipt $extracted): void
    {
        if (! $extracted->isReceipt || ! $extracted->legible) {
            ($this->failExtraction)($receipt, ReceiptFailureReason::Unreadable);

            return;
        }

        DB::transaction(function () use ($receipt, $extracted): void {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->with('user')->first();

            if ($locked === null || $locked->status !== ReceiptStatus::Processing) {
                return;
            }

            $user = $locked->user;
            $normalized = $this->normalizer->normalize($extracted);

            $keys = [];
            foreach ($normalized->lines as $draft) {
                $keys[ReceiptDescriptionLink::key($draft->description)] = true;
            }

            /** @var array<string, int> $linked description_key => catalog_product_id */
            $linked = [];
            if ($keys !== [] && $user !== null) {
                $linked = ReceiptDescriptionLink::query()
                    ->where('user_id', $user->id)
                    ->whereIn('description_key', array_keys($keys))
                    ->whereIn('catalog_product_id', CatalogProduct::query()->visibleTo($user)->select('catalog_products.id'))
                    ->pluck('catalog_product_id', 'description_key')
                    ->all();
            }

            $products = collect();
            if ($linked !== [] && $user !== null) {
                $products = CatalogProduct::query()
                    ->withPricesFor($user)
                    ->whereIn('catalog_products.id', array_values($linked))
                    ->get()
                    ->keyBy('id');
            }

            $position = 0;
            foreach ($normalized->lines as $draft) {
                $position++;
                $productId = $draft->description === '' ? null : ($linked[ReceiptDescriptionLink::key($draft->description)] ?? null);
                $product = $productId === null ? null : $products->get($productId);
                $productId = $product?->id;

                $netPrice = $draft->linePrice === null ? null : $this->net($draft->linePrice, $draft->discount);
                $resolved = $this->resolver->resolve(
                    null,
                    new LineQuantityState($draft->quantity, $draft->unit, $draft->quantitySource, $netPrice, $productId === null ? null : (string) $productId),
                    false,
                    $product?->unit,
                    $product === null ? null : (is_string($product->getAttribute('effective_price')) ? $product->getAttribute('effective_price') : null),
                );

                ReceiptLine::query()->create([
                    'receipt_id' => $locked->id,
                    'position' => $position,
                    'kind' => $draft->kind,
                    'is_void_or_return' => $draft->isVoidOrReturn,
                    'raw_text' => $draft->rawText,
                    'description' => $draft->description,
                    'quantity' => $resolved->quantity,
                    'unit' => $resolved->unit,
                    'quantity_source' => $resolved->source,
                    'pack_count' => $draft->packCount,
                    'pack_size' => $draft->packSize,
                    'pack_size_unit' => $draft->packSizeUnit,
                    'unit_price' => $draft->unitPrice,
                    'line_price' => $draft->linePrice,
                    'discount' => $draft->discount,
                    'catalog_product_id' => $productId,
                ]);
            }

            $locked->forceFill([
                'status' => ReceiptStatus::ToReview,
                'store_name' => $normalized->storeName,
                'purchase_date' => $normalized->purchaseDate,
                'printed_total' => $normalized->printedTotal,
                'extracted_at' => now(),
            ])->save();

            $receipt->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function net(string $linePrice, string $discount): string
    {
        /** @var numeric-string $linePrice */
        /** @var numeric-string $discount */
        $net = bcsub($linePrice, $discount, 2);

        return bccomp($net, '0', 2) < 0 ? '0.00' : $net;
    }
}
