<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;
use App\Enums\QuantitySource;

/**
 * Decides quantity, unit and source of a line after an edit (plan section 3, rules 1 to 3).
 */
final class LineQuantityResolver
{
    public function __construct(private readonly QuantityEstimator $estimator = new QuantityEstimator) {}

    public function resolve(
        ?LineQuantityState $before,
        LineQuantityState $after,
        bool $quantityTyped,
        ?CatalogUnit $productUnit,
        ?string $effectivePrice,
    ): ResolvedQuantity {
        // Rule 1: a typed quantity is the owner's; typing null clears it and falls through to rule 2.
        if ($quantityTyped && $after->quantity !== null) {
            return new ResolvedQuantity($after->quantity, $after->unit, QuantitySource::UserEntered);
        }

        // Rule 2: link or price changed (or extraction, or a cleared quantity) on an estimated or unknown quantity.
        $recompute = $quantityTyped || $this->changed($before, $after);
        $replaceable = $quantityTyped || in_array($after->source, [QuantitySource::Estimated, QuantitySource::Unknown], true);

        if ($recompute && $replaceable) {
            return $this->estimate($after, $productUnit, $effectivePrice);
        }

        // Rule 3: nothing changes.
        return new ResolvedQuantity($after->quantity, $after->unit, $after->source);
    }

    private function changed(?LineQuantityState $before, LineQuantityState $after): bool
    {
        if ($before === null || $before->catalogProductId !== $after->catalogProductId) {
            return true;
        }

        if ($before->netPrice === null || $after->netPrice === null) {
            return $before->netPrice !== $after->netPrice;
        }

        /** @var numeric-string $previous */
        $previous = $before->netPrice;
        /** @var numeric-string $current */
        $current = $after->netPrice;

        return bccomp($previous, $current, 4) !== 0;
    }

    private function estimate(LineQuantityState $after, ?CatalogUnit $productUnit, ?string $effectivePrice): ResolvedQuantity
    {
        /** @var numeric-string|null $effectivePrice */
        if (
            $after->catalogProductId !== null
            && $after->netPrice !== null
            && $productUnit !== null
            && $effectivePrice !== null
            && bccomp($effectivePrice, '0', 4) > 0
        ) {
            return new ResolvedQuantity(
                $this->estimator->estimate($after->netPrice, $effectivePrice, $productUnit),
                $productUnit,
                QuantitySource::Estimated,
            );
        }

        return new ResolvedQuantity(null, null, QuantitySource::Unknown);
    }
}
