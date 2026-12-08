/**
 * Builds the TanStack Query client with the app-wide defaults (plan §5 "QueryClient defaults").
 * It is a factory (not a ready-made constant) so tests can get a fresh client each time;
 * the root layout calls it exactly once.
 */
import { QueryCache, QueryClient } from '@tanstack/react-query';

import { ApiError } from './client';

const MAX_RETRIES = 2;

/** Retry only what may succeed later: network failures (status 0) and 5xx. Never 4xx (401/403/404/422...). */
function shouldRetry(failureCount: number, error: Error): boolean {
  // `instanceof` narrows `Error` to `ApiError`, so `.status` is typed below.
  if (error instanceof ApiError && error.status > 0 && error.status < 500) {
    return false;
  }
  return failureCount < MAX_RETRIES;
}

/** True for the 403 the backend's `verified` middleware sends to an Unverified User. */
function isEmailUnverified(error: Error): boolean {
  if (!(error instanceof ApiError) || error.status !== 403) {
    return false;
  }
  const body = error.data;
  return typeof body === 'object' && body !== null && (body as Record<string, unknown>).code === 'email_unverified';
}

export function createQueryClient(): QueryClient {
  // The cache is created first so its `onError` can reach the client it belongs to.
  const client: QueryClient = new QueryClient({
    queryCache: new QueryCache({
      // Runs once for every failed query, wherever it was started. Refreshing `['me']` makes the session
      // become 'unverified', and the route guards then move the user to Verify email (AC-23).
      onError: (error) => {
        if (isEmailUnverified(error)) {
          void client.invalidateQueries({ queryKey: ['me'] });
        }
      },
    }),
    defaultOptions: { queries: { retry: shouldRetry } },
  });
  return client;
}
