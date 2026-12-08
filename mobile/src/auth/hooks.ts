/** TanStack Query hooks for auth data. Screens use these, never the API functions directly. */
import { useMutation, useQuery } from '@tanstack/react-query';
import * as Device from 'expo-device';

import { getMe, login, register } from '../api/auth';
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
    }) => {
      const session = await register({ ...input, device_name: deviceName() });
      await signIn(session);
    },
  });
}
