/** Spec 000, T18 (UX: form-level messages are announced, never colour-only; AC-8 throttling, AC-13 session ended). */
import { render, screen } from '@testing-library/react-native';

import { FormMessage } from '../../components/FormMessage';

describe('FormMessage', () => {
  it('UX renders an error message as text with the alert role', async () => {
    await render(<FormMessage type="error" message="Credenziali non valide" />);
    expect(screen.getByRole('alert')).toBeOnTheScreen();
    expect(screen.getByText('Credenziali non valide')).toBeOnTheScreen();
  });

  it('UX renders an info message as text in a polite live region, not as an alert', async () => {
    await render(<FormMessage type="info" message="Sessione terminata" />);
    expect(screen.queryByRole('alert')).toBeNull();
    expect(screen.getByText('Sessione terminata')).toHaveProp('accessibilityLiveRegion', 'polite');
  });

  it('UX defaults to the info type', async () => {
    await render(<FormMessage message="Codice inviato" />);
    expect(screen.queryByRole('alert')).toBeNull();
    expect(screen.getByText('Codice inviato')).toBeOnTheScreen();
  });

  it('UX renders nothing for an empty or missing message', async () => {
    const { rerender } = await render(<FormMessage type="error" message="" />);
    expect(screen.queryByRole('alert')).toBeNull();
    await rerender(<FormMessage type="error" message={null} />);
    expect(screen.queryByRole('alert')).toBeNull();
  });
});
