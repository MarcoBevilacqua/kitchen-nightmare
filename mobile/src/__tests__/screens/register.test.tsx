/**
 * Spec 000, T21: Create account screen `src/app/(auth)/register.tsx` and `useRegister` (AC-1, AC-2, AC-3; R5, R8, R12, R13).
 * Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useRegister()`: a TanStack `useMutation` taking
 *    `{ name, email, password, password_confirmation, terms_accepted }`. It calls `register({ ...input, device_name })`
 *    (device_name = `Device.modelName ?? 'mobile'`) and, on success, `signIn(session)` from `useSession()`.
 *  - Screen fields (labels): `strings.fields.name`, `strings.fields.email`, PasswordField purpose 'new' labelled
 *    `strings.fields.password`, PasswordField purpose 'new' labelled `strings.fields.confirmPassword`,
 *    PasswordRulesHint, ConsentCheckbox, SubmitButton `strings.register.submit`, link `strings.register.haveAccount` (/login).
 *  - Client-side checks (no API call): consent unticked -> `strings.consent.required` on the checkbox;
 *    password !== confirmation -> `strings.fields.passwordMismatch` on the confirmation field.
 *  - Server 422 -> each `errors.<field>[0]` shown on its field (name, email, password, password_confirmation,
 *    terms_accepted -> checkbox) and announced.
 *  - 422 with body `email_taken: true` -> `strings.register.emailTaken` on the email field (NOT the server text), plus
 *    links `strings.register.signIn` (/login) and `strings.login.forgotPassword` (/forgot-password).
 *
 * Strings that must be added to `src/i18n/it.ts` (`strings.register`):
 *    emailTaken: 'Questo indirizzo email è già registrato.'
 *    signIn: 'Accedi'
 *  and `strings.consent.prefix` must say 18 (spec R8), not 16 (see the R8 test below).
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import * as WebBrowser from 'expo-web-browser';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import * as provincesApi from '../../api/provinces';
import { ApiError } from '../../api/client';
import type { NewSession, User } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { useRegister } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../api/provinces');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-web-browser', () => ({ openBrowserAsync: jest.fn() }));
jest.mock('../../config/legal', () => ({
  legalLinks: { termsUrl: 'https://example.test/terms', privacyUrl: 'https://example.test/privacy' },
}));

let mockModelName: string | null = 'Pixel 9';
jest.mock('expo-device', () => ({
  get modelName() {
    return mockModelName;
  },
}));

const register = jest.mocked(authApi.register);
const listProvinces = jest.mocked(provincesApi.listProvinces);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);
const openBrowserAsync = jest.mocked(WebBrowser.openBrowserAsync);

const APP_DIR = 'src/app';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario Rossi',
    email: 'mario@example.com',
    email_verified: false,
    email_verified_at: null,
    pending_email: null,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

const newSession = (): NewSession => ({ token: 'new-token', expires_at: '2027-01-01T00:00:00Z', user: makeUser() });

function validationError(errors: Record<string, string[]>, body: unknown = null): ApiError {
  return new ApiError(422, 'The given data was invalid.', errors, body);
}

beforeEach(() => {
  jest.resetAllMocks();
  listProvinces.mockResolvedValue([
    { code: '072', name: 'Bari' },
    { code: '058', name: 'Roma' },
  ]);
  mockModelName = 'Pixel 9';
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  openBrowserAsync.mockResolvedValue({ type: 'cancel' as WebBrowser.WebBrowserResultType });
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openRegister() {
  await renderRouter(APP_DIR, { initialUrl: '/register' });
  await waitFor(() => expect(screen).toHavePathname('/register'));
}

type Form = {
  name: string;
  email: string;
  password: string;
  confirmation: string;
  consent: boolean;
  province: string | null; // province name to pick in the modal, or null to leave it empty
};
const validForm: Form = {
  name: 'Mario Rossi',
  email: 'mario@example.com',
  password: 'correct horse battery',
  confirmation: 'correct horse battery',
  consent: true,
  province: 'Roma',
};

async function fill(overrides: Partial<Form> = {}) {
  const form = { ...validForm, ...overrides };
  await fireEvent.changeText(screen.getByLabelText(strings.fields.name), form.name);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.email), form.email);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.password), form.password);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmPassword), form.confirmation);
  if (form.province) {
    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    await fireEvent.press(await screen.findByRole('button', { name: form.province }));
  }
  if (form.consent) {
    await fireEvent.press(screen.getByRole('checkbox'));
  }
}

async function submit() {
  await fireEvent.press(screen.getByRole('button', { name: strings.register.submit }));
}

describe('AC-1 successful registration', () => {
  it('AC-1 a valid form registers with every field, the consent and the device name, then shows Verify email', async () => {
    register.mockResolvedValue(newSession());
    await openRegister();

    await fill();
    await submit();

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(register).toHaveBeenCalledTimes(1);
    expect(register).toHaveBeenCalledWith({
      name: 'Mario Rossi',
      email: 'mario@example.com',
      password: 'correct horse battery',
      password_confirmation: 'correct horse battery',
      terms_accepted: true,
      province: '058',
      device_name: 'Pixel 9',
    });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-1 the email is trimmed before it is sent', async () => {
    register.mockResolvedValue(newSession());
    await openRegister();

    await fill({ email: '  mario@example.com  ' });
    await submit();

    await waitFor(() => expect(register).toHaveBeenCalledWith(expect.objectContaining({ email: 'mario@example.com' })));
  });

  it('UX the form shows name, email, password, confirmation, rules hint, consent and a link back to Login', async () => {
    await openRegister();

    expect(screen.getByLabelText(strings.fields.name)).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.email)).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.password)).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.confirmPassword)).toBeOnTheScreen();
    expect(screen.getByText(strings.password.rulesTitle)).toBeOnTheScreen();
    for (const rule of strings.password.rules) {
      expect(screen.getByText(rule)).toBeOnTheScreen();
    }
    expect(screen.getByRole('checkbox')).not.toBeChecked();
    expect(screen.getByRole('button', { name: strings.register.submit })).toBeEnabled();
    expect(screen.getByRole('link', { name: strings.register.haveAccount })).toBeOnTheScreen();
  });

  it('UX the link back to Login opens the login screen', async () => {
    await openRegister();

    await fireEvent.press(screen.getByRole('link', { name: strings.register.haveAccount }));

    await waitFor(() => expect(screen).toHavePathname('/login'));
  });

  it('UX the fields ask for the right autofill: email, and new-password on both password fields', async () => {
    await openRegister();

    const email = screen.getByLabelText(strings.fields.email);
    expect(email.props.keyboardType).toBe('email-address');
    expect(email.props.autoCapitalize).toBe('none');
    expect(email.props.autoComplete).toBe('email');
    for (const label of [strings.fields.password, strings.fields.confirmPassword]) {
      const input = screen.getByLabelText(label);
      expect(input.props.secureTextEntry).toBe(true);
      expect(input.props.autoComplete).toBe('new-password');
      expect(input.props.textContentType).toBe('newPassword');
    }
  });

  it('UX while the request is pending the button is disabled and busy (no double submission)', async () => {
    let reject: (error: Error) => void = () => {};
    register.mockReturnValue(
      new Promise<NewSession>((_resolve, rej) => {
        reject = rej;
      }),
    );
    await openRegister();

    await fill();
    await submit();

    await waitFor(() => expect(screen.getByRole('button', { name: strings.register.submit })).toBeBusy());
    expect(screen.getByRole('button', { name: strings.register.submit })).toBeDisabled();
    await submit();
    expect(register).toHaveBeenCalledTimes(1);

    await act(async () => {
      reject(validationError({ name: ['Il nome è obbligatorio.'] }));
    });
    await waitFor(() => expect(screen.getByRole('button', { name: strings.register.submit })).toBeEnabled());
    expect(screen.getByRole('button', { name: strings.register.submit })).not.toBeBusy();
  });

  it('AC-1 an unreachable server shows the network message and starts no Session', async () => {
    register.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openRegister();

    await fill();
    await submit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(tokenSet).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/register');
  });

  it('AC-1 shows a generic message on a server error', async () => {
    register.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openRegister();

    await fill();
    await submit();

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.name).props.value).toBe(validForm.name);
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe(validForm.email);
    expect(screen.getByLabelText(strings.fields.password).props.value).toBe(validForm.password);
    expect(screen.getByRole('button', { name: strings.register.submit })).toBeEnabled();
    expect(tokenSet).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/register');
  });

  describe('429 from the IP limiter', () => {
    beforeEach(() => {
      jest.useFakeTimers();
    });
    afterEach(() => {
      jest.useRealTimers();
    });

    it('AC-1 a 429 shows the wait and re-enables at 0', async () => {
      register.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 3 }));
      await openRegister();

      await fill();
      await submit();

      expect(await screen.findByText(strings.throttle.tryAgainIn(3))).toBeOnTheScreen();
      expect(screen.getByRole('button', { name: strings.register.submit })).toBeDisabled();
      expect(screen.queryByText(strings.common.serverError)).not.toBeOnTheScreen();

      await act(async () => {
        jest.advanceTimersByTime(3000);
      });

      expect(screen.queryByText(strings.throttle.tryAgainIn(3))).not.toBeOnTheScreen();
      expect(screen.queryByText(strings.throttle.tryAgainIn(1))).not.toBeOnTheScreen();
      expect(screen.getByRole('button', { name: strings.register.submit })).toBeEnabled();
      expect(screen.getByLabelText(strings.fields.email).props.value).toBe(validForm.email);
    });
  });
});

describe('R8 consent links', () => {
  it('R8 the Terms link opens the Terms URL and the Privacy link the Privacy URL in the in-app browser', async () => {
    await openRegister();

    await fireEvent.press(screen.getByRole('link', { name: strings.consent.terms }));
    expect(openBrowserAsync).toHaveBeenLastCalledWith('https://example.test/terms');
    await fireEvent.press(screen.getByRole('link', { name: strings.consent.privacy }));
    expect(openBrowserAsync).toHaveBeenLastCalledWith('https://example.test/privacy');
    // Opening a link must not tick the checkbox.
    expect(screen.getByRole('checkbox')).not.toBeChecked();
  });

  it('R8 the consent text states the minimum age of 18 (spec R8; the current string says 16)', async () => {
    expect(strings.consent.prefix).toMatch(/\b18\b/);
    expect(strings.consent.prefix).not.toMatch(/\b16\b/);
  });
});

describe('AC-2 invalid registration', () => {
  it('AC-2 submitting without the consent shows the consent error and does not call the API', async () => {
    await openRegister();

    await fill({ consent: false });
    await submit();

    expect(await screen.findByText(strings.consent.required)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.consent.required);
    expect(register).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/register');
  });

  it('AC-2 ticking the consent and submitting again sends the request and clears the consent error', async () => {
    register.mockResolvedValue(newSession());
    await openRegister();
    await fill({ consent: false });
    await submit();
    await screen.findByText(strings.consent.required);

    await fireEvent.press(screen.getByRole('checkbox'));
    await submit();

    await waitFor(() => expect(register).toHaveBeenCalledWith(expect.objectContaining({ terms_accepted: true })));
    expect(screen.queryByText(strings.consent.required)).not.toBeOnTheScreen();
  });

  it('AC-2 a confirmation that differs from the password shows the mismatch on the confirmation field, no API call', async () => {
    await openRegister();

    await fill({ confirmation: 'something else entirely' });
    await submit();

    expect(await screen.findByText(strings.fields.passwordMismatch)).toBeOnTheScreen();
    expect(screen.getAllByText(strings.fields.passwordMismatch)).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.fields.passwordMismatch);
    expect(register).not.toHaveBeenCalled();
  });

  it('AC-2 a 422 puts each server message next to its own field and announces it', async () => {
    register.mockRejectedValue(
      validationError({
        name: ['Il nome è obbligatorio.'],
        email: ['L’indirizzo email non è valido.'],
        password: ['La password deve avere almeno 8 caratteri.'],
        password_confirmation: ['La conferma non coincide.'],
      }),
    );
    await openRegister();

    await fill();
    await submit();

    for (const message of [
      'Il nome è obbligatorio.',
      'L’indirizzo email non è valido.',
      'La password deve avere almeno 8 caratteri.',
      'La conferma non coincide.',
    ]) {
      expect(await screen.findByText(message)).toBeOnTheScreen();
      expect(screen.getAllByText(message)).toHaveLength(1);
      expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(message);
    }
    expect(tokenSet).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/register');
  });

  it('AC-2 a 422 on terms_accepted is shown on the consent checkbox', async () => {
    register.mockRejectedValue(validationError({ terms_accepted: ['Devi accettare i termini.'] }));
    await openRegister();

    await fill();
    await submit();

    expect(await screen.findByText('Devi accettare i termini.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('Devi accettare i termini.');
  });

  it('AC-2 after a refused attempt everything the user typed is kept', async () => {
    register.mockRejectedValue(validationError({ password: ['La password è presente in violazioni di dati note.'] }));
    await openRegister();

    await fill();
    await submit();

    await screen.findByText('La password è presente in violazioni di dati note.');
    expect(screen.getByLabelText(strings.fields.name).props.value).toBe('Mario Rossi');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('mario@example.com');
    expect(screen.getByLabelText(strings.fields.password).props.value).toBe('correct horse battery');
    expect(screen.getByLabelText(strings.fields.confirmPassword).props.value).toBe('correct horse battery');
    expect(screen.getByRole('checkbox')).toBeChecked();
  });
});

describe('AC-27 / AC-28 / AC-29 province', () => {
  it('AC-27 the form has a Provincia picker', async () => {
    await openRegister();

    expect(screen.getByRole('button', { name: strings.province.label })).toBeOnTheScreen();
  });

  it('AC-27 sends the chosen province', async () => {
    register.mockResolvedValue(newSession());
    await openRegister();

    await fill({ province: 'Bari' });
    await submit();

    await waitFor(() => expect(register).toHaveBeenCalledWith(expect.objectContaining({ province: '072' })));
  });

  it('AC-27 submitting without a province shows the required message and does not call the API', async () => {
    await openRegister();

    await fill({ province: null });
    await submit();

    expect(await screen.findByText(strings.province.required)).toBeOnTheScreen();
    expect(register).not.toHaveBeenCalled();
  });

  it('AC-28 shows the province error next to the picker', async () => {
    register.mockRejectedValue(validationError({ province: ['La provincia selezionata non è valida.'] }));
    await openRegister();

    await fill();
    await submit();

    expect(await screen.findByText('La provincia selezionata non è valida.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La provincia selezionata non è valida.');
  });

  it('AC-29 provinces failing to load offer a retry', async () => {
    // A 4xx is not retried by the app's query client, so the error shows at once.
    listProvinces.mockRejectedValueOnce(new ApiError(404, 'Not Found'));
    await openRegister();

    await fireEvent.press(screen.getByRole('button', { name: strings.province.label }));
    expect(await screen.findByText(strings.province.loadError)).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: strings.common.retry }));
    expect(await screen.findByRole('button', { name: 'Roma' })).toBeOnTheScreen();
  });
});

describe('AC-3 email already registered', () => {
  const takenError = () =>
    validationError({ email: ['The email has already been taken.'] }, { email_taken: true });

  it('AC-3 shows the "already registered" message on the email field, not the raw server text', async () => {
    register.mockRejectedValue(takenError());
    await openRegister();

    await fill();
    await submit();

    expect(await screen.findByText(strings.register.emailTaken)).toBeOnTheScreen();
    expect(strings.register.emailTaken).toBe('Questo indirizzo email è già registrato.');
    expect(screen.getAllByText(strings.register.emailTaken)).toHaveLength(1);
    expect(screen.queryByText('The email has already been taken.')).not.toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.register.emailTaken);
    expect(tokenSet).not.toHaveBeenCalled();
  });

  it('AC-3 offers "Sign in", which opens the login screen', async () => {
    register.mockRejectedValue(takenError());
    await openRegister();
    await fill();
    await submit();
    await screen.findByText(strings.register.emailTaken);

    await fireEvent.press(screen.getByRole('link', { name: strings.register.signIn }));

    await waitFor(() => expect(screen).toHavePathname('/login'));
  });

  it('AC-3 offers "Forgot password?", which opens the forgot-password screen', async () => {
    register.mockRejectedValue(takenError());
    await openRegister();
    await fill();
    await submit();
    await screen.findByText(strings.register.emailTaken);

    await fireEvent.press(screen.getByRole('link', { name: strings.login.forgotPassword }));

    await waitFor(() => expect(screen).toHavePathname('/forgot-password'));
  });

  it('AC-3 the Sign in and Forgot password actions are not shown for other errors', async () => {
    register.mockRejectedValue(validationError({ name: ['Il nome è obbligatorio.'] }));
    await openRegister();
    await fill();
    await submit();
    await screen.findByText('Il nome è obbligatorio.');

    expect(screen.queryByRole('link', { name: strings.register.signIn })).not.toBeOnTheScreen();
    expect(screen.queryByRole('link', { name: strings.login.forgotPassword })).not.toBeOnTheScreen();
  });
});

describe('useRegister', () => {
  function wrapper({ children }: { children: ReactNode }) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    return (
      <QueryClientProvider client={client}>
        <SessionProvider>{children}</SessionProvider>
      </QueryClientProvider>
    );
  }

  const input = {
    name: 'Mario Rossi',
    email: 'mario@example.com',
    password: 'correct horse battery',
    password_confirmation: 'correct horse battery',
    terms_accepted: true,
    province: '058',
  };

  it('AC-1 mutate calls register with the input plus the device model, then stores the session', async () => {
    register.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useRegister(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(register).toHaveBeenCalledWith({ ...input, device_name: 'Pixel 9' });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-1 the device name falls back to "mobile" when the model is unknown', async () => {
    mockModelName = null;
    register.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useRegister(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(register).toHaveBeenCalledWith(expect.objectContaining({ device_name: 'mobile' })));
  });

  it('AC-3 a refused registration surfaces the ApiError (with emailTaken) and stores nothing', async () => {
    const error = validationError({ email: ['taken'] }, { email_taken: true });
    register.mockRejectedValue(error);
    const { result } = await renderHook(() => useRegister(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(error.emailTaken).toBe(true);
    expect(tokenSet).not.toHaveBeenCalled();
  });
});
