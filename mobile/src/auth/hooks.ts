/** TanStack Query hooks for auth data. Screens use these, never the API functions directly. */
import { useMutation, useQuery } from '@tanstack/react-query';
import * as Device from 'expo-device';

import { getMe, login } from '../api/auth';
import { useSession } from './SessionProvider';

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
      const session = await login({ email, password, device_name: Device.modelName ?? 'mobile' });
      await signIn(session);
    },
  });
}
