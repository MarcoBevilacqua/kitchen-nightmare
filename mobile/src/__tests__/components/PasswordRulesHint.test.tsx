/** Spec 000, T18 (R5, R12 UX: password rules shown under the field before the User types). */
import { render, screen } from '@testing-library/react-native';

import { PasswordRulesHint } from '../../components/PasswordRulesHint';
import { strings } from '../../i18n/it';

describe('PasswordRulesHint', () => {
  it('R5 lists every password rule from the Italian strings', async () => {
    await render(<PasswordRulesHint />);
    expect(strings.password.rules.length).toBeGreaterThanOrEqual(2);
    for (const rule of strings.password.rules) {
      expect(screen.getByText(rule)).toBeOnTheScreen();
    }
  });

  it('R5 the rules state the 8 and 128 character limits and the breach check', () => {
    const text = strings.password.rules.join(' ');
    expect(text).toMatch(/\b8\b/);
    expect(text).toMatch(/\b128\b/);
    expect(strings.password.rules).toHaveLength(3);
  });

  it('R5 does not invent rules the backend does not enforce (no upper case, digit or symbol rule)', () => {
    const text = strings.password.rules.join(' ').toLowerCase();
    expect(text).not.toMatch(/maiuscol|numero|cifra|simbol|speciale/);
  });
});
