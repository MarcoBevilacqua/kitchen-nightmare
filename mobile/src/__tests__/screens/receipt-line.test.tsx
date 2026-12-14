/** Spec 002, M5: line edit and add screens `[id]/lines/[lineId]` and `[id]/lines/new`. */
import { onlineManager } from '@tanstack/react-query';
import { router } from 'expo-router';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { Alert, type AlertButton } from 'react-native';

import * as authApi from '../../api/auth';
import * as catalogApi from '../../api/catalog';
import { ApiError } from '../../api/client';
import * as receiptsApi from '../../api/receipts';
import type { CatalogProduct, Receipt, ReceiptLine, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';

jest.mock('../../api/auth');
jest.mock('../../api/catalog');
jest.mock('../../api/receipts');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const listCatalogProducts = jest.mocked(catalogApi.listCatalogProducts);
const getReceipt = jest.mocked(receiptsApi.getReceipt);
const updateReceiptLine = jest.mocked(receiptsApi.updateReceiptLine);
const addReceiptLine = jest.mocked(receiptsApi.addReceiptLine);
const deleteReceiptLine = jest.mocked(receiptsApi.deleteReceiptLine);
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

const patate: CatalogProduct = {
  id: 'p1',
  name: 'Patate',
  unit: 'kg',
  category: null,
  price: '2.0000',
  user_price: null,
  is_overridden: false,
  catalog_price: null,
};

function makeLine(overrides: Partial<ReceiptLine> = {}): ReceiptLine {
  return {
    id: 'l1',
    position: 1,
    kind: 'item',
    is_void_or_return: false,
    raw_text: 'PATATE 1,50',
    description: 'PATATE',
    quantity: null,
    unit: null,
    quantity_source: 'unknown',
    pack: null,
    unit_price: null,
    line_price: '1.50',
    discount: '0.00',
    net_price: '1.50',
    catalog_product: null,
    ...overrides,
  };
}

function makeReceipt(line: ReceiptLine = makeLine()): Receipt {
  return {
    id: 'r1',
    status: 'to_review',
    failure_reason: null,
    store_name: 'Esselunga',
    purchase_date: '2026-12-05',
    printed_total: null,
    computed_total: '1.50',
    items_count: 1,
    uploaded_at: '2026-12-06T10:15:00+00:00',
    confirmed_at: null,
    file: { available: true, mime_type: 'image/jpeg', size: 1000 },
    lines: [line],
  };
}

let alertSpy: jest.SpyInstance;

beforeEach(() => {
  jest.restoreAllMocks();
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(user);
  listCatalogProducts.mockResolvedValue([patate]);
  getReceipt.mockResolvedValue(makeReceipt());
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
});

/** Opens a line screen, then spies on `router.back` (renderRouter would drop a spy set before it). */
async function open(url: string) {
  await renderRouter('src/app', { initialUrl: url });
  await waitFor(() => expect(screen).toHavePathname(url));
  return jest.spyOn(router, 'back').mockImplementation(() => undefined);
}

const openLine = () => open('/receipts/r1/lines/l1');

describe('Line edit', () => {
  it('shows the raw text and the current values', async () => {
    await openLine();

    expect(await screen.findByDisplayValue('PATATE')).toBeOnTheScreen();
    expect(screen.getByText('Testo sullo scontrino: PATATE 1,50')).toBeOnTheScreen();
    expect(screen.getByDisplayValue('1,50')).toBeOnTheScreen();
    expect(screen.getByText('quantità sconosciuta')).toBeOnTheScreen();
  });

  it('AC-25 saves description, quantity and price', async () => {
    updateReceiptLine.mockResolvedValue(makeReceipt());
    const back = await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.changeText(screen.getByLabelText('Descrizione'), 'COLA');
    await fireEvent.changeText(screen.getByLabelText('Quantità'), '1,5');
    await fireEvent.press(screen.getByRole('button', { name: 'l' }));
    await fireEvent.changeText(screen.getByLabelText('Prezzo'), '2,50');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() =>
      expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', {
        description: 'COLA',
        quantity: '1,5',
        unit: 'l',
        line_price: '2,50',
      }),
    );
    await waitFor(() => expect(back).toHaveBeenCalled());
  });

  it('sends only the fields that changed', async () => {
    updateReceiptLine.mockResolvedValue(makeReceipt());
    await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.changeText(screen.getByLabelText('Sconto'), '0,20');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', { discount: '0,20' }));
  });

  it('AC-27 picking a product shows the estimated quantity', async () => {
    updateReceiptLine.mockResolvedValue(
      makeReceipt(makeLine({ catalog_product: { id: 'p1', name: 'Patate', unit: 'kg' }, quantity: '0.750', unit: 'kg', quantity_source: 'estimated' })),
    );
    await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.press(screen.getByRole('button', { name: 'Collega a un prodotto' }));
    await fireEvent.press(await screen.findByText('Patate'));

    await waitFor(() => expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', { catalog_product: 'p1' }));
    expect(await screen.findByText('0,75 kg')).toBeOnTheScreen();
    expect(screen.getByText('stimata')).toBeOnTheScreen();
    expect(screen.getByText('Prodotto collegato: Patate')).toBeOnTheScreen();
  });

  it('AC-28 changing the price shows the quantity recomputed by the server', async () => {
    getReceipt.mockResolvedValue(makeReceipt(makeLine({ quantity: '0.750', unit: 'kg', quantity_source: 'estimated' })));
    updateReceiptLine.mockResolvedValue(makeReceipt(makeLine({ quantity: '1.000', unit: 'kg', quantity_source: 'estimated', line_price: '2.00' })));
    await openLine();
    await screen.findByText('0,75 kg');

    await fireEvent.changeText(screen.getByLabelText('Prezzo'), '2,00');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', { line_price: '2,00' }));
    expect(await screen.findByText('1 kg')).toBeOnTheScreen();
  });

  it('AC-29 typed quantity shows inserita da te', async () => {
    updateReceiptLine.mockResolvedValue(makeReceipt(makeLine({ quantity: '2.000', unit: 'kg', quantity_source: 'user_entered' })));
    await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.changeText(screen.getByLabelText('Quantità'), '2');
    await fireEvent.press(screen.getByRole('button', { name: 'kg' }));
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(updateReceiptLine).toHaveBeenCalledWith('r1', 'l1', { quantity: '2', unit: 'kg' }));
    expect(await screen.findByText('inserita da te')).toBeOnTheScreen();
  });

  it('AC-38 shows the negative price message', async () => {
    updateReceiptLine.mockRejectedValue(
      new ApiError(422, 'Invalid.', { line_price: ['I prezzi degli articoli non possono essere negativi.'] }),
    );
    const back = await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.changeText(screen.getByLabelText('Prezzo'), '-1');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    expect(await screen.findByText('I prezzi degli articoli non possono essere negativi.')).toBeOnTheScreen();
    expect(back).not.toHaveBeenCalled();
  });

  it('delete asks for confirmation', async () => {
    deleteReceiptLine.mockResolvedValue({ ...makeReceipt(), lines: [] });
    const back = await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.press(screen.getByRole('button', { name: 'Elimina riga' }));

    expect(alertSpy).toHaveBeenCalledTimes(1);
    expect(deleteReceiptLine).not.toHaveBeenCalled();
    const buttons = alertSpy.mock.calls[0]?.[2] as AlertButton[];
    await buttons.find((button) => button.style === 'destructive')?.onPress?.();

    await waitFor(() => expect(deleteReceiptLine).toHaveBeenCalledWith('r1', 'l1'));
    await waitFor(() => expect(back).toHaveBeenCalled());
  });

  it('409 shows the message and goes back', async () => {
    updateReceiptLine.mockRejectedValue(
      new ApiError(409, 'Lo scontrino non è modificabile in questo stato.', {}, { code: 'receipt_not_editable' }),
    );
    const back = await openLine();
    await screen.findByDisplayValue('PATATE');

    await fireEvent.changeText(screen.getByLabelText('Descrizione'), 'X');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(alertSpy).toHaveBeenCalled());
    expect(alertSpy.mock.calls[0]?.[0]).toBe('Lo scontrino non è modificabile in questo stato.');
    const buttons = alertSpy.mock.calls[0]?.[2] as AlertButton[];
    await buttons[0]?.onPress?.();
    expect(back).toHaveBeenCalled();
  });

  it('shows Riga non trovata for an unknown line', async () => {
    await open('/receipts/r1/lines/nope');

    expect(await screen.findByText('Riga non trovata')).toBeOnTheScreen();
  });
});

describe('Line add', () => {
  it('AC-20 and AC-25 adds a line by hand', async () => {
    addReceiptLine.mockResolvedValue(makeReceipt());
    const back = await open('/receipts/r1/lines/new');

    await fireEvent.changeText(await screen.findByLabelText('Descrizione'), 'PANE');
    await fireEvent.changeText(screen.getByLabelText('Prezzo'), '1,20');
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(addReceiptLine).toHaveBeenCalledWith('r1', { description: 'PANE', line_price: '1,20' }));
    await waitFor(() => expect(back).toHaveBeenCalled());
    expect(screen.queryByRole('button', { name: 'Elimina riga' })).not.toBeOnTheScreen();
  });

  it('AC-27 sends the chosen product with the new line', async () => {
    addReceiptLine.mockResolvedValue(makeReceipt());
    await open('/receipts/r1/lines/new');

    await fireEvent.changeText(await screen.findByLabelText('Descrizione'), 'PATATE');
    await fireEvent.press(screen.getByRole('button', { name: 'Collega a un prodotto' }));
    await fireEvent.press(await screen.findByText('Patate'));
    await fireEvent.press(screen.getByRole('button', { name: 'Salva' }));

    await waitFor(() => expect(addReceiptLine).toHaveBeenCalledWith('r1', { description: 'PATATE', catalog_product: 'p1' }));
  });
});
