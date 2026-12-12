import type { CatalogProduct } from '../api/types';

/** Keeps the products whose name contains `text` (trimmed, case-insensitive). Blank text keeps all. Order is kept. */
export function filterByName(products: CatalogProduct[], text: string): CatalogProduct[] {
  const needle = text.trim().toLowerCase();
  if (needle === '') {
    return products;
  }
  return products.filter((product) => product.name.toLowerCase().includes(needle));
}
