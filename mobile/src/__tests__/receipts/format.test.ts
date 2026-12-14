/** Spec 002, M1: receipt formatting helpers. AC-10, AC-35, AC-36. */
import {
  formatPack,
  formatPurchaseDate,
  formatQuantity,
  parseItalianDate,
  quantitySourceLabel,
  statusLabel,
} from '../../receipts/format';

describe('formatQuantity and formatPack', () => {
  it('AC-10 formats 4 × 660 ml and 2,64 l', () => {
    expect(formatPack({ count: 4, size: '660.000', size_unit: 'ml' })).toBe('4 × 660 ml');
    expect(formatQuantity('2.640', 'l')).toBe('2,64 l');
  });

  it('keeps the needed decimals and handles pieces', () => {
    expect(formatQuantity('0.856', 'kg')).toBe('0,856 kg');
    expect(formatQuantity('2.000', 'piece')).toBe('2 pezzi');
    expect(formatQuantity('1.000', 'piece')).toBe('1 pezzo');
  });

  it('AC-35 an unknown quantity is a dash', () => {
    expect(formatQuantity(null, null)).toBe('—');
  });
});

describe('labels', () => {
  it('AC-35 source labels', () => {
    expect(quantitySourceLabel('estimated')).toBe('stimata');
    expect(quantitySourceLabel('unknown')).toBe('quantità sconosciuta');
    expect(quantitySourceLabel('user_entered')).toBe('inserita da te');
    expect(quantitySourceLabel('explicit')).toBeNull();
  });

  it('labels every status', () => {
    expect(statusLabel('processing')).toBe('In elaborazione');
    expect(statusLabel('to_review')).toBe('Da rivedere');
    expect(statusLabel('confirmed')).toBe('Confermato');
    expect(statusLabel('failed')).toBe('Non riuscito');
  });
});

describe('dates', () => {
  it('formats a date as gg/mm/aaaa', () => {
    expect(formatPurchaseDate('2026-12-05')).toBe('05/12/2026');
  });

  it('AC-36 null date is Data non disponibile', () => {
    expect(formatPurchaseDate(null)).toBe('Data non disponibile');
  });

  it('parseItalianDate', () => {
    expect(parseItalianDate('05/12/2026')).toBe('2026-12-05');
    expect(parseItalianDate(' 5/12/2026 ')).toBe('2026-12-05');
    expect(parseItalianDate('31/02/2026')).toBeNull(); // no such day
    expect(parseItalianDate('2026-12-05')).toBeNull();
    expect(parseItalianDate('')).toBeNull();
  });
});
