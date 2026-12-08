/** Spec 000, T18 (R12, UX notes: password fields with show/hide toggle and password-manager autofill). */
import { fireEvent, render, screen } from '@testing-library/react-native';

import { PasswordField } from '../../components/PasswordField';
import { strings } from '../../i18n/it';

describe('PasswordField', () => {
  it('R12 shows a visible label and masks the text by default', async () => {
    await render(<PasswordField label="Password" value="segreto" onChangeText={jest.fn()} purpose="current" />);
    expect(screen.getByText('Password')).toBeOnTheScreen();
    expect(screen.getByLabelText('Password')).toHaveProp('secureTextEntry', true);
  });

  it('R12 the show/hide toggle reveals and re-masks the password and its label changes', async () => {
    await render(<PasswordField label="Password" value="segreto" onChangeText={jest.fn()} purpose="new" />);
    const input = screen.getByLabelText('Password');

    await fireEvent.press(screen.getByRole('button', { name: strings.password.show }));
    expect(input).toHaveProp('secureTextEntry', false);
    expect(screen.queryByRole('button', { name: strings.password.show })).toBeNull();

    await fireEvent.press(screen.getByRole('button', { name: strings.password.hide }));
    expect(input).toHaveProp('secureTextEntry', true);
    expect(screen.getByRole('button', { name: strings.password.show })).toBeOnTheScreen();
  });

  it('R13 the show and hide labels are different Italian strings', () => {
    expect(strings.password.show).toBeTruthy();
    expect(strings.password.hide).toBeTruthy();
    expect(strings.password.show).not.toEqual(strings.password.hide);
  });

  it('UX current password uses current-password autofill', async () => {
    await render(<PasswordField label="Password" value="" onChangeText={jest.fn()} purpose="current" />);
    const input = screen.getByLabelText('Password');
    expect(input).toHaveProp('autoComplete', 'current-password');
    expect(input).toHaveProp('textContentType', 'password');
  });

  it('UX new password uses new-password autofill', async () => {
    await render(<PasswordField label="Nuova password" value="" onChangeText={jest.fn()} purpose="new" />);
    const input = screen.getByLabelText('Nuova password');
    expect(input).toHaveProp('autoComplete', 'new-password');
    expect(input).toHaveProp('textContentType', 'newPassword');
  });

  it('R12 shows a mismatch error as text on the confirmation field', async () => {
    await render(
      <PasswordField
        label="Conferma password"
        value="a"
        onChangeText={jest.fn()}
        purpose="new"
        error="Le password non coincidono"
      />,
    );
    expect(screen.getByText('Le password non coincidono')).toHaveProp('accessibilityLiveRegion', 'polite');
  });

  it('UX forwards typing to onChangeText', async () => {
    const onChangeText = jest.fn();
    await render(<PasswordField label="Password" value="" onChangeText={onChangeText} purpose="current" />);
    await fireEvent.changeText(screen.getByLabelText('Password'), 'abc');
    expect(onChangeText).toHaveBeenCalledWith('abc');
  });
});
