/**
 * Spec 000, T20: Login screen `src/app/(auth)/login.tsx` and `useLogin` (AC-7, AC-8, AC-13, AC-15; AC-6 lives in
 * navigation.test.tsx because it needs the route guards).
 * Rendered through the real route tree (`renderRouter`), with `src/api/auth` and the token store mocked.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useLogin()`: a TanStack `useMutation` taking `{ email, password }`. It calls
 *    `login({ email, password, device_name })` (device_name = `Device.modelName ?? 'mobile'`, from `expo-device`)
 *    and, on success, `signIn(session)` from `useSession()`.
 *  - The screen: TextField labelled `strings.fields.email`, PasswordField (purpose 'current') labelled
 *    `strings.fields.password`, SubmitButton `strings.login.submit`, links `strings.login.createAccount` (/register)
 *    and `strings.login.forgotPassword` (/forgot-password).
 *  - 422 -> `strings.login.invalidCredentials` (must be changed to 'Email o password non corretti.', plan §5)
 *    shown once, as the email field error (announced).
 *  - 429 -> `strings.throttle.tryAgainIn(retryAfter)` as a FormMessage, button disabled until the countdown ends.
 *  - Notices `strings.notices.sessionEnded` / `accountDeleted` shown on Login (SessionProvider `notice`).
 */
import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, renderHook, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';
import type { ReactNode } from 'react';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { NewSession, User } from '../../api/types';
import { SessionProvider, type Session } from '../../auth/SessionProvider';
import { useLogin } from '../../auth/hooks';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));

let mockModelName: string | null = 'Pixel 9';
jest.mock('expo-device', () => ({
  get modelName() {
    return mockModelName;
  },
}));

// Capture the live session so a test can end it (the real triggers are a 401 or the delete-account screen).
const mockSession: { current: Session | null } = { current: null };
jest.mock('../../auth/SessionProvider', () => {
  const actual = jest.requireActual<typeof import('../../auth/SessionProvider')>('../../auth/SessionProvider');
  return {
    ...actual,
    useSession: () => {
      const session = actual.useSession();
      mockSession.current = session;
      return session;
    },
  };
});

const login = jest.mocked(authApi.login);
const getMe = jest.mocked(authApi.getMe);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

const APP_DIR = 'src/app';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Mario',
    email: 'mario@example.com',
    email_verified: true,
    email_verified_at: '2026-01-01T00:00:00Z',
    pending_email: null,
    province: null,
    created_at: '2026-01-01T00:00:00Z',
    ...overrides,
  };
}

const newSession = (): NewSession => ({ token: 'new-token', expires_at: '2027-01-01T00:00:00Z', user: makeUser() });

beforeEach(() => {
  jest.resetAllMocks();
  mockModelName = 'Pixel 9';
  mockSession.current = null;
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openLogin() {
  await renderRouter(APP_DIR, { initialUrl: '/login' });
  await waitFor(() => expect(screen).toHavePathname('/login'));
}

async function fillAndSubmit(email = 'mario@example.com', password = 'wrong-password') {
  await fireEvent.changeText(screen.getByLabelText(strings.fields.email), email);
  await fireEvent.changeText(screen.getByLabelText(strings.fields.password), password);
  await fireEvent.press(screen.getByRole('button', { name: strings.login.submit }));
}

describe('AC-15 Login screen actions', () => {
  it('AC-15 shows Sign in, Create account and Forgot password actions', async () => {
    await openLogin();

    expect(screen.getByRole('button', { name: strings.login.submit })).toBeEnabled();
    expect(screen.getByRole('link', { name: strings.login.createAccount })).toBeOnTheScreen();
    expect(screen.getByRole('link', { name: strings.login.forgotPassword })).toBeOnTheScreen();
  });

  it('AC-15 Create account opens the register screen', async () => {
    await openLogin();

    await fireEvent.press(screen.getByRole('link', { name: strings.login.createAccount }));

    await waitFor(() => expect(screen).toHavePathname('/register'));
  });

  it('AC-15 Forgot password opens the forgot-password screen', async () => {
    await openLogin();

    await fireEvent.press(screen.getByRole('link', { name: strings.login.forgotPassword }));

    await waitFor(() => expect(screen).toHavePathname('/forgot-password'));
  });

  it('AC-15 the email field asks for email autofill and the password field for the saved password', async () => {
    await openLogin();

    const email = screen.getByLabelText(strings.fields.email);
    expect(email.props.keyboardType).toBe('email-address');
    expect(email.props.autoCapitalize).toBe('none');
    expect(email.props.autoComplete).toBe('email');
    expect(email.props.textContentType).toBe('emailAddress');
    const password = screen.getByLabelText(strings.fields.password);
    expect(password.props.secureTextEntry).toBe(true);
    expect(password.props.autoComplete).toBe('current-password');
  });
});

describe('AC-7 wrong credentials', () => {
  it('AC-7 a 422 shows the one generic message once, on the email field, and announces it', async () => {
    login.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', { email: ['Email o password non corretti.'] }),
    );
    await openLogin();

    await fillAndSubmit();

    expect(await screen.findByText(strings.login.invalidCredentials)).toBeOnTheScreen();
    expect(strings.login.invalidCredentials).toMatch(/Email o password non corretti/);
    expect(screen.getAllByText(strings.login.invalidCredentials)).toHaveLength(1);
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith(strings.login.invalidCredentials);
  });

  it('AC-7 a refused attempt starts no Session: nothing is stored and the user stays on Login', async () => {
    login.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', { email: ['Email o password non corretti.'] }),
    );
    await openLogin();

    await fillAndSubmit();

    await screen.findByText(strings.login.invalidCredentials);
    expect(tokenSet).not.toHaveBeenCalled();
    expect(screen).toHavePathname('/login');
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeEnabled();
  });

  it('AC-7 the password the user typed is kept so a typo can be fixed', async () => {
    login.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', { email: ['Email o password non corretti.'] }),
    );
    await openLogin();

    await fillAndSubmit('mario@example.com', 'wrong-password');

    await screen.findByText(strings.login.invalidCredentials);
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('mario@example.com');
    expect(screen.getByLabelText(strings.fields.password).props.value).toBe('wrong-password');
  });

  it('AC-7 an unreachable server shows the network message, not the credentials message', async () => {
    login.mockRejectedValue(new ApiError(0, 'Network request failed'));
    await openLogin();

    await fillAndSubmit();

    expect(await screen.findByText(strings.common.networkError)).toBeOnTheScreen();
    expect(screen.queryByText(strings.login.invalidCredentials)).not.toBeOnTheScreen();
  });

  it('AC-7 shows a generic message on a server error', async () => {
    login.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openLogin();

    await fillAndSubmit('mario@example.com', 'some-password');

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(screen.queryByText(strings.login.invalidCredentials)).not.toBeOnTheScreen();
    expect(screen.getByLabelText(strings.fields.email).props.value).toBe('mario@example.com');
    expect(screen.getByLabelText(strings.fields.password).props.value).toBe('some-password');
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeEnabled();
  });
});

describe('AC-8 throttled sign-in', () => {
  it('AC-8 a 429 shows how many seconds to wait and disables the button', async () => {
    login.mockRejectedValue(new ApiError(429, 'Too Many Requests', {}, { retry_after: 30 }));
    await openLogin();

    await fillAndSubmit();

    expect(await screen.findByText(strings.throttle.tryAgainIn(30))).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeDisabled();
    expect(screen.queryByText(strings.login.invalidCredentials)).not.toBeOnTheScreen();
  });
});

describe('AC-8 throttled sign-in countdown with fake timers', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });
  afterEach(() => {
    jest.useRealTimers();
  });

  it('AC-8 the wait counts down and the button works again when it elapses', async () => {
    login.mockRejectedValueOnce(new ApiError(429, 'Too Many Requests', {}, { retry_after: 2 }));
    await openLogin();

    await fillAndSubmit();
    await screen.findByText(strings.throttle.tryAgainIn(2));

    await act(async () => {
      jest.advanceTimersByTime(1000);
    });
    expect(screen.getByText(strings.throttle.tryAgainIn(1))).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeDisabled();

    await act(async () => {
      jest.advanceTimersByTime(1000);
    });
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeEnabled();
    expect(screen.queryByText(strings.throttle.tryAgainIn(1))).not.toBeOnTheScreen();
  });
});

describe('submit state', () => {
  it('UX while the request is pending the button is disabled and busy (no double submission)', async () => {
    let reject: (error: Error) => void = () => {};
    login.mockReturnValue(
      new Promise<NewSession>((_resolve, rej) => {
        reject = rej;
      }),
    );
    await openLogin();

    await fillAndSubmit();

    await waitFor(() => expect(screen.getByRole('button', { name: strings.login.submit })).toBeBusy());
    expect(screen.getByRole('button', { name: strings.login.submit })).toBeDisabled();
    await fireEvent.press(screen.getByRole('button', { name: strings.login.submit }));
    expect(login).toHaveBeenCalledTimes(1);

    await act(async () => {
      reject(new ApiError(422, 'invalid', { email: ['x'] }));
    });
    await waitFor(() => expect(screen.getByRole('button', { name: strings.login.submit })).toBeEnabled());
    expect(screen.getByRole('button', { name: strings.login.submit })).not.toBeBusy();
  });
});

describe('AC-13 notices on the Login screen', () => {
  it('AC-13 a fresh Guest sees no notice', async () => {
    await openLogin();

    expect(screen.queryByText(strings.notices.sessionEnded)).not.toBeOnTheScreen();
    expect(screen.queryByText(strings.notices.accountDeleted)).not.toBeOnTheScreen();
  });

  it.each([
    ['session-ended', strings.notices.sessionEnded],
    ['account-deleted', strings.notices.accountDeleted],
  ] as const)('AC-13 notice %s is shown on Login after the Session ends', async (notice, text) => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/'));

    await act(async () => {
      await mockSession.current?.endSession(notice);
    });

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(await screen.findByText(text)).toBeOnTheScreen();
  });

  it('AC-13 the notice disappears after the next successful sign-in', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/'));
    await act(async () => {
      await mockSession.current?.endSession('session-ended');
    });
    await screen.findByText(strings.notices.sessionEnded);
    login.mockResolvedValue(newSession());

    await fillAndSubmit('mario@example.com', 'correct-password');

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(mockSession.current?.notice).toBeNull();
  });
});

describe('useLogin', () => {
  function wrapper({ children }: { children: ReactNode }) {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    return (
      <QueryClientProvider client={client}>
        <SessionProvider>{children}</SessionProvider>
      </QueryClientProvider>
    );
  }

  it('AC-6 mutate calls login with email, password and the device model, then stores the session', async () => {
    login.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useLogin(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'mario@example.com', password: 'secret-pass' });
    });

    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(login).toHaveBeenCalledWith({
      email: 'mario@example.com',
      password: 'secret-pass',
      device_name: 'Pixel 9',
    });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-6 the device name falls back to "mobile" when the model is unknown', async () => {
    mockModelName = null;
    login.mockResolvedValue(newSession());
    const { result } = await renderHook(() => useLogin(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'mario@example.com', password: 'secret-pass' });
    });

    await waitFor(() => expect(login).toHaveBeenCalledWith(expect.objectContaining({ device_name: 'mobile' })));
  });

  it('AC-7 a refused login surfaces the ApiError and stores nothing', async () => {
    const error = new ApiError(422, 'invalid', { email: ['Email o password non corretti.'] });
    login.mockRejectedValue(error);
    const { result } = await renderHook(() => useLogin(), { wrapper });

    await act(async () => {
      result.current.mutate({ email: 'mario@example.com', password: 'nope' });
    });

    await waitFor(() => expect(result.current.error).toBe(error));
    expect(tokenSet).not.toHaveBeenCalled();
  });
});
