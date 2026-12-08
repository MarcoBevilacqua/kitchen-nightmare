import { onlineManager } from '@tanstack/react-query';
import { addNetworkStateListener, getNetworkStateAsync } from 'expo-network';
import type { NetworkState } from 'expo-network';

/**
 * Online means "connected, and the internet is not known to be unreachable". `isInternetReachable` can be
 * `undefined` while the OS has not probed yet: that must not count as offline.
 */
export function isOnlineState(state: Pick<NetworkState, 'isConnected' | 'isInternetReachable'>): boolean {
  return state.isConnected === true && state.isInternetReachable !== false;
}

/**
 * Feeds TanStack Query's `onlineManager` (the single source of truth for "are we online") from expo-network.
 * `setEventListener` takes a function that receives `setOnline` and returns a cleanup function; the manager
 * calls the cleanup when the listener is replaced. Call this once at app start.
 */
export function setupOnlineManager(): void {
  onlineManager.setEventListener((setOnline) => {
    // Initial state: the change listener only fires on changes, so ask once for the current value.
    void getNetworkStateAsync().then((state) => setOnline(isOnlineState(state)));

    const subscription = addNetworkStateListener((state) => setOnline(isOnlineState(state)));
    return () => subscription.remove();
  });
}
