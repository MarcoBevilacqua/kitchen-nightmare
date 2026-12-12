/**
 * Spec 000, T27: Delete account screen `src/app/delete-account.tsx` and `useDeleteAccount` (AC-38, AC-39, AC-41).
 * Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useDeleteAccount()`: `useMutation<void, ApiError, { current_password: string }>`.
 *    `mutationFn` calls `deleteAccount({ current_password })` and, only when that succeeds, `endSession('account-deleted')`
 *    from `useSession()` (token cleared, notice 'account-deleted'). On failure the session is left untouched.
 *  - Screen (reachable for Verified and Unverified Users): shows `strings.deleteAccount.warning` and every item of
 *    `strings.deleteAccount.consequences` (readonly array of 4 texts: account, Receipts with files,
 *    Overrides, Learned prices) and `strings.deleteAccount.catalogNote` (shared catalog is kept); PasswordField (purpose 'current', autoComplete
 *    'current-password') labelled `strings.fields.currentPassword`; SubmitButton `strings.deleteAccount.submit`;
 *    a button `strings.common.cancel` that calls `router.back()` without calling the API.
 *    No extra confirmation step: typing the password and pressing the button is the confirmation (AC-38).
 *  - Pending: the button is disabled and busy, a second press does not call the API again.
 *  - 422: `errors.current_password[0]` is the error of the password field (server text shown), announced,
 *    `aria-invalid`, the screen stays, nothing is signed out. Network error -> `strings.common.networkError`.
 *  - Success: token cleared, `/login` shows `strings.notices.accountDeleted`.
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { router } from 'expo-router';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
import { SessionProvider, useSession } from '../../auth/SessionProvider';
import { useDeleteAccount } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const deleteAccount = jest.mocked(authApi.deleteAccount);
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

async function openDeleteAccount() {
  await renderRouter(APP_DIR, { initialUrl: '/delete-account' });
  await waitFor(() => expect(screen).toHavePathname('/delete-account'));
  await screen.findByLabelText(strings.fields.currentPassword);
}

const submitButton = () => screen.getByRole('button', { name: strings.deleteAccount.submit });

async function fillAndSubmit(password = 'segreta-123') {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.currentPassword), password);
  await fireEvent.press(submitButton());
}

describe('AC-38 explanation and password', () => {
  it.each([
    ['an Unverified User', makeUser()],
    ['a Verified User', verifiedUser()],
  ])('AC-38 %s sees what is deleted and is asked for the current password', async (_label, user) => {
    getMe.mockResolvedValue(user);
    await openDeleteAccount();

    expect(screen.getByText(strings.deleteAccount.warning)).toBeOnTheScreen();
    // Amended by spec 001: no Personal reference prices; account, Receipts, Overrides, Learned prices.
    expect(strings.deleteAccount.consequences).toHaveLength(4);
    for (const item of strings.deleteAccount.consequences) {
      expect(screen.getByText(item)).toBeOnTheScreen();
      expect(item).not.toMatch(/riferimento/i);
    }
    expect(screen.queryByText(/riferimento personali/i)).not.toBeOnTheScreen();
    // The shared catalog is not deleted.
    expect(screen.getByText(strings.deleteAccount.catalogNote)).toBeOnTheScreen();
    const password = screen.getByLabelText(strings.fields.currentPassword);
    expect(password.props.secureTextEntry).toBe(true);
    expect(password.props.autoComplete).toBe('current-password');
    expect(submitButton()).toBeOnTheScreen();
    expect(deleteAccount).not.toHaveBeenCalled();
  });

  it('AC-38 Cancel goes back to Verify email for an Unverified User without calling the API', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/verify-email' });
    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    await fireEvent.press(await screen.findByRole('link', { name: strings.verifyEmail.deleteAccount }));
    await waitFor(() => expect(screen).toHavePathname('/delete-account'));

    await fireEvent.press(await screen.findByRole('button', { name: strings.common.cancel }));

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(deleteAccount).not.toHaveBeenCalled();
    expect(tokenClear).not.toHaveBeenCalled();
  });

  it('AC-38 Cancel goes back to Profile for a Verified User without calling the API', async () => {
    getMe.mockResolvedValue(verifiedUser());
    await renderRouter(APP_DIR, { initialUrl: '/profile' });
    await waitFor(() => expect(screen).toHavePathname('/profile'));
    await act(async () => {
      router.push('/delete-account');
    });
    await waitFor(() => expect(screen).toHavePathname('/delete-account'));

    await fireEvent.press(await screen.findByRole('button', { name: strings.common.cancel }));

    await waitFor(() => expect(screen).toHavePathname('/profile'));
    expect(deleteAccount).not.toHaveBeenCalled();
    expect(tokenClear).not.toHaveBeenCalled();
  });
});

describe('AC-39 confirmed deletion', () => {
  it.each([
    ['an Unverified User', makeUser()],
    ['a Verified User', verifiedUser()],
  ])('AC-39 %s: the password is sent, the token is cleared and Login shows the account deleted notice', async (_label, user) => {
    getMe.mockResolvedValue(user);
    deleteAccount.mockResolvedValue(undefined);
    await openDeleteAccount();

    await fillAndSubmit('segreta-123');

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(deleteAccount).toHaveBeenCalledTimes(1);
    expect(deleteAccount).toHaveBeenCalledWith({ current_password: 'segreta-123' });
    expect(tokenClear).toHaveBeenCalled();
    expect(await screen.findByText(strings.notices.accountDeleted)).toBeOnTheScreen();
  });

  it('AC-39 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: () => void = () => {};
    deleteAccount.mockReturnValue(
      new Promise<void>((res) => {
        resolve = res;
      }),
    );
    await openDeleteAccount();

    await fillAndSubmit();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(deleteAccount).toHaveBeenCalledTimes(1);
    expect(screen).toHavePathname('/delete-account');
    expect(tokenClear).not.toHaveBeenCalled();

    await act(async () => {
      resolve();
    });
    await waitFor(() => expect(screen).toHavePathname('/login'));
  });

  it('AC-39 an unreachable server shows the network message, stays on the screen and keeps the session', async () => {
    deleteAccount.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openDeleteAccount();

    await fillAndSubmit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/delete-account');
    expect(tokenClear).not.toHaveBeenCalled();
    expect(submitButton()).toBeEnabled();
  });

  it('AC-39 shows a generic message on a server error', async () => {
    deleteAccount.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openDeleteAccount();

    await fillAndSubmit('segreta-123');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/delete-account');
    expect(screen.getByLabelText(strings.fields.currentPassword).props.value).toBe('segreta-123');
    expect(tokenClear).not.toHaveBeenCalled();
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-38 destructive style', () => {
  it('AC-38 the delete button is destructive', async () => {
    await openDeleteAccount();

    // SubmitButton `variant="destructive"` puts testID "submit-destructive" on the button (the Pressable).
    expect(submitButton().props.testID).toBe('submit-destructive');
  });
});

describe('AC-41 wrong password', () => {
  it('AC-41 shows the server message on the password field, announced, and deletes nothing', async () => {
    deleteAccount.mockRejectedValue(validationError({ current_password: ['La password attuale non è corretta.'] }));
    await openDeleteAccount();

    await fillAndSubmit('sbagliata-1');

    expect(await screen.findByText('La password attuale non è corretta.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La password attuale non è corretta.');
    expect(screen.getByLabelText(strings.fields.currentPassword).props['aria-invalid']).toBe(true);
    expect(screen).toHavePathname('/delete-account');
    expect(tokenClear).not.toHaveBeenCalled();
    expect(screen.queryByText(strings.notices.accountDeleted)).not.toBeOnTheScreen();
    expect(submitButton()).toBeEnabled();
  });

  it('AC-41 the error goes away when the user submits again and the second attempt can succeed', async () => {
    deleteAccount.mockRejectedValueOnce(validationError({ current_password: ['Password errata.'] }));
    deleteAccount.mockResolvedValueOnce(undefined);
    await openDeleteAccount();
    await fillAndSubmit('sbagliata-1');
    await screen.findByText('Password errata.');

    await fireEvent.changeText(screen.getByLabelText(strings.fields.currentPassword), 'giusta-123');
    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(deleteAccount).toHaveBeenLastCalledWith({ current_password: 'giusta-123' });
    expect(screen.queryByText('Password errata.')).not.toBeOnTheScreen();
  });
});

describe('useDeleteAccount', () => {
  function setup() {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    function wrapper({ children }: { children: ReactNode }) {
      return (
        <QueryClientProvider client={client}>
          <SessionProvider>{children}</SessionProvider>
        </QueryClientProvider>
      );
    }
    return { wrapper };
  }

  it('AC-39 calls deleteAccount with the password, then ends the session with the account-deleted notice', async () => {
    tokenGet.mockResolvedValue(null);
    deleteAccount.mockResolvedValue(undefined);
    const { wrapper } = setup();
    const { result } = await renderHook(() => ({ remove: useDeleteAccount(), session: useSession() }), { wrapper });

    await act(async () => {
      result.current.remove.mutate({ current_password: 'segreta-123' });
    });

    await waitFor(() => expect(result.current.remove.isSuccess).toBe(true));
    expect(deleteAccount).toHaveBeenCalledWith({ current_password: 'segreta-123' });
    expect(tokenClear).toHaveBeenCalled();
    await waitFor(() => expect(result.current.session.notice).toBe('account-deleted'));
  });

  it('AC-41 surfaces the ApiError with its field errors and does not end the session', async () => {
    tokenGet.mockResolvedValue(null);
    const error = validationError({ current_password: ['Password errata.'] });
    deleteAccount.mockRejectedValue(error);
    const { wrapper } = setup();
    const { result } = await renderHook(() => ({ remove: useDeleteAccount(), session: useSession() }), { wrapper });

    await act(async () => {
      result.current.remove.mutate({ current_password: 'x' });
    });

    await waitFor(() => expect(result.current.remove.error).toBe(error));
    expect(result.current.remove.error?.errors.current_password).toEqual(['Password errata.']);
    expect(tokenClear).not.toHaveBeenCalled();
    expect(result.current.session.notice).toBeNull();
  });
});
