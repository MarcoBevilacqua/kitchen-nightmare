/** Spec 001, M1: money and date formatting without `Intl` (plan §5). AC-9 (range, "ottobre 2026"). */
import {
  formatPrice,
  formatRange,
  formatReferenceMonth,
  formatUnitPrice,
  unitLabel,
} from '../../format/money';

describe('formatPrice', () => {
  it.each([
    ['1.5000', '1,50 €'],
    ['0.3000', '0,30 €'],
    ['12', '12,00 €'],
    ['0', '0,00 €'],
    ['1234.5', '1.234,50 €'],
  ])('AC-9 formats %s as %s', (input, expected) => {
    expect(formatPrice(input)).toBe(expected);
  });

  it.each([
    ['1.2049', '1,20 €'],
    ['1.2050', '1,21 €'],
    ['0.9950', '1,00 €'],
  ])('AC-9 rounds %s half up to cents (%s)', (input, expected) => {
    expect(formatPrice(input)).toBe(expected);
  });
});

describe('unitLabel', () => {
  it.each([
    ['kg', 'kg'],
    ['l', 'l'],
    ['piece', 'pezzo'],
  ] as const)('AC-9 maps %s to %s', (unit, expected) => {
    expect(unitLabel(unit)).toBe(expected);
  });
});

describe('formatUnitPrice', () => {
  it('AC-9 adds the unit to the price', () => {
    expect(formatUnitPrice('0.3000', 'piece')).toBe('0,30 €/pezzo');
    expect(formatUnitPrice('1.2000', 'kg')).toBe('1,20 €/kg');
    expect(formatUnitPrice('0.9000', 'l')).toBe('0,90 €/l');
  });
});

describe('formatRange', () => {
  it('AC-9 joins min and max with an en dash', () => {
    expect(formatRange('1.4000', '3.0000')).toBe('1,40–3,00');
  });

  it('AC-9 returns null when there is no range', () => {
    expect(formatRange(null, null)).toBeNull();
  });
});

describe('formatReferenceMonth', () => {
  it('AC-9 writes the month in Italian', () => {
    expect(formatReferenceMonth('2026-10')).toBe('ottobre 2026');
    expect(formatReferenceMonth('2026-01')).toBe('gennaio 2026');
    expect(formatReferenceMonth('2025-12')).toBe('dicembre 2025');
  });
});
