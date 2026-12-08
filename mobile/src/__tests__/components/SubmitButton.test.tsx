/** Spec 000, T18 (UX "States to design": loading on every submit, button disabled to avoid double submission). */
import { fireEvent, render, screen } from '@testing-library/react-native';

import { SubmitButton } from '../../components/SubmitButton';

describe('SubmitButton', () => {
  it('UX renders a button with its title and calls onPress', async () => {
    const onPress = jest.fn();
    await render(<SubmitButton title="Accedi" onPress={onPress} />);
    await fireEvent.press(screen.getByRole('button', { name: 'Accedi' }));
    expect(onPress).toHaveBeenCalledTimes(1);
  });

  it('UX is enabled and not busy by default', async () => {
    await render(<SubmitButton title="Accedi" onPress={jest.fn()} />);
    const button = screen.getByRole('button', { name: 'Accedi' });
    expect(button).toBeEnabled();
    expect(button).not.toBeBusy();
  });

  it('UX while loading it is disabled and busy and ignores presses (no double submission)', async () => {
    const onPress = jest.fn();
    await render(<SubmitButton title="Accedi" onPress={onPress} loading />);
    const button = screen.getByRole('button', { name: 'Accedi' });
    expect(button).toBeDisabled();
    expect(button).toBeBusy();
    await fireEvent.press(button);
    expect(onPress).not.toHaveBeenCalled();
  });

  it('UX disabled is exposed through accessibilityState and ignores presses', async () => {
    const onPress = jest.fn();
    await render(<SubmitButton title="Accedi" onPress={onPress} disabled />);
    const button = screen.getByRole('button', { name: 'Accedi' });
    expect(button).toBeDisabled();
    expect(button).not.toBeBusy();
    await fireEvent.press(button);
    expect(onPress).not.toHaveBeenCalled();
  });

  it('AC-44 shows the reason as text when disabled with a disabledReason (e.g. offline)', async () => {
    await render(<SubmitButton title="Accedi" onPress={jest.fn()} disabled disabledReason="Sei offline" />);
    expect(screen.getByText('Sei offline')).toBeOnTheScreen();
  });

  it('AC-44 does not show the reason when the button is enabled', async () => {
    await render(<SubmitButton title="Accedi" onPress={jest.fn()} disabledReason="Sei offline" />);
    expect(screen.queryByText('Sei offline')).toBeNull();
  });
});
