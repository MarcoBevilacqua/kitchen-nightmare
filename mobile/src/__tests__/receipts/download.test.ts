/** Spec 002, M6: downloadReceiptFile. The file system module and the token store are mocked. */
import { File } from 'expo-file-system';

import { ApiError, setUnauthenticatedHandler } from '../../api/client';
import { downloadReceiptFile } from '../../api/receipts';
import type { Receipt } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';

jest.mock('expo-file-system', () => ({
  // `File` is a class in the real module: the mock keeps that shape (constructor + static download).
  File: Object.assign(
    jest.fn().mockImplementation((_dir: unknown, name: string) => ({ name })),
    { downloadFileAsync: jest.fn() },
  ),
  Paths: { cache: { uri: 'file:///cache/' } },
}));
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));

const download = jest.mocked(File.downloadFileAsync);
const tokenGet = jest.mocked(tokenStore.get);

const receipt = {
  id: 'r1',
  file: { available: true, mime_type: 'image/jpeg', size: 1000 },
} as Receipt;

beforeEach(() => {
  jest.clearAllMocks();
  process.env.EXPO_PUBLIC_API_URL = 'http://api.test';
  tokenGet.mockResolvedValue('stored-token');
});

afterEach(() => setUnauthenticatedHandler(null));

describe('downloadReceiptFile', () => {
  it('sends the token and returns the local uri', async () => {
    download.mockResolvedValue({ uri: 'file:///cache/receipt-r1.jpg' } as File);

    const uri = await downloadReceiptFile(receipt);

    expect(uri).toBe('file:///cache/receipt-r1.jpg');
    expect(download).toHaveBeenCalledWith(
      'http://api.test/api/v1/receipts/r1/file',
      expect.anything(),
      expect.objectContaining({ headers: expect.objectContaining({ Authorization: 'Bearer stored-token' }), idempotent: true }),
    );
  });

  it('401 signs out', async () => {
    const handler = jest.fn();
    setUnauthenticatedHandler(handler);
    download.mockRejectedValue(new Error('Download failed with status code 401'));

    await expect(downloadReceiptFile(receipt)).rejects.toMatchObject({ status: 401 });

    expect(handler).toHaveBeenCalledTimes(1);
  });

  it('turns other failures into an ApiError', async () => {
    download.mockRejectedValue(new Error('Download failed with status code 404'));

    await expect(downloadReceiptFile(receipt)).rejects.toBeInstanceOf(ApiError);
  });
});
