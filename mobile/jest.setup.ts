/**
 * Runs before every test file (see "setupFiles" in package.json).
 * Default expo-network mock: the root layout calls setupOnlineManager() at import time, and the native module
 * does not exist under Jest. Plain functions, not jest.fn(), so tests that call jest.resetAllMocks() keep them.
 * Tests that care about the network (offline.test.tsx) declare their own jest.mock.
 */
jest.mock('expo-network', () => ({
  getNetworkStateAsync: () => Promise.resolve({ isConnected: true, isInternetReachable: true }),
  addNetworkStateListener: () => ({ remove: () => {} }),
}));

/**
 * TanStack Query schedules a cache-cleanup timer (gcTime, 5 minutes) for every query a test leaves behind.
 * Those timers kept Jest workers alive ("A worker process has failed to exit gracefully").
 * Route TanStack's timers through unref'd Node timers so they never hold the process open.
 * The globals are read at call time, so jest.useFakeTimers() still controls them.
 */
// eslint-disable-next-line @typescript-eslint/no-require-imports
const { timeoutManager } = require('@tanstack/react-query') as typeof import('@tanstack/react-query');

type Unrefable = { unref?: () => void };
const unref = <T,>(timer: T): T => {
  (timer as Unrefable).unref?.();
  return timer;
};

timeoutManager.setTimeoutProvider({
  setTimeout: (callback, delay) => unref(globalThis.setTimeout(callback, delay)),
  clearTimeout: (timerId) => globalThis.clearTimeout(timerId),
  setInterval: (callback, delay) => unref(globalThis.setInterval(callback, delay)),
  clearInterval: (timerId) => globalThis.clearInterval(timerId),
});

