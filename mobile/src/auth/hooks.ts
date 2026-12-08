/** TanStack Query hooks for auth data. Screens use these, never the API functions directly. */
import { useQuery } from '@tanstack/react-query';

import { getMe } from '../api/auth';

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
