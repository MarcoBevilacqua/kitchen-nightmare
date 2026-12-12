/**
 * Spec 000, T26: Change password screen `src/app/(app)/profile/change-password.tsx` and `useChangePassword`
 * (AC-36, AC-37; R5, R12). Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token
 * store mocked. A verified user comes from `getMe` so the `(app)` group is reachable.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useChangePassword()`: `useMutation<void, ApiError, ChangePasswordPayload>` where the
 *    variables are `{ current_password, password, password_confirmation }`. It calls `changePassword(payload)` unchanged
 *    and does nothing else: it does NOT touch the token (AC-36: this device keeps its Session) nor the `['me']` cache.
 *  - Screen (route `/profile/change-password`): PasswordField purpose 'current' labelled `strings.fields.currentPassword`
 *    (autoComplete 'current-password', textContentType 'password'), PasswordField purpose 'new' labelled
 *    `strings.fields.newPassword` and another labelled `strings.fields.confirmNewPassword` (autoComplete 'new-password',
 *    textContentType 'newPassword'), PasswordRulesHint (`strings.password.rulesTitle`), SubmitButton
 *    `strings.changePassword.submit`.
 *  - Client check (no API call): password !== confirmation -> `strings.fields.passwordMismatch` on the confirmation field.
 *  - Success (204): the screen announces `strings.changePassword.done` with `AccessibilityInfo.announceForAccessibility`
 *    and goes to `/profile`. The token is not cleared or replaced.
 *  - 422: `errors.current_password[0]` on the current password field, `errors.password[0]` on the new password field,
 *    `errors.password_confirmation[0]` on the confirmation field (server texts shown as they are); each announced; no
 *    navigation; typed values stay; the button is enabled again.
 *  - While pending: button disabled and busy. Network error -> `strings.common.networkError`.
 *
 * Strings: none to add (`strings.changePassword.{title,submit,done}` already exist).
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
import { SessionProvider } from '../../auth/SessionProvider';
import { ME_KEY, useChangePassword } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const changePassword = jest.mocked(authApi.changePassword);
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
    email_verified: true,
    email_verified_at: '2026-01-02T00:00:00Z',
    pending_email: null,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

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

async function openChangePassword() {
  await renderRouter(APP_DIR, { initialUrl: '/profile/change-password' });
  await waitFor(() => expect(screen).toHavePathname('/profile/change-password'));
  await screen.findByLabelText(strings.fields.currentPassword);
}

const submitButton = () => screen.getByRole('button', { name: strings.changePassword.submit });

type Form = { current: string; password: string; confirmation: string };
const validForm: Form = { current: 'vecchia-password', password: 'correct horse battery', confirmation: 'correct horse battery' };

async function fill(overrides: Partial<Form> = {}) {
  const form = { ...validForm, ...overrides };
  await fireEvent.changeText(screen.getByLabelText(strings.fields.currentPassword), form.current);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.newPassword), form.password);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmNewPassword), form.confirmation);
}

async function submit(overrides: Partial<Form> = {}) {
  await fill(overrides);
  await fireEvent.press(submitButton());
}

describe('Change password screen content', () => {
  it('UX shows three hidden password fields with the right autofill hints, the rules and the submit button', async () => {
    await openChangePassword();

    const current = screen.getByLabelText(strings.fields.currentPassword);
    expect(current.props.secureTextEntry).toBe(true);
    expect(current.props.autoComplete).toBe('current-password');
    for (const label of [strings.fields.newPassword, strings.fields.confirmNewPassword]) {
      const input = screen.getByLabelText(label);
      expect(input.props.secureTextEntry).toBe(true);
      expect(input.props.autoComplete).toBe('new-password');
      expect(input.props.textContentType).toBe('newPassword');
    }
    expect(screen.getByText(strings.password.rulesTitle)).toBeOnTheScreen();
    expect(submitButton()).toBeEnabled();
  });
});

describe('AC-36 valid change', () => {
  it('AC-36 sends the three fields, confirms with an announcement, returns to Profile and keeps this device signed in', async () => {
    changePassword.mockResolvedValue(undefined);
    await openChangePassword();

    await submit();

    await waitFor(() => expect(screen).toHavePathname('/profile'));
    expect(changePassword).toHaveBeenCalledTimes(1);
    expect(changePassword).toHaveBeenCalledWith({
      current_password: 'vecchia-password',
      password: 'correct horse battery',
      password_confirmation: 'correct horse battery',
    });
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.changePassword.done);
    // The Session of this device stays: the token is neither cleared nor replaced.
    expect(tokenClear).not.toHaveBeenCalled();
    expect(tokenSet).not.toHaveBeenCalled();
  });

  it('AC-36 while the request is pending the button is disabled and busy (no double submission)', async () => {
    let resolve: () => void = () => {};
    changePassword.mockReturnValue(
      new Promise<void>((res) => {
        resolve = res;
      }),
    );
    await openChangePassword();

    await submit();

    await waitFor(() => expect(submitButton()).toBeBusy());
    expect(submitButton()).toBeDisabled();
    await fireEvent.press(submitButton());
    expect(changePassword).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve();
    });
    await waitFor(() => expect(screen).toHavePathname('/profile'));
  });

  it('AC-36 an unreachable server shows the network message and stays on the screen with the values typed', async () => {
    changePassword.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openChangePassword();

    await submit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/change-password');
    expect(screen.getByLabelText(strings.fields.newPassword).props.value).toBe('correct horse battery');
    expect(submitButton()).toBeEnabled();
    expect(tokenClear).not.toHaveBeenCalled();
  });

  it('AC-36 shows a generic message on a server error', async () => {
    changePassword.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openChangePassword();

    await submit();

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen).toHavePathname('/profile/change-password');
    expect(screen.getByLabelText(strings.fields.currentPassword).props.value).toBe('vecchia-password');
    expect(screen.getByLabelText(strings.fields.newPassword).props.value).toBe('correct horse battery');
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props.value).toBe('correct horse battery');
    expect(submitButton()).toBeEnabled();
    expect(tokenClear).not.toHaveBeenCalled();
  });
});

describe('AC-37 refused input', () => {
  it('AC-37 a wrong current password is the error of the current password field, announced, with no navigation', async () => {
    changePassword.mockRejectedValue(validationError({ current_password: ['La password attuale non è corretta.'] }));
    await openChangePassword();

    await submit({ current: 'sbagliata-1' });

    expect(await screen.findByText('La password attuale non è corretta.')).toBeOnTheScreen();
    expect(screen.getAllByText('La password attuale non è corretta.')).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La password attuale non è corretta.');
    expect(screen.getByLabelText(strings.fields.currentPassword).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.newPassword).props['aria-invalid']).toBe(false);
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props['aria-invalid']).toBe(false);
    expect(screen).toHavePathname('/profile/change-password');
    expect(screen.getByLabelText(strings.fields.currentPassword).props.value).toBe('sbagliata-1');
    expect(screen.getByLabelText(strings.fields.newPassword).props.value).toBe('correct horse battery');
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props.value).toBe('correct horse battery');
    expect(AccessibilityInfo.announceForAccessibility).not.toHaveBeenCalledWith(strings.changePassword.done);
    expect(tokenClear).not.toHaveBeenCalled();
    expect(submitButton()).toBeEnabled();
  });

  it('AC-37 a new password that breaks the rules is the error of the new password field, announced', async () => {
    changePassword.mockRejectedValue(validationError({ password: ['La password deve avere almeno 8 caratteri.'] }));
    await openChangePassword();

    await submit({ password: 'short', confirmation: 'short' });

    expect(await screen.findByText('La password deve avere almeno 8 caratteri.')).toBeOnTheScreen();
    expect(screen.getAllByText('La password deve avere almeno 8 caratteri.')).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('La password deve avere almeno 8 caratteri.');
    expect(screen.getByLabelText(strings.fields.newPassword).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.currentPassword).props['aria-invalid']).toBe(false);
    expect(screen).toHavePathname('/profile/change-password');
  });

  it('AC-37 a 422 on password_confirmation is shown on the confirmation field', async () => {
    changePassword.mockRejectedValue(validationError({ password_confirmation: ['La conferma non coincide.'] }));
    await openChangePassword();

    await submit();

    expect(await screen.findByText('La conferma non coincide.')).toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.newPassword).props['aria-invalid']).toBe(false);
  });

  it('AC-37 a confirmation that differs from the new password shows the mismatch on the confirmation field, no API call', async () => {
    await openChangePassword();

    await submit({ confirmation: 'something else entirely' });

    expect(await screen.findByText(strings.fields.passwordMismatch)).toBeOnTheScreen();
    expect(screen.getAllByText(strings.fields.passwordMismatch)).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.fields.passwordMismatch);
    expect(screen.getByLabelText(strings.fields.confirmNewPassword).props['aria-invalid']).toBe(true);
    expect(screen.getByLabelText(strings.fields.newPassword).props['aria-invalid']).toBe(false);
    expect(changePassword).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/profile/change-password');
    expect(screen.getByLabelText(strings.fields.currentPassword).props.value).toBe('vecchia-password');
  });

  it('AC-37 after fixing the mismatch the request is sent and the mismatch message goes away', async () => {
    changePassword.mockResolvedValue(undefined);
    await openChangePassword();
    await submit({ confirmation: 'something else entirely' });
    await screen.findByText(strings.fields.passwordMismatch);

    await fireEvent.changeText(screen.getByLabelText(strings.fields.confirmNewPassword), validForm.password);
    await fireEvent.press(submitButton());

    await waitFor(() => expect(changePassword).toHaveBeenCalledTimes(1));
    expect(screen.queryByText(strings.fields.passwordMismatch)).not.toBeOnTheScreen();
    await waitFor(() => expect(screen).toHavePathname('/profile'));
  });

  it('AC-37 the server errors go away when the user submits again', async () => {
    changePassword.mockRejectedValueOnce(validationError({ current_password: ['Password attuale errata.'] }));
    changePassword.mockResolvedValueOnce(undefined);
    await openChangePassword();
    await submit({ current: 'sbagliata-1' });
    await screen.findByText('Password attuale errata.');

    await fireEvent.changeText(screen.getByLabelText(strings.fields.currentPassword), 'vecchia-password');
    await fireEvent.press(submitButton());

    await waitFor(() => expect(screen).toHavePathname('/profile'));
    expect(screen.queryByText('Password attuale errata.')).not.toBeOnTheScreen();
  });
});

describe('useChangePassword', () => {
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

  const payload = {
    current_password: 'vecchia-password',
    password: 'correct horse battery',
    password_confirmation: 'correct horse battery',
  };

  it('AC-36 mutate calls changePassword with the payload unchanged and leaves the token and the ["me"] cache alone', async () => {
    tokenGet.mockResolvedValue(null);
    changePassword.mockResolvedValue(undefined);
    const { client, wrapper } = setup();
    client.setQueryData(ME_KEY, makeUser());
    const { result } = await renderHook(() => useChangePassword(), { wrapper });

    await act(async () => {
      result.current.mutate(payload);
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(changePassword).toHaveBeenCalledWith(payload);
    expect(client.getQueryData(ME_KEY)).toEqual(makeUser());
    expect(tokenClear).not.toHaveBeenCalled();
    expect(tokenSet).not.toHaveBeenCalled();
  });

  it('AC-37 surfaces the ApiError with its field errors', async () => {
    tokenGet.mockResolvedValue(null);
    const error = validationError({ current_password: ['Password errata.'] });
    changePassword.mockRejectedValue(error);
    const { wrapper } = setup();
    const { result } = await renderHook(() => useChangePassword(), { wrapper });

    await act(async () => {
      result.current.mutate(payload);
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(result.current.error?.errors.current_password).toEqual(['Password errata.']);
  });
});
