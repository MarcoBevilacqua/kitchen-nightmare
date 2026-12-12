/** Spec 001, M2: ProvincePicker (AC-27 required field, AC-28 error announced, AC-29 search by name, returns the code). */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { AccessibilityInfo } from 'react-native';

import * as provincesApi from '../../api/provinces';
import type { Province } from '../../api/types';
import { ProvincePicker } from '../../components/ProvincePicker';
import { strings } from '../../i18n/it';

jest.mock('../../api/provinces');

const listProvinces = jest.mocked(provincesApi.listProvinces);

const provinces: Province[] = [
  { code: '072', name: 'Bari' },
  { code: '058', name: 'Roma' },
  { code: '021', name: 'Bolzano/Bozen' },
];

async function renderPicker(props: { value?: string | null; onChange?: (code: string) => void; error?: string | null } = {}) {
  // A fresh client per test, with no retries so a failure shows at once.
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const onChange = props.onChange ?? jest.fn();
  await render(
    <QueryClientProvider client={client}>
      <ProvincePicker value={props.value ?? null} onChange={onChange} error={props.error} />
    </QueryClientProvider>,
  );
  return onChange;
}

beforeEach(() => {
  jest.resetAllMocks();
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

describe('ProvincePicker', () => {
  it('AC-27 shows the labelled field with a placeholder when nothing is chosen', async () => {
    listProvinces.mockResolvedValue(provinces);
    await renderPicker();

    expect(screen.getByText(strings.province.label)).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: strings.province.label })).toBeOnTheScreen();
    expect(screen.getByText(strings.province.placeholder)).toBeOnTheScreen();
  });

  it('AC-27 shows the name of the selected province, looked up from its code', async () => {
    listProvinces.mockResolvedValue(provinces);
    await renderPicker({ value: '058' });

    expect(await screen.findByText('Roma')).toBeOnTheScreen();
  });

  it('AC-29 opens a list in the order received and returns the code of the tapped province', async () => {
    listProvinces.mockResolvedValue(provinces);
    const onChange = await renderPicker();

    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    expect(await screen.findByRole('button', { name: 'Bari' })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Roma' }));

    expect(onChange).toHaveBeenCalledWith('058');
    // The modal closes after the choice.
    expect(screen.queryByLabelText(strings.province.searchLabel)).not.toBeOnTheScreen();
  });

  it('AC-29 searches by name and returns the code', async () => {
    listProvinces.mockResolvedValue(provinces);
    const onChange = await renderPicker();

    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    await screen.findByRole('button', { name: 'Bari' });
    await fireEvent.changeText(screen.getByLabelText(strings.province.searchLabel), 'bol');

    expect(screen.queryByRole('button', { name: 'Bari' })).not.toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Roma' })).not.toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Bolzano/Bozen' }));
    expect(onChange).toHaveBeenCalledWith('021');
  });

  it('AC-29 a search with no match says so', async () => {
    listProvinces.mockResolvedValue(provinces);
    await renderPicker();

    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    await screen.findByRole('button', { name: 'Bari' });
    await fireEvent.changeText(screen.getByLabelText(strings.province.searchLabel), 'zzz');

    expect(screen.getByText(strings.province.noMatch)).toBeOnTheScreen();
  });

  it('AC-29 a failed load offers a retry that loads the list', async () => {
    listProvinces.mockRejectedValueOnce(new Error('boom'));
    await renderPicker();

    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    expect(await screen.findByText(strings.province.loadError)).toBeOnTheScreen();

    listProvinces.mockResolvedValueOnce(provinces);
    await fireEvent.press(screen.getByRole('button', { name: strings.common.retry }));

    expect(await screen.findByRole('button', { name: 'Bari' })).toBeOnTheScreen();
  });

  it('AC-28 shows the error as text next to the field and announces it', async () => {
    listProvinces.mockResolvedValue(provinces);
    await renderPicker({ error: 'La provincia non è valida.' });
    await act(async () => {});

    expect(screen.getByText('La provincia non è valida.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La provincia non è valida.');
  });
});
