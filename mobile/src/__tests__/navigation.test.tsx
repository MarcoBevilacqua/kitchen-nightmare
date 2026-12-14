/**
 * Spec 000, T17: route guards, using the real route tree in `src/app` (expo-router `renderRouter`).
 * Pathnames are asserted, not screen text, because route groups like (auth) and (app) are not part of the URL
 * and the placeholder screens will be replaced by later tasks.
 * Expected URLs: home `/`, Login `/login`, Verify email `/verify-email`.
 */
import { onlineManager } from '@tanstack/react-query';
import { act, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { router } from 'expo-router';

import * as authApi from '../api/auth';
import { ApiError, setUnauthenticatedHandler } from '../api/client';
import type { User } from '../api/types';
import { tokenStore } from '../auth/tokenStore';
import { strings } from '../i18n/it';

jest.mock('../api/auth');
jest.mock('../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));
jest.mock('../api/client', () => ({
  ...jest.requireActual('../api/client'),
  setUnauthenticatedHandler: jest.fn(),
}));

const getMe = jest.mocked(authApi.getMe);
const tokenGet = jest.mocked(tokenStore.get);
const tokenClear = jest.mocked(tokenStore.clear);
const tokenSet = jest.mocked(tokenStore.set);
const login = jest.mocked(authApi.login);
const registerHandler = jest.mocked(setUnauthenticatedHandler);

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

const unverifiedUser = () => makeUser({ email_verified: false, email_verified_at: null });

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue(null);
  tokenClear.mockResolvedValue(undefined);
  tokenSet.mockResolvedValue(undefined);
});

describe('Guest', () => {
  it('AC-15 a Guest who opens the app lands on the Login screen', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/' });

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(getMe).not.toHaveBeenCalled();
  });

  it('AC-1 a Guest opening /reference-prices lands on Login', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/reference-prices' });

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(getMe).not.toHaveBeenCalled();
  });

  it('AC-6 (spec 002) a Guest opening /receipts lands on Login', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/receipts' });

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(getMe).not.toHaveBeenCalled();
  });

  it('AC-15 a Guest cannot reach the verify-email screen', async () => {
    await renderRouter(APP_DIR, { initialUrl: '/verify-email' });

    await waitFor(() => expect(screen).toHavePathname('/login'));
  });
});

describe('stored Session', () => {
  it('AC-12 a stored valid token opens home without asking for credentials', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());

    await renderRouter(APP_DIR, { initialUrl: '/' });

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(getMe).toHaveBeenCalled();
  });

  it('AC-12 a stored valid token of an Unverified User opens Verify email', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(unverifiedUser());

    await renderRouter(APP_DIR, { initialUrl: '/' });

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
  });

  it('AC-12 with a token but no connection at start-up the app shell opens and the token is kept', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockRejectedValue(new ApiError(0, 'Network request failed'));

    await renderRouter(APP_DIR, { initialUrl: '/' });

    await waitFor(() => expect(getMe).toHaveBeenCalled());
    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(tokenClear).not.toHaveBeenCalled();
  });

  it('AC-12 a start-up server error offers a retry', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockRejectedValue(new ApiError(500, 'Server Error'));

    await renderRouter(APP_DIR, { initialUrl: '/' });

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    const retryButton = screen.getByRole('button', { name: strings.common.retry });
    expect(retryButton).toBeEnabled();
    expect(tokenClear).not.toHaveBeenCalled();
    expect(screen).not.toHavePathname('/login');

    getMe.mockReset();
    getMe.mockResolvedValue(makeUser());
    await fireEvent.press(retryButton);

    await waitFor(() => expect(screen).toHavePathname('/'));
    await waitFor(() => expect(screen.queryByText(strings.common.serverError)).not.toBeOnTheScreen());
    expect(screen.queryByRole('button', { name: strings.common.retry })).not.toBeOnTheScreen();
    expect(getMe).toHaveBeenCalled();
    expect(tokenClear).not.toHaveBeenCalled();
  });
});

describe('Unverified User', () => {
  it('AC-23 cannot reach the app screens: navigating home sends them back to Verify email', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(unverifiedUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/verify-email'));

    await act(async () => {
      router.navigate('/');
    });

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
  });

  it('AC-24 can open Change email and Delete account from the unverified state', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(unverifiedUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/verify-email'));

    await act(async () => {
      router.navigate('/change-email');
    });
    await waitFor(() => expect(screen).toHavePathname('/change-email'));

    await act(async () => {
      router.navigate('/delete-account');
    });
    await waitFor(() => expect(screen).toHavePathname('/delete-account'));
  });
});

describe('Verified User', () => {
  it('AC-23 a Verified User cannot open the verify-email screen', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(getMe).toHaveBeenCalled());
    await waitFor(() => expect(screen).toHavePathname('/'));

    await act(async () => {
      router.navigate('/verify-email');
    });

    await waitFor(() => expect(screen).toHavePathname('/'));
  });
});

describe('ended Session', () => {
  it('AC-13 a 401 while signed in returns to Login and forgets the token', async () => {
    tokenGet.mockResolvedValue('stored-token');
    getMe.mockResolvedValue(makeUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/'));

    const handler = registerHandler.mock.calls.map(([fn]) => fn).filter((fn) => fn !== null).at(-1);
    expect(handler).toBeDefined();
    await act(async () => {
      handler?.();
    });

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(tokenClear).toHaveBeenCalled();
  });
});

describe('sign-in', () => {
  async function signInWith(user: User) {
    login.mockResolvedValue({ token: 'new-token', expires_at: '2027-01-01T00:00:00Z', user });
    await renderRouter(APP_DIR, { initialUrl: '/login' });
    await waitFor(() => expect(screen).toHavePathname('/login'));
    await fireEvent.changeText(screen.getByLabelText(strings.fields.email), 'mario@example.com');
    await fireEvent.changeText(screen.getByLabelText(strings.fields.password), 'correct-password');
    await fireEvent.press(screen.getByRole('button', { name: strings.login.submit }));
  }

  it('AC-6 a Verified User signs in with email, password and device name and lands on home', async () => {
    await signInWith(makeUser());

    await waitFor(() => expect(screen).toHavePathname('/'));
    expect(login).toHaveBeenCalledWith({
      email: 'mario@example.com',
      password: 'correct-password',
      device_name: 'Pixel 9',
    });
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });

  it('AC-6 an Unverified User signs in and lands on Verify email', async () => {
    await signInWith(unverifiedUser());

    await waitFor(() => expect(screen).toHavePathname('/verify-email'));
    expect(tokenSet).toHaveBeenCalledWith('new-token');
  });
});
