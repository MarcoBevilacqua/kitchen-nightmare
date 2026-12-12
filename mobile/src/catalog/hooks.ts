/** TanStack Query hooks for the Reference price catalog. Screens use these, never the API functions directly. */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { getCatalogProduct, listCatalogProducts, removeOverride, setOverride } from '../api/catalog';
import type { ApiError } from '../api/client';
import type { CatalogProduct } from '../api/types';

const LIST_KEY = ['catalog-products'] as const;
const detailKey = (id: string) => ['catalog-products', id] as const;

export function useCatalogProducts() {
  return useQuery({ queryKey: LIST_KEY, queryFn: listCatalogProducts });
}

/** One product. `initialData` shows the row from the list cache at once, then the detail is fetched. */
export function useCatalogProduct(id: string) {
  const queryClient = useQueryClient();

  return useQuery({
    queryKey: detailKey(id),
    queryFn: () => getCatalogProduct(id),
    initialData: () => queryClient.getQueryData<CatalogProduct[]>(LIST_KEY)?.find((product) => product.id === id),
    // Seeded data is stale straight away (staleTime 0), so the real detail is still fetched.
  });
}

/** Save the caller's own price. The answer replaces the detail cache; the list is refetched. */
export function useSetOverride(id: string) {
  const queryClient = useQueryClient();

  return useMutation<CatalogProduct, ApiError, { price: string }>({
    mutationFn: (payload) => setOverride(id, payload),
    onSuccess: (product) => {
      queryClient.setQueryData(detailKey(id), product);
      void queryClient.invalidateQueries({ queryKey: LIST_KEY, exact: true });
    },
  });
}

/** Remove the caller's own price. `void` = `mutate()` takes no variables. */
export function useRemoveOverride(id: string) {
  const queryClient = useQueryClient();

  return useMutation<void, ApiError, void>({
    mutationFn: () => removeOverride(id),
    onSuccess: () => {
      // The detail key starts with the list key, so one invalidation covers both.
      void queryClient.invalidateQueries({ queryKey: LIST_KEY });
    },
  });
}
