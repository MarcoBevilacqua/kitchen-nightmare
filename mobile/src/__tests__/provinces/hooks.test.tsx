/** Spec 001, M1: `useProvinces` (AC-29: the picker lists the provinces as the API sends them). */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react-native';
import type { ReactNode } from 'react';

import * as provincesApi from '../../api/provinces';
import type { Province } from '../../api/types';
import { useProvinces } from '../../provinces/hooks';

jest.mock('../../api/provinces');

const listProvinces = jest.mocked(provincesApi.listProvinces);

const provinces: Province[] = [
  { code: '072', name: 'Bari' },
  { code: '058', name: 'Roma' },
];

function makeWrapper() {
  // A fresh client per test, with no retries so a failure shows at once.
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return function Wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  };
}

beforeEach(() => jest.resetAllMocks());

describe('useProvinces', () => {
  it('AC-29 returns the provinces in the order received', async () => {
    listProvinces.mockResolvedValue(provinces);
    const { result } = await renderHook(() => useProvinces(), { wrapper: makeWrapper() });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(result.current.data).toEqual(provinces);
  });

  it('AC-29 a failed load exposes the error and refetch retries it', async () => {
    listProvinces.mockRejectedValueOnce(new Error('boom'));
    const { result } = await renderHook(() => useProvinces(), { wrapper: makeWrapper() });

    await waitFor(() => expect(result.current.isError).toBe(true));

    listProvinces.mockResolvedValueOnce(provinces);
    await result.current.refetch();
    await waitFor(() => expect(result.current.data).toEqual(provinces));
  });
});
