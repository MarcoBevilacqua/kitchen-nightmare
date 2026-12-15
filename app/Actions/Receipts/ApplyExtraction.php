<?php

namespace App\Actions\Receipts;

use App\Enums\QuantitySource;
use App\Enums\ReceiptFailureReason;
use App\Enums\ReceiptLineKind;
use App\Enums\ReceiptStatus;
use App\Models\CatalogProduct;
use App\Models\Receipt;
use App\Models\ReceiptDescriptionLink;
use App\Models\ReceiptLine;
use App\Models\User;
use App\Receipts\Extraction\ExtractedReceipt;
use App\Receipts\Extraction\ExtractedReceiptNormalizer;
use App\Receipts\Extraction\LineDraft;
use App\Receipts\Extraction\LineQuantityResolver;
use App\Receipts\Extraction\LineQuantityState;
use App\Receipts\Extraction\ResolvedQuantity;
use App\Receipts\Matching\MatchCandidate;
use App\Receipts\Matching\ProductMatcher;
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
        private readonly ProductMatcher $matcher,
        private readonly ConfirmReceiptAutomatically $confirmAutomatically,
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

            $now = now()->startOfSecond();
            $user = $locked->user;
            $normalized = $this->normalizer->normalize($extracted);

            /** @var array<string, int> $linked description_key => catalog_product_id */
            $linked = $this->rememberedLinks($user, $normalized->lines);

            $candidates = $this->candidatesFor($user, $normalized->lines, $linked);
            $automatic = [];
            foreach ($normalized->lines as $index => $draft) {
                if (! $this->isLinkable($draft) || isset($linked[ReceiptDescriptionLink::key($draft->description)])) {
                    continue;
                }

                $automatic[$index] = $this->matcher->match($draft->description, $draft->unit, $candidates)->catalogProductId;
            }

            $linkedIds = array_values(array_unique(array_merge(array_values($linked), array_filter($automatic))));
            $products = collect();
            if ($linkedIds !== [] && $user !== null) {
                $products = CatalogProduct::query()
                    ->withPricesFor($user)
                    ->whereIn('catalog_products.id', $linkedIds)
                    ->get()
                    ->keyBy('id');
            }

            $position = 0;
            foreach ($normalized->lines as $index => $draft) {
                $position++;
                $productId = null;
                if ($this->isLinkable($draft)) {
                    $productId = $linked[ReceiptDescriptionLink::key($draft->description)] ?? $automatic[$index] ?? null;
                }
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

                if ($resolved->source === QuantitySource::Estimated && $this->outOfRange($resolved->quantity)) {
                    $resolved = new ResolvedQuantity(null, null, QuantitySource::Unknown);
                }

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
                'extracted_at' => $now,
            ])->save();

            ($this->confirmAutomatically)($locked, $now);

            $receipt->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * @param  list<LineDraft>  $drafts
     * @return array<string, int> description_key => catalog_product_id, only products the User can still see
     */
    private function rememberedLinks(?User $user, array $drafts): array
    {
        $keys = [];
        foreach ($drafts as $draft) {
            if ($this->isLinkable($draft)) {
                $keys[ReceiptDescriptionLink::key($draft->description)] = true;
            }
        }

        if ($keys === [] || $user === null) {
            return [];
        }

        /** @var array<string, int> */
        return ReceiptDescriptionLink::query()
            ->where('user_id', $user->id)
            ->whereIn('description_key', array_keys($keys))
            ->whereIn('catalog_product_id', CatalogProduct::query()->visibleTo($user)->select('catalog_products.id'))
            ->pluck('catalog_product_id', 'description_key')
            ->all();
    }

    /**
     * The User's visible products, loaded once, only when some line still needs matching (plan D8).
     *
     * @param  list<LineDraft>  $drafts
     * @param  array<string, int>  $linked
     * @return list<MatchCandidate>
     */
    private function candidatesFor(?User $user, array $drafts, array $linked): array
    {
        if ($user === null) {
            return [];
        }

        $needsMatching = false;
        foreach ($drafts as $draft) {
            if ($this->isLinkable($draft) && ! isset($linked[ReceiptDescriptionLink::key($draft->description)])) {
                $needsMatching = true;
                break;
            }
        }

        if (! $needsMatching) {
            return [];
        }

        $candidates = [];
        $products = CatalogProduct::query()
            ->visibleTo($user)
            ->select(['catalog_products.id', 'catalog_products.name', 'catalog_products.unit'])
            ->orderBy('catalog_products.id')
            ->get();

        foreach ($products as $product) {
            $candidates[] = new MatchCandidate($product->id, $product->name, $product->unit);
        }

        return $candidates;
    }

    private function isLinkable(LineDraft $draft): bool
    {
        return $draft->kind === ReceiptLineKind::Item && ! $draft->isVoidOrReturn && $draft->description !== '';
    }

    private function outOfRange(?string $quantity): bool
    {
        if ($quantity === null) {
            return false;
        }

        /** @var numeric-string $quantity */
        return bccomp($quantity, '1000000', 3) >= 0 || bccomp($quantity, '0', 3) < 0;
    }

    private function net(string $linePrice, string $discount): string
    {
        /** @var numeric-string $linePrice */
        /** @var numeric-string $discount */
        $net = bcsub($linePrice, $discount, 2);

        return bccomp($net, '0', 2) < 0 ? '0.00' : $net;
    }
}
