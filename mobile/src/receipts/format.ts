/** Receipt formatting with plain string functions (no `Intl`), like `format/money.ts`. */
import type { CatalogUnit, QuantitySource, ReceiptPack, ReceiptStatus } from '../api/types';
import { strings } from '../i18n/it';

/** "2.640" -> "2,64": trailing zeros dropped, decimal comma. */
export function decimalToItalian(decimal: string): string {
  const [whole = '0', fraction = ''] = decimal.split('.');
  const trimmed = fraction.replace(/0+$/, '');
  return trimmed === '' ? whole : `${whole},${trimmed}`;
}

/** formatQuantity("2.640", "l") -> "2,64 l"; null (unknown) -> "—". */
export function formatQuantity(quantity: string | null, unit: CatalogUnit | null): string {
  if (quantity === null) {
    return strings.receipts.noQuantity;
  }
  const amount = decimalToItalian(quantity);
  if (unit === null) {
    return amount;
  }
  if (unit === 'piece') {
    return `${amount} ${amount === '1' ? 'pezzo' : 'pezzi'}`;
  }
  return `${amount} ${unit}`;
}

/** formatPack({ count: 4, size: "660.000", size_unit: "ml" }) -> "4 × 660 ml". */
export function formatPack(pack: ReceiptPack): string {
  return `${pack.count} × ${decimalToItalian(pack.size)} ${pack.size_unit}`;
}

/** Text shown next to a quantity, or `null` when nothing needs saying (`explicit`). */
export function quantitySourceLabel(source: QuantitySource): string | null {
  return strings.receipts.quantitySource[source];
}

export function statusLabel(status: ReceiptStatus): string {
  return strings.receipts.status[status];
}

/** "2026-12-05" -> "05/12/2026"; null -> "Data non disponibile" (AC-36). */
export function formatPurchaseDate(date: string | null): string {
  if (date === null) {
    return strings.receipts.dateUnavailable;
  }
  const [year = '', month = '', day = ''] = date.split('-');
  return `${day}/${month}/${year}`;
}

/** "05/12/2026" -> "2026-12-05"; null when it is not a real calendar date. */
export function parseItalianDate(text: string): string | null {
  const match = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(text.trim());
  if (match === null) {
    return null;
  }
  const day = Number(match[1]);
  const month = Number(match[2]);
  const year = Number(match[3]);
  // Date rolls 31/02 over to March, so a real date must come back unchanged.
  const check = new Date(Date.UTC(year, month - 1, day));
  if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) {
    return null;
  }
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}
