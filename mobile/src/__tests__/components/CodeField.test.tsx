/** Spec 000, T18 (UX notes "Code entry": numeric keyboard, paste, one-time-code autofill; AC-20). */
import { fireEvent, render, screen } from '@testing-library/react-native';

import { CodeField } from '../../components/CodeField';

describe('CodeField', () => {
  it('UX shows a visible label', async () => {
    await render(<CodeField label="Codice di verifica" value="" onChangeText={jest.fn()} />);
    expect(screen.getByText('Codice di verifica')).toBeOnTheScreen();
    expect(screen.getByLabelText('Codice di verifica')).toBeOnTheScreen();
  });

  it('UX uses a numeric keyboard, one-time-code autofill and a 6 character limit', async () => {
    await render(<CodeField label="Codice" value="" onChangeText={jest.fn()} />);
    const input = screen.getByLabelText('Codice');
    expect(input).toHaveProp('keyboardType', 'number-pad');
    expect(input).toHaveProp('autoComplete', 'one-time-code');
    expect(input).toHaveProp('textContentType', 'oneTimeCode');
    expect(input).toHaveProp('maxLength', 6);
  });

  it('UX accepts a pasted 6-digit code', async () => {
    const onChangeText = jest.fn();
    await render(<CodeField label="Codice" value="" onChangeText={onChangeText} />);
    await fireEvent.changeText(screen.getByLabelText('Codice'), '123456');
    expect(onChangeText).toHaveBeenLastCalledWith('123456');
  });

  it.each([
    ['123 456', '123456'],
    ['12-34-56', '123456'],
    ['codice: 987654', '987654'],
    ['12345678', '123456'],
    ['abc', ''],
  ])('UX strips non-digits and limits to 6 digits: %j becomes %j', async (pasted, expected) => {
    const onChangeText = jest.fn();
    await render(<CodeField label="Codice" value="" onChangeText={onChangeText} />);
    await fireEvent.changeText(screen.getByLabelText('Codice'), pasted);
    expect(onChangeText).toHaveBeenLastCalledWith(expected);
  });

  it('AC-20 shows a wrong-code error as announced text', async () => {
    await render(<CodeField label="Codice" value="111111" onChangeText={jest.fn()} error="Codice errato" />);
    expect(screen.getByText('Codice errato')).toHaveProp('accessibilityLiveRegion', 'polite');
  });
});
