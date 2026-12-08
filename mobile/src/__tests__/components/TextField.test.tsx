/** Spec 000, T18 (UX notes, accessibility): a labelled field whose errors are announced and not colour-only. */
import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { AccessibilityInfo } from 'react-native';

import { TextField } from '../../components/TextField';

beforeEach(() => {
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});
afterEach(() => jest.restoreAllMocks());

describe('TextField', () => {
  it('R13 UX shows a visible label and associates it with the input', async () => {
    await render(<TextField label="Email" value="" onChangeText={jest.fn()} />);
    expect(screen.getByText('Email')).toBeOnTheScreen();
    expect(screen.getByLabelText('Email')).toBeOnTheScreen();
  });

  it('UX forwards typing to onChangeText', async () => {
    const onChangeText = jest.fn();
    await render(<TextField label="Nome" value="" onChangeText={onChangeText} />);
    await fireEvent.changeText(screen.getByLabelText('Nome'), 'Marco');
    expect(onChangeText).toHaveBeenCalledWith('Marco');
  });

  it('UX forwards autofill props to the underlying TextInput', async () => {
    await render(
      <TextField
        label="Email"
        value=""
        onChangeText={jest.fn()}
        autoComplete="email"
        textContentType="emailAddress"
        keyboardType="email-address"
        autoCapitalize="none"
      />,
    );
    const input = screen.getByLabelText('Email');
    expect(input).toHaveProp('autoComplete', 'email');
    expect(input).toHaveProp('textContentType', 'emailAddress');
    expect(input).toHaveProp('keyboardType', 'email-address');
    expect(input).toHaveProp('autoCapitalize', 'none');
  });

  it('UX shows no error text when there is no error', async () => {
    await render(<TextField label="Email" value="" onChangeText={jest.fn()} />);
    expect(screen.queryByRole('alert')).toBeNull();
    expect(AccessibilityInfo.announceForAccessibility).not.toHaveBeenCalled();
  });

  it('UX error is rendered as text (not colour-only) in a polite live region', async () => {
    await render(<TextField label="Email" value="x" onChangeText={jest.fn()} error="Indirizzo email non valido" />);
    const error = screen.getByText('Indirizzo email non valido');
    expect(error).toBeOnTheScreen();
    expect(error).toHaveProp('accessibilityLiveRegion', 'polite');
  });

  it('UX the input is flagged invalid for screen readers when it has an error', async () => {
    await render(<TextField label="Email" value="x" onChangeText={jest.fn()} error="Indirizzo email non valido" />);
    expect(screen.getByLabelText('Email')).toHaveProp('aria-invalid', true);
  });

  it('UX announces an error to screen readers when it appears', async () => {
    const { rerender } = await render(<TextField label="Email" value="x" onChangeText={jest.fn()} />);
    await rerender(<TextField label="Email" value="x" onChangeText={jest.fn()} error="Indirizzo email non valido" />);
    await act(async () => {});
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('Indirizzo email non valido');
  });
});
