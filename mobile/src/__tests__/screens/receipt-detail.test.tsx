/** Spec 002, M4: receipt detail by status `src/app/(app)/receipts/[id]/index.tsx`. Receipts API mocked. */
import { onlineManager } from '@tanstack/react-query';
import { router } from 'expo-router';
import { Alert, type AlertButton } from 'react-native';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { Receipt, ReceiptLine, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../api/receipts');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const confirmReceipt = jest.mocked(receiptsApi.confirmReceipt);
const deleteReceiptLine = jest.mocked(receiptsApi.deleteReceiptLine);
const tokenGet = jest.mocked(tokenStore.get);
let alertSpy: jest.SpyInstance;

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

function makeLine(overrides: Partial<ReceiptLine> = {}): ReceiptLine {
  return {
    id: 'l1',
    position: 1,
    kind: 'item',
    is_void_or_return: false,
    raw_text: 'COCA COLA 4X660ML 3,96',
    description: 'COCA COLA 4X660ML',
    quantity: '2.640',
    unit: 'l',
    quantity_source: 'explicit',
    pack: { count: 4, size: '660.000', size_unit: 'ml' },
    unit_price: null,
    line_price: '3.96',
    discount: '0.00',
    net_price: '3.96',
    catalog_product: null,
    ...overrides,
  };
}

function makeReceipt(overrides: Partial<Receipt> = {}): Receipt {
  return {
    id: 'r1',
    status: 'to_review',
    failure_reason: null,
    store_name: 'Esselunga',
    purchase_date: '2026-12-05',
    printed_total: '3.96',
    computed_total: '3.96',
    items_count: 1,
    uploaded_at: '2026-12-06T10:15:00+00:00',
    confirmed_at: null,
    file: { available: true, mime_type: 'image/jpeg', size: 1000 },
    lines: [makeLine()],
    ...overrides,
  };
}

const unrecognised = (id: string, overrides: Partial<ReceiptLine> = {}) =>
  makeLine({ id, kind: 'unrecognised', description: '', raw_text: `RAW ${id}`, quantity: null, unit: null, quantity_source: 'unknown', pack: null, line_price: null, net_price: null, ...overrides });

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
});

/** Presses the destructive button of the last Alert (the native dialog is not rendered in tests). */
async function confirmAlert() {
  const buttons = alertSpy.mock.calls.at(-1)?.[2] as AlertButton[];
  await buttons.find((button) => button.style === 'destructive')?.onPress?.();
}

async function openDetail() {
  await renderRouter(APP_DIR, { initialUrl: '/receipts/r1' });
  await waitFor(() => expect(screen).toHavePathname('/receipts/r1'));
}

describe('Receipt detail: states', () => {
  it('AC-1 shows the processing state', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ status: 'processing', lines: [] }));
    await openDetail();

    expect(await screen.findByText('Stiamo leggendo lo scontrino…')).toBeOnTheScreen();
  });

  it('AC-21 shows the failure message', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ status: 'failed', failure_reason: 'unreadable', lines: [] }));
    await openDetail();

    expect(await screen.findByText('Non riusciamo a leggere lo scontrino. Prova con una foto più nitida.')).toBeOnTheScreen();
  });

  it('AC-21 shows the message for an extraction failure', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ status: 'failed', failure_reason: 'extraction_failed', lines: [] }));
    await openDetail();

    expect(await screen.findByText('Lettura non riuscita. Riprova più tardi.')).toBeOnTheScreen();
  });

  it('not found', async () => {
    getReceipt.mockRejectedValue(new ApiError(404, 'Non trovato.'));
    await openDetail();

    expect(await screen.findByText('Scontrino non trovato')).toBeOnTheScreen();
  });

  it('shows a generic message on a server error', async () => {
    getReceipt.mockRejectedValue(new ApiError(500, 'boom'));
    await openDetail();

    expect(await screen.findByText(strings.common.serverError, {}, { timeout: 6000 })).toBeOnTheScreen();
  }, 15000);
});

describe('Receipt detail: after processing', () => {
  it('AC-57 a receipt confirmed during processing shows the read-only confirmed view', async () => {
    getReceipt
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValue(
        makeReceipt({ status: 'confirmed', confirmed_at: '2026-12-15T08:00:00+00:00', lines: [makeLine({ description: 'PATATE' })] }),
      );
    await openDetail();
    expect(await screen.findByText('Stiamo leggendo lo scontrino…')).toBeOnTheScreen();

    // The next poll comes after 2 s.
    expect(await screen.findByText('Vedi file originale', {}, { timeout: 5000 })).toBeOnTheScreen();
    expect(screen.getByText('PATATE')).toBeOnTheScreen();
    expect(screen.queryByText('Conferma')).not.toBeOnTheScreen();
    expect(screen.queryByText('Elimina')).not.toBeOnTheScreen();
  }, 15000);

  it('AC-58 a receipt sent to review after processing shows the review view', async () => {
    getReceipt
      .mockResolvedValueOnce(makeReceipt({ status: 'processing', lines: [] }))
      .mockResolvedValue(makeReceipt({ status: 'to_review' }));
    await openDetail();
    expect(await screen.findByText('Stiamo leggendo lo scontrino…')).toBeOnTheScreen();

    expect(await screen.findByText('Conferma', {}, { timeout: 5000 })).toBeOnTheScreen();
    expect(screen.getByText('COCA COLA 4X660ML')).toBeOnTheScreen();
  }, 15000);
});

describe('Receipt detail: to review', () => {
  it('AC-8 and AC-9 show the header and each line with description, quantity, source and price', async () => {
    getReceipt.mockResolvedValue(
      makeReceipt({
        lines: [makeLine(), makeLine({ id: 'l2', description: 'MELE', quantity: null, unit: null, quantity_source: 'unknown', pack: null, line_price: '1.50', net_price: '1.50' })],
      }),
    );
    await openDetail();

    expect(await screen.findByText('Esselunga')).toBeOnTheScreen();
    expect(screen.getByText('05/12/2026')).toBeOnTheScreen();
    expect(screen.getByText('COCA COLA 4X660ML')).toBeOnTheScreen();
    expect(screen.getByText('2,64 l')).toBeOnTheScreen();
    expect(screen.getByText('4 × 660 ml')).toBeOnTheScreen();
    expect(screen.getByText('3,96 €')).toBeOnTheScreen();
    expect(screen.getByText('MELE')).toBeOnTheScreen();
    expect(screen.getByText('quantità sconosciuta')).toBeOnTheScreen();
  });

  it('AC-9 shows placeholders for what could not be read', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ store_name: null, purchase_date: null, printed_total: null }));
    await openDetail();

    expect(await screen.findByText('Negozio sconosciuto')).toBeOnTheScreen();
    expect(screen.getByText('Data non disponibile')).toBeOnTheScreen();
  });

  // M7 (2026-12-14): review edits are out of the MVP (task P13 re-enables them).
  it('AC-25 every line offers Elimina and no edit action', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [makeLine(), unrecognised('u1'), unrecognised('u2', { is_void_or_return: true })] }));
    await openDetail();

    await screen.findByText('RAW u2');
    expect(screen.getAllByText('Elimina')).toHaveLength(3);
    expect(screen.queryByText('Modifica')).not.toBeOnTheScreen();
    expect(screen.queryByText('Aggiungi riga')).not.toBeOnTheScreen();
    expect(screen.queryByText('Converti in articolo')).not.toBeOnTheScreen();
    // The item row is not pressable any more: no route to the line edit screen.
    expect(screen.queryByRole('button', { name: /COCA COLA/ })).not.toBeOnTheScreen();
    await fireEvent.press(screen.getByText('COCA COLA 4X660ML'));
    expect(screen).toHavePathname('/receipts/r1');
  });

  it('AC-25 Elimina asks for confirmation and removes the line', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [makeLine(), makeLine({ id: 'l2', description: 'MELE' })] }));
    deleteReceiptLine.mockResolvedValue(makeReceipt({ lines: [makeLine({ id: 'l2', description: 'MELE' })] }));
    await openDetail();

    await fireEvent.press((await screen.findAllByText('Elimina'))[0]);

    expect(alertSpy).toHaveBeenCalledTimes(1);
    expect(deleteReceiptLine).not.toHaveBeenCalled();
    await confirmAlert();
    await waitFor(() => expect(deleteReceiptLine).toHaveBeenCalledWith('r1', 'l1'));
    await waitFor(() => expect(screen.queryByText('COCA COLA 4X660ML')).not.toBeOnTheScreen());
    expect(screen.getByText('MELE')).toBeOnTheScreen();
  });

  it('AC-25 cancelling the confirmation keeps the line', async () => {
    getReceipt.mockResolvedValue(makeReceipt());
    await openDetail();

    await fireEvent.press(await screen.findByText('Elimina'));
    const buttons = alertSpy.mock.calls[0]?.[2] as AlertButton[];
    expect(buttons.find((button) => button.style === 'cancel')).toBeDefined();
    expect(deleteReceiptLine).not.toHaveBeenCalled();
  });

  it('409 on delete shows the message and refreshes', async () => {
    getReceipt.mockResolvedValue(makeReceipt());
    deleteReceiptLine.mockRejectedValue(
      new ApiError(409, 'Lo scontrino non è modificabile in questo stato.', {}, { code: 'receipt_not_editable' }),
    );
    await openDetail();

    await fireEvent.press(await screen.findByText('Elimina'));
    await confirmAlert();

    expect(await screen.findByText('Lo scontrino non è modificabile in questo stato.')).toBeOnTheScreen();
    await waitFor(() => expect(getReceipt).toHaveBeenCalledTimes(2));
  });

  it('AC-20 empty receipt shows no Aggiungi riga', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [], items_count: 0, computed_total: '0.00' }));
    await openDetail();

    expect(await screen.findByText('Nessun articolo trovato su questo scontrino')).toBeOnTheScreen();
    expect(screen.queryByText('Aggiungi riga')).not.toBeOnTheScreen();
  });

  it('AC-18 groups unrecognised lines under Righe da risolvere with their raw text', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [makeLine(), unrecognised('u1')] }));
    await openDetail();

    expect(await screen.findByText('Righe da risolvere')).toBeOnTheScreen();
    expect(screen.getByText('RAW u1')).toBeOnTheScreen();
    expect(screen.getByText('Da risolvere')).toBeOnTheScreen();
  });

  it('AC-26 Elimina discards an unrecognised line', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [unrecognised('u1')] }));
    deleteReceiptLine.mockResolvedValue(makeReceipt({ lines: [] }));
    await openDetail();

    await fireEvent.press(await screen.findByText('Elimina'));
    await confirmAlert();

    await waitFor(() => expect(deleteReceiptLine).toHaveBeenCalledWith('r1', 'u1'));
    expect(await screen.findByText('Nessun articolo trovato su questo scontrino')).toBeOnTheScreen();
  });

  it('AC-30 Conferma shows the confirmed receipt', async () => {
    getReceipt.mockResolvedValue(makeReceipt());
    confirmReceipt.mockResolvedValue(makeReceipt({ status: 'confirmed', confirmed_at: '2026-12-07T08:00:00+00:00' }));
    await openDetail();

    await fireEvent.press(await screen.findByText('Conferma'));

    expect(await screen.findByText('Vedi file originale')).toBeOnTheScreen();
    expect(screen.queryByText('Conferma')).not.toBeOnTheScreen();
  });

  it('AC-31 highlights the unresolved lines', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [unrecognised('u1')] }));
    confirmReceipt.mockRejectedValue(
      new ApiError(422, 'Correggi le righe evidenziate.', {
        'lines.u1.kind': ['Riga non riconosciuta: eliminala.'],
      }),
    );
    await openDetail();

    await fireEvent.press(await screen.findByText('Conferma'));

    expect(await screen.findByText('Correggi le righe evidenziate.')).toBeOnTheScreen();
    expect(screen.getByText('Riga non riconosciuta: eliminala.')).toBeOnTheScreen();
    expect(screen.getByText('Da risolvere')).toBeOnTheScreen();
  });

  it('AC-32 shows the error on each invalid line', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [makeLine({ id: 'a', description: '' }), makeLine({ id: 'b', description: 'OK', line_price: null, net_price: null })] }));
    confirmReceipt.mockRejectedValue(
      new ApiError(422, 'Correggi le righe evidenziate.', {
        'lines.a.description': ['La descrizione è obbligatoria.'],
        'lines.b.line_price': ['Il prezzo è obbligatorio.'],
      }),
    );
    await openDetail();

    await fireEvent.press(await screen.findByText('Conferma'));

    expect(await screen.findByText('La descrizione è obbligatoria.')).toBeOnTheScreen();
    expect(screen.getByText('Il prezzo è obbligatorio.')).toBeOnTheScreen();
  });
});

describe('Receipt detail: confirmed', () => {
  const confirmed = (overrides: Partial<Receipt> = {}) =>
    makeReceipt({
      status: 'confirmed',
      confirmed_at: '2026-12-07T08:00:00+00:00',
      lines: [
        makeLine({ id: 'a', description: 'PATATE', quantity: '0.500', unit: 'kg', quantity_source: 'estimated', pack: null }),
        makeLine({ id: 'b', description: 'PANE', quantity: null, unit: null, quantity_source: 'unknown', pack: null }),
      ],
      ...overrides,
    });

  it('AC-35 confirmed receipt keeps the labels', async () => {
    getReceipt.mockResolvedValue(confirmed());
    await openDetail();

    expect(await screen.findByText('stimata')).toBeOnTheScreen();
    expect(screen.getByText('quantità sconosciuta')).toBeOnTheScreen();
  });

  it('AC-36 confirmed receipt without a date shows Data non disponibile', async () => {
    getReceipt.mockResolvedValue(confirmed({ purchase_date: null }));
    await openDetail();

    expect(await screen.findByText('Data non disponibile')).toBeOnTheScreen();
  });

  it('AC-44 confirmed receipt is read-only with Vedi file originale', async () => {
    getReceipt.mockResolvedValue(confirmed());
    await openDetail();

    await screen.findByText('PATATE');
    expect(screen.queryByText('Modifica')).not.toBeOnTheScreen();
    expect(screen.queryByText('Conferma')).not.toBeOnTheScreen();
    expect(screen.queryByText('Aggiungi riga')).not.toBeOnTheScreen();
    const push = jest.spyOn(router, 'push').mockImplementation(() => undefined);
    await fireEvent.press(screen.getByText('Vedi file originale'));
    expect(push).toHaveBeenCalledWith('/receipts/r1/file'); // the file screen comes with M6
  });
});
