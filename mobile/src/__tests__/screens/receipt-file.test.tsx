/** Spec 002, M6: original file screen `src/app/(app)/receipts/[id]/file.tsx`. Receipts API and Sharing mocked. */
import { onlineManager } from '@tanstack/react-query';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import * as Sharing from 'expo-sharing';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { Receipt, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../api/receipts');
// expo-image has no native module under Jest: a plain View keeps the props (label, source) we assert on.
jest.mock('expo-image', () => {
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  const { View } = require('react-native') as typeof import('react-native');
  return { Image: View };
});
jest.mock('expo-sharing', () => ({ shareAsync: jest.fn() }));
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const downloadReceiptFile = jest.mocked(receiptsApi.downloadReceiptFile);
const shareAsync = jest.mocked(Sharing.shareAsync);
const tokenGet = jest.mocked(tokenStore.get);

const user: User = {
  id: 1,
  name: 'Mario Rossi',
  email: 'mario@example.com',
  email_verified: true,
  email_verified_at: '2026-01-02T00:00:00Z',
  pending_email: null,
  province: null,
  created_at: '2026-01-01T00:00:00Z',
};

function makeReceipt(mimeType: string): Receipt {
  return {
    id: 'r1',
    status: 'confirmed',
    failure_reason: null,
    store_name: 'Esselunga',
    purchase_date: '2026-12-05',
    printed_total: '3.96',
    computed_total: '3.96',
    items_count: 1,
    uploaded_at: '2026-12-06T10:15:00+00:00',
    confirmed_at: '2026-12-06T11:00:00+00:00',
    file: { available: true, mime_type: mimeType, size: 1000 },
    lines: [],
  };
}

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
});

async function openFile() {
  await renderRouter('src/app', { initialUrl: '/receipts/r1/file' });
  await waitFor(() => expect(screen).toHavePathname('/receipts/r1/file'));
}

describe('Receipt file screen', () => {
  it('AC-44 shows a downloaded image', async () => {
    getReceipt.mockResolvedValue(makeReceipt('image/jpeg'));
    downloadReceiptFile.mockResolvedValue('file:///cache/receipt-r1.jpg');
    await openFile();

    const image = await screen.findByLabelText(strings.receipts.file.imageLabel);
    expect(image.props.source).toEqual({ uri: 'file:///cache/receipt-r1.jpg' });
    expect(shareAsync).not.toHaveBeenCalled();
  });

  it('AC-44 opens a PDF with the system viewer', async () => {
    getReceipt.mockResolvedValue(makeReceipt('application/pdf'));
    downloadReceiptFile.mockResolvedValue('file:///cache/receipt-r1.pdf');
    shareAsync.mockResolvedValue(undefined);
    await openFile();

    fireEvent.press(await screen.findByRole('button', { name: strings.receipts.file.open }));

    await waitFor(() =>
      expect(shareAsync).toHaveBeenCalledWith('file:///cache/receipt-r1.pdf', { mimeType: 'application/pdf' }),
    );
  });

  it('shows an error with Riprova', async () => {
    getReceipt.mockResolvedValue(makeReceipt('image/jpeg'));
    downloadReceiptFile.mockRejectedValueOnce(new ApiError(500, 'boom'));
    downloadReceiptFile.mockResolvedValue('file:///cache/receipt-r1.jpg');
    await openFile();

    fireEvent.press(await screen.findByRole('button', { name: strings.common.retry }, { timeout: 6000 }));

    expect(await screen.findByLabelText(strings.receipts.file.imageLabel)).toBeOnTheScreen();
  }, 15000);
});
