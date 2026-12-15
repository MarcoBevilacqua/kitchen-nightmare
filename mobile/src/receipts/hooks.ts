/** TanStack Query hooks for Receipts. Screens use these, never the API functions directly. */
import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';

import {
  acceptReceiptConsent,
  addReceiptLine,
  confirmReceipt,
  deleteReceiptLine,
  getReceipt,
  getReceiptConsent,
  listReceipts,
  updateReceipt,
  updateReceiptLine,
  uploadReceipt,
} from '../api/receipts';
import { ApiError } from '../api/client';
import type {
  PickedFile,
  Receipt,
  ReceiptConsent,
  ReceiptLinePayload,
  ReceiptSummary,
  UpdateReceiptPayload,
} from '../api/types';

const LIST_KEY = ['receipts'] as const;
const CONSENT_KEY = ['receipt-consent'] as const;
const detailKey = (id: string) => ['receipts', id] as const;

/** How often the detail is refetched while the server is still reading the file. */
const POLL_MS = 2000;

export function useReceipts() {
  return useQuery({ queryKey: LIST_KEY, queryFn: listReceipts });
}

/** One Receipt, polled every 2 s while `processing`. The list row is shown first, then the detail is fetched. */
export function useReceipt(id: string) {
  const queryClient = useQueryClient();

  // `<Receipt, ApiError>` keeps the data type `Receipt` (with optional `lines`) even though the seed is a list row.
  return useQuery<Receipt, ApiError>({
    queryKey: detailKey(id),
    queryFn: async () => {
      // Read the cached status before the fetch: it tells us whether this fetch is a poll of a `processing` receipt.
      const wasProcessing = queryClient.getQueryData<Receipt>(detailKey(id))?.status === 'processing';
      const receipt = await getReceipt(id);
      if (wasProcessing && receipt.status !== 'processing') {
        // The list row still says `processing` (or shows stale totals): refresh it. `exact` spares the detail queries.
        void queryClient.invalidateQueries({ queryKey: LIST_KEY, exact: true });
      }
      return receipt;
    },
    // A list row has no `lines`, which `Receipt` allows (`lines?`), so it is a valid placeholder.
    initialData: () => queryClient.getQueryData<ReceiptSummary[]>(LIST_KEY)?.find((receipt) => receipt.id === id),
    // `false` stops the polling: the function runs again after every fetch.
    refetchInterval: (query) => (query.state.data?.status === 'processing' ? POLL_MS : false),
  });
}

export function useReceiptConsent() {
  return useQuery({ queryKey: CONSENT_KEY, queryFn: getReceiptConsent });
}

export function useAcceptReceiptConsent() {
  const queryClient = useQueryClient();

  return useMutation<ReceiptConsent, ApiError, void>({
    mutationFn: () => acceptReceiptConsent(),
    onSuccess: (consent) => queryClient.setQueryData(CONSENT_KEY, consent),
  });
}

/** Stores the Receipt a write returned in the detail cache and refreshes the list. */
function storeReceipt(queryClient: QueryClient, receipt: Receipt): void {
  queryClient.setQueryData(detailKey(receipt.id), receipt);
  void queryClient.invalidateQueries({ queryKey: LIST_KEY, exact: true });
}

/** A 409 `receipt_not_editable` means our copy is stale: fetch the Receipt again. */
function refreshOnConflict(queryClient: QueryClient, id: string, error: ApiError): void {
  if (error.status === 409) {
    void queryClient.invalidateQueries({ queryKey: detailKey(id) });
  }
}

export function useUploadReceipt() {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, PickedFile>({
    mutationFn: (file) => uploadReceipt(file), // not `uploadReceipt` directly: the mutation would pass it a 2nd argument
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
  });
}

export function useUpdateReceipt(id: string) {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, UpdateReceiptPayload>({
    mutationFn: (payload) => updateReceipt(id, payload),
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

export function useAddReceiptLine(id: string) {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, ReceiptLinePayload>({
    mutationFn: (payload) => addReceiptLine(id, payload),
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

export function useUpdateReceiptLine(id: string) {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, { lineId: string; payload: ReceiptLinePayload }>({
    mutationFn: ({ lineId, payload }) => updateReceiptLine(id, lineId, payload),
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

/** Variable = the line id. */
export function useDeleteReceiptLine(id: string) {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, string>({
    mutationFn: (lineId) => deleteReceiptLine(id, lineId),
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}

export function useConfirmReceipt(id: string) {
  const queryClient = useQueryClient();

  return useMutation<Receipt, ApiError, void>({
    mutationFn: () => confirmReceipt(id),
    onSuccess: (receipt) => storeReceipt(queryClient, receipt),
    onError: (error) => refreshOnConflict(queryClient, id, error),
  });
}
