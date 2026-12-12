/**
 * Spec 000, T25: Profile screen `src/app/(app)/profile/index.tsx` (AC-16, AC-31, AC-32, AC-33 notice, AC-46),
 * plus the home screen link to it. Rendered through the real route tree with a Verified User.
 *
 * Contract pinned here:
 *  - `src/auth/hooks.ts` exports `useUpdateName()`: a mutation calling `updateName({ name })`; on success the returned
 *    user replaces the `['me']` cache (so the session user, and the screen, show the new name).
 *  - Profile shows the user's name (text) and email (text). Italian strings, see below.
 *  - Name edit is inline: a button `strings.profile.editName` switches to edit mode: a TextField labelled
 *    `strings.fields.name` (prefilled with the current name), a SubmitButton `strings.profile.save` and a button
 *    `strings.common.cancel`. Save sends the TRIMMED name. Success leaves edit mode and shows the new name.
 *    Error `errors.name[0]` is shown as the field error (announced via TextField) and edit mode stays open.
 *    While pending the save button is disabled and busy (one request only). Cancel restores the old name, no request.
 *  - `user.pending_email` set: text `strings.profile.pendingEmail(pending_email)` and a link `strings.profile.enterCode`
 *    to `/profile/confirm-email`. Not shown when `pending_email` is null.
 *  - Navigation entries (pressable text): `strings.profile.changeEmail` -> `/change-email`,
 *    `strings.profile.changePassword` -> `/profile/change-password`, `strings.profile.deleteAccount` -> `/delete-account`.
 *  - Sign out: button `strings.profile.signOut`. Online: `logout` called, token cleared, lands on `/login`.
 *    Offline (AC-46): `logout` NOT called, token cleared, lands on `/login`; the button stays enabled offline.
 *  - Home (`src/app/(app)/index.tsx`) has a link with text `strings.profile.title` that opens `/profile`.
 *
 * Strings to add to `strings.profile` in `src/i18n/it.ts`:
 *    editName: 'Cambia nome',
 *    pendingEmail: (email: string) => `In attesa di conferma: ${email}. Inserisci il codice che ti abbiamo inviato.`,
 *    enterCode: 'Inserisci codice',
 */
import { onlineManager } from '@tanstack/react-query';
import { act, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { AccessibilityInfo } from 'react-native';

import * as authApi from '../../api/auth';
import { ApiError } from '../../api/client';
import type { User } from '../../api/types';
import { tokenStore } from '../../auth/tokenStore';
import { strings } from '../../i18n/it';

jest.mock('../../api/auth');
jest.mock('../../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));
jest.mock('expo-device', () => ({ modelName: 'Pixel 9' }));

const updateName = jest.mocked(authApi.updateName);
const logout = jest.mocked(authApi.logout);
const getMe = jest.mocked(authApi.getMe);
const tokenGet = jest.mocked(tokenStore.get);
const tokenSet = jest.mocked(tokenStore.set);
const tokenClear = jest.mocked(tokenStore.clear);

const APP_DIR = 'src/app';
const PENDING = 'nuovo@example.com';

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

function nameError(message: string): ApiError {
  return new ApiError(422, 'The given data was invalid.', { name: [message] }, {
    message: 'The given data was invalid.',
    errors: { name: [message] },
  });
}

beforeEach(() => {
  jest.resetAllMocks();
  onlineManager.setOnline(true);
  tokenGet.mockResolvedValue('stored-token');
  tokenSet.mockResolvedValue(undefined);
  tokenClear.mockResolvedValue(undefined);
  getMe.mockResolvedValue(makeUser());
  logout.mockResolvedValue(undefined);
  jest.spyOn(AccessibilityInfo, 'announceForAccessibility').mockImplementation(() => {});
});

async function openProfile(user: User = makeUser()) {
  getMe.mockResolvedValue(user);
  await renderRouter(APP_DIR, { initialUrl: '/profile' });
  await waitFor(() => expect(screen).toHavePathname('/profile'));
  await screen.findByText(user.email);
}

const editButton = () => screen.getByRole('button', { name: strings.profile.editName });
const saveButton = () => screen.getByRole('button', { name: strings.profile.save });
const cancelButton = () => screen.getByRole('button', { name: strings.common.cancel });
const signOutButton = () => screen.getByRole('button', { name: strings.profile.signOut });
const nameField = () => screen.getByLabelText(strings.fields.name);

async function startEditing() {
  await fireEvent.press(editButton());
  await screen.findByLabelText(strings.fields.name);
}

describe('AC-31 profile shows name, email and actions', () => {
  it('AC-31 shows the name and the email address and the actions', async () => {
    await openProfile();

    expect(screen.getByText('Mario Rossi')).toBeOnTheScreen();
    expect(screen.getByText('mario@example.com')).toBeOnTheScreen();
    expect(editButton()).toBeOnTheScreen();
    expect(screen.getByText(strings.profile.changeEmail)).toBeOnTheScreen();
    expect(screen.getByText(strings.profile.changePassword)).toBeOnTheScreen();
    expect(screen.getByText(strings.profile.deleteAccount)).toBeOnTheScreen();
    expect(signOutButton()).toBeEnabled();
    expect(screen.queryByLabelText(strings.fields.name)).not.toBeOnTheScreen();
  });

  it('AC-31 the change email action opens Change email', async () => {
    await openProfile();

    await fireEvent.press(screen.getByText(strings.profile.changeEmail));

    await waitFor(() => expect(screen).toHavePathname('/change-email'));
  });

  it('AC-31 the change password action opens Change password', async () => {
    await openProfile();

    await fireEvent.press(screen.getByText(strings.profile.changePassword));

    await waitFor(() => expect(screen).toHavePathname('/profile/change-password'));
  });

  it('AC-31 the delete account action opens Delete account', async () => {
    await openProfile();

    await fireEvent.press(screen.getByText(strings.profile.deleteAccount));

    await waitFor(() => expect(screen).toHavePathname('/delete-account'));
  });

  it('AC-31 the home screen links to Profile', async () => {
    getMe.mockResolvedValue(makeUser());
    await renderRouter(APP_DIR, { initialUrl: '/' });
    await waitFor(() => expect(screen).toHavePathname('/'));

    await fireEvent.press(await screen.findByText(strings.profile.title));

    await waitFor(() => expect(screen).toHavePathname('/profile'));
  });
});

describe('AC-33 pending email notice on the profile', () => {
  it('AC-33 shows the pending address and a link to confirm it', async () => {
    await openProfile(makeUser({ pending_email: PENDING }));

    expect(screen.getByText(strings.profile.pendingEmail(PENDING))).toBeOnTheScreen();
    await fireEvent.press(screen.getByText(strings.profile.enterCode));
    await waitFor(() => expect(screen).toHavePathname('/profile/confirm-email'));
  });

  it('AC-33 shows no notice when no change is pending', async () => {
    await openProfile();

    expect(screen.queryByText(strings.profile.enterCode)).not.toBeOnTheScreen();
  });
});

describe('AC-32 inline name edit', () => {
  it('AC-32 edit mode is prefilled with the current name', async () => {
    await openProfile();

    await startEditing();

    expect(nameField().props.value).toBe('Mario Rossi');
    expect(saveButton()).toBeEnabled();
    expect(cancelButton()).toBeOnTheScreen();
  });

  it('AC-32 saving sends the trimmed name, updates the cache and shows the new name', async () => {
    updateName.mockResolvedValue(makeUser({ name: 'Luigi Verdi' }));
    await openProfile();
    await startEditing();

    await fireEvent.changeText(nameField(), '  Luigi Verdi  ');
    await fireEvent.press(saveButton());

    await waitFor(() => expect(updateName).toHaveBeenCalledWith({ name: 'Luigi Verdi' }));
    expect(await screen.findByText('Luigi Verdi')).toBeOnTheScreen();
    expect(screen.queryByText('Mario Rossi')).not.toBeOnTheScreen();
    expect(screen.queryByLabelText(strings.fields.name)).not.toBeOnTheScreen();
    expect(editButton()).toBeOnTheScreen();
  });

  it('AC-32 while saving the button is disabled and busy (one request only)', async () => {
    let resolve: (user: User) => void = () => {};
    updateName.mockReturnValue(
      new Promise<User>((res) => {
        resolve = res;
      }),
    );
    await openProfile();
    await startEditing();

    await fireEvent.changeText(nameField(), 'Luigi Verdi');
    await fireEvent.press(saveButton());

    await waitFor(() => expect(saveButton()).toBeBusy());
    expect(saveButton()).toBeDisabled();
    await fireEvent.press(saveButton());
    expect(updateName).toHaveBeenCalledTimes(1);

    await act(async () => {
      resolve(makeUser({ name: 'Luigi Verdi' }));
    });
    expect(await screen.findByText('Luigi Verdi')).toBeOnTheScreen();
  });

  it('AC-32 a 422 on the name is shown on the field, announced, and the edit stays open', async () => {
    updateName.mockRejectedValue(nameError('Il nome è obbligatorio.'));
    await openProfile();
    await startEditing();

    await fireEvent.changeText(nameField(), '   ');
    await fireEvent.press(saveButton());

    expect(await screen.findByText('Il nome è obbligatorio.')).toBeOnTheScreen();
    expect(AccessibilityInfo.announceForAccessibility).toHaveBeenCalledWith('Il nome è obbligatorio.');
    expect(nameField()).toBeOnTheScreen();
    expect(saveButton()).toBeEnabled();
  });

  it('AC-32 shows a generic message on a server error', async () => {
    updateName.mockRejectedValue(new ApiError(500, 'Server Error'));
    await openProfile();
    await startEditing();

    await fireEvent.changeText(nameField(), 'Luigi Verdi');
    await fireEvent.press(saveButton());

    expect(await screen.findByText(strings.common.serverError)).toBeOnTheScreen();
    expect(nameField().props.value).toBe('Luigi Verdi');
    expect(saveButton()).toBeEnabled();
  });

  it('AC-32 a rejected name leaves the current name unchanged after cancel', async () => {
    updateName.mockRejectedValue(nameError('Il nome è troppo lungo.'));
    await openProfile();
    await startEditing();
    await fireEvent.changeText(nameField(), 'x'.repeat(256));
    await fireEvent.press(saveButton());
    await screen.findByText('Il nome è troppo lungo.');

    await fireEvent.press(cancelButton());

    expect(screen.getByText('Mario Rossi')).toBeOnTheScreen();
    expect(screen.queryByText('Il nome è troppo lungo.')).not.toBeOnTheScreen();
    expect(screen.queryByLabelText(strings.fields.name)).not.toBeOnTheScreen();
  });

  it('AC-32 cancel restores the name without a request, and editing again starts from the saved name', async () => {
    await openProfile();
    await startEditing();
    await fireEvent.changeText(nameField(), 'Altro Nome');

    await fireEvent.press(cancelButton());

    expect(updateName).not.toHaveBeenCalled();
    expect(screen.getByText('Mario Rossi')).toBeOnTheScreen();
    expect(screen.queryByText('Altro Nome')).not.toBeOnTheScreen();
    await startEditing();
    expect(nameField().props.value).toBe('Mario Rossi');
  });
});

describe('AC-16 sign out', () => {
  it('AC-16 calls logout, forgets the token and shows Login', async () => {
    await openProfile();

    await fireEvent.press(signOutButton());

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(logout).toHaveBeenCalledTimes(1);
    expect(tokenClear).toHaveBeenCalled();
  });
});

describe('AC-46 sign out while offline', () => {
  it('AC-46 does not call logout, forgets the token and shows Login', async () => {
    await openProfile();
    await act(async () => {
      onlineManager.setOnline(false);
    });

    expect(signOutButton()).toBeEnabled();
    await fireEvent.press(signOutButton());

    await waitFor(() => expect(screen).toHavePathname('/login'));
    expect(logout).not.toHaveBeenCalled();
    expect(tokenClear).toHaveBeenCalled();
  });
});
