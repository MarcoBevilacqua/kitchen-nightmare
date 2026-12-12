/**
 * Spec 000, T22: Verify email screen `src/app/verify-email.tsx`, `useVerifyEmail`, `useSendVerificationCode`
 * (AC-19, AC-20, AC-21, AC-22, AC-24).
 * Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 * The Unverified User is real: `getMe` returns an unverified user, so the root layout guards open /verify-email.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports
 *      `useVerifyEmail()`: `useMutation` taking `{ code: string }`; calls `verifyEmail({ code })` and, on success,
 *        writes the returned user into the `['me']` cache (`ME_KEY`), so the session status becomes `verified`.
 *      `useSendVerificationCode()`: `useMutation` taking no variables; calls `sendVerificationCode()`.
 *    Both surface the `ApiError` as `error`.
 *  - Screen: shows `strings.verifyEmail.sentTo(user.email)`; CodeField labelled `strings.fields.code`;
 *    SubmitButton `strings.verifyEmail.submit` (disabled until 6 digits and while pending); resend SubmitButton
 *    `strings.verifyEmail.resend`; links (role link) `strings.verifyEmail.changeEmail` (/change-email) and
 *    `strings.verifyEmail.deleteAccount` (/delete-account); button `strings.verifyEmail.signOut` (calls signOut).
 *  - Code errors are the error of the code field (announced): 422 `invalid` -> `${wrongCode} ${attemptsLeft(n)}`
 *    (just `wrongCode` when attempts_left is null); `exhausted` -> `strings.verifyEmail.exhaustedCode`;
 *    `expired` -> `strings.verifyEmail.expiredCode`. Network error -> `strings.common.networkError`.
 *  - Resend: success -> info FormMessage `strings.verifyEmail.codeSent` and a countdown from `resend_available_in`;
 *    429 -> `strings.throttle.tryAgainIn(retry_after)` and a countdown from `retry_after`. During a countdown the
 *    resend button is disabled and named `strings.verifyEmail.resendIn(secondsLeft)`.
 *    409 `nothing_to_verify` -> the screen refetches `['me']` (getMe called again); if the user is now verified
 *    the guards land on `/`.
 *
 * Strings to add to `strings.verifyEmail` in `src/i18n/it.ts`:
 *    exhaustedCode: 'Troppi tentativi errati. Richiedi un nuovo codice.'
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { ME_KEY, useSendVerificationCode, useVerifyEmail } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const verifyEmail = jest.mocked(authApi.verifyEmail);
const sendVerificationCode = jest.mocked(authApi.sendVerificationCode);
const getMe = jest.mocked(authApi.getMe);
const logout = jest.mocked(authApi.logout);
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

const verifiedUser = (): User =>
  makeUser({ email_verified: true, email_verified_at: '2026-01-02T00:00:00Z' });

function codeError(codeStatus: string, attemptsLeft: number | null): ApiError {
  return new ApiError(
    422,
    'The given data was invalid.',
    { code: ['Codice non valido.'] },
    { message: 'The given data was invalid.', errors: { code: ['Codice non valido.'] }, code_status: codeStatus, attempts_left: attemptsLeft },
  );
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

async function openVerifyEmail() {
  await renderRouter(APP_DIR, { initialUrl: '/verify-email' });
  await waitFor(() => expect(screen).toHavePathname('/verify-email'));
  await screen.findByText(strings.verifyEmail.sentTo('mario@example.com'));
}

const submitButton = () => screen.getByRole('button', { name: strings.verifyEmail.submit });
const resendButton = (name: string = strings.verifyEmail.resend) => screen.getByRole('button', { name });

async function enterCode(code: string) {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.code), code);
}

async function submitCode(code = '123456') {
  await enterCode(code);
  await fireEvent.press(submitButton());
}

describe('AC-24 Verify email screen content and actions', () => {
  it('AC-24 shows the address the code was sent to', async () => {
    getMe.mockResolvedValue(makeUser({ email: 'corretto@example.com' }));
    await renderRouter(APP_DIR, { initialUrl: '/verify-email' });

    expect(await screen.findByText(strings.verifyEmail.sentTo('corretto@example.com'))).toBeOnTheScreen();
  });

  it('AC-24 offers the code field, verify, resend, change email, sign out and delete account', async () => {
    await openVerifyEmail();

    expect(screen.getByLabelText(strings.fields.code)).toBeOnTheScreen();
    expect(submitButton()).toBeOnTheScreen();
    expect(resendButton()).toBeEnabled();
    expect(screen.getByRole('link', { name: strings.verifyEmail.changeEmail })).toBeOnTheScreen();
    expect(screen.getByRole('link', { name: strings.verifyEmail.deleteAccount })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: strings.verifyEmail.signOut })).toBeOnTheScreen();
  });

  it('AC-24 Change email opens the change-email screen', async () => {
    await openVerifyEmail();

    await fireEvent.press(screen.getByRole('link', { name: strings.verifyEmail.changeEmail }));

    await waitFor(() => expect(screen).toHavePathname('/change-email'));
  });

  it('AC-24 Delete account opens the delete-account screen', async () => {
    await openVerifyEmail();

    await fireEvent.press(screen.getByRole('link', { name: strings.verifyEmail.deleteAccount }));

    await waitFor(() => expect(screen).toHavePathname('/delete-account'));
  });

  it('AC-24 Sign out ends the session and shows Login', async () => {
    logout.mockResolvedValue(undefined);
    await openVerifyEmail();

    await fireEvent.press(screen.getByRole('button', { name: strings.verifyEmail.signOut }));

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(logout).toHaveBeenCalledTimes(1);
    expect(tokenClear).toHaveBeenCalled();
  });
});

describe('AC-19 correct code', () => {
  it('AC-19 verifies the email with the typed code and shows the home screen', async () => {
    verifyEmail.mockResolvedValue(verifiedUser());
    await openVerifyEmail();

    await submitCode('123456');

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(verifyEmail).toHaveBeenCalledWith({ code: '123456' });
  });

  it('AC-19 the submit button is disabled until 6 digits are entered', async () => {
    await openVerifyEmail();

    expect(submitButton()).toBeDisabled();
    await enterCode('12345');
    expect(submitButton()).toBeDisabled();
    await enterCode('123456');
    expect(submitButton()).toBeEnabled();
    await fireEvent.press(submitButton());
    expect(verifyEmail).toHaveBeenCalledTimes(1);
  });

  it('AC-19 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: (user: User) => void = () => {};
    verifyEmail.mockReturnValue(
      new Promise<User>((res) => {
        resolve = res;
      }),
    );
    await openVerifyEmail();

    await submitCode();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(verifyEmail).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve(verifiedUser());
    });
    await waitFor(() => expect(screen).toHavePathname('/'));
  });
});

describe('AC-20 wrong code', () => {
  it('AC-20 shows that the code is wrong with the attempts left, and announces it', async () => {
    verifyEmail.mockRejectedValue(codeError('invalid', 3));
    await openVerifyEmail();

    await submitCode();

    const message = `${strings.verifyEmail.wrongCode} ${strings.verifyEmail.attemptsLeft(3)}`;
    expect(await screen.findByText(message)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(message);
    expect(screen).toHavePathname('/verify-email');
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-20 shows only "wrong code" when the API sends no attempts left', async () => {
    verifyEmail.mockRejectedValue(codeError('invalid', null));
    await openVerifyEmail();

    await submitCode();

    expect(await screen.findByText(strings.verifyEmail.wrongCode)).toBeOnTheScreen();
  });

  it('AC-20 an exhausted code asks the user to request a new one', async () => {
    verifyEmail.mockRejectedValue(codeError('exhausted', null));
    await openVerifyEmail();

    await submitCode();

    expect(await screen.findByText(strings.verifyEmail.exhaustedCode)).toBeOnTheScreen();
    expect(strings.verifyEmail.exhaustedCode).toMatch(/nuovo codice/i);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.verifyEmail.exhaustedCode);
    expect(resendButton()).toBeEnabled();
  });

  it('AC-20 an unreachable server shows the network message', async () => {
    verifyEmail.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openVerifyEmail();

    await submitCode();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
  });

  it('AC-20 shows a generic message on a server error', async () => {
    verifyEmail.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openVerifyEmail();

    await submitCode('654321');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('654321');
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-21 expired code', () => {
  it('AC-21 an expired code shows the no-longer-valid message that asks for a new code', async () => {
    verifyEmail.mockRejectedValue(codeError('expired', null));
    await openVerifyEmail();

    await submitCode();

    expect(await screen.findByText(strings.verifyEmail.expiredCode)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.verifyEmail.expiredCode);
    expect(resendButton()).toBeEnabled();
    expect(screen).toHavePathname('/verify-email');
  });
});

describe('AC-22 send a new code', () => {
  it('AC-22 Send new code calls the API, confirms it and starts the countdown with the resend button disabled', async () => {
    sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 60 });
    await openVerifyEmail();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.verifyEmail.codeSent)).toBeOnTheScreen();
    expect(sendVerificationCode).toHaveBeenCalledTimes(1);
    expect(resendButton(strings.verifyEmail.resendIn(60))).toBeDisabled();
    expect(screen.queryByRole('button', { name: strings.verifyEmail.resend })).not.toBeOnTheScreen();
  });

  describe('countdown with fake timers', () => {
    beforeEach(() => {
      jest.useFakeTimers();
    });
    afterEach(() => {
      jest.useRealTimers();
    });

    it('AC-22 the countdown ticks down and the button works again at zero', async () => {
      sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 2 });
      await openVerifyEmail();

      await fireEvent.press(resendButton());
      await screen.findByRole('button', { name: strings.verifyEmail.resendIn(2) });

      await act(async () => {
        jest.advanceTimersByTime(1000);
      });
      expect(resendButton(strings.verifyEmail.resendIn(1))).toBeDisabled();

      await act(async () => {
        jest.advanceTimersByTime(1000);
      });
      expect(resendButton()).toBeEnabled();
    });
  });

  it('AC-22 a 429 shows how long to wait and counts down from retry_after', async () => {
    sendVerificationCode.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 42 }));
    await openVerifyEmail();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.throttle.tryAgainIn(42))).toBeOnTheScreen();
    expect(resendButton(strings.verifyEmail.resendIn(42))).toBeDisabled();
    expect(screen.queryByText(strings.verifyEmail.codeSent)).not.toBeOnTheScreen();
  });

  it('AC-22 an unreachable server shows the network message and leaves resend enabled', async () => {
    sendVerificationCode.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openVerifyEmail();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(resendButton()).toBeEnabled();
  });

  it('AC-22 nothing_to_verify (409) refreshes the user and, once verified, lands on home', async () => {
    sendVerificationCode.mockRejectedValue(
      new ApiError(409, 'Nothing to verify.', {}, { message: 'Nothing to verify.', code: 'nothing_to_verify' }),
    );
    await openVerifyEmail();
    getMe.mockResolvedValue(verifiedUser());

    await fireEvent.press(resendButton());

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(getMe).toHaveBeenCalledTimes(2);
  });
});

describe('hooks', () => {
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

  it('AC-19 useVerifyEmail calls verifyEmail with the code and puts the returned user in the ["me"] cache', async () => {
    tokenGet.mockResolvedValue(null);
    verifyEmail.mockResolvedValue(verifiedUser());
    const { client, wrapper } = setup();
    const { result } = await renderHook(() => useVerifyEmail(), { wrapper });

    await act(async () => {
      result.current.mutate({ code: '654321' });
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(verifyEmail).toHaveBeenCalledWith({ code: '654321' });
    expect(client.getQueryData(ME_KEY)).toEqual(verifiedUser());
  });

  it('AC-20 useVerifyEmail surfaces the ApiError and leaves the ["me"] cache alone', async () => {
    tokenGet.mockResolvedValue(null);
    const error = codeError('invalid', 4);
    verifyEmail.mockRejectedValue(error);
    const { client, wrapper } = setup();
    client.setQueryData(ME_KEY, makeUser());
    const { result } = await renderHook(() => useVerifyEmail(), { wrapper });

    await act(async () => {
      result.current.mutate({ code: '000000' });
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(client.getQueryData(ME_KEY)).toEqual(makeUser());
  });

  it('AC-22 useSendVerificationCode calls sendVerificationCode and returns resend_available_in', async () => {
    tokenGet.mockResolvedValue(null);
    sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 60 });
    const { wrapper } = setup();
    const { result } = await renderHook(() => useSendVerificationCode(), { wrapper });

    await act(async () => {
      result.current.mutate();
    });

    await waitFor(() => expect(result.current.data).toEqual({ message: 'ok', resend_available_in: 60 }));
    expect(sendVerificationCode).toHaveBeenCalledTimes(1);
  });

  it('AC-22 useSendVerificationCode surfaces a 429 ApiError with retryAfter', async () => {
    tokenGet.mockResolvedValue(null);
    sendVerificationCode.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 12 }));
    const { wrapper } = setup();
    const { result } = await renderHook(() => useSendVerificationCode(), { wrapper });

    await act(async () => {
      result.current.mutate();
    });

    await waitFor(() => expect(result.current.error).toBeInstanceOf(ApiError));
    expect((result.current.error as ApiError).retryAfter).toBe(12);
  });
});
