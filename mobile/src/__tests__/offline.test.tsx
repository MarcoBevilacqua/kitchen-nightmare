/**
 * Spec 000, T19: offline handling (AC-44, AC-45).
 * `expo-network` is mocked: the tests drive the connection by calling the listener the app registered.
 *
 * Contract pinned here (plan §5):
 *  - `src/network/online.ts` exports `isOnlineState(state)` (pure) and `setupOnlineManager()`, which calls
 *    `onlineManager.setEventListener` fed by `getNetworkStateAsync` (initial state) and `addNetworkStateListener`.
 *    The root layout calls `setupOnlineManager()` once at start-up.
 *  - `src/network/useIsOnline.ts` exports `useIsOnline(): boolean`.
 *  - `src/components/OfflineBanner.tsx` exports `OfflineBanner` (role "alert", text `strings.common.offlineBanner`),
 *    rendered nothing while online.
 *  - `SubmitButton` reads `useIsOnline()` itself: offline it is disabled and shows `disabledReason`, or
 *    `strings.common.offlineReason` when none is given. Screens do not have to pass anything.
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, renderHook, screen, userEvent, waitFor } from '@testing-library/react-native';
import * as Network from 'expo-network';
import type { ReactNode } from 'react';

import { OfflineBanner } from '../components/OfflineBanner';
import { SubmitButton } from '../components/SubmitButton';
import { strings } from '../i18n/it';
import { isOnlineState, setupOnlineManager } from '../network/online';
import { useIsOnline } from '../network/useIsOnline';
import { SessionProvider } from '../auth/SessionProvider';
import { tokenStore } from '../auth/tokenStore';
import * as authApi from '../api/auth';

jest.mock('expo-network', () => ({
  getNetworkStateAsync: jest.fn(),
  addNetworkStateListener: jest.fn(),
}));
jest.mock('../api/auth');
jest.mock('../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));

const getNetworkStateAsync = jest.mocked(Network.getNetworkStateAsync);
const addNetworkStateListener = jest.mocked(Network.addNetworkStateListener);
const remove = jest.fn();

type State = { isConnected?: boolean; isInternetReachable?: boolean };

/** Pushes a network change as expo-network would. */
async function emit(state: State) {
  const listener = addNetworkStateListener.mock.calls.at(-1)?.[0];
  if (!listener) {
    throw new Error('setupOnlineManager did not register an expo-network listener');
  }
  await act(async () => {
    listener(state as Network.NetworkStateEvent);
  });
}

beforeEach(() => {
  jest.resetAllMocks();
  remove.mockReset();
  getNetworkStateAsync.mockResolvedValue({ isConnected: true, isInternetReachable: true });
  addNetworkStateListener.mockReturnValue({ remove } as unknown as ReturnType<typeof addNetworkStateListener>);
  onlineManager.setOnline(true);
});

afterEach(() => {
  // Detach whatever the test wired and leave the singleton online for the next test.
  onlineManager.setEventListener(() => () => {});
  onlineManager.setOnline(true);
});

describe('AC-44 network state mapping', () => {
  it.each([
    [{ isConnected: true, isInternetReachable: true }, true],
    [{ isConnected: true, isInternetReachable: undefined }, true],
    [{ isConnected: true, isInternetReachable: false }, false],
    [{ isConnected: false, isInternetReachable: false }, false],
    [{ isConnected: false, isInternetReachable: true }, false],
    [{ isConnected: undefined, isInternetReachable: undefined }, false],
  ] as [State, boolean][])('AC-44 isOnlineState(%j) is %s', async (state, expected) => {
    expect(isOnlineState(state)).toBe(expected);
  });
});

describe('AC-44 / AC-45 online module wires expo-network into onlineManager', () => {
  it('AC-44 fetches the initial state and goes offline when it is disconnected', async () => {
    getNetworkStateAsync.mockResolvedValue({ isConnected: false, isInternetReachable: false });

    await act(async () => {
      setupOnlineManager();
    });

    await waitFor(() => expect(onlineManager.isOnline()).toBe(false));
    expect(addNetworkStateListener).toHaveBeenCalledTimes(1);
  });

  it('AC-44 goes offline when the connection drops or the internet becomes unreachable', async () => {
    await act(async () => {
      setupOnlineManager();
    });
    expect(onlineManager.isOnline()).toBe(true);

    await emit({ isConnected: false, isInternetReachable: false });
    expect(onlineManager.isOnline()).toBe(false);

    await emit({ isConnected: true, isInternetReachable: true });
    expect(onlineManager.isOnline()).toBe(true);

    await emit({ isConnected: true, isInternetReachable: false });
    expect(onlineManager.isOnline()).toBe(false);
  });

  it('AC-45 comes back online when the connection returns', async () => {
    await act(async () => {
      setupOnlineManager();
    });
    await emit({ isConnected: false, isInternetReachable: false });
    expect(onlineManager.isOnline()).toBe(false);

    await emit({ isConnected: true, isInternetReachable: true });
    expect(onlineManager.isOnline()).toBe(true);
  });

  it('AC-44 removes the expo-network subscription when the listener is replaced', async () => {
    await act(async () => {
      setupOnlineManager();
    });

    onlineManager.setEventListener(() => () => {});

    expect(remove).toHaveBeenCalledTimes(1);
  });
});

describe('AC-44 / AC-45 useIsOnline', () => {
  it('AC-44 reflects going offline and AC-45 coming back, without a restart', async () => {
    await act(async () => {
      setupOnlineManager();
    });
    const { result } = await renderHook(() => useIsOnline());
    expect(result.current).toBe(true);

    await emit({ isConnected: false, isInternetReachable: false });
    expect(result.current).toBe(false);

    await emit({ isConnected: true, isInternetReachable: true });
    expect(result.current).toBe(true);
  });

  it('AC-44 starts false when the app is already offline', async () => {
    onlineManager.setOnline(false);
    const { result } = await renderHook(() => useIsOnline());
    expect(result.current).toBe(false);
  });
});

describe('AC-44 / AC-45 OfflineBanner', () => {
  it('AC-44 renders nothing while online', async () => {
    await render(<OfflineBanner />);
    expect(screen.queryByText(strings.common.offlineBanner)).toBeNull();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('AC-44 shows the offline message as an accessible alert while offline', async () => {
    onlineManager.setOnline(false);
    await render(<OfflineBanner />);

    const banner = screen.getByRole('alert');
    expect(banner).toBeOnTheScreen();
    expect(screen.getByText(strings.common.offlineBanner)).toBeOnTheScreen();
  });

  it('AC-44 appears when the connection drops and AC-45 disappears when it returns', async () => {
    await act(async () => {
      setupOnlineManager();
    });
    await render(<OfflineBanner />);
    expect(screen.queryByRole('alert')).toBeNull();

    await emit({ isConnected: false, isInternetReachable: false });
    expect(screen.getByText(strings.common.offlineBanner)).toBeOnTheScreen();

    await emit({ isConnected: true, isInternetReachable: true });
    expect(screen.queryByText(strings.common.offlineBanner)).toBeNull();
  });
});

describe('AC-44 / AC-45 SubmitButton offline', () => {
  it('AC-44 is disabled while offline, shows the default reason and ignores presses', async () => {
    onlineManager.setOnline(false);
    const onPress = jest.fn();
    await render(<SubmitButton title="Accedi" onPress={onPress} />);

    const button = screen.getByRole('button', { name: 'Accedi' });
    expect(button).toBeDisabled();
    expect(screen.getByText(strings.common.offlineReason)).toBeOnTheScreen();

    await userEvent.press(button);
    expect(onPress).not.toHaveBeenCalled();
  });

  it('AC-44 prefers a screen-supplied disabledReason over the default offline reason', async () => {
    onlineManager.setOnline(false);
    await render(<SubmitButton title="Accedi" onPress={jest.fn()} disabledReason="Serve internet" />);

    expect(screen.getByText('Serve internet')).toBeOnTheScreen();
    expect(screen.queryByText(strings.common.offlineReason)).toBeNull();
  });

  it('AC-45 is enabled again, without the reason, when the connection returns', async () => {
    await act(async () => {
      setupOnlineManager();
    });
    const onPress = jest.fn();
    await render(<SubmitButton title="Accedi" onPress={onPress} />);

    await emit({ isConnected: false, isInternetReachable: false });
    expect(screen.getByRole('button', { name: 'Accedi' })).toBeDisabled();

    await emit({ isConnected: true, isInternetReachable: true });
    const button = screen.getByRole('button', { name: 'Accedi' });
    expect(button).toBeEnabled();
    expect(screen.queryByText(strings.common.offlineReason)).toBeNull();

    await userEvent.press(button);
    expect(onPress).toHaveBeenCalledTimes(1);
  });
});

describe('AC-44 going offline does not end the Session', () => {
  it('AC-44 keeps the token and does not call logout when the connection drops', async () => {
    jest.mocked(tokenStore.get).mockResolvedValue('tok');
    jest.mocked(authApi.getMe).mockResolvedValue({
      id: 1,
      name: 'Mario',
      email: 'mario@example.com',
      email_verified: true,
      email_verified_at: '2026-01-01T00:00:00Z',
      pending_email: null,
      province: null,
      created_at: '2026-01-01T00:00:00Z',
    });
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    function Wrapper({ children }: { children: ReactNode }) {
      return (
        <QueryClientProvider client={queryClient}>
          <SessionProvider>{children}</SessionProvider>
        </QueryClientProvider>
      );
    }

    await act(async () => {
      setupOnlineManager();
    });
    await render(<OfflineBanner />, { wrapper: Wrapper });
    await emit({ isConnected: false, isInternetReachable: false });

    expect(screen.getByText(strings.common.offlineBanner)).toBeOnTheScreen();
    expect(tokenStore.clear).not.toHaveBeenCalled();
    expect(authApi.logout).not.toHaveBeenCalled();
  });
});
