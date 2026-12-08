/**
 * Spec 000, T24: Forgot password screen `src/app/(auth)/forgot-password.tsx` and `useForgotPassword`
 * (AC-26, AC-30; R7). Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useForgotPassword()`: `useMutation<MessageResponse, ApiError, { email: string }>`.
 *    `mutate({ email })` calls `forgotPassword({ email })` (no trimming inside the hook) and resolves to the API body.
 *    It is also used by the Set new password screen to send a new code.
 *  - Screen: TextField labelled `strings.fields.email` (email keyboard, no auto-capitalise, autoComplete 'email'),
 *    SubmitButton `strings.forgotPassword.submit`, link (role link) `strings.forgotPassword.backToLogin` -> /login.
 *  - Submit calls `forgotPassword({ email: <trimmed> })`. On success (whatever the server message says, R7) the screen
 *    navigates to `/reset-password` with the route (search) param `email=<trimmed email>` (router.push/replace with
 *    `{ pathname: '/reset-password', params: { email } }`). The neutral confirmation `strings.forgotPassword.sent` is
 *    shown by the Set new password screen (see reset-password.test.tsx) since this screen is left at once.
 *  - 422 -> `errors.email[0]` on the email field (announced), no navigation. 429 -> `strings.throttle.tryAgainIn(n)`
 *    from `retry_after` with the submit button disabled while the countdown runs. Network error -> `strings.common.networkError`.
 *
 * Strings to add to `src/i18n/it.ts`:
 *    forgotPassword.backToLogin: 'Torna ad accedere'
 *    (also resetPassword.backToLogin, see reset-password.test.tsx)
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { MessageResponse } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { useForgotPassword } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const forgotPassword = jest.mocked(authApi.forgotPassword);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

const APP_DIR = 'src/app';

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openForgotPassword() {
  await renderRouter(APP_DIR, { initialUrl: '/forgot-password' });
  await waitFor(() => expect(screen).toHavePathname('/forgot-password'));
}

const submitButton = () => screen.getByRole('button', { name: strings.forgotPassword.submit });

async function submitEmail(email = 'mario@example.com') {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.email), email);
  await fireEvent.press(submitButton());
}

describe('AC-26 forgot password screen', () => {
  it('UX shows the email field, the submit button and a link back to Login', async () => {
    await openForgotPassword();

    const email = screen.getByLabelText(strings.fields.email);
    expect(email.props.keyboardType).toBe('email-address');
    expect(email.props.autoCapitalize).toBe('none');
    expect(email.props.autoComplete).toBe('email');
    expect(submitButton()).toBeEnabled();
    expect(screen.getByRole('link', { name: strings.forgotPassword.backToLogin })).toBeOnTheScreen();
  });

  it('UX the link back to Login opens the login screen', async () => {
    await openForgotPassword();

    await fireEvent.press(screen.getByRole('link', { name: strings.forgotPassword.backToLogin }));

    await waitFor(() => expect(screen).toHavePathname('/login'));
  });

  it('AC-26 submitting sends the trimmed email, then opens Set new password carrying the email', async () => {
    forgotPassword.mockResolvedValue({ message: 'whatever the server says' });
    await openForgotPassword();

    await submitEmail('  mario@example.com  ');

    await waitFor(() => expect(screen).toHavePathname('/reset-password'));
    expect(screen).toHaveSearchParams({ email: 'mario@example.com' });
    expect(forgotPassword).toHaveBeenCalledTimes(1);
    expect(forgotPassword).toHaveBeenCalledWith({ email: 'mario@example.com' });
  });

  it('AC-26 the neutral confirmation is the app text, never the server text, and says nothing about the account', async () => {
    forgotPassword.mockResolvedValue({ message: 'Un testo diverso dal server' });
    await openForgotPassword();

    await submitEmail('nessuno@example.com');

    expect(await screen.findByText(strings.forgotPassword.sent)).toBeOnTheScreen();
    expect(screen.queryByText('Un testo diverso dal server')).not.toBeOnTheScreen();
    expect(strings.forgotPassword.sent).toMatch(/Se l.indirizzo è registrato/);
  });

  it('AC-26 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: (body: MessageResponse) => void = () => {};
    forgotPassword.mockReturnValue(
      new Promise<MessageResponse>((res) => {
        resolve = res;
      }),
    );
    await openForgotPassword();

    await submitEmail();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(forgotPassword).toHaveBeenCalledTimes(1);
    expect(screen).toHavePathname('/forgot-password');

    await act(async () => {
      resolve({ message: 'ok' });
    });
    await waitFor(() => expect(screen).toHavePathname('/reset-password'));
  });

  it('AC-26 a malformed email (422) is shown on the email field, announced, and the screen stays', async () => {
    forgotPassword.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', { email: ['L’indirizzo email non è valido.'] }),
    );
    await openForgotPassword();

    await submitEmail('non-una-email');

    expect(await screen.findByText('L’indirizzo email non è valido.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('L’indirizzo email non è valido.');
    expect(screen).toHavePathname('/forgot-password');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('non-una-email');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-26 a 429 shows how long to wait, disables the button and does not navigate', async () => {
    forgotPassword.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 2 }));
    await openForgotPassword();

    await submitEmail();

    expect(await screen.findByText(strings.throttle.tryAgainIn(2))).toBeOnTheScreen();
    expect(submitButton()).toBeDisabled();
    expect(screen).toHavePathname('/forgot-password');
  });

  it('AC-26 an unreachable server shows the network message and does not navigate', async () => {
    forgotPassword.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openForgotPassword();

    await submitEmail();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/forgot-password');
    expect(submitButton()).toBeEnabled();
  });

  it('AC-26 shows a generic message on a server error', async () => {
    forgotPassword.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openForgotPassword();

    await submitEmail('mario@example.com');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/forgot-password');
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('mario@example.com');
    expect(submitButton()).toBeEnabled();
  });
});

describe('useForgotPassword', () => {
  function wrapper({ children }: { children: ReactNode }) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    return (
      <QueryClientProvider client={client}>
        <SessionProvider>{children}</SessionProvider>
      </QueryClientProvider>
    );
  }

  it('AC-26 mutate calls forgotPassword with the email and returns the API body', async () => {
    forgotPassword.mockResolvedValue({ message: 'ok' });
    const { result } = await renderHook(() => useForgotPassword(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'mario@example.com' });
    });

    await waitFor(() => expect(result.current.data).toEqual({ message: 'ok' }));
    expect(forgotPassword).toHaveBeenCalledWith({ email: 'mario@example.com' });
  });

  it('AC-26 a refused request surfaces the ApiError', async () => {
    const error = new ApiError(429, 'Too Many Requests', {}, { retry_after: 12 });
    forgotPassword.mockRejectedValue(error);
    const { result } = await renderHook(() => useForgotPassword(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'mario@example.com' });
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(error.retryAfter).toBe(12);
  });
});
