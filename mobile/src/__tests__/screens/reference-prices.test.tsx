/**
 * Spec 001, M3: Reference price list `src/app/(app)/reference-prices/index.tsx` (MVP: flat list in server order,
 * name filter, one empty text). Rendered through the real route tree with a Verified User; the catalog API is mocked.
 */
import { onlineManager } from '@tanstack/react-query';
import { fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';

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
const listCatalogProducts = jest.mocked(catalogApi.listCatalogProducts);
const getCatalogProduct = jest.mocked(catalogApi.getCatalogProduct);
const tokenGet = jest.mocked(tokenStore.get);

const APP_DIR = 'src/app';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario Rossi',
    email: 'mario@example.com',
    email_verified: true,
    email_verified_at: '2026-01-02T00:00:00Z',
    pending_email: null,
    province: { code: '072', name: 'Bari' },
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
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

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  getMe.mockResolvedValue(makeUser());
});

async function openList() {
  await renderRouter(APP_DIR, { initialUrl: '/reference-prices' });
  await waitFor(() => expect(screen).toHavePathname('/reference-prices'));
}

describe('Reference price list', () => {
  it('AC-5 shows name, unit, price and the overridden badge with both prices', async () => {
    listCatalogProducts.mockResolvedValue([
      makeProduct(),
      makeProduct({
        id: 'p2',
        name: 'Zucchine',
        price: '2.0000',
        user_price: '2.0000',
        is_overridden: true,
        catalog_price: { ...makeProduct().catalog_price!, average: '1.8000' },
      }),
    ]);
    await openList();

    expect(await screen.findByText('Patate')).toBeOnTheScreen();
    expect(screen.getByText('1,20 €/kg')).toBeOnTheScreen();
    // Only the overridden entry carries the badge and both prices.
    expect(screen.getAllByText(strings.catalog.overriddenBadge)).toHaveLength(1);
    expect(screen.getByText(strings.catalog.yourPriceValue('2,00 €/kg'))).toBeOnTheScreen();
    expect(screen.getByText(strings.catalog.referencePrice('1,80 €/kg'))).toBeOnTheScreen();
    expect(screen.getByText('Zucchine')).toBeOnTheScreen();
  });

  it('AC-5 keeps the order sent by the server and shows the Province in the header', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct({ id: 'a', name: 'Zucchine' }), makeProduct({ id: 'b', name: 'Arance' })]);
    await openList();

    await screen.findByText('Zucchine');
    expect(screen.getByText(strings.catalog.provinceHeader('Bari'))).toBeOnTheScreen();
    const names = screen.getAllByText(/^(Zucchine|Arance)$/).map((node) => node.props.children);
    expect(names).toEqual(['Zucchine', 'Arance']);
  });

  it('AC-5 leaves the Province out of the header when the user has none', async () => {
    getMe.mockResolvedValue(makeUser({ province: null }));
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    await openList();

    await screen.findByText('Patate');
    expect(screen.queryByText(/^Provincia:/)).not.toBeOnTheScreen();
  });

  it('AC-9 shows the source line with month and year on each entry', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    await openList();

    expect(await screen.findByText(strings.catalog.source('MIMIT', 'ottobre 2026'))).toBeOnTheScreen();
  });

  it('AC-38 shows prezzo di Roma as text', async () => {
    listCatalogProducts.mockResolvedValue([
      makeProduct({ catalog_price: { ...makeProduct().catalog_price!, is_roma_price: true } }),
      makeProduct({ id: 'p2', name: 'Pere' }),
    ]);
    await openList();

    await screen.findByText('Patate');
    expect(screen.getAllByText(strings.catalog.romaPrice)).toHaveLength(1);
  });

  it('AC-47 typing filters the list', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct(), makeProduct({ id: 'p2', name: 'Zucchine' })]);
    await openList();
    await screen.findByText('Patate');

    await fireEvent.changeText(screen.getByLabelText(strings.catalog.filterLabel), 'ZUCC');

    expect(screen.getByText('Zucchine')).toBeOnTheScreen();
    expect(screen.queryByText('Patate')).not.toBeOnTheScreen();
  });

  it('AC-47 shows no product matches', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    await openList();
    await screen.findByText('Patate');

    await fireEvent.changeText(screen.getByLabelText(strings.catalog.filterLabel), 'xyz');

    expect(screen.getByText(strings.catalog.noMatch)).toBeOnTheScreen();
    expect(screen.queryByText('Patate')).not.toBeOnTheScreen();
  });

  it('AC-47 shows the same text when the catalog is empty (MVP)', async () => {
    listCatalogProducts.mockResolvedValue([]);
    await openList();

    expect(await screen.findByText(strings.catalog.noMatch)).toBeOnTheScreen();
  });

  it('shows a loading indicator', async () => {
    listCatalogProducts.mockReturnValue(new Promise(() => {}));
    await openList();

    expect(await screen.findByText(strings.common.loading)).toBeOnTheScreen();
  });

  it('shows a generic message on a server error and Riprova loads again', async () => {
    listCatalogProducts.mockRejectedValueOnce(new ApiError(500, 'Server Error'));
    listCatalogProducts.mockRejectedValueOnce(new ApiError(500, 'Server Error'));
    listCatalogProducts.mockRejectedValueOnce(new ApiError(500, 'Server Error'));
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    await openList();

    // The app retries a 5xx twice with a delay before it gives up.
    expect(await screen.findByText(strings.common.serverError, {}, { timeout: 6000 })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: strings.common.retry }));

    expect(await screen.findByText('Patate')).toBeOnTheScreen();
  }, 15000);

  it('AC-5 opens the detail when a row is pressed', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    getCatalogProduct.mockResolvedValue(makeProduct());
    await openList();

    await fireEvent.press(await screen.findByText('Patate'));

    await waitFor(() => expect(screen).toHavePathname('/reference-prices/p1'));
  });
});

describe('Home', () => {
  it('AC-5 links to the Reference prices', async () => {
    listCatalogProducts.mockResolvedValue([makeProduct()]);
    await renderRouter(APP_DIR, { initialUrl: '/' });

    await fireEvent.press(await screen.findByText(strings.catalog.homeLink));

    await waitFor(() => expect(screen).toHavePathname('/reference-prices'));
  });
});
