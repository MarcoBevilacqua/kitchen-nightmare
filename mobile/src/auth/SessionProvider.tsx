/**
 * Session state for the whole app (plan §5).
 *
 * Pattern: a React *context* holds the value and a *provider* component fills it, so any screen can call
 * `useSession()` (think of a Laravel service bound in the container, resolved anywhere).
 * The token is client state (kept here); the user is server state (TanStack Query, `useMe`).
 * Must be rendered inside a `QueryClientProvider`.
 */
import { onlineManager, useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import { logout } from '../api/auth';
import { ApiError, setUnauthenticatedHandler } from '../api/client';
import type { NewSession, User } from '../api/types';
import { ME_KEY, useMe } from './hooks';
import { tokenStore } from './tokenStore';

export type SessionStatus = 'loading' | 'guest' | 'unverified' | 'verified' | 'offline-unknown' | 'error';
export type SessionNotice = 'session-ended' | 'account-deleted';

export type Session = {
  status: SessionStatus;
  user: User | null;
  /** Why the user is a guest again; the Login screen shows it. Cleared by the next signIn. */
  notice: SessionNotice | null;
  signIn: (session: NewSession) => Promise<void>;
  signOut: () => Promise<void>;
  endSession: (notice: SessionNotice) => Promise<void>;
  /** Asks `/me` again; used by the start-up error screen. */
  retry: () => void;
};

// `null` is the default so `useSession` can detect a missing provider.
const SessionContext = createContext<Session | null>(null);

export function useSession(): Session {
  const session = useContext(SessionContext);
  if (!session) {
    throw new Error('useSession must be used inside <SessionProvider>.');
  }
  return session;
}

export function SessionProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  // Three-way type: `undefined` = still reading the keychain, `null` = no token, string = token held.
  const [token, setToken] = useState<string | null | undefined>(undefined);
  const [notice, setNotice] = useState<SessionNotice | null>(null);

  // Read the stored token once at start-up. The `cancelled` flag stops a state update after unmount
  // (the cleanup function returned from useEffect runs when the component goes away).
  useEffect(() => {
    let cancelled = false;
    tokenStore
      .get()
      .then((stored) => {
        if (!cancelled) setToken(stored);
      })
      .catch(() => {
        if (!cancelled) setToken(null); // an unreadable keychain counts as "no session"
      });
    return () => {
      cancelled = true;
    };
  }, []);

  const me = useMe({ enabled: typeof token === 'string' });

  /** Forget the token on this device and drop every cached response (no data of the old user may remain). */
  const clearSession = useCallback(
    async (next: SessionNotice | null) => {
      setToken(null); // first, so the `/me` query is switched off before the cache is cleared
      setNotice(next);
      try {
        await tokenStore.clear();
      } finally {
        queryClient.clear();
      }
    },
    [queryClient],
  );

  const { refetch } = me;
  const retry = useCallback(() => {
    void refetch();
  }, [refetch]);

  const endSession = useCallback((next: SessionNotice) => clearSession(next), [clearSession]);

  const signOut = useCallback(async () => {
    // Revoke the token server-side only when it can work; a failure must never block signing out (AC-46).
    if (onlineManager.isOnline()) {
      try {
        await logout();
      } catch {
        // ignored on purpose
      }
    }
    await clearSession(null);
  }, [clearSession]);

  const signIn = useCallback(
    async (session: NewSession) => {
      await tokenStore.set(session.token);
      queryClient.setQueryData(ME_KEY, session.user); // seed the cache: no extra /me round trip
      setNotice(null);
      setToken(session.token);
    },
    [queryClient],
  );

  // The API client is plain code outside React: it calls this when a request that carried a token gets 401 (AC-13).
  useEffect(() => {
    setUnauthenticatedHandler(() => {
      void endSession('session-ended');
    });
    return () => setUnauthenticatedHandler(null);
  }, [endSession]);

  const status = deriveStatus(token, me);
  const user = typeof token === 'string' ? (me.data ?? null) : null;

  const value = useMemo<Session>(
    () => ({ status, user, notice, signIn, signOut, endSession, retry }),
    [status, user, notice, signIn, signOut, endSession, retry],
  );

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

/** Turns "token + state of the /me query" into one status. */
function deriveStatus(
  token: string | null | undefined,
  me: { data: User | undefined; error: Error | null; fetchStatus: string },
): SessionStatus {
  if (token === undefined) return 'loading';
  if (token === null) return 'guest';
  if (me.data) return me.data.email_verified ? 'verified' : 'unverified';
  // A token is held but /me gave no user. The token is kept (a real 401 is handled by the unauthenticated
  // handler instead). Server answered with 5xx or something unexpected: 'error' (the app offers a retry).
  // Unreachable server (status 0) or paused while offline: 'offline-unknown'.
  if (me.error) {
    // `instanceof` narrows the error; any non-ApiError counts as unexpected.
    const isNetwork = me.error instanceof ApiError && me.error.isNetworkError;
    const is401 = me.error instanceof ApiError && me.error.isUnauthenticated;
    return isNetwork || is401 ? 'offline-unknown' : 'error';
  }
  if (me.fetchStatus === 'paused') return 'offline-unknown';
  return 'loading';
}
