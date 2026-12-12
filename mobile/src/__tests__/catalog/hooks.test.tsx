/** Spec 001, M1: catalog hooks. AC-9 (detail), AC-3 and AC-8 (override set and removed keep the caches in step). */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';
import type { ReactNode } from 'react';

import * as catalogApi from '../../api/catalog';
import type { CatalogProduct } from '../../api/types';
import {
  useCatalogProduct,
  useCatalogProducts,
  useRemoveOverride,
  useSetOverride,
} from '../../catalog/hooks';

jest.mock('../../api/catalog');

const listCatalogProducts = jest.mocked(catalogApi.listCatalogProducts);
const getCatalogProduct = jest.mocked(catalogApi.getCatalogProduct);
const setOverride = jest.mocked(catalogApi.setOverride);
const removeOverride = jest.mocked(catalogApi.removeOverride);

function makeProduct(overrides: Partial<CatalogProduct> = {}): CatalogProduct {
  return {
    id: 'p1',
    name: 'Patate',
    unit: 'kg',
    category: 'orto',
    price: '1.2000',
    user_price: null,
    is_overridden: false,
    catalog_price: {
      average: '1.2000',
      min: '1.0000',
      max: '1.5000',
      reference_month: '2026-10',
      source_name: 'MIMIT',
      is_roma_price: false,
    },
    ...overrides,
  };
}

let client: QueryClient;

function wrapper({ children }: { children: ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.resetAllMocks();
  // Fresh client per test; no retries so failures show at once.
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

describe('useCatalogProducts', () => {
  it('AC-5 loads the list under the catalog-products key', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    const { result } = await renderHook(() => useCatalogProducts(), { wrapper });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(result.current.data).toEqual([makeProduct()]);
    expect(client.getQueryData(['catalog-products'])).toEqual([makeProduct()]);
  });
});

describe('useCatalogProduct', () => {
  it('AC-9 starts from the list cache and does not need the list to be fresh', async () => {
    client.setQueryData(['catalog-products'], [makeProduct()]);
    // Controlled promise: the awaited renderHook would otherwise let a mockResolvedValue settle
    // before the assertion below, making "data is still the list copy" a race.
    let resolveDetail: (product: CatalogProduct) => void = () => {};
    getCatalogProduct.mockReturnValue(
      new Promise<CatalogProduct>((resolve) => {
        resolveDetail = resolve;
      }),
    );

    const { result } = await renderHook(() => useCatalogProduct('p1'), { wrapper });

    // initialData: the list copy is shown while the detail request is still pending
    expect(result.current.data?.name).toBe('Patate');
    expect(result.current.isFetching).toBe(true);
    await act(async () => {
      resolveDetail(makeProduct({ name: 'Patate (dettaglio)' }));
    });
    await waitFor(() => expect(result.current.data?.name).toBe('Patate (dettaglio)'));
    expect(getCatalogProduct).toHaveBeenCalledWith('p1');
  });

  it('AC-9 fetches the detail when the list is not cached', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    const { result } = await renderHook(() => useCatalogProduct('p1'), { wrapper });

    await waitFor(() => expect(result.current.data).toEqual(makeProduct()));
    expect(getCatalogProduct).toHaveBeenCalledWith('p1');
  });

  it('AC-37 exposes the error when the product is not found', async () => {
    getCatalogProduct.mockRejectedValue(new Error('404'));
    const { result } = await renderHook(() => useCatalogProduct('nope'), { wrapper });

    await waitFor(() => expect(result.current.isError).toBe(true));
  });
});

describe('useSetOverride', () => {
  it('AC-3 updates the detail cache with the answer and invalidates the list', async () => {
    const updated = makeProduct({ user_price: '2.0000', price: '2.0000', is_overridden: true });
    setOverride.mockResolvedValue(updated);
    client.setQueryData(['catalog-products'], [makeProduct()]);
    client.setQueryData(['catalog-products', 'p1'], makeProduct());

    const { result } = await renderHook(() => useSetOverride('p1'), { wrapper });
    await act(async () => {
      result.current.mutate({ price: '2,00' });
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(setOverride).toHaveBeenCalledWith('p1', { price: '2,00' });
    expect(client.getQueryData(['catalog-products', 'p1'])).toEqual(updated);
    expect(client.getQueryState(['catalog-products'])?.isInvalidated).toBe(true);
  });

  it('AC-3 a refused price surfaces the error and leaves the caches alone', async () => {
    setOverride.mockRejectedValue(new Error('422'));
    client.setQueryData(['catalog-products', 'p1'], makeProduct());

    const { result } = await renderHook(() => useSetOverride('p1'), { wrapper });
    await act(async () => {
      result.current.mutate({ price: 'abc' });
    });

    await waitFor(() => expect(result.current.isError).toBe(true));
    expect(client.getQueryData(['catalog-products', 'p1'])).toEqual(makeProduct());
  });
});

describe('useRemoveOverride', () => {
  it('AC-8 invalidates the list and the detail', async () => {
    removeOverride.mockResolvedValue(undefined);
    client.setQueryData(['catalog-products'], [makeProduct()]);
    client.setQueryData(['catalog-products', 'p1'], makeProduct());

    const { result } = await renderHook(() => useRemoveOverride('p1'), { wrapper });
    await act(async () => {
      result.current.mutate();
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(removeOverride).toHaveBeenCalledWith('p1');
    expect(client.getQueryState(['catalog-products'])?.isInvalidated).toBe(true);
    expect(client.getQueryState(['catalog-products', 'p1'])?.isInvalidated).toBe(true);
  });
});
