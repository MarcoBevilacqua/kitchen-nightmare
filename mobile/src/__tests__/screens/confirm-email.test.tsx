/**
 * Spec 000, T23: Confirm email screen `src/app/(app)/profile/confirm-email.tsx` (AC-34, with AC-20..AC-22 behaviour).
 * Rendered through the real route tree. The Verified User is real: `getMe` returns a verified user with
 * `pending_email`, so the guards let `/profile/confirm-email` open. It reuses `useVerifyEmail` and `useSendVerificationCode`.
 *
 * Contract pinned here:
 *  - Screen shows `strings.confirmEmail.sentTo(user.pending_email)`; CodeField labelled `strings.fields.code`;
 *    SubmitButton `strings.confirmEmail.submit` (disabled until 6 digits and while pending); resend SubmitButton
 *    `strings.verifyEmail.resend` (with `strings.verifyEmail.resendIn(n)` while counting down, `codeSent` info,
 *    429 -> `strings.throttle.tryAgainIn(retry_after)`).
 *  - Calls `verifyEmail({ code })`. On success the returned user (new `email`, `pending_email` null) is in the
 *    `['me']` cache and the app is on `/profile`.
 *  - Code errors as in Verify email: `invalid` -> `${wrongCode} ${attemptsLeft(n)}`, `exhausted` -> `exhaustedCode`,
 *    `expired` -> `expiredCode`, as the error of the code field (announced); no navigation.
 *  - 422 with `errors.email` (address taken meanwhile) and no `code_status`: the server message is shown (announced),
 *    NOT the "wrong code" text; no navigation.
 *
 * Strings to add to `src/i18n/it.ts`:
 *    confirmEmail: {
 *      title: 'Conferma email',
 *      sentTo: (email: string) => `Abbiamo inviato un codice a 6 cifre a ${email}. Inseriscilo per confermare il nuovo indirizzo.`,
 *      submit: 'Conferma',
 *    }
 *  and `src/auth/hooks.ts` exports `useChangeEmail` (see change-email.test.tsx).
 */
import { onlineManager } from '@tanstack/react-query';
import { act, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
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
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

const APP_DIR = 'src/app';
const PENDING = 'nuovo@example.com';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario Rossi',
    email: 'mario@example.com',
    email_verified: true,
    email_verified_at: '2026-01-02T00:00:00Z',
    pending_email: PENDING,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

const confirmedUser = (): User => makeUser({ email: PENDING, pending_email: null });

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

async function openConfirmEmail() {
  await renderRouter(APP_DIR, { initialUrl: '/profile/confirm-email' });
  await waitFor(() => expect(screen).toHavePathname('/profile/confirm-email'));
  await screen.findByText(strings.confirmEmail.sentTo(PENDING));
}

const submitButton = () => screen.getByRole('button', { name: strings.confirmEmail.submit });
const resendButton = (name: string = strings.verifyEmail.resend) => screen.getByRole('button', { name });

async function submitCode(code = '123456') {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.code), code);
  await fireEvent.press(submitButton());
}

describe('AC-34 confirm the new address', () => {
  it('AC-34 shows the pending address the code was sent to', async () => {
    await openConfirmEmail();

    expect(screen.getByLabelText(strings.fields.code)).toBeOnTheScreen();
    expect(submitButton()).toBeDisabled();
    expect(resendButton()).toBeEnabled();
  });

  it('AC-34 a correct code calls verifyEmail, the new address replaces the old one and the app returns to Profile', async () => {
    verifyEmail.mockResolvedValue(confirmedUser());
    await openConfirmEmail();

    await submitCode('123456');

    await waitFor(() => expect(screen).toHavePathname('/profile'));
    expect(verifyEmail).toHaveBeenCalledWith({ code: '123456' });
    expect(screen.queryByText(strings.confirmEmail.sentTo(PENDING))).not.toBeOnTheScreen();
  });

  it('AC-34 the submit button is disabled until 6 digits are entered', async () => {
    await openConfirmEmail();

    await fireEvent.changeText(screen.getByLabelText(strings.fields.code), '12345');
    expect(submitButton()).toBeDisabled();
    await fireEvent.changeText(screen.getByLabelText(strings.fields.code), '123456');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-34 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: (user: User) => void = () => {};
    verifyEmail.mockReturnValue(
      new Promise<User>((res) => {
        resolve = res;
      }),
    );
    await openConfirmEmail();

    await submitCode();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(verifyEmail).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve(confirmedUser());
    });
    await waitFor(() => expect(screen).toHavePathname('/profile'));
  });

  it('AC-34 a wrong code shows the attempts left, announced, and stays on the screen', async () => {
    verifyEmail.mockRejectedValue(codeError('invalid', 3));
    await openConfirmEmail();

    await submitCode();

    const message = `${strings.verifyEmail.wrongCode} ${strings.verifyEmail.attemptsLeft(3)}`;
    expect(await screen.findByText(message)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(message);
    expect(screen).toHavePathname('/profile/confirm-email');
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('123456');
  });

  it('AC-34 an exhausted code asks for a new one', async () => {
    verifyEmail.mockRejectedValue(codeError('exhausted', null));
    await openConfirmEmail();

    await submitCode();

    expect(await screen.findByText(strings.verifyEmail.exhaustedCode)).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.verifyEmail.exhaustedCode);
    expect(resendButton()).toBeEnabled();
  });

  it('AC-34 an expired code asks for a new one', async () => {
    verifyEmail.mockRejectedValue(codeError('expired', null));
    await openConfirmEmail();

    await submitCode();

    expect(await screen.findByText(strings.verifyEmail.expiredCode)).toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/confirm-email');
  });

  it('AC-34 an address taken in the meantime (422 errors.email) shows the server message, not "wrong code"', async () => {
    verifyEmail.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', { email: ['Questo indirizzo email è già registrato.'] }, {
        message: 'The given data was invalid.',
        errors: { email: ['Questo indirizzo email è già registrato.'] },
      }),
    );
    await openConfirmEmail();

    await submitCode();

    expect(await screen.findByText('Questo indirizzo email è già registrato.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('Questo indirizzo email è già registrato.');
    expect(screen.queryByText(strings.verifyEmail.wrongCode)).not.toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/confirm-email');
  });

  it('AC-34 an unreachable server shows the network message', async () => {
    verifyEmail.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openConfirmEmail();

    await submitCode();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
  });

  it('AC-34 shows a generic message on a server error', async () => {
    verifyEmail.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openConfirmEmail();

    await submitCode('654321');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/confirm-email');
    expect(screen.getByLabelText(strings.fields.code).props.value).toBe('654321');
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-34 (AC-22) send a new code to the new address', () => {
  it('AC-34 Send new code calls the API, confirms it and starts the countdown', async () => {
    sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 60 });
    await openConfirmEmail();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.verifyEmail.codeSent)).toBeOnTheScreen();
    expect(sendVerificationCode).toHaveBeenCalledTimes(1);
    expect(resendButton(strings.verifyEmail.resendIn(60))).toBeDisabled();
  });

  it('AC-34 a 429 shows how long to wait and counts down from retry_after', async () => {
    sendVerificationCode.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 42 }));
    await openConfirmEmail();

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.throttle.tryAgainIn(42))).toBeOnTheScreen();
    expect(resendButton(strings.verifyEmail.resendIn(42))).toBeDisabled();
  });
});

describe('AC-34 resend after the code expired keeps the pending address (B1)', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });
  afterEach(() => {
    jest.useRealTimers();
  });

  it('AC-34 after an expired code, Send new code calls sendVerificationCode, confirms it, counts down and the pending address stays', async () => {
    verifyEmail.mockRejectedValue(codeError('expired', null));
    sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 60 });
    await openConfirmEmail();
    await submitCode();
    await screen.findByText(strings.verifyEmail.expiredCode);

    await fireEvent.press(resendButton());

    expect(await screen.findByText(strings.verifyEmail.codeSent)).toBeOnTheScreen();
    expect(sendVerificationCode).toHaveBeenCalledTimes(1);
    expect(resendButton(strings.verifyEmail.resendIn(60))).toBeDisabled();
    expect(screen.getByText(strings.confirmEmail.sentTo(PENDING))).toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/confirm-email');

    await act(async () => {
      jest.advanceTimersByTime(1000);
    });
    expect(resendButton(strings.verifyEmail.resendIn(59))).toBeDisabled();
    expect(screen.getByText(strings.confirmEmail.sentTo(PENDING))).toBeOnTheScreen();
  });

  it('AC-34 the pending address is still on screen after the resend and the refetch of the user', async () => {
    verifyEmail.mockRejectedValue(codeError('expired', null));
    sendVerificationCode.mockResolvedValue({ message: 'ok', resend_available_in: 60 });
    await openConfirmEmail();
    await submitCode();
    await screen.findByText(strings.verifyEmail.expiredCode);

    await fireEvent.press(resendButton());
    await screen.findByText(strings.verifyEmail.codeSent);

    // The server keeps the pending change (B1), so any refetch of /me still returns pending_email.
    expect(getMe).toHaveReturnedWith(expect.anything());
    expect(screen.getByText(strings.confirmEmail.sentTo(PENDING))).toBeOnTheScreen();
    expect(screen.queryByText(strings.verifyEmail.resend)).not.toBeOnTheScreen();
  });
});
