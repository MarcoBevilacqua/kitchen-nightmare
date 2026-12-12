<?php

namespace App\Concerns;

/**
 * Accepts prices typed the Italian way ("1,50 €", "1.234,56") or with a dot ("2.5").
 */
trait NormalizesDecimalInput
{
    /**
     * Trim, drop the euro sign and spaces; when a comma is present, drop dot thousands separators and
     * turn the comma into a dot. Returns null unless the result is a plain decimal number.
     */
    public static function normaliseDecimal(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = str_replace(['€', ' ', "\u{00A0}"], '', trim($value));

        if (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', str_replace('.', '', $clean));
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $clean) === 1 ? $clean : null;
    }

    /**
     * Normalise `price` when it is a string; anything unparsable is left as typed so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $price = $this->input('price');

        if (is_string($price)) {
            $this->merge(['price' => self::normaliseDecimal($price) ?? $price]);
        }
    }
}
