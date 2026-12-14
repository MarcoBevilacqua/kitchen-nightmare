/**
 * Spec 002, M2: receipt list `src/app/(app)/receipts/index.tsx` and the home link.
 * Rendered through the real route tree with a Verified User; the receipts API is mocked.
 */
import { onlineManager } from '@tanstack/react-query';
import { router } from 'expo-router';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { ReceiptSummary, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../api/receipts');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const listReceipts = jest.mocked(receiptsApi.listReceipts);
const tokenGet = jest.mocked(tokenStore.get);

const APP_DIR = 'src/app';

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

function makeSummary(overrides: Partial<ReceiptSummary> = {}): ReceiptSummary {
  return {
    id: 'r1',
    status: 'to_review',
    failure_reason: null,
    store_name: 'Esselunga',
    purchase_date: '2026-12-05',
    printed_total: '23.40',
    computed_total: '22.90',
    items_count: 12,
    uploaded_at: '2026-12-06T10:15:00+00:00',
    confirmed_at: null,
    file: { available: true, mime_type: 'image/jpeg', size: 1000 },
    ...overrides,
  };
}

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
});

async function openList() {
  await renderRouter(APP_DIR, { initialUrl: '/receipts' });
  await waitFor(() => expect(screen).toHavePathname('/receipts'));
}

describe('Receipt list', () => {
  it('AC-42 shows store, date, total, items and status', async () => {
    listReceipts.mockResolvedValue([
      makeSummary(),
      makeSummary({ id: 'r2', store_name: 'Coop', purchase_date: '2026-11-30', printed_total: null, computed_total: '5.50', items_count: 1, status: 'processing' }),
    ]);
    await openList();

    expect(await screen.findByText('Esselunga')).toBeOnTheScreen();
    expect(screen.getByText('05/12/2026')).toBeOnTheScreen();
    expect(screen.getByText('23,40 €')).toBeOnTheScreen(); // printed total wins
    expect(screen.getByText('12 articoli')).toBeOnTheScreen();
    expect(screen.getByText(strings.receipts.status.to_review)).toBeOnTheScreen(); // status as text
    // No printed total: the computed one is shown.
    expect(screen.getByText('5,50 €')).toBeOnTheScreen();
    expect(screen.getByText('1 articolo')).toBeOnTheScreen();
    expect(screen.getByText(strings.receipts.status.processing)).toBeOnTheScreen();
  });

  it('AC-42 keeps the order sent by the server', async () => {
    listReceipts.mockResolvedValue([makeSummary({ id: 'a', store_name: 'Zeta' }), makeSummary({ id: 'b', store_name: 'Alfa' })]);
    await openList();

    await screen.findByText('Zeta');
    const names = screen.getAllByText(/^(Zeta|Alfa)$/).map((node) => node.props.children);
    expect(names).toEqual(['Zeta', 'Alfa']);
  });

  it('shows Negozio sconosciuto when the store was not read', async () => {
    listReceipts.mockResolvedValue([makeSummary({ store_name: null })]);
    await openList();

    expect(await screen.findByText('Negozio sconosciuto')).toBeOnTheScreen();
  });

  it('AC-36 shows Data non disponibile', async () => {
    listReceipts.mockResolvedValue([makeSummary({ purchase_date: null })]);
    await openList();

    expect(await screen.findByText('Data non disponibile')).toBeOnTheScreen();
  });

  it('AC-43 empty state offers Carica il primo scontrino', async () => {
    listReceipts.mockResolvedValue([]);
    await openList();

    expect(await screen.findByText('Nessuno scontrino')).toBeOnTheScreen();
    const push = jest.spyOn(router, 'push').mockImplementation(() => undefined);
    await fireEvent.press(screen.getByText('Carica il primo scontrino'));

    // The route itself comes with M3, so only the navigation call is checked.
    expect(push).toHaveBeenCalledWith('/receipts/new');
  });

  it('opens the receipt when a row is pressed', async () => {
    listReceipts.mockResolvedValue([makeSummary()]);
    await openList();

    const push = jest.spyOn(router, 'push').mockImplementation(() => undefined);
    await fireEvent.press(await screen.findByText('Esselunga'));

    expect(push).toHaveBeenCalledWith('/receipts/r1'); // the detail route comes with M4
  });

  it('shows a loading indicator', async () => {
    listReceipts.mockReturnValue(new Promise(() => undefined)); // never settles
    await openList();

    expect(await screen.findByText(strings.common.loading)).toBeOnTheScreen();
  });

  it('shows a generic message on a server error and retries', async () => {
    // The app retries a 5xx twice with a delay before it gives up: three failures, then a success.
    listReceipts.mockRejectedValueOnce(new ApiError(500, 'boom'));
    listReceipts.mockRejectedValueOnce(new ApiError(500, 'boom'));
    listReceipts.mockRejectedValueOnce(new ApiError(500, 'boom'));
    listReceipts.mockResolvedValue([makeSummary()]);
    await openList();

    expect(await screen.findByText(strings.common.serverError, {}, { timeout: 6000 })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: strings.common.retry }));

    expect(await screen.findByText('Esselunga')).toBeOnTheScreen();
  }, 15000);
});

describe('Home link', () => {
  it('AC-42 the home screen links to the receipts', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/' });
    listReceipts.mockResolvedValue([]);

    await fireEvent.press(await screen.findByText('Scontrini'));

    await waitFor(() => expect(screen).toHavePathname('/receipts'));
  });
});
