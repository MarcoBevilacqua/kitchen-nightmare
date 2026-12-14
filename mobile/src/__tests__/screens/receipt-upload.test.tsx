/** Spec 002, M3: upload screen `src/app/(app)/receipts/new.tsx`. */
import { onlineManager } from '@tanstack/react-query';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { PickedFile, Receipt, ReceiptConsent, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import * as pickFile from '../../receipts/pickFile';

jest.mock('../../api/auth');
jest.mock('../../api/receipts');
jest.mock('../../receipts/pickFile');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const getConsent = jest.mocked(receiptsApi.getReceiptConsent);
const acceptConsent = jest.mocked(receiptsApi.acceptReceiptConsent);
const uploadReceipt = jest.mocked(receiptsApi.uploadReceipt);
const takePhoto = jest.mocked(pickFile.takePhoto);
const pickDocument = jest.mocked(pickFile.pickDocument);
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

const accepted: ReceiptConsent = { provider: 'Anthropic (Claude)', accepted: true, accepted_at: '2026-12-14T10:00:00+00:00' };
const notAccepted: ReceiptConsent = { provider: 'Anthropic (Claude)', accepted: false, accepted_at: null };

const processing: Receipt = {
  id: 'r9',
  status: 'processing',
  failure_reason: null,
  store_name: null,
  purchase_date: null,
  printed_total: null,
  computed_total: '0.00',
  items_count: 0,
  uploaded_at: '2026-12-14T10:15:00+00:00',
  confirmed_at: null,
  file: { available: true, mime_type: 'image/jpeg', size: 1000 },
  lines: [],
};

const photo: PickedFile = { uri: 'file:///photo.jpg', name: 'photo.jpg', mimeType: 'image/jpeg', size: 1000 };

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
  getConsent.mockResolvedValue(accepted);
  getReceipt.mockResolvedValue(processing);
});

async function openUpload() {
  await renderRouter('src/app', { initialUrl: '/receipts/new' });
  await waitFor(() => expect(screen).toHavePathname('/receipts/new'));
}

describe('Receipt upload', () => {
  it('AC-50 notice names Anthropic and must be accepted before uploading', async () => {
    getConsent.mockResolvedValue(notAccepted);
    acceptConsent.mockResolvedValue(accepted);
    await openUpload();

    expect(await screen.findByText(/Anthropic \(Claude\)/)).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Scatta foto' })).not.toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'Accetto' }));

    expect(await screen.findByRole('button', { name: 'Scatta foto' })).toBeOnTheScreen();
    expect(acceptConsent).toHaveBeenCalledTimes(1);
  });

  it('AC-50 a 403 receipt_consent_required shows the notice again', async () => {
    uploadReceipt.mockRejectedValue(
      new ApiError(403, 'Accetta.', {}, { message: 'Accetta.', code: 'receipt_consent_required' }),
    );
    takePhoto.mockResolvedValue(photo);
    await openUpload();

    await fireEvent.press(await screen.findByRole('button', { name: 'Scatta foto' }));
    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByRole('button', { name: 'Accetto' })).toBeOnTheScreen();
  });

  it('AC-1 uploads the chosen photo and shows the processing state', async () => {
    uploadReceipt.mockResolvedValue(processing);
    takePhoto.mockResolvedValue(photo);
    await openUpload();

    await fireEvent.press(await screen.findByRole('button', { name: 'Scatta foto' }));
    expect(await screen.findByText('photo.jpg')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Carica' }));

    await waitFor(() => expect(uploadReceipt).toHaveBeenCalledWith(photo));
    await waitFor(() => expect(screen).toHavePathname('/receipts/r9'));
    expect(await screen.findByText('Stiamo leggendo lo scontrino…')).toBeOnTheScreen();
  });

  it('AC-2 shows the accepted formats and refuses an unsupported file locally', async () => {
    pickDocument.mockResolvedValue({ uri: 'file:///a.gif', name: 'a.gif', mimeType: 'image/gif', size: 100 });
    await openUpload();

    expect(await screen.findByText(/JPG, PNG, WebP, PDF\. Dimensione/)).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'Scegli un file' }));
    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByText('Formato non supportato. Formati accettati: JPG, PNG, WebP, PDF.')).toBeOnTheScreen();
    expect(uploadReceipt).not.toHaveBeenCalled();
  });

  it('AC-3 shows the 5 MB limit and refuses a bigger file locally', async () => {
    pickDocument.mockResolvedValue({ uri: 'file:///big.pdf', name: 'big.pdf', mimeType: 'application/pdf', size: 6 * 1024 * 1024 });
    await openUpload();

    expect(await screen.findByText(/5 MB/)).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'Scegli un file' }));
    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByText('Il file supera il limite di 5 MB.')).toBeOnTheScreen();
    expect(uploadReceipt).not.toHaveBeenCalled();
  });

  it('AC-4 shows the single-page message', async () => {
    uploadReceipt.mockRejectedValue(new ApiError(422, 'Invalid.', { file: ['Sono accettati solo PDF di una pagina.'] }));
    pickDocument.mockResolvedValue({ uri: 'file:///two.pdf', name: 'two.pdf', mimeType: 'application/pdf', size: 2000 });
    await openUpload();

    await fireEvent.press(await screen.findByRole('button', { name: 'Scegli un file' }));
    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByText('Sono accettati solo PDF di una pagina.')).toBeOnTheScreen();
  });

  it('AC-5 Carica without a file shows Seleziona un file', async () => {
    await openUpload();

    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByText('Seleziona un file.')).toBeOnTheScreen();
    expect(uploadReceipt).not.toHaveBeenCalled();
  });

  it('shows a generic message on a server error', async () => {
    uploadReceipt.mockRejectedValue(new ApiError(500, 'Server Error'));
    takePhoto.mockResolvedValue(photo);
    await openUpload();

    await fireEvent.press(await screen.findByRole('button', { name: 'Scatta foto' }));
    await fireEvent.press(await screen.findByRole('button', { name: 'Carica' }));

    expect(await screen.findByText('Si è verificato un errore. Riprova.')).toBeOnTheScreen();
  });
});
