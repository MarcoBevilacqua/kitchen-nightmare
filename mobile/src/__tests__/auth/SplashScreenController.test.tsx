/** Spec 000, T17 (AC-12): the splash screen stays up until the session state is resolved. */
import { render } from '@testing-library/react-native';
import { SplashScreen } from 'expo-router';

import { useSession } from '../../auth/SessionProvider';
import { SplashScreenController } from '../../auth/SplashScreenController';

jest.mock('expo-router', () => ({
  ...jest.requireActual('expo-router'),
  SplashScreen: { preventAutoHideAsync: jest.fn(), hide: jest.fn() },
}));
jest.mock('../../auth/SessionProvider');

const mockedUseSession = jest.mocked(useSession);

function sessionWith(status: ReturnType<typeof useSession>['status']): ReturnType<typeof useSession> {
  return {
    status,
    user: null,
    notice: null,
    signIn: jest.fn(),
    signOut: jest.fn(),
    endSession: jest.fn(),
    retry: jest.fn(),
  };
}

beforeEach(() => jest.clearAllMocks());

describe('SplashScreenController', () => {
  it('AC-12 keeps the splash screen visible while the status is loading', async () => {
    mockedUseSession.mockReturnValue(sessionWith('loading'));
    await render(<SplashScreenController />);
    expect(SplashScreen.hide).not.toHaveBeenCalled();
  });

  it.each(['guest', 'unverified', 'verified', 'offline-unknown'] as const)(
    'AC-12 hides the splash screen once the status is %s',
    async (status) => {
      mockedUseSession.mockReturnValue(sessionWith(status));
      await render(<SplashScreenController />);
      expect(SplashScreen.hide).toHaveBeenCalled();
    },
  );
});
