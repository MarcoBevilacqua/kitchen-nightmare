/**
 * Spec 000, T17: the SessionProvider state machine (plan §5).
 * The API functions, the token store and the client's 401 hook are mocked; nothing reaches fetch.
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';
import type { ReactNode } from 'react';

import { ApiError, setUnauthenticatedHandler } from '../../api/client';
import * as authApi from '../../api/auth';
import type { NewSession, User } from '../../api/types';
import { SessionProvider, useSession } from '../../auth/SessionProvider';
import { tokenStore } from '../../auth/tokenStore';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('../../api/client', () => ({
  ...jest.requireActual('../../api/client'),
  setUnauthenticatedHandler: jest.fn(),
}));

const getMe = jest.mocked(authApi.getMe);
const logout = jest.mocked(authApi.logout);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);
const registerHandler = jest.mocked(setUnauthenticatedHandler);

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario',
    email: 'mario@example.com',
    email_verified: true,
    email_verified_at: '2026-01-01T00:00:00Z',
    pending_email: null,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

let queryClient: QueryClient;

function wrapper({ children }: { children: ReactNode }) {
  return (
    <QueryClientProvider client={queryClient}>
      <SessionProvider>{children}</SessionProvider>
    </QueryClientProvider>
  );
}

/** The callback the provider registered with the API client for "401 on a request with a token". */
function lastRegisteredHandler(): () => void {
  const handler = registerHandler.mock.calls.map(([fn]) => fn).filter((fn) => fn !== null).at(-1);
  if (!handler) {
    throw new Error('SessionProvider did not call setUnauthenticatedHandler with a function');
  }
  return handler;
}

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  tokenGet.mockResolvedValue(null);
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  logout.mockResolvedValue(undefined);
});

describe('start-up (AC-12)', () => {
  it('AC-12 stays loading, then is verified when the stored token is accepted by /me', async () => {
    tokenGet.mockResolvedValue('stored-token');
    // Hold /me until after the first assertion: `await renderHook` flushes promises, so an
    // already-resolved getMe could finish before we look at the loading state.
    let answerMe: (user: ReturnType<typeof makeUser>) => void = () => {};
    getMe.mockReturnValue(new Promise((resolve) => (answerMe = resolve)));

    const { result } = await renderHook(() => useSession(), { wrapper });

    expect(result.current.status).toBe('loading');
    await act(async () => answerMe(makeUser()));
    await waitFor(() => expect(result.current.status).toBe('verified'));
    expect(result.current.user?.email).toBe('mario@example.com');
    expect(result.current.notice).toBeNull();
  });

  it('AC-12 an Unverified User with a stored token is unverified, not signed out', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser({ email_verified: false, email_verified_at: null }));

    const { result } = await renderHook(() => useSession(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('unverified'));
    expect(result.current.user?.email_verified).toBe(false);
  });

  it('AC-12 without a stored token the status is guest and /me is not called', async () => {
    const { result } = await renderHook(() => useSession(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(getMe).not.toHaveBeenCalled();
    expect(result.current.user).toBeNull();
  });

  it('AC-12 a network failure on /me keeps the token and gives offline-unknown (never signs out)', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockRejectedValue(new ApiError(0, 'Network request failed'));

    const { result } = await renderHook(() => useSession(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('offline-unknown'));
    expect(tokenClear).not.toHaveBeenCalled();
  });

  it('AC-12 a server error (5xx) on /me gives status "error", keeps the token, and retry() refetches', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockRejectedValueOnce(new ApiError(500, 'Server Error'));
    getMe.mockResolvedValueOnce(makeUser());

    const { result } = await renderHook(() => useSession(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('error'));
    expect(result.current.user).toBeNull();
    expect(tokenClear).not.toHaveBeenCalled();
    expect(getMe).toHaveBeenCalledTimes(1);

    await act(async () => {
      result.current.retry();
    });

    await waitFor(() => expect(result.current.status).toBe('verified'));
    expect(getMe).toHaveBeenCalledTimes(2);
    expect(result.current.user?.email).toBe('mario@example.com');
    expect(tokenClear).not.toHaveBeenCalled();
  });

  it('AC-12 a network failure stays offline-unknown (not "error") even though retry() exists', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockRejectedValue(new ApiError(0, 'Network request failed'));

    const { result } = await renderHook(() => useSession(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('offline-unknown'));
    expect(result.current.status).not.toBe('error');
    expect(typeof result.current.retry).toBe('function');
  });
});

describe('ended Session (AC-13)', () => {
  it('AC-13 a 401 forgets the token, clears the query cache and shows the session-ended notice', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    queryClient.setQueryData(['receipts'], [{ id: 1 }]);

    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('verified'));

    await act(async () => {
      lastRegisteredHandler()();
    });

    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(result.current.notice).toBe('session-ended');
    expect(result.current.user).toBeNull();
    expect(tokenClear).toHaveBeenCalled();
    expect(queryClient.getQueryData(['receipts'])).toBeUndefined();
    expect(queryClient.getQueryData(['me'])).toBeUndefined();
  });

  it('AC-13 the notice is cleared by the next signIn', async () => {
    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('guest'));
    await act(async () => {
      lastRegisteredHandler()();
    });
    await waitFor(() => expect(result.current.notice).toBe('session-ended'));

    const session: NewSession = { token: 'new-token', expires_at: '2026-02-01T00:00:00Z', user: makeUser() };
    await act(async () => {
      await result.current.signIn(session);
    });

    expect(tokenSet).toHaveBeenCalledWith('new-token');
    await waitFor(() => expect(result.current.status).toBe('verified'));
    expect(result.current.notice).toBeNull();
  });

  it('AC-13 endSession("account-deleted") forgets the token and sets that notice', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('verified'));

    await act(async () => {
      await result.current.endSession('account-deleted');
    });

    expect(tokenClear).toHaveBeenCalled();
    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(result.current.notice).toBe('account-deleted');
  });
});

describe('sign-out (AC-46)', () => {
  it('AC-46 signing out while offline clears the token and cache without calling the API', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('verified'));
    queryClient.setQueryData(['receipts'], [{ id: 1 }]);

    await act(async () => {
      onlineManager.setOnline(false);
    });
    await act(async () => {
      await result.current.signOut();
    });

    expect(logout).not.toHaveBeenCalled();
    expect(tokenClear).toHaveBeenCalled();
    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(result.current.notice).toBeNull();
    expect(queryClient.getQueryData(['receipts'])).toBeUndefined();
  });

  it('AC-16 signing out online calls logout once, then forgets the token', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('verified'));

    await act(async () => {
      await result.current.signOut();
    });

    expect(logout).toHaveBeenCalledTimes(1);
    expect(tokenClear).toHaveBeenCalled();
    await waitFor(() => expect(result.current.status).toBe('guest'));
  });

  it('AC-46 a failing logout request is ignored and the device still forgets the token', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    logout.mockRejectedValue(new ApiError(0, 'Network request failed'));
    const { result } = await renderHook(() => useSession(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('verified'));

    await act(async () => {
      await result.current.signOut();
    });

    expect(tokenClear).toHaveBeenCalled();
    await waitFor(() => expect(result.current.status).toBe('guest'));
  });
});
