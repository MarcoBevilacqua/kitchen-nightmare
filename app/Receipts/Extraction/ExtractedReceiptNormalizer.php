<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;
use App\Enums\PackSizeUnit;
use App\Enums\QuantitySource;
use App\Enums\ReceiptLineKind;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;

/**
 * Turns the untrusted extraction into drafts that respect exactly the column bounds of `receipts` and
 * `receipt_lines` (plan section 3, B2). A bad per-line value never fails the receipt: it degrades the line.
 */
final class ExtractedReceiptNormalizer
{
    private const RAW_TEXT_MAX = 500;

    private const DESCRIPTION_MAX = 200;

    private const MONEY_LIMIT = '100000';

    private const QUANTITY_LIMIT = '1000000';

    private readonly DateTimeImmutable $now;

    public function __construct(?DateTimeImmutable $now = null)
    {
        $this->now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Rome'));
    }

    public function normalize(ExtractedReceipt $receipt): NormalizedReceipt
    {
        /** @var list<LineDraft> $drafts */
        $drafts = [];
        $lastItem = null;

        foreach ($receipt->lines as $line) {
            switch ($line->kind) {
                case ExtractedLineKind::NonItem:
                    break;

                case ExtractedLineKind::VoidOrReturn:
                    $drafts[] = $this->unrecognised($line, true);
                    $lastItem = null;
                    break;

                case ExtractedLineKind::Unclear:
                    $drafts[] = $this->unrecognised($line);
                    $lastItem = null;
                    break;

                case ExtractedLineKind::Item:
                    $item = $this->item($line);

                    if ($item === null) {
                        $drafts[] = $this->unrecognised($line);
                        $lastItem = null;
                    } else {
                        $drafts[] = $item;
                        $lastItem = array_key_last($drafts);
                    }
                    break;

                case ExtractedLineKind::Discount:
                    $discount = $this->discountAmount($line);
                    $current = $lastItem === null ? null : $drafts[$lastItem];

                    if ($discount === null || $current === null) {
                        $drafts[] = $this->unrecognised($line);
                        break;
                    }

                    /** @var numeric-string $currentDiscount */
                    $currentDiscount = $current->discount;
                    $sum = bcadd($currentDiscount, $discount, 2);

                    if (! DecimalMath::lessThan($sum, self::MONEY_LIMIT)) {
                        $drafts[] = $this->unrecognised($line);
                        break;
                    }

                    $drafts[$lastItem] = $this->withDiscount($current, $sum);
                    break;
            }
        }

        return new NormalizedReceipt(
            $this->storeName($receipt->storeName),
            $this->purchaseDate($receipt->purchaseDate),
            $this->printedTotal($receipt->printedTotal),
            $drafts,
        );
    }

    private function storeName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $squished = mb_substr(Str::squish($name), 0, 200);

        return $squished === '' ? null : $squished;
    }

    private function purchaseDate(?string $date): ?string
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();

        if ($parsed === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        $latest = $this->now->setTimezone(new DateTimeZone('Europe/Rome'))->modify('+1 day')->format('Y-m-d');

        return $date >= '2000-01-01' && $date <= $latest ? $date : null;
    }

    private function printedTotal(?string $total): ?string
    {
        $value = DecimalMath::parse($total);

        if ($value === null || DecimalMath::isNegative($value)) {
            return null;
        }

        $rounded = DecimalMath::round($value, 2);

        return DecimalMath::lessThan($rounded, self::MONEY_LIMIT) ? $rounded : null;
    }

    /**
     * @return numeric-string|null
     */
    private function discountAmount(ExtractedLine $line): ?string
    {
        $value = DecimalMath::parse($line->amount);

        if ($value === null) {
            return null;
        }

        $rounded = DecimalMath::round(ltrim($value, '-'), 2);

        return DecimalMath::lessThan($rounded, self::MONEY_LIMIT) ? $rounded : null;
    }

    private function withDiscount(LineDraft $draft, string $discount): LineDraft
    {
        return new LineDraft(
            $draft->kind, $draft->isVoidOrReturn, $draft->rawText, $draft->description, $draft->quantity, $draft->unit,
            $draft->quantitySource, $draft->packCount, $draft->packSize, $draft->packSizeUnit, $draft->unitPrice,
            $draft->linePrice, $discount,
        );
    }

    private function unrecognised(ExtractedLine $line, bool $isVoidOrReturn = false): LineDraft
    {
        return new LineDraft(
            ReceiptLineKind::Unrecognised, $isVoidOrReturn, mb_substr($line->rawText, 0, self::RAW_TEXT_MAX),
            mb_substr(Str::squish($line->description ?? ''), 0, self::DESCRIPTION_MAX),
            null, null, QuantitySource::Unknown, null, null, null, null, $line->kind === ExtractedLineKind::Item ? $this->linePrice($line) : null, '0.00',
        );
    }

    /**
     * @return numeric-string|null
     */
    private function linePrice(ExtractedLine $line): ?string
    {
        $value = DecimalMath::parse($line->amount);

        if ($value === null || DecimalMath::isNegative($value)) {
            return null;
        }

        $rounded = DecimalMath::round($value, 2);

        return DecimalMath::lessThan($rounded, self::MONEY_LIMIT) ? $rounded : null;
    }

    /**
     * An item draft, or null when the line cannot be an item (unparsable, negative or out-of-range price, too long a description).
     */
    private function item(ExtractedLine $line): ?LineDraft
    {
        $price = $this->linePrice($line);
        $description = Str::squish($line->description ?? '');

        if ($price === null || mb_strlen($description) > self::DESCRIPTION_MAX) {
            return null;
        }

        $quantity = null;
        $unit = null;
        $source = QuantitySource::Unknown;
        $packCount = null;
        $packSize = null;
        $packUnit = null;
        $unitPrice = null;

        $notation = match ($line->notation->type) {
            'pack' => $this->pack($line->notation),
            'multi' => $this->multi($line->notation),
            'weighed' => $this->weighed($line->notation),
            default => null,
        };

        if ($notation !== null) {
            $quantity = $notation['quantity'];
            $unit = $notation['unit'];
            $source = QuantitySource::Explicit;
            $packCount = $notation['packCount'] ?? null;
            $packSize = $notation['packSize'] ?? null;
            $packUnit = $notation['packUnit'] ?? null;
            $unitPrice = $notation['unitPrice'] ?? null;
            $price = $notation['linePrice'] ?? $price;
        }

        return new LineDraft(
            ReceiptLineKind::Item, false, mb_substr($line->rawText, 0, self::RAW_TEXT_MAX), $description,
            $quantity, $unit, $source, $packCount, $packSize, $packUnit, $unitPrice, $price, '0.00',
        );
    }

    /**
     * @return array{quantity: string, unit: CatalogUnit, packCount: int, packSize: string, packUnit: PackSizeUnit}|null
     */
    private function pack(ExtractedNotation $notation): ?array
    {
        $count = $notation->count;
        $size = $this->positiveDecimal($notation->size, 3, '10000000');
        $packUnit = PackSizeUnit::tryFrom(strtolower(trim((string) $notation->sizeUnit)));

        if ($count === null || $count < 1 || $count > 1000 || $size === null || $packUnit === null) {
            return null;
        }

        [$unit, $factor] = $packUnit->toBase();
        $total = DecimalMath::round(bcmul(bcmul((string) $count, $size, 3), $factor, 9), 3);

        if (bccomp($total, '0', 3) <= 0 || ! DecimalMath::lessThan($total, self::QUANTITY_LIMIT)) {
            return null;
        }

        return ['quantity' => $total, 'unit' => $unit, 'packCount' => $count, 'packSize' => $size, 'packUnit' => $packUnit];
    }

    /**
     * @return array{quantity: string, unit: CatalogUnit, unitPrice: string, linePrice: string}|null
     */
    private function multi(ExtractedNotation $notation): ?array
    {
        $count = $notation->count;
        $unitPrice = $this->moneyDecimal($notation->unitPrice, 4);

        if ($count === null || $count < 1 || $count >= (int) self::QUANTITY_LIMIT || $unitPrice === null) {
            return null;
        }

        $linePrice = DecimalMath::round(bcmul((string) $count, $unitPrice, 4), 2);

        if (! DecimalMath::lessThan($linePrice, self::MONEY_LIMIT)) {
            return null;
        }

        return [
            'quantity' => bcadd((string) $count, '0', 3),
            'unit' => CatalogUnit::Piece,
            'unitPrice' => $unitPrice,
            'linePrice' => $linePrice,
        ];
    }

    /**
     * @return array{quantity: string, unit: CatalogUnit, unitPrice: string|null}|null
     */
    private function weighed(ExtractedNotation $notation): ?array
    {
        $weight = DecimalMath::parse($notation->weight);
        $weightUnit = strtolower(trim((string) $notation->weightUnit));

        if ($weight === null || ! in_array($weightUnit, ['g', 'kg'], true) || DecimalMath::isNegative($weight)) {
            return null;
        }

        $kilograms = DecimalMath::round($weightUnit === 'g' ? bcmul($weight, '0.001', strlen($weight) + 3) : $weight, 3);

        if (bccomp($kilograms, '0', 3) <= 0 || ! DecimalMath::lessThan($kilograms, self::QUANTITY_LIMIT)) {
            return null;
        }

        $unitPrice = null;

        if ($notation->unitPrice !== null) {
            $unitPrice = $this->moneyDecimal($notation->unitPrice, 4);

            if ($unitPrice === null) {
                return null;
            }
        }

        return ['quantity' => $kilograms, 'unit' => CatalogUnit::Kg, 'unitPrice' => $unitPrice];
    }

    /**
     * A strictly positive decimal rounded to `$scale` decimals and below `$limit`, or null.
     *
     * @param  numeric-string  $limit
     * @return numeric-string|null
     */
    private function positiveDecimal(?string $raw, int $scale, string $limit): ?string
    {
        $value = DecimalMath::parse($raw);

        if ($value === null || DecimalMath::isNegative($value)) {
            return null;
        }

        $rounded = DecimalMath::round($value, $scale);

        return bccomp($rounded, '0', $scale) > 0 && DecimalMath::lessThan($rounded, $limit) ? $rounded : null;
    }

    /**
     * A decimal in [0, 100000) rounded to `$scale` decimals, or null.
     *
     * @return numeric-string|null
     */
    private function moneyDecimal(?string $raw, int $scale): ?string
    {
        $value = DecimalMath::parse($raw);

        if ($value === null || DecimalMath::isNegative($value)) {
            return null;
        }

        $rounded = DecimalMath::round($value, $scale);

        return DecimalMath::lessThan($rounded, self::MONEY_LIMIT) ? $rounded : null;
    }
}
