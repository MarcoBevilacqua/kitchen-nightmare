/** Spec 001, M1: name filter of the Reference price list. */
import type { CatalogProduct } from '../../api/types';
import { filterByName } from '../../catalog/filter';

function makeProduct(id: string, name: string): CatalogProduct {
  return {
    id,
    name,
    unit: 'kg',
    category: null,
    price: '1.0000',
    user_price: null,
    is_overridden: false,
    catalog_price: null,
  };
}

const products = [
  makeProduct('1', 'Patate Comuni Lunghe'),
  makeProduct('2', 'Pomodori'),
  makeProduct('3', 'Latte intero'),
];

describe('filterByName', () => {
  it('AC-47 filters by name ignoring case', () => {
    expect(filterByName(products, 'PATATE').map((p) => p.id)).toEqual(['1']);
    expect(filterByName(products, 'comuni').map((p) => p.id)).toEqual(['1']);
  });

  it('AC-47 matches anywhere in the name and keeps the order', () => {
    expect(filterByName(products, 'o').map((p) => p.id)).toEqual(['1', '2', '3']);
    expect(filterByName(products, 'tte').map((p) => p.id)).toEqual(['3']);
  });

  it('AC-47 trims the text, and blank text returns everything', () => {
    expect(filterByName(products, '  pomodori ').map((p) => p.id)).toEqual(['2']);
    expect(filterByName(products, '   ')).toEqual(products);
    expect(filterByName(products, '')).toEqual(products);
  });

  it('AC-47 returns an empty list when nothing matches', () => {
    expect(filterByName(products, 'zzz')).toEqual([]);
  });
});
