/** Catalog endpoints (plan §4 of spec 001). Each function unwraps the `{ data }` envelope. */
import { apiRequest } from './client';
import type { CatalogProduct, DataWrapper, SetOverridePayload } from './types';

export async function listCatalogProducts(): Promise<CatalogProduct[]> {
  const res = await apiRequest<DataWrapper<CatalogProduct[]>>('/catalog-products');
  return res.data;
}

export async function getCatalogProduct(id: string): Promise<CatalogProduct> {
  const res = await apiRequest<DataWrapper<CatalogProduct>>(`/catalog-products/${id}`);
  return res.data;
}

export async function setOverride(id: string, payload: SetOverridePayload): Promise<CatalogProduct> {
  const res = await apiRequest<DataWrapper<CatalogProduct>>(`/catalog-products/${id}/override`, {
    method: 'PUT',
    body: payload,
  });
  return res.data;
}

/** 204 No Content (also when there was no Override). */
export async function removeOverride(id: string): Promise<void> {
  await apiRequest<void>(`/catalog-products/${id}/override`, { method: 'DELETE' });
}
