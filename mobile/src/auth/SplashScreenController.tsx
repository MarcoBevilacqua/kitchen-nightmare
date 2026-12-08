import { SplashScreen } from 'expo-router';
import { useEffect } from 'react';

import { useSession } from './SessionProvider';

/**
 * Keeps the native splash screen up until the session state is known, then hides it.
 * (`SplashScreen.preventAutoHideAsync()` is called once in the root layout.)
 * useEffect is for side effects: hiding the splash is not part of rendering, so it runs after render
 * and again only when `status` changes.
 */
export function SplashScreenController() {
  const { status } = useSession();

  useEffect(() => {
    if (status !== 'loading') {
      SplashScreen.hide();
    }
  }, [status]);

  return null; // renders nothing
}
