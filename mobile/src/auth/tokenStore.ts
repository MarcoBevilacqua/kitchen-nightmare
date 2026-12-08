/**
 * Holds the Sanctum token of this device.
 * The token lives in the OS keychain (expo-secure-store), never in AsyncStorage.
 * A module-level variable keeps an in-memory copy so the API client does not hit the keychain on every request.
 */
import * as SecureStore from 'expo-secure-store';

const TOKEN_KEY = 'auth.token';

// `undefined` = not loaded yet; `null` = loaded, no token stored. `string | null | undefined` tells these apart.
let cachedToken: string | null | undefined;

export const tokenStore = {
  async get(): Promise<string | null> {
    if (cachedToken === undefined) {
      cachedToken = await SecureStore.getItemAsync(TOKEN_KEY);
    }
    return cachedToken;
  },

  async set(token: string): Promise<void> {
    await SecureStore.setItemAsync(TOKEN_KEY, token);
    cachedToken = token;
  },

  async clear(): Promise<void> {
    // Reset the cache first so a failing keychain call can never leave a stale token in memory.
    cachedToken = null;
    await SecureStore.deleteItemAsync(TOKEN_KEY);
  },
};
