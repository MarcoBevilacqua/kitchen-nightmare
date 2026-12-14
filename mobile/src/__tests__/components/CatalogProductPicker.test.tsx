/** Spec 002, M5: product picker over the catalog list (like ProvincePicker). AC-27 link, unlink. */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react-native';

import * as catalogApi from '../../api/catalog';
import type { CatalogProduct } from '../../api/types';
import { CatalogProductPicker } from '../../components/receipts/CatalogProductPicker';

jest.mock('../../api/catalog');

const listCatalogProducts = jest.mocked(catalogApi.listCatalogProducts);

function makeProduct(id: string, name: string): CatalogProduct {
  return { id, name, unit: 'kg', category: null, price: '1.0000', user_price: null, is_overridden: false, catalog_price: null };
}

async function renderPicker(props: { value?: string | null; onChange?: (id: string | null) => void } = {}) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const onChange = props.onChange ?? jest.fn();
  await render(
    <QueryClientProvider client={client}>
      <CatalogProductPicker value={props.value ?? null} onChange={onChange} />
    </QueryClientProvider>,
  );
  return onChange;
}

beforeEach(() => {
  jest.resetAllMocks();
  listCatalogProducts.mockResolvedValue([makeProduct('p1', 'Patate'), makeProduct('p2', 'Zucchine')]);
});

describe('CatalogProductPicker', () => {
  it('filters by name and returns the product id', async () => {
    const onChange = await renderPicker();

    await fireEvent.press(screen.getByRole('button', { name: 'Collega a un prodotto' }));
    await fireEvent.changeText(await screen.findByLabelText('Cerca prodotto'), 'zucc');

    expect(screen.queryByText('Patate')).not.toBeOnTheScreen();
    await fireEvent.press(screen.getByText('Zucchine'));

    expect(onChange).toHaveBeenCalledWith('p2');
  });

  it('shows the linked product and unlinks it', async () => {
    const onChange = await renderPicker({ value: 'p1' });

    expect(await screen.findByText('Prodotto collegato: Patate')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Scollega' }));

    expect(onChange).toHaveBeenCalledWith(null);
  });

  it('shows Nessun prodotto when nothing is linked', async () => {
    await renderPicker();

    expect(screen.getByText('Nessun prodotto collegato')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Scollega' })).not.toBeOnTheScreen();
  });
});
