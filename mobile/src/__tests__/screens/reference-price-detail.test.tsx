/**
 * Spec 001, M3: Reference price detail `src/app/(app)/reference-prices/[id].tsx` (MVP: source line, range, set and
 * remove the Override; no out-of-range warning). Real route tree, Verified User, catalog API mocked.
 */
import { onlineManager } from '@tanstack/react-query';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { Alert, type AlertButton } from 'react-native';

import * as authApi from '../../api/auth';
import * as catalogApi from '../../api/catalog';
import { ApiError } from '../../api/client';
import type { CatalogProduct, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../api/catalog');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const getMe = jest.mocked(authApi.getMe);
const getCatalogProduct = jest.mocked(catalogApi.getCatalogProduct);
const setOverride = jest.mocked(catalogApi.setOverride);
const removeOverride = jest.mocked(catalogApi.removeOverride);
const tokenGet = jest.mocked(tokenStore.get);

const APP_DIR = 'src/app';

function makeUser(): User {
  return {
    id: 1,
    name: 'Mario Rossi',
    email: 'mario@example.com',
    email_verified: true,
    email_verified_at: '2026-01-02T00:00:00Z',
    pending_email: null,
    province: { code: '072', name: 'Bari' },
    created_at: '2026-01-01T00:00:00Z',
  };
}

function makeProduct(overrides: Partial<CatalogProduct> = {}): CatalogProduct {
  return {
    id: 'p1',
    name: 'Patate',
    unit: 'kg',
    category: 'orto',
    price: '1.2000',
    user_price: null,
    is_overridden: false,
    catalog_price: {
      average: '1.2000',
      min: '1.0000',
      max: '1.5000',
      reference_month: '2026-10',
      source_name: 'MIMIT',
      is_roma_price: false,
    },
    ...overrides,
  };
}

const overridden = () => makeProduct({ price: '2.0000', user_price: '2.0000', is_overridden: true });

function validationError(errors: Record<string, string[]>): ApiError {
  return new ApiError(422, 'The given data was invalid.', errors, { message: 'The given data was invalid.', errors });
}

let alertSpy: jest.SpyInstance;

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(makeUser());
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
});

async function openDetail() {
  await renderRouter(APP_DIR, { initialUrl: '/reference-prices/p1' });
  await waitFor(() => expect(screen).toHavePathname('/reference-prices/p1'));
}

const priceField = () => screen.getByLabelText(strings.catalog.yourPrice);
const saveButton = () => screen.getByRole('button', { name: strings.catalog.save });

describe('Reference price detail', () => {
  it('AC-9 shows Fonte, ottobre 2026 and the range', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    await openDetail();

    expect(await screen.findByText(strings.catalog.source('MIMIT', 'ottobre 2026'))).toBeOnTheScreen();
    expect(screen.getByText(strings.catalog.rangeLine('1,00–1,50 €/kg'))).toBeOnTheScreen();
    expect(screen.getByText('Patate')).toBeOnTheScreen();
    expect(screen.getByText('1,20 €/kg')).toBeOnTheScreen();
  });

  it('AC-9 shows no range line when the product has none', async () => {
    getCatalogProduct.mockResolvedValue(
      makeProduct({ catalog_price: { ...makeProduct().catalog_price!, min: null, max: null } }),
    );
    await openDetail();

    await screen.findByText('Patate');
    expect(screen.queryByText(/^Intervallo/)).not.toBeOnTheScreen();
  });

  it('AC-38 shows prezzo di Roma as text', async () => {
    getCatalogProduct.mockResolvedValue(
      makeProduct({ catalog_price: { ...makeProduct().catalog_price!, is_roma_price: true } }),
    );
    await openDetail();

    expect(await screen.findByText(strings.catalog.romaPrice)).toBeOnTheScreen();
  });

  it('AC-17 offers no edit or delete of the product', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    await openDetail();

    await screen.findByText('Patate');
    // The only actions are about the user's own price; nothing is editable but that field.
    expect(screen.getAllByRole('button')).toHaveLength(1);
    expect(saveButton()).toBeOnTheScreen();
    expect(screen.queryByLabelText(/^(Nome|Unità|Elimina|Modifica)/)).not.toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: strings.catalog.remove })).not.toBeOnTheScreen();
  });

  it('AC-7 saving shows the entry as overridden', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    setOverride.mockResolvedValue(overridden());
    await openDetail();
    await screen.findByText('Patate');

    await fireEvent.changeText(priceField(), '2,00');
    await fireEvent.press(saveButton());

    expect(await screen.findByText(strings.catalog.overriddenBadge)).toBeOnTheScreen();
    expect(setOverride).toHaveBeenCalledWith('p1', { price: '2,00' });
    expect(screen.getByText(strings.catalog.yourPriceValue('2,00 €/kg'))).toBeOnTheScreen();
    expect(screen.getByText(strings.catalog.saved)).toBeOnTheScreen();
  });

  it('AC-3 shows the price error under the field and keeps the typed text', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    setOverride.mockRejectedValue(validationError({ price: ['Il prezzo deve essere maggiore di zero.'] }));
    await openDetail();
    await screen.findByText('Patate');

    await fireEvent.changeText(priceField(), '0');
    await fireEvent.press(saveButton());

    expect(await screen.findByText('Il prezzo deve essere maggiore di zero.')).toBeOnTheScreen();
    expect(priceField().props['aria-invalid']).toBe(true);
    expect(priceField().props.value).toBe('0');
    expect(screen.queryByText(strings.catalog.overriddenBadge)).not.toBeOnTheScreen();
  });

  it('AC-8 remove asks for confirmation then shows the catalog price', async () => {
    getCatalogProduct.mockResolvedValueOnce(overridden());
    getCatalogProduct.mockResolvedValue(makeProduct());
    removeOverride.mockResolvedValue(undefined);
    await openDetail();

    await fireEvent.press(await screen.findByRole('button', { name: strings.catalog.remove }));

    expect(alertSpy).toHaveBeenCalledTimes(1);
    expect(alertSpy.mock.calls[0]?.[0]).toBe(strings.catalog.removeTitle);
    expect(removeOverride).not.toHaveBeenCalled();
    const buttons = alertSpy.mock.calls[0]?.[2] as AlertButton[];
    await buttons.find((button) => button.text === strings.catalog.removeConfirm)?.onPress?.();

    await waitFor(() => expect(removeOverride).toHaveBeenCalledWith('p1'));
    await waitFor(() => expect(screen.queryByText(strings.catalog.overriddenBadge)).not.toBeOnTheScreen());
    expect(screen.getByText('1,20 €/kg')).toBeOnTheScreen();
    expect(priceField().props.value).toBe('');
  });

  it('AC-8 cancelling keeps my price', async () => {
    getCatalogProduct.mockResolvedValue(overridden());
    await openDetail();

    await fireEvent.press(await screen.findByRole('button', { name: strings.catalog.remove }));
    const buttons = alertSpy.mock.calls[0]?.[2] as AlertButton[];
    await buttons.find((button) => button.text === strings.common.cancel)?.onPress?.();

    expect(removeOverride).not.toHaveBeenCalled();
    expect(screen.getByText(strings.catalog.overriddenBadge)).toBeOnTheScreen();
    expect(priceField().props.value).toBe('2,00');
  });

  it('shows not found for an unknown product', async () => {
    getCatalogProduct.mockRejectedValue(new ApiError(404, 'Not Found'));
    await openDetail();

    expect(await screen.findByText(strings.catalog.notFound)).toBeOnTheScreen();
    expect(screen.queryByLabelText(strings.catalog.yourPrice)).not.toBeOnTheScreen();
  });

  it('shows a generic message on a server error', async () => {
    getCatalogProduct.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openDetail();

    // The app retries a 5xx twice with a delay before it gives up.
    expect(await screen.findByText(strings.common.serverError, {}, { timeout: 6000 })).toBeOnTheScreen();
  }, 15000);

  it('shows a generic message when saving fails on the server', async () => {
    getCatalogProduct.mockResolvedValue(makeProduct());
    setOverride.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openDetail();
    await screen.findByText('Patate');

    await fireEvent.changeText(priceField(), '2');
    await fireEvent.press(saveButton());

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
  });
});
