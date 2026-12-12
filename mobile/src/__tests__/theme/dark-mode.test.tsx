/**
 * Follow-up F1 (dark mode): with the phone in dark mode every piece of text on Login, the Reference price list
 * and the detail screen uses a dark-palette colour. Regression: labels used the default (black) or hard-coded
 * light-theme colours and vanished on the dark background.
 */
import { onlineManager } from '@tanstack/react-query';
import { renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { StyleSheet, useColorScheme } from 'react-native';
import type { TestInstance } from 'test-renderer';

import * as authApi from '../../api/auth';
import * as catalogApi from '../../api/catalog';
import type { CatalogProduct, User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';
import { darkColors, lightColors } from '../../theme/colors';

jest.mock('../../api/auth');
jest.mock('../../api/catalog');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));
// Replace the hook behind `useColorScheme` (react-native re-exports it) so the test can pick the appearance.
jest.mock('react-native/Libraries/Utilities/useColorScheme', () => ({ __esModule: true, default: jest.fn() }));

const getMe = jest.mocked(authApi.getMe);
const listCatalogProducts = jest.mocked(catalogApi.listCatalogProducts);
const getCatalogProduct = jest.mocked(catalogApi.getCatalogProduct);
const tokenGet = jest.mocked(tokenStore.get);

const APP_DIR = 'src/app';

const user: User = {
  id: 1,
  name: 'Mario Rossi',
  email: 'mario@example.com',
  email_verified: true,
  email_verified_at: '2026-01-02T00:00:00Z',
  pending_email: null,
  province: { code: '072', name: 'Bari' },
  created_at: '2026-01-01T00:00:00Z',
};

const product: CatalogProduct = {
  id: 'p1',
  name: 'Patate',
  unit: 'kg',
  category: 'orto',
  price: '2.0000',
  user_price: '2.0000',
  is_overridden: true,
  catalog_price: {
    average: '1.2000',
    min: '1.0000',
    max: '1.5000',
    reference_month: '2026-10',
    source_name: 'MIMIT',
    is_roma_price: false,
  },
};

beforeEach(() => {
  jest.resetAllMocks();
  jest.mocked(useColorScheme).mockReturnValue('dark');
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
});

/** The colour a Text really shows: its own, or the nearest parent Text's (nested Text inherits). */
function effectiveColour(text: TestInstance): string | undefined {
  for (let node: TestInstance | null = text; node; node = node.parent) {
    if (node.type === 'Text') {
      const colour = StyleSheet.flatten(node.props.style)?.color;
      if (colour) {
        return String(colour);
      }
    }
  }
  return undefined;
}

// Light text colours that are not also a dark colour (so they can only come from a light-only literal).
const lightOnly = [
  lightColors.text,
  lightColors.secondaryText,
  lightColors.placeholder,
  lightColors.link,
  lightColors.errorText,
  lightColors.infoText,
].filter((colour) => !Object.values(darkColors).includes(colour));

function expectAllTextDark() {
  const texts = screen.container.queryAll((node) => node.type === 'Text');
  expect(texts.length).toBeGreaterThan(0);
  for (const text of texts) {
    const colour = effectiveColour(text);
    const label = text.children.filter((child) => typeof child === 'string').join('');
    expect({ label, colour: colour !== undefined }).toEqual({ label, colour: true });
    expect(Object.values(darkColors)).toContain(colour);
    expect(lightOnly).not.toContain(colour);
  }
}

describe('Dark mode', () => {
  it('Login: labels, links and inputs use the dark palette', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/login' });
    await waitFor(() => expect(screen).toHavePathname('/login'));
    await screen.findByLabelText(strings.fields.email);

    expectAllTextDark();
    const input = screen.getByLabelText(strings.fields.email);
    expect(StyleSheet.flatten(input.props.style).color).toBe(darkColors.text);
    expect(input.props.placeholderTextColor).toBe(darkColors.placeholder);
  });

  it('Reference price list: names, prices, badge and header use the dark palette', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(user);
    listCatalogProducts.mockResolvedValue([product, { ...product, id: 'p2', name: 'Zucchine', is_overridden: false }]);
    await renderRouter(APP_DIR, { initialUrl: '/reference-prices' });
    await screen.findByText('Zucchine');

    expectAllTextDark();
  });

  it('Reference price detail: title, unit, source line and field use the dark palette', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(user);
    getCatalogProduct.mockResolvedValue(product);
    await renderRouter(APP_DIR, { initialUrl: '/reference-prices/p1' });
    await screen.findByText(strings.catalog.source('MIMIT', 'ottobre 2026'));

    expectAllTextDark();
  });

  it('keeps the light palette in light mode', async () => {
    jest.mocked(useColorScheme).mockReturnValue('light');
    await renderRouter(APP_DIR, { initialUrl: '/login' });
    await screen.findByLabelText(strings.fields.email);

    const input = screen.getByLabelText(strings.fields.email);
    expect(StyleSheet.flatten(input.props.style).color).toBe(lightColors.text);
  });
});
