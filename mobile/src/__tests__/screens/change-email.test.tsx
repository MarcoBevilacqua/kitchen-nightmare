/**
 * Spec 000, T23: Change email screen `src/app/change-email.tsx` and `useChangeEmail` (AC-25, AC-33, AC-35).
 * Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useChangeEmail()`: `useMutation<User, ApiError, { email: string; current_password: string }>`.
 *    It calls `changeEmail(payload)` unchanged and, on success, writes the returned user into the `['me']` cache.
 *  - Screen: TextField labelled `strings.fields.email` (the NEW address), PasswordField (purpose 'current', so
 *    autoComplete 'current-password') labelled `strings.fields.currentPassword`, SubmitButton `strings.changeEmail.submit`.
 *    The email is trimmed before it is sent. The button is disabled and busy while the request is pending.
 *  - Success, Unverified User (response has the new `email`): back on `/verify-email`, which shows the new address.
 *  - Success, Verified User (response has `pending_email`): `/profile/confirm-email`.
 *  - 422: `errors.email[0]` is the error of the email field, `errors.current_password[0]` the error of the password
 *    field (the server texts are shown as they are); both announced; no navigation; the typed values stay.
 *  - Network error -> `strings.common.networkError`.
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { ME_KEY, useChangeEmail } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const changeEmail = jest.mocked(authApi.changeEmail);
const getMe = jest.mocked(authApi.getMe);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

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

const verifiedUser = (overrides: Partial<User> = {}): User =>
  makeUser({ email_verified: true, email_verified_at: '2026-01-02T00:00:00Z', ...overrides });

function validationError(errors: Record<string, string[]>): ApiError {
  return new ApiError(422, 'The given data was invalid.', errors, { message: 'The given data was invalid.', errors });
}

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  getMe.mockResolvedValue(makeUser());
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openChangeEmail() {
  await renderRouter(APP_DIR, { initialUrl: '/change-email' });
  await waitFor(() => expect(screen).toHavePathname('/change-email'));
  await screen.findByLabelText(strings.fields.email);
}

const submitButton = () => screen.getByRole('button', { name: strings.changeEmail.submit });

async function fillAndSubmit(email = 'nuovo@example.com', password = 'segreta-123') {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.email), email);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.currentPassword), password);
  await fireEvent.press(submitButton());
}

describe('AC-25 Unverified User corrects the address', () => {
  it('AC-25 sends the trimmed new email with the current password and returns to Verify email with the new address', async () => {
    changeEmail.mockResolvedValue(makeUser({ email: 'nuovo@example.com' }));
    await openChangeEmail();

    await fillAndSubmit('  nuovo@example.com  ', 'segreta-123');

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(changeEmail).toHaveBeenCalledWith({ email: 'nuovo@example.com', current_password: 'segreta-123' });
    expect(await screen.findByText(strings.verifyEmail.sentTo('nuovo@example.com'))).toBeOnTheScreen();
  });

  it('AC-25 the password field asks the password manager for the current password and hides the text', async () => {
    await openChangeEmail();

    const password = screen.getByLabelText(strings.fields.currentPassword);
    expect(password.props.autoComplete).toBe('current-password');
    expect(password.props.secureTextEntry).toBe(true);
    expect(screen.getByLabelText(strings.fields.email).props.keyboardType).toBe('email-address');
  });

  it('AC-25 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: (user: User) => void = () => {};
    changeEmail.mockReturnValue(
      new Promise<User>((res) => {
        resolve = res;
      }),
    );
    await openChangeEmail();

    await fillAndSubmit();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(changeEmail).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve(makeUser({ email: 'nuovo@example.com' }));
    });
    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
  });

  it('AC-25 an unreachable server shows the network message and stays on the screen', async () => {
    changeEmail.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openChangeEmail();

    await fillAndSubmit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/change-email');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-25 shows a generic message on a server error', async () => {
    changeEmail.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openChangeEmail();

    await fillAndSubmit('nuovo@example.com', 'segreta-123');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/change-email');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('nuovo@example.com');
    expect(screen.getByLabelText(strings.fields.currentPassword).props.value).toBe('segreta-123');
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-33 Verified User asks for a change', () => {
  it('AC-33 goes to the confirm-email screen, which shows the pending address', async () => {
    getMe.mockResolvedValue(verifiedUser());
    changeEmail.mockResolvedValue(verifiedUser({ pending_email: 'nuovo@example.com' }));
    await openChangeEmail();

    await fillAndSubmit('nuovo@example.com', 'segreta-123');

    await waitFor(() => expect(screen).toHavePathname('/profile/confirm-email'));
    expect(changeEmail).toHaveBeenCalledWith({ email: 'nuovo@example.com', current_password: 'segreta-123' });
    expect(await screen.findByText(strings.confirmEmail.sentTo('nuovo@example.com'))).toBeOnTheScreen();
  });
});

describe('AC-35 refused input', () => {
  it('AC-35 a wrong current password is the error of the password field, announced, with no navigation', async () => {
    getMe.mockResolvedValue(verifiedUser());
    changeEmail.mockRejectedValue(validationError({ current_password: ['La password attuale non è corretta.'] }));
    await openChangeEmail();

    await fillAndSubmit('nuovo@example.com', 'sbagliata-1');

    expect(await screen.findByText('La password attuale non è corretta.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La password attuale non è corretta.');
    expect(screen.getByLabelText(strings.fields.currentPassword).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.email).props['aria-invalid']).toBe(false);
    expect(screen).toHavePathname('/change-email');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('nuovo@example.com');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-35 an invalid or taken new email is the error of the email field, announced, with no navigation', async () => {
    changeEmail.mockRejectedValue(validationError({ email: ['Questo indirizzo email è già registrato.'] }));
    await openChangeEmail();

    await fillAndSubmit('occupata@example.com');

    expect(await screen.findByText('Questo indirizzo email è già registrato.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('Questo indirizzo email è già registrato.');
    expect(screen.getByLabelText(strings.fields.email).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.currentPassword).props['aria-invalid']).toBe(false);
    expect(screen).toHavePathname('/change-email');
  });

  it('AC-35 the current address as the new one is refused on the email field (new API rule)', async () => {
    changeEmail.mockRejectedValue(validationError({ email: ['Il nuovo indirizzo deve essere diverso da quello attuale.'] }));
    await openChangeEmail();

    await fillAndSubmit('mario@example.com');

    expect(await screen.findByText('Il nuovo indirizzo deve essere diverso da quello attuale.')).toBeOnTheScreen();
    expect(screen).toHavePathname('/change-email');
  });

  it('AC-35 both fields can be refused at once, each with its own message', async () => {
    changeEmail.mockRejectedValue(
      validationError({ email: ['Indirizzo non valido.'], current_password: ['Password errata.'] }),
    );
    await openChangeEmail();

    await fillAndSubmit('non-valido');

    expect(await screen.findByText('Indirizzo non valido.')).toBeOnTheScreen();
    expect(screen.getByText('Password errata.')).toBeOnTheScreen();
  });

  it('AC-35 the errors go away when the user submits again', async () => {
    changeEmail.mockRejectedValueOnce(validationError({ email: ['Indirizzo non valido.'] }));
    changeEmail.mockResolvedValueOnce(makeUser({ email: 'nuovo@example.com' }));
    await openChangeEmail();
    await fillAndSubmit('non-valido');
    await screen.findByText('Indirizzo non valido.');

    await fireEvent.changeText(screen.getByLabelText(strings.fields.email), 'nuovo@example.com');
    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(screen.queryByText('Indirizzo non valido.')).not.toBeOnTheScreen();
  });
});

describe('AC-25 (R2) the Verification code limit is per User: the 429 wait is shown', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });
  afterEach(() => {
    jest.useRealTimers();
  });

  const throttled = () => new ApiError(429, 'Too Many Requests', {}, { retry_after: 42, message: 'Troppi tentativi.' });

  it('AC-25 a 429 shows "try again in N seconds" (announced), disables submit and does not navigate', async () => {
    changeEmail.mockRejectedValue(throttled());
    await openChangeEmail();

    await fillAndSubmit();

    expect(await screen.findByText(strings.throttle.tryAgainIn(42))).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.throttle.tryAgainIn(42));
    expect(submitButton()).toBeDisabled();
    expect(screen).toHavePathname('/change-email');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('nuovo@example.com');
    expect(changeEmail).toHaveBeenCalledTimes(1);
  });

  it('AC-25 pressing the disabled submit during the wait sends no second request', async () => {
    changeEmail.mockRejectedValue(throttled());
    await openChangeEmail();
    await fillAndSubmit();
    await screen.findByText(strings.throttle.tryAgainIn(42));

    await fireEvent.press(submitButton());

    expect(changeEmail).toHaveBeenCalledTimes(1);
  });

  it('AC-25 the message counts down every second and the button is enabled again at 0', async () => {
    changeEmail.mockRejectedValue(throttled());
    await openChangeEmail();
    await fillAndSubmit();
    await screen.findByText(strings.throttle.tryAgainIn(42));

    await act(async () => {
      jest.advanceTimersByTime(1000);
    });
    expect(screen.getByText(strings.throttle.tryAgainIn(41))).toBeOnTheScreen();
    expect(submitButton()).toBeDisabled();

    await act(async () => {
      jest.advanceTimersByTime(41_000);
    });
    expect(screen.queryByText(/riprova tra|riprova/i)).not.toBeOnTheScreen();
    expect(submitButton()).toBeEnabled();
    expect(screen).toHavePathname('/change-email');
  });

  it('AC-25 after the wait the user can submit again', async () => {
    changeEmail.mockRejectedValueOnce(throttled());
    changeEmail.mockResolvedValueOnce(makeUser({ email: 'nuovo@example.com' }));
    await openChangeEmail();
    await fillAndSubmit();
    await screen.findByText(strings.throttle.tryAgainIn(42));
    await act(async () => {
      jest.advanceTimersByTime(42_000);
    });

    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(changeEmail).toHaveBeenCalledTimes(2);
  });
});

describe('useChangeEmail', () => {
  function setup() {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    function wrapper({ children }: { children: ReactNode }) {
      return (
        <QueryClientProvider client={client}>
          <SessionProvider>{children}</SessionProvider>
        </QueryClientProvider>
      );
    }
    return { client, wrapper };
  }

  it('AC-33 calls changeEmail with the payload and puts the returned user (with pending_email) in the ["me"] cache', async () => {
    tokenGet.mockResolvedValue(null);
    const updated = verifiedUser({ pending_email: 'nuovo@example.com' });
    changeEmail.mockResolvedValue(updated);
    const { client, wrapper } = setup();
    const { result } = await renderHook(() => useChangeEmail(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'nuovo@example.com', current_password: 'segreta-123' });
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(changeEmail).toHaveBeenCalledWith({ email: 'nuovo@example.com', current_password: 'segreta-123' });
    expect(client.getQueryData(ME_KEY)).toEqual(updated);
  });

  it('AC-35 surfaces the ApiError with its field errors and leaves the ["me"] cache alone', async () => {
    tokenGet.mockResolvedValue(null);
    const error = validationError({ current_password: ['Password errata.'] });
    changeEmail.mockRejectedValue(error);
    const { client, wrapper } = setup();
    client.setQueryData(ME_KEY, makeUser());
    const { result } = await renderHook(() => useChangeEmail(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'nuovo@example.com', current_password: 'x' });
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(result.current.error?.errors.current_password).toEqual(['Password errata.']);
    expect(client.getQueryData(ME_KEY)).toEqual(makeUser());
  });
});
