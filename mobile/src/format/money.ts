/**
 * Money and date formatting with plain string functions, no `Intl` (Hermes and Jest then give the same output).
 * The API sends prices as decimal strings with 4 decimals ("1.5000"); we never go through floats.
 */
import type { CatalogUnit } from '../api/types';

const UNIT_LABELS: Record<CatalogUnit, string> = { kg: 'kg', l: 'l', piece: 'pezzo' };

const MONTHS = [
  'gennaio',
  'febbraio',
  'marzo',
  'aprile',
  'maggio',
  'giugno',
  'luglio',
  'agosto',
  'settembre',
  'ottobre',
  'novembre',
  'dicembre',
];

export function unitLabel(unit: CatalogUnit): string {
  return UNIT_LABELS[unit];
}

/** formatAmount("1234.5000") -> "1.234,50" (rounded half up to cents, thousands separated by dots). */
export function formatAmount(decimal: string): string {
  const [whole = '0', fraction = ''] = decimal.split('.');
  // Work in whole cents as a BigInt-free integer: the third decimal decides the rounding.
  const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0').slice(0, 2));
  const roundUp = Number(fraction.charAt(2) || '0') >= 5 ? 1 : 0;
  const total = cents + roundUp;
  const euros = Math.floor(total / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const rest = (total % 100).toString().padStart(2, '0');
  return `${euros},${rest}`;
}

/** formatPrice("1.5000") -> "1,50 €". */
export function formatPrice(decimal: string): string {
  return `${formatAmount(decimal)} €`;
}

/** formatUnitPrice("0.3000", "piece") -> "0,30 €/pezzo". */
export function formatUnitPrice(decimal: string, unit: CatalogUnit): string {
  return `${formatPrice(decimal)}/${unitLabel(unit)}`;
}

/** formatRange("1.4000", "3.0000") -> "1,40–3,00"; null when the product has no range. */
export function formatRange(min: string | null, max: string | null): string | null {
  if (min === null || max === null) {
    return null;
  }
  return `${formatAmount(min)}–${formatAmount(max)}`;
}

/** formatReferenceMonth("2026-10") -> "ottobre 2026". */
export function formatReferenceMonth(yearMonth: string): string {
  const [year = '', month = ''] = yearMonth.split('-');
  return `${MONTHS[Number(month) - 1] ?? month} ${year}`;
}
