import { onlineManager } from '@tanstack/react-query';
import { useSyncExternalStore } from 'react';

// Defined once at module level so its identity is stable: useSyncExternalStore unsubscribes and resubscribes
// whenever the `subscribe` function changes, and onlineManager restarts its expo-network listener each time
// its last subscriber leaves.
const subscribe = (onStoreChange: () => void) => onlineManager.subscribe(onStoreChange);
const getSnapshot = () => onlineManager.isOnline();

/**
 * `useSyncExternalStore(subscribe, getSnapshot)` is React's hook for reading a value that lives outside React:
 * it re-renders the component whenever `subscribe`'s callback fires and `getSnapshot()` returns a new value.
 */
export function useIsOnline(): boolean {
  return useSyncExternalStore(subscribe, getSnapshot);
}
