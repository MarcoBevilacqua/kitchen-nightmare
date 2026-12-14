/** Spec 002, M4: receipt detail by status `src/app/(app)/receipts/[id]/index.tsx`. Receipts API mocked. */
import { onlineManager } from '@tanstack/react-query';
import { router } from 'expo-router';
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
const updateReceiptLine = jest.mocked(receiptsApi.updateReceiptLine);
const deleteReceiptLine = jest.mocked(receiptsApi.deleteReceiptLine);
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
});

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

  it('AC-25 Modifica opens the edit screen', async () => {
    getReceipt.mockResolvedValue(makeReceipt());
    await openDetail();

    await fireEvent.press(await screen.findByText('Modifica'));

    await waitFor(() => expect(screen).toHavePathname('/receipts/r1/edit'));
  });

  it('AC-20 shows Nessun articolo trovato and Aggiungi riga', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [], items_count: 0, computed_total: '0.00' }));
    await openDetail();

    expect(await screen.findByText('Nessun articolo trovato su questo scontrino')).toBeOnTheScreen();
    expect(screen.getByText('Aggiungi riga')).toBeOnTheScreen();
  });

  it('AC-18 groups unrecognised lines under Righe da risolvere with their raw text', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [makeLine(), unrecognised('u1')] }));
    await openDetail();

    expect(await screen.findByText('Righe da risolvere')).toBeOnTheScreen();
    expect(screen.getByText('RAW u1')).toBeOnTheScreen();
    expect(screen.getByText('Da risolvere')).toBeOnTheScreen();
  });

  it('AC-26 void lines offer only Elimina', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [unrecognised('u1'), unrecognised('u2', { is_void_or_return: true })] }));
    await openDetail();

    await screen.findByText('RAW u2');
    expect(screen.getAllByText('Converti in articolo')).toHaveLength(1);
    expect(screen.getAllByText('Elimina')).toHaveLength(2);
  });

  it('AC-26 Converti in articolo converts the line', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [unrecognised('u1')] }));
    updateReceiptLine.mockResolvedValue(makeReceipt({ lines: [makeLine({ id: 'u1', description: 'RAW u1' })] }));
    await openDetail();

    await fireEvent.press(await screen.findByText('Converti in articolo'));

    await waitFor(() => expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'u1', { kind: 'item' }));
    // The raw text is shown before and after, so wait for the group to go away.
    await waitFor(() => expect(screen.queryByText('Righe da risolvere')).not.toBeOnTheScreen());
    expect(screen.getByText('RAW u1')).toBeOnTheScreen();
  });

  it('AC-26 Elimina discards the line', async () => {
    getReceipt.mockResolvedValue(makeReceipt({ lines: [unrecognised('u1')] }));
    deleteReceiptLine.mockResolvedValue(makeReceipt({ lines: [] }));
    await openDetail();

    await fireEvent.press(await screen.findByText('Elimina'));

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
        'lines.u1.kind': ['Riga non riconosciuta: convertila in articolo o eliminala.'],
      }),
    );
    await openDetail();

    await fireEvent.press(await screen.findByText('Conferma'));

    expect(await screen.findByText('Correggi le righe evidenziate.')).toBeOnTheScreen();
    expect(screen.getByText('Riga non riconosciuta: convertila in articolo o eliminala.')).toBeOnTheScreen();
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
