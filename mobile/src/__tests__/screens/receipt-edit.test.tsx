/** Spec 002, M4: edit store, date and printed total `src/app/(app)/receipts/[id]/edit.tsx`. */
import { onlineManager } from '@tanstack/react-query';
import { router } from 'expo-router';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { Receipt, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';

jest.mock('../../api/auth');
jest.mock('../../api/receipts');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const updateReceipt = jest.mocked(receiptsApi.updateReceipt);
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

const receipt: Receipt = {
  id: 'r1',
  status: 'to_review',
  failure_reason: null,
  store_name: 'Esselunga',
  purchase_date: '2026-12-05',
  printed_total: '23.40',
  computed_total: '22.90',
  items_count: 0,
  uploaded_at: '2026-12-06T10:15:00+00:00',
  confirmed_at: null,
  file: { available: true, mime_type: 'image/jpeg', size: 1000 },
  lines: [],
};

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
  getReceipt.mockResolvedValue(receipt);
});

async function openEdit() {
  await renderRouter('src/app', { initialUrl: '/receipts/r1/edit' });
  await waitFor(() => expect(screen).toHavePathname('/receipts/r1/edit'));
  await screen.findByDisplayValue('Esselunga');
}

describe('Receipt edit', () => {
  it('AC-25 saves store, date and total', async () => {
    updateReceipt.mockResolvedValue({ ...receipt, store_name: 'Coop' });
    await openEdit();
    // Spied after the render: renderRouter sets the router up again, which would drop an earlier spy.
    const back = jest.spyOn(router, 'back').mockImplementation(() => undefined);
    expect(screen.getByDisplayValue('05/12/2026')).toBeOnTheScreen();

    await fireEvent.changeText(screen.getByLabelText('Negozio'), 'Coop');
    await fireEvent.changeText(screen.getByLabelText('Data (gg/mm/aaaa)'), '04/12/2026');
    await fireEvent.changeText(screen.getByLabelText('Totale stampato'), '10,50');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() =>
      expect(updateReceipt).toHaveBeenCalledWith('r1', { store_name: 'Coop', purchase_date: '2026-12-04', printed_total: '10,50' }),
    );
    await waitFor(() => expect(back).toHaveBeenCalled());
  });

  it('AC-25 empty fields are sent as null', async () => {
    updateReceipt.mockResolvedValue(receipt);
    await openEdit();

    await fireEvent.changeText(screen.getByLabelText('Data (gg/mm/aaaa)'), '');
    await fireEvent.changeText(screen.getByLabelText('Totale stampato'), '');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() =>
      expect(updateReceipt).toHaveBeenCalledWith('r1', { store_name: 'Esselunga', purchase_date: null, printed_total: null }),
    );
  });

  it('refuses a date that is not gg/mm/aaaa without calling the server', async () => {
    await openEdit();

    await fireEvent.changeText(screen.getByLabelText('Data (gg/mm/aaaa)'), '31/02/2026');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    expect(await screen.findByText('Data non valida. Usa il formato gg/mm/aaaa.')).toBeOnTheScreen();
    expect(updateReceipt).not.toHaveBeenCalled();
  });

  it('shows the 422 error under the field', async () => {
    updateReceipt.mockRejectedValue(new ApiError(422, 'Invalid.', { printed_total: ['Il totale non è valido.'] }));
    await openEdit();

    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    expect(await screen.findByText('Il totale non è valido.')).toBeOnTheScreen();
  });
});
