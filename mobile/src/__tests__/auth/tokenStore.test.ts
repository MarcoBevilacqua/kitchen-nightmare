import * as SecureStore from 'expo-secure-store';

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(),
  setItemAsync: jest.fn(),
  deleteItemAsync: jest.fn(),
}));

type TokenStore = typeof import('../../auth/tokenStore').tokenStore;

const getItem = jest.mocked(SecureStore.getItemAsync);
const setItem = jest.mocked(SecureStore.setItemAsync);
const deleteItem = jest.mocked(SecureStore.deleteItemAsync);

/** Loads a fresh module so the in-memory copy starts empty in every test. */
function freshStore(): TokenStore {
  let store: TokenStore | undefined;
  jest.isolateModules(() => {
    // jest.isolateModules only works with a synchronous require(), not with import.
    // eslint-disable-next-line @typescript-eslint/no-require-imports
        store = require('../../auth/tokenStore').tokenStore as TokenStore;
  });
  if (!store) {
    throw new Error('tokenStore did not load');
  }
  return store;
}

beforeEach(() => {
  getItem.mockReset().mockResolvedValue(null);
  setItem.mockReset().mockResolvedValue(undefined);
  deleteItem.mockReset().mockResolvedValue(undefined);
});

describe('tokenStore', () => {
  it('AC-13 get reads the token from SecureStore under the auth.token key', async () => {
    getItem.mockResolvedValue('abc');

    await expect(freshStore().get()).resolves.toBe('abc');
    expect(getItem).toHaveBeenCalledWith('auth.token');
  });

  it('AC-13 get returns null when nothing is stored', async () => {
    await expect(freshStore().get()).resolves.toBeNull();
  });

  it('AC-13 set persists the token in SecureStore under auth.token', async () => {
    await freshStore().set('xyz');

    expect(setItem).toHaveBeenCalledWith('auth.token', 'xyz');
  });

  it('AC-13 clear deletes the token from SecureStore', async () => {
    await freshStore().clear();

    expect(deleteItem).toHaveBeenCalledWith('auth.token');
  });

  it('AC-13 after clear, get returns null without trusting a stale copy', async () => {
    const store = freshStore();
    await store.set('xyz');
    await store.clear();

    await expect(store.get()).resolves.toBeNull();
  });

  it('keeps an in-memory copy so the keychain is read only once', async () => {
    getItem.mockResolvedValue('abc');
    const store = freshStore();

    await store.get();
    await store.get();

    expect(getItem).toHaveBeenCalledTimes(1);
  });

  it('get returns the token just set without reading the keychain', async () => {
    const store = freshStore();
    await store.set('xyz');

    await expect(store.get()).resolves.toBe('xyz');
    expect(getItem).not.toHaveBeenCalled();
  });
});
