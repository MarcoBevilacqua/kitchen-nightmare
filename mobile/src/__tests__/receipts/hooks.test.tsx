/** Spec 002, M1: receipt hooks. Polling while processing, caches replaced by mutations, 409 invalidates. */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';
import type { ReactNode } from 'react';

import * as receiptsApi from '../../api/receipts';
import { ApiError } from '../../api/client';
import type { Receipt, ReceiptLine, ReceiptSummary } from '../../api/types';
import {
  useConfirmReceipt,
  useReceipt,
  useReceipts,
  useUpdateReceiptLine,
  useUploadReceipt,
} from '../../receipts/hooks';

jest.mock('../../api/receipts');

const listReceipts = jest.mocked(receiptsApi.listReceipts);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const uploadReceipt = jest.mocked(receiptsApi.uploadReceipt);
const updateReceiptLine = jest.mocked(receiptsApi.updateReceiptLine);
const confirmReceipt = jest.mocked(receiptsApi.confirmReceipt);

function makeLine(overrides: Partial<ReceiptLine> = {}): ReceiptLine {
  return {
    id: 'l1',
    position: 1,
    kind: 'item',
    is_void_or_return: false,
    raw_text: 'COCA COLA 4X660ML 3,96',
    description: 'COCA COLA 4X660ML',
    quantity: '2.640',
    unit: 'l',
    quantity_source: 'explicit',
    pack: { count: 4, size: '660.000', size_unit: 'ml' },
    unit_price: null,
    line_price: '3.96',
    discount: '0.00',
    net_price: '3.96',
    catalog_product: null,
    ...overrides,
  };
}

function makeSummary(overrides: Partial<Receipt> = {}): ReceiptSummary {
  const { lines: _lines, ...summary } = makeReceipt(overrides); // the list has no `lines`
  return summary;
}

function makeReceipt(overrides: Partial<Receipt> = {}): Receipt {
  return {
    id: 'r1',
    status: 'to_review',
    failure_reason: null,
    store_name: 'Esselunga',
    purchase_date: '2026-12-05',
    printed_total: '3.96',
    computed_total: '3.96',
    items_count: 1,
    uploaded_at: '2026-12-06T10:15:00+00:00',
    confirmed_at: null,
    file: { available: true, mime_type: 'image/jpeg', size: 1000 },
    lines: [makeLine()],
    ...overrides,
  };
}

let client: QueryClient;

function wrapper({ children }: { children: ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.resetAllMocks();
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

afterEach(() => {
  jest.useRealTimers();
});

describe('useReceipts', () => {
  it('loads the list under the receipts key', async () => {
    const summary = makeSummary();
    listReceipts.mockResolvedValue([summary]);

    const { result } = await renderHook(() => useReceipts(), { wrapper });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(client.getQueryData(['receipts'])).toEqual([summary]);
  });
});

describe('useReceipt', () => {
  it('polls while processing and stops on to_review', async () => {
    jest.useFakeTimers();
    getReceipt
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValue(makeReceipt({ status: 'to_review' }));

    const { result } = await renderHook(() => useReceipt('r1'), { wrapper });
    await waitFor(() => expect(getReceipt).toHaveBeenCalledTimes(1));

    await act(async () => {
      await jest.advanceTimersByTimeAsync(2000);
    });
    expect(getReceipt).toHaveBeenCalledTimes(2);

    await act(async () => {
      await jest.advanceTimersByTimeAsync(2000);
    });
    expect(getReceipt).toHaveBeenCalledTimes(3);
    // React is told about new data on a 0 ms timer, so wait for it.
    await waitFor(() => expect(result.current.data?.status).toBe('to_review'));

    // Stopped: no more calls after the status left `processing`.
    await act(async () => {
      await jest.advanceTimersByTimeAsync(10000);
    });
    expect(getReceipt).toHaveBeenCalledTimes(3);
  });

  it('AC-57 polling stops on confirmed and refreshes the list', async () => {
    jest.useFakeTimers();
    client.setQueryData(['receipts'], [makeSummary({ status: 'processing' })]);
    getReceipt
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValue(makeReceipt({ status: 'confirmed', confirmed_at: '2026-12-15T08:00:00+00:00' }));

    const { result } = await renderHook(() => useReceipt('r1'), { wrapper });
    await waitFor(() => expect(getReceipt).toHaveBeenCalledTimes(1));
    // Still processing: the list is left alone.
    expect(client.getQueryState(['receipts'])?.isInvalidated).toBe(false);

    await act(async () => {
      await jest.advanceTimersByTimeAsync(2000);
    });
    await waitFor(() => expect(result.current.data?.status).toBe('confirmed'));

    // Nobody observes the list here, so it is marked stale instead of being refetched.
    expect(client.getQueryState(['receipts'])?.isInvalidated).toBe(true);
    await act(async () => {
      await jest.advanceTimersByTimeAsync(10000);
    });
    expect(getReceipt).toHaveBeenCalledTimes(2);
  });

  it('AC-58 the list is refreshed when processing ends in to_review', async () => {
    jest.useFakeTimers();
    client.setQueryData(['receipts'], [makeSummary({ status: 'processing' })]);
    getReceipt
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValue(makeReceipt({ status: 'to_review' }));

    const { result } = await renderHook(() => useReceipt('r1'), { wrapper });
    await waitFor(() => expect(getReceipt).toHaveBeenCalledTimes(1));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(2000);
    });
    await waitFor(() => expect(result.current.data?.status).toBe('to_review'));

    expect(client.getQueryState(['receipts'])?.isInvalidated).toBe(true);
  });

  it('does not touch the list when a non-processing receipt is fetched', async () => {
    client.setQueryData(['receipts'], [makeSummary()]);
    getReceipt.mockResolvedValue(makeReceipt());

    const { result } = await renderHook(() => useReceipt('r1'), { wrapper });
    await waitFor(() => expect(getReceipt).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(result.current.isFetching).toBe(false));

    expect(client.getQueryState(['receipts'])?.isInvalidated).toBe(false);
  });

  it('shows the list row at once as initial data', async () => {
    const summary = makeSummary({ status: 'processing' });
    client.setQueryData(['receipts'], [summary]);
    getReceipt.mockResolvedValue(makeReceipt());

    const { result } = await renderHook(() => useReceipt('r1'), { wrapper });

    expect(result.current.data?.id).toBe('r1');
  });
});

describe('mutations', () => {
  it('a line mutation replaces the receipt in the cache', async () => {
    client.setQueryData(['receipts', 'r1'], makeReceipt());
    const updated = makeReceipt({ lines: [makeLine({ description: 'COLA', quantity_source: 'user_entered' })] });
    updateReceiptLine.mockResolvedValue(updated);
    const { result } = await renderHook(() => useUpdateReceiptLine('r1'), { wrapper });

    await act(async () => {
      await result.current.mutateAsync({ lineId: 'l1', payload: { description: 'COLA' } });
    });

    expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', { description: 'COLA' });
    expect(client.getQueryData(['receipts', 'r1'])).toEqual(updated);
  });

  it('confirming replaces the receipt in the cache', async () => {
    const confirmed = makeReceipt({ status: 'confirmed', confirmed_at: '2026-12-07T08:00:00+00:00' });
    confirmReceipt.mockResolvedValue(confirmed);
    const { result } = await renderHook(() => useConfirmReceipt('r1'), { wrapper });

    await act(async () => {
      await result.current.mutateAsync();
    });

    expect(client.getQueryData(['receipts', 'r1'])).toEqual(confirmed);
  });

  it('a 409 receipt_not_editable invalidates the detail', async () => {
    client.setQueryData(['receipts', 'r1'], makeReceipt({ status: 'confirmed' }));
    updateReceiptLine.mockRejectedValue(
      new ApiError(409, 'Lo scontrino non è modificabile in questo stato.', {}, { code: 'receipt_not_editable' }),
    );
    const { result } = await renderHook(() => useUpdateReceiptLine('r1'), { wrapper });

    await act(async () => {
      await result.current.mutateAsync({ lineId: 'l1', payload: {} }).catch(() => undefined);
    });

    // Nobody observes the detail here, so it is marked stale instead of being refetched.
    expect(client.getQueryState(['receipts', 'r1'])?.isInvalidated).toBe(true);
  });

  it('an upload seeds the detail cache and refreshes the list', async () => {
    const processing = makeReceipt({ status: 'processing', lines: [] });
    uploadReceipt.mockResolvedValue(processing);
    const file = { uri: 'file:///a.jpg', name: 'a.jpg', mimeType: 'image/jpeg', size: 10 };
    const { result } = await renderHook(() => useUploadReceipt(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(file);
    });

    expect(uploadReceipt).toHaveBeenCalledWith(file);
    expect(client.getQueryData(['receipts', 'r1'])).toEqual(processing);
  });
});
