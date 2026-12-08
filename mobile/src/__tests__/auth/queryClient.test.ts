/**
 * Spec 000, T17: QueryClient defaults (plan §5 "QueryClient defaults").
 * The plan does not name the module: these tests expect `createQueryClient()` in `src/api/queryClient.ts`,
 * which the root layout also uses.
 */
import { ApiError } from '../../api/client';
import { createQueryClient } from '../../api/queryClient';

describe('createQueryClient', () => {
  it('AC-23 does not retry a 4xx error', async () => {
    const client = createQueryClient();
    const queryFn = jest.fn().mockRejectedValue(new ApiError(404, 'Not found'));

    await expect(client.fetchQuery({ queryKey: ['x'], queryFn })).rejects.toBeInstanceOf(ApiError);

    expect(queryFn).toHaveBeenCalledTimes(1);
  });

  it('AC-23 does not retry a 403 or 422 (decision function)', () => {
    const retry = createQueryClient().getDefaultOptions().queries?.retry;
    expect(typeof retry).toBe('function');
    if (typeof retry !== 'function') return;
    expect(retry(0, new ApiError(403, 'No'))).toBe(false);
    expect(retry(0, new ApiError(422, 'Invalid'))).toBe(false);
    expect(retry(0, new ApiError(401, 'No'))).toBe(false);
  });

  it('AC-23 still retries server (5xx) and network (status 0) failures', () => {
    const retry = createQueryClient().getDefaultOptions().queries?.retry;
    expect(typeof retry).toBe('function');
    if (typeof retry !== 'function') return;
    expect(retry(0, new ApiError(500, 'Boom'))).toBe(true);
    expect(retry(0, new ApiError(0, 'Network request failed'))).toBe(true);
  });

  it('AC-23 a 403 email_unverified from any query invalidates ["me"]', async () => {
    const client = createQueryClient();
    client.setQueryData(['me'], { id: 1 });
    const body = { message: 'Devi verificare il tuo indirizzo email.', code: 'email_unverified' };

    await client
      .fetchQuery({
        queryKey: ['receipts'],
        queryFn: () => Promise.reject(new ApiError(403, body.message, {}, body)),
      })
      .catch(() => undefined);

    expect(client.getQueryState(['me'])?.isInvalidated).toBe(true);
  });

  it('AC-23 a 403 with another code does not invalidate ["me"]', async () => {
    const client = createQueryClient();
    client.setQueryData(['me'], { id: 1 });

    await client
      .fetchQuery({
        queryKey: ['receipts'],
        queryFn: () => Promise.reject(new ApiError(403, 'Forbidden', {}, { code: 'other' })),
      })
      .catch(() => undefined);

    expect(client.getQueryState(['me'])?.isInvalidated).toBe(false);
  });
});
