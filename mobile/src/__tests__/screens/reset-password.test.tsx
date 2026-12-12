/**
 * Spec 000, T24: Set new password screen `src/app/(auth)/reset-password.tsx` and `useResetPassword`
 * (AC-27, AC-28, AC-29; R5, R12). Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the
 * token store mocked. The screen is opened as `/reset-password?email=<email>` (the param set by the Forgot password screen).
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useResetPassword()`: `useMutation` taking
 *    `{ email, code, password, password_confirmation }`. It calls `resetPassword({ ...input, device_name })`
 *    (device_name = `Device.modelName ?? 'mobile'`) and, on success, `signIn(session)` from `useSession()`.
 *    The signed-in (verified) user is then sent to `/` by the route guards.
 *  - Screen reads `email` with `useLocalSearchParams<{ email: string }>()` and shows the neutral confirmation
 *    `strings.forgotPassword.sent` as an info message. Fields: CodeField `strings.fields.code`, PasswordField purpose
 *    'new' `strings.fields.newPassword`, PasswordField purpose 'new' `strings.fields.confirmNewPassword`,
 *    PasswordRulesHint, SubmitButton `strings.resetPassword.submit`, resend SubmitButton `strings.verifyEmail.resend`
 *    (always visible), link (role link) `strings.resetPassword.backToLogin` -> /login.
 *  - Client check (no API call): password !== confirmation -> `strings.fields.passwordMismatch` on the confirmation field.
 *  - Server 422 with `code_status: 'rejected'` -> `strings.resetPassword.codeRejected` on the code field (see Post-review below).
 *  - Server 422 WITHOUT `code_status` -> each `errors.<field>[0]` on its field (password, password_confirmation); the
 *    typed code (and passwords) stay in the inputs and no code error appears (AC-29).
 *  - 429 on submit -> `strings.throttle.tryAgainIn(retry_after)`, submit disabled while the countdown runs.
 *  - Resend calls `forgotPassword({ email })` (via `useForgotPassword`): success -> info `strings.verifyEmail.codeSent`
 *    and a fixed 60 s countdown (button named `strings.verifyEmail.resendIn(60)`, disabled); 429 -> throttle message and
 *    countdown from `retry_after`; network error -> `strings.common.networkError`.
 *
 * Post-review (T32, AC-28, R7): for reset the server answers EVERY code rejection with 422
 * `{ errors: { code: [...] }, code_status: 'rejected' }` and no `attempts_left`. The code field then shows the neutral
 * `strings.resetPassword.codeRejected` (never an attempts-left text); `CodeStatus` includes 'rejected'.
 *
 * Strings to add to `src/i18n/it.ts`:
 *    resetPassword.backToLogin: 'Torna ad accedere'
 *    resetPassword.codeRejected: 'Il codice non è valido o è scaduto. Richiedi un nuovo codice.'   (and forgotPassword.backToLogin, see forgot-password.test.tsx)
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { NewSession, User } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { useResetPassword } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));

let mockModelName: string | null = 'Pixel 9';
jest.mock('expo-device', () => ({
  get modelName() {
    return mockModelName;
  },
}));

const resetPassword = jest.mocked(authApi.resetPassword);
const forgotPassword = jest.mocked(authApi.forgotPassword);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

const APP_DIR = 'src/app';
const EMAIL = 'mario@example.com';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario Rossi',
    email: EMAIL,
    email_verified: true,
    email_verified_at: '2026-01-02T00:00:00Z',
    pending_email: null,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

const newSession = (): NewSession => ({ token: 'new-token', expires_at: '2027-01-01T00:00:00Z', user: makeUser() });

/** What the API sends for any refused reset code (R7): the same body whatever the reason, no attempts_left. */
function rejectedError(): ApiError {
  return new ApiError(
    422,
    'The given data was invalid.',
    { code: ['Testo del server.'] },
    {
      message: 'The given data was invalid.',
      errors: { code: ['Testo del server.'] },
      code_status: 'rejected',
    },
  );
}

function fieldErrors(errors: Record<string, string[]>): ApiError {
  return new ApiError(422, 'The given data was invalid.', errors, {
    message: 'The given data was invalid.',
    errors,
  });
}

beforeEach(() => {
  jest.resetAllMocks();
  mockModelName = 'Pixel 9';
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openReset(email = EMAIL) {
  await renderRouter(APP_DIR, { initialUrl: `/reset-password?email=${encodeURIComponent(email)}` });
  await waitFor(() => expect(screen).toHavePathname('/reset-password'));
}

const submitButton = () => screen.getByRole('button', { name: strings.resetPassword.submit });
const resendButton = (name: string = strings.verifyEmail.resend) => screen.getByRole('button', { name });

type Form = { code: string; password: string; confirmation: string };
const validForm: Form = { code: '123456', password: 'correct horse battery', confirmation: 'correct horse battery' };

async function fill(overrides: Partial<Form> = {}) {
  const form = { ...validForm, ...overrides };
  await fireEvent.changeText(screen.getByLabelText(strings.fields.code), form.code);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.newPassword), form.password);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmNewPassword), form.confirmation);
}

async function submit(overrides: Partial<Form> = {}) {
  await fill(overrides);
  await fireEvent.press(submitButton());
}

describe('Set new password screen content', () => {
  it('UX shows the neutral confirmation, code, both password fields, rules, submit, resend and a link to Login', async () => {
    await openReset();

    expect(screen.getByText(strings.forgotPassword.sent)).toBeOnTheScreen();
    const code = screen.getByLabelText(strings.fields.code);
    expect(code.props.keyboardType).toBe('number-pad');
    expect(code.props.autoComplete).toBe('one-time-code');
    for (const label of [strings.fields.newPassword, strings.fields.confirmNewPassword]) {
      const input = screen.getByLabelText(label);
      expect(input.props.secureTextEntry).toBe(true);
      expect(input.props.autoComplete).toBe('new-password');
      expect(input.props.textContentType).toBe('newPassword');
    }
    expect(screen.getByText(strings.password.rulesTitle)).toBeOnTheScreen();
    expect(submitButton()).toBeEnabled();
    expect(resendButton()).toBeEnabled();
    expect(screen.getByRole('link', { name: strings.resetPassword.backToLogin })).toBeOnTheScreen();
  });

  it('UX the link back to Login opens the login screen', async () => {
    await openReset();

    await fireEvent.press(screen.getByRole('link', { name: strings.resetPassword.backToLogin }));

    await waitFor(() => expect(screen).toHavePathname('/login'));
  });
});

describe('AC-27 valid code and new password', () => {
  it('AC-27 sends email, code, password, confirmation and device name, stores the token and lands on home', async () => {
    resetPassword.mockResolvedValue(newSession());
    await openReset();

    await submit();

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(resetPassword).toHaveBeenCalledTimes(1);
    expect(resetPassword).toHaveBeenCalledWith({
      email: EMAIL,
      code: '123456',
      password: 'correct horse battery',
      password_confirmation: 'correct horse battery',
      device_name: 'Pixel 9',
    });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-27 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: (session: NewSession) => void = () => {};
    resetPassword.mockReturnValue(
      new Promise<NewSession>((res) => {
        resolve = res;
      }),
    );
    await openReset();

    await submit();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(resetPassword).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve(newSession());
    });
    await waitFor(() => expect(screen).toHavePathname('/'));
  });

  it('AC-27 an unreachable server shows the network message and starts no Session', async () => {
    resetPassword.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openReset();

    await submit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(tokenSet).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/reset-password');
  });

  it('AC-27 shows a generic message on a server error', async () => {
    resetPassword.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openReset();

    await submit();

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/reset-password');
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe(validForm.code);
    expect(screen.getByLabelText(strings.fields.newPassword).props.value).toBe(validForm.password);
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props.value).toBe(validForm.confirmation);
    expect(submitButton()).toBeEnabled();
    expect(tokenSet).not.toHaveBeenCalled();
  });

  it('AC-27 a 429 shows how long to wait and disables the submit button', async () => {
    resetPassword.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 2 }));
    await openReset();

    await submit();

    expect(await screen.findByText(strings.throttle.tryAgainIn(2))).toBeOnTheScreen();
    expect(submitButton()).toBeDisabled();
    expect(tokenSet).not.toHaveBeenCalled();
  });
});

describe('AC-28 wrong, expired or exhausted code', () => {
  it('AC-28 a refused code shows the neutral message on the code field, announced, and keeps what was typed', async () => {
    resetPassword.mockRejectedValue(rejectedError());
    await openReset();

    await submit();

    expect(await screen.findByText(strings.resetPassword.codeRejected)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.resetPassword.codeRejected);
    expect(screen.getByLabelText(strings.fields.code).props['aria-invalid']).toBe(true);
    expect(screen).toHavePathname('/reset-password');
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
    expect(screen.getByLabelText(strings.fields.newPassword).props.value).toBe('correct horse battery');
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props.value).toBe('correct horse battery');
    expect(submitButton()).toBeEnabled();
    expect(tokenSet).not.toHaveBeenCalled();
  });

  it('AC-28 (R7) the refused code never reveals why: no attempts left, wrong, exhausted or expired text', async () => {
    resetPassword.mockRejectedValue(rejectedError());
    await openReset();

    await submit();

    await screen.findByText(strings.resetPassword.codeRejected);
    expect(screen.queryByText(/tentativ/i)).not.toBeOnTheScreen();
    expect(screen.queryByText(strings.verifyEmail.wrongCode)).not.toBeOnTheScreen();
    expect(screen.queryByText(strings.verifyEmail.exhaustedCode)).not.toBeOnTheScreen();
    expect(screen.queryByText(strings.verifyEmail.expiredCode)).not.toBeOnTheScreen();
    expect(screen.queryByText('Testo del server.')).not.toBeOnTheScreen();
  });

  it('AC-28 after a refused code the resend action stays enabled', async () => {
    resetPassword.mockRejectedValue(rejectedError());
    await openReset();

    await submit();

    await screen.findByText(strings.resetPassword.codeRejected);
    expect(resendButton()).toBeEnabled();
  });

  it('AC-28 the neutral message goes away when the user submits again', async () => {
    resetPassword.mockRejectedValueOnce(rejectedError());
    resetPassword.mockResolvedValueOnce(newSession());
    await openReset();
    await submit();
    await screen.findByText(strings.resetPassword.codeRejected);

    await fireEvent.changeText(screen.getByLabelText(strings.fields.code), '654321');
    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(screen.queryByText(strings.resetPassword.codeRejected)).not.toBeOnTheScreen();
  });

  it('AC-28 "Send a new code" asks the API for a new reset code for the same email and starts a 60 s countdown', async () => {
    forgotPassword.mockResolvedValue({ message: 'ok' });
    await openReset();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.verifyEmail.codeSent)).toBeOnTheScreen();
    expect(forgotPassword).toHaveBeenCalledTimes(1);
    expect(forgotPassword).toHaveBeenCalledWith({ email: EMAIL });
    expect(resendButton(strings.verifyEmail.resendIn(60))).toBeDisabled();
    expect(screen.queryByRole('button', { name: strings.verifyEmail.resend })).not.toBeOnTheScreen();
    expect(screen).toHavePathname('/reset-password');
  });

  it('AC-28 a 429 on resend shows how long to wait and counts down from retry_after', async () => {
    forgotPassword.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 42 }));
    await openReset();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.throttle.tryAgainIn(42))).toBeOnTheScreen();
    expect(resendButton(strings.verifyEmail.resendIn(42))).toBeDisabled();
    expect(screen.queryByText(strings.verifyEmail.codeSent)).not.toBeOnTheScreen();
  });

  it('AC-28 an unreachable server on resend shows the network message and leaves resend enabled', async () => {
    forgotPassword.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openReset();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(resendButton()).toBeEnabled();
  });
});

describe('AC-28 countdowns with fake timers', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });
  afterEach(() => {
    jest.useRealTimers();
  });

  it('AC-28 the resend countdown ticks down every second and resend is enabled again at 0', async () => {
    forgotPassword.mockResolvedValue({ message: 'ok' });
    await openReset();
    await fireEvent.press(resendButton());
    await screen.findByText(strings.verifyEmail.codeSent);

    await act(async () => {
      jest.advanceTimersByTime(1000);
    });
    expect(resendButton(strings.verifyEmail.resendIn(59))).toBeDisabled();

    await act(async () => {
      jest.advanceTimersByTime(59_000);
    });
    expect(resendButton()).toBeEnabled();
  });

  it('AC-27 the submit 429 countdown re-enables the submit button at 0', async () => {
    resetPassword.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 5 }));
    await openReset();
    await submit();
    await screen.findByText(strings.throttle.tryAgainIn(5));
    expect(submitButton()).toBeDisabled();

    await act(async () => {
      jest.advanceTimersByTime(5000);
    });

    expect(screen.queryByText(strings.throttle.tryAgainIn(5))).not.toBeOnTheScreen();
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-29 password rules and confirmation', () => {
  it('AC-29 a confirmation that differs from the password shows the mismatch on the confirmation field, no API call', async () => {
    await openReset();

    await submit({ confirmation: 'something else entirely' });

    expect(await screen.findByText(strings.fields.passwordMismatch)).toBeOnTheScreen();
    expect(screen.getAllByText(strings.fields.passwordMismatch)).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.fields.passwordMismatch);
    expect(resetPassword).not.toHaveBeenCalled();
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
  });

  it('AC-29 after fixing the mismatch the request is sent and the mismatch message goes away', async () => {
    resetPassword.mockResolvedValue(newSession());
    await openReset();
    await submit({ confirmation: 'something else entirely' });
    await screen.findByText(strings.fields.passwordMismatch);

    await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmNewPassword), validForm.password);
    await fireEvent.press(submitButton());

    await waitFor(() => expect(resetPassword).toHaveBeenCalledTimes(1));
    expect(screen.queryByText(strings.fields.passwordMismatch)).not.toBeOnTheScreen();
  });

  it('AC-29 a 422 on the password is shown on the password field, announced, and the code stays as typed', async () => {
    resetPassword.mockRejectedValue(fieldErrors({ password: ['La password è presente in violazioni di dati note.'] }));
    await openReset();

    await submit();

    expect(await screen.findByText('La password è presente in violazioni di dati note.')).toBeOnTheScreen();
    expect(screen.getAllByText('La password è presente in violazioni di dati note.')).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(
      'La password è presente in violazioni di dati note.',
    );
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
    // The code was not refused: no code error and no "wrong code" text.
    expect(screen.queryByText(strings.resetPassword.codeRejected)).not.toBeOnTheScreen();
    expect(screen.queryByText(strings.verifyEmail.wrongCode)).not.toBeOnTheScreen();
    expect(screen).toHavePathname('/reset-password');
    expect(tokenSet).not.toHaveBeenCalled();
    expect(submitButton()).toBeEnabled();
  });

  it('AC-29 a 422 on password_confirmation is shown on the confirmation field', async () => {
    resetPassword.mockRejectedValue(fieldErrors({ password_confirmation: ['La conferma non coincide.'] }));
    await openReset();

    await submit();

    expect(await screen.findByText('La conferma non coincide.')).toBeOnTheScreen();
    expect(screen.getAllByText('La conferma non coincide.')).toHaveLength(1);
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
  });

  it('AC-29 the same code is sent again on the next attempt after a password error', async () => {
    resetPassword.mockRejectedValueOnce(fieldErrors({ password: ['La password deve avere almeno 8 caratteri.'] }));
    resetPassword.mockResolvedValueOnce(newSession());
    await openReset();
    await submit({ password: 'short', confirmation: 'short' });
    await screen.findByText('La password deve avere almeno 8 caratteri.');

    await fireEvent.changeText(screen.getByLabelText(strings.fields.newPassword), 'a much longer password');
    await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmNewPassword), 'a much longer password');
    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(resetPassword).toHaveBeenLastCalledWith(
      expect.objectContaining({ code: '123456', password: 'a much longer password' }),
    );
  });
});

describe('useResetPassword', () => {
  function wrapper({ children }: { children: ReactNode }) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    return (
      <QueryClientProvider client={client}>
        <SessionProvider>{children}</SessionProvider>
      </QueryClientProvider>
    );
  }

  const input = {
    email: EMAIL,
    code: '123456',
    password: 'correct horse battery',
    password_confirmation: 'correct horse battery',
  };

  it('AC-27 mutate calls resetPassword with the input plus the device model, then stores the session', async () => {
    resetPassword.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useResetPassword(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(resetPassword).toHaveBeenCalledWith({ ...input, device_name: 'Pixel 9' });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-27 the device name falls back to "mobile" when the model is unknown', async () => {
    mockModelName = null;
    resetPassword.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useResetPassword(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(resetPassword).toHaveBeenCalledWith(expect.objectContaining({ device_name: 'mobile' })));
  });

  it('AC-28 a refused code surfaces the ApiError (codeStatus "rejected", no attemptsLeft) and stores nothing', async () => {
    const error = rejectedError();
    resetPassword.mockRejectedValue(error);
    const { result } = await renderHook(() => useResetPassword(), { wrapper });

    await act(async () => {
      result.current.mutate(input);
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(error.codeStatus).toBe('rejected');
    expect(error.attemptsLeft).toBeNull();
    expect(tokenSet).not.toHaveBeenCalled();
  });
});
