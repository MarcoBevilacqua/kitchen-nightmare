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
