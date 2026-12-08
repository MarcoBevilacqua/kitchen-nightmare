/** Spec 000, T18 (R8 age and Terms confirmation with links; UX notes; AC-2). */
import { fireEvent, render, screen } from '@testing-library/react-native';
import * as WebBrowser from 'expo-web-browser';

import { ConsentCheckbox } from '../../components/ConsentCheckbox';
import { strings } from '../../i18n/it';

jest.mock('expo-web-browser', () => ({ openBrowserAsync: jest.fn().mockResolvedValue({ type: 'cancel' }) }));
jest.mock('../../config/legal', () => ({
  legalLinks: { termsUrl: 'https://example.test/terms', privacyUrl: 'https://example.test/privacy' },
}));

beforeEach(() => jest.clearAllMocks());

describe('ConsentCheckbox', () => {
  it('UX exposes a checkbox role with the unchecked state', async () => {
    await render(<ConsentCheckbox checked={false} onChange={jest.fn()} />);
    expect(screen.getByRole('checkbox')).not.toBeChecked();
  });

  it('UX exposes the checked state', async () => {
    await render(<ConsentCheckbox checked onChange={jest.fn()} />);
    expect(screen.getByRole('checkbox')).toBeChecked();
  });

  it('UX pressing the checkbox asks to toggle it', async () => {
    const onChange = jest.fn();
    const { rerender } = await render(<ConsentCheckbox checked={false} onChange={onChange} />);
    await fireEvent.press(screen.getByRole('checkbox'));
    expect(onChange).toHaveBeenLastCalledWith(true);

    await rerender(<ConsentCheckbox checked onChange={onChange} />);
    await fireEvent.press(screen.getByRole('checkbox'));
    expect(onChange).toHaveBeenLastCalledWith(false);
  });

  it('R8 the Terms and Privacy Policy links open in the in-app browser', async () => {
    await render(<ConsentCheckbox checked={false} onChange={jest.fn()} />);
    await fireEvent.press(screen.getByRole('link', { name: strings.consent.terms }));
    expect(WebBrowser.openBrowserAsync).toHaveBeenLastCalledWith('https://example.test/terms');
    await fireEvent.press(screen.getByRole('link', { name: strings.consent.privacy }));
    expect(WebBrowser.openBrowserAsync).toHaveBeenLastCalledWith('https://example.test/privacy');
  });

  it('R8 pressing a link does not toggle the checkbox', async () => {
    const onChange = jest.fn();
    await render(<ConsentCheckbox checked={false} onChange={onChange} />);
    await fireEvent.press(screen.getByRole('link', { name: strings.consent.terms }));
    expect(onChange).not.toHaveBeenCalled();
  });

  it('AC-2 shows a missing-consent error as announced text', async () => {
    await render(<ConsentCheckbox checked={false} onChange={jest.fn()} error="Devi accettare per continuare" />);
    expect(screen.getByText('Devi accettare per continuare')).toHaveProp('accessibilityLiveRegion', 'polite');
  });
});
