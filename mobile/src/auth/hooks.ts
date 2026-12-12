/** TanStack Query hooks for auth data. Screens use these, never the API functions directly. */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as Device from 'expo-device';

import {
  changeEmail,
  changePassword,
  deleteAccount,
  forgotPassword,
  getMe,
  login,
  register,
  resetPassword,
  sendVerificationCode,
  updateName,
  verifyEmail,
} from '../api/auth';
import type { ApiError } from '../api/client';
import type { MessageResponse, User, VerificationCodeSentResponse } from '../api/types';
import { useSession } from './SessionProvider';

/** The backend creates one token per device and names it; fall back when the model is unknown. */
function deviceName(): string {
  return Device.modelName ?? 'mobile';
}

export const ME_KEY = ['me'] as const;

/**
 * The signed-in user (`GET /me`), cached under `['me']`.
 * `enabled: false` stops the request (the SessionProvider does this while no token is held).
 */
export function useMe({ enabled = true }: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: ME_KEY,
    queryFn: getMe,
    enabled,
    // No background retries: a failure shows 'offline-unknown' or the retry screen (see SessionProvider) at once.
    retry: false,
    // Fresh for 30 s: a user seeded by signIn() is not fetched again straight away.
    staleTime: 30_000,
  });
}

/**
 * Sign in (`POST /auth/login`), then start the Session. The device name is added here, not typed by the user:
 * the backend creates one token per device and names it, so the screen only collects email and password.
 * Screens read `isPending` and `error` from the result; `error` is an `ApiError` when the API refused.
 */
export function useLogin() {
  const { signIn } = useSession();

  return useMutation({
    mutationFn: async ({ email, password }: { email: string; password: string }) => {
      const session = await login({ email, password, device_name: deviceName() });
      await signIn(session);
    },
  });
}

/**
 * Create an account (`POST /auth/register`), then start the Session (the API returns a token, like login).
 * `error` is an `ApiError`; a 422 carries per-field messages in `error.errors` and `error.emailTaken` for AC-3.
 */
export function useRegister() {
  const { signIn } = useSession();

  return useMutation({
    mutationFn: async (input: {
      name: string;
      email: string;
      password: string;
      password_confirmation: string;
      terms_accepted: boolean;
      province: string; // ISTAT code chosen in the ProvincePicker
    }) => {
      const session = await register({ ...input, device_name: deviceName() });
      await signIn(session);
    },
  });
}

/**
 * Ask for a password reset code (`POST /auth/forgot-password`). Also used to send a new code from the Set new
 * password screen. The server text is never shown (R7): the screens use their own neutral message.
 */
export function useForgotPassword() {
  return useMutation<MessageResponse, ApiError, { email: string }>({
    mutationFn: ({ email }) => forgotPassword({ email }),
  });
}

/** Set a new password with the emailed code (`POST /auth/reset-password`), then start the Session like login. */
export function useResetPassword() {
  const { signIn } = useSession();

  return useMutation<
    void,
    ApiError,
    { email: string; code: string; password: string; password_confirmation: string }
  >({
    mutationFn: async (input) => {
      const session = await resetPassword({ ...input, device_name: deviceName() });
      await signIn(session);
    },
  });
}

/**
 * Verify the email with the 6-digit code (`POST /email/verify`).
 * The three generics are: data returned, error type, variables passed to `mutate`.
 * On success the returned (now verified) user replaces the `['me']` cache, so the route guards move to home.
 */
export function useVerifyEmail() {
  const queryClient = useQueryClient();

  return useMutation<User, ApiError, { code: string }>({
    mutationFn: ({ code }) => verifyEmail({ code }),
    onSuccess: (user) => {
      queryClient.setQueryData(ME_KEY, user);
    },
  });
}

/** Ask for a new verification code (`POST /email/verification-code`). `void` = `mutate()` takes no variables. */
export function useSendVerificationCode() {
  return useMutation<VerificationCodeSentResponse, ApiError, void>({
    mutationFn: () => sendVerificationCode(),
  });
}

/**
 * Change the email (`PUT /me/email`). The returned user replaces the `['me']` cache: an Unverified User gets the
 * new `email`, a Verified User gets `pending_email` (the change is confirmed later with a code).
 */
export function useChangeEmail() {
  const queryClient = useQueryClient();

  return useMutation<User, ApiError, { email: string; current_password: string }>({
    mutationFn: (payload) => changeEmail(payload),
    onSuccess: (user) => {
      queryClient.setQueryData(ME_KEY, user);
    },
  });
}

/** Change the display name (`PUT /me`). The returned user replaces the `['me']` cache, so every screen shows it. */
export function useUpdateName() {
  const queryClient = useQueryClient();

  return useMutation<User, ApiError, { name: string }>({
    mutationFn: ({ name }) => updateName({ name }),
    onSuccess: (user) => {
      queryClient.setQueryData(ME_KEY, user);
    },
  });
}

/** Change the password (`PUT /me/password`). The token of this device is kept (AC-36), so nothing else happens. */
export function useChangePassword() {
  return useMutation<
    void,
    ApiError,
    { current_password: string; password: string; password_confirmation: string }
  >({
    mutationFn: (payload) => changePassword(payload),
  });
}

/** Delete the account (`DELETE /me`). Only when the API accepts it the Session ends, with the "account deleted" notice. */
export function useDeleteAccount() {
  const { endSession } = useSession();

  return useMutation<void, ApiError, { current_password: string }>({
    mutationFn: async (vars) => {
      await deleteAccount(vars);
      await endSession('account-deleted');
    },
  });
}
