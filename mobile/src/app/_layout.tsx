import { QueryClientProvider } from '@tanstack/react-query';
import { DefaultTheme, SplashScreen, Stack, type Theme, ThemeProvider } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { createQueryClient } from '../api/queryClient';
import { SessionProvider, useSession } from '../auth/SessionProvider';
import { SplashScreenController } from '../auth/SplashScreenController';
import { OfflineBanner } from '../components/OfflineBanner';
import { strings } from '../i18n/it';
import { setupOnlineManager } from '../network/online';
import { darkColors, useThemeColors } from '../theme/colors';

// Keep the native splash screen up until SplashScreenController hides it.
void SplashScreen.preventAutoHideAsync();

// Module level (not an effect): runs exactly once per app launch, before any screen renders, so the first
// network state is already on its way. An effect would re-run on remounts and in React strict mode.
setupOnlineManager();

/**
 * Root layout: theme, TanStack Query client (server-state cache) and the session.
 */
export default function RootLayout() {
  const colors = useThemeColors();
  // The navigation theme (headers, screen background) is built from our palette so it never disagrees with the screens.
  const navigationTheme: Theme = {
    dark: colors === darkColors,
    colors: {
      primary: colors.link,
      background: colors.background,
      card: colors.surface,
      text: colors.text,
      border: colors.divider,
      notification: colors.error,
    },
    fonts: DefaultTheme.fonts,
  };
  // One QueryClient for the whole app launch: it owns the cache, so a second instance would mean two caches.
  // useState with an initializer creates it once and keeps it across re-renders.
  const [queryClient] = useState(createQueryClient);

  return (
    <QueryClientProvider client={queryClient}>
      <SessionProvider>
        <SplashScreenController />
        <ThemeProvider value={navigationTheme}>
          {/* SafeAreaView keeps the banner below the status bar/notch; the navigator fills the rest. */}
          <SafeAreaView edges={['top']} style={[styles.root, { backgroundColor: colors.background }]}>
            <OfflineBanner />
            <View style={styles.root}>
              <RootNavigator />
            </View>
          </SafeAreaView>
        </ThemeProvider>
      </SessionProvider>
    </QueryClientProvider>
  );
}

/**
 * `Stack.Protected` registers its screens only while `guard` is true. When the session status changes the
 * router drops the screens that just became unavailable and redirects (e.g. to /login after sign-out),
 * so no screen calls `router.replace` for auth. While `loading` every guard is false: the splash covers it.
 */
function RootNavigator() {
  const colors = useThemeColors();
  const { status, retry } = useSession();
  // The splash screen covers the app while the stored token is checked: mount no navigator before the answer is
  // known, otherwise the router would redirect using a status that is about to change.
  const isLoading = status === 'loading';
  const isGuest = status === 'guest';
  const isUnverified = status === 'unverified';
  const isVerified = status === 'verified';
  // offline-unknown: a token is held but /me is unreachable, so the app shell opens (no data).
  const showsApp = isVerified || status === 'offline-unknown';

  // `redirectTo` says where to send someone who opens a screen their status does not allow. Without it the router
  // picks the first accessible screen, which for an Unverified User would be Change email.
  const appRedirect = isUnverified ? '/verify-email' : '/login';

  if (isLoading) {
    return null;
  }

  // Token held but /me failed on the server: show a retry instead of the navigator.
  if (status === 'error') {
    return (
      <View style={styles.errorScreen}>
        <Text style={[styles.errorText, { color: colors.text }]}>{strings.common.serverError}</Text>
        <Pressable accessibilityRole="button" onPress={retry} style={[styles.retryButton, { backgroundColor: colors.primary }]}>
          <Text style={[styles.retryText, { color: colors.onPrimary }]}>{strings.common.retry}</Text>
        </Pressable>
      </View>
    );
  }

  return (
    <Stack screenOptions={{ headerShown: false }}>
      {/* redirectTo: after a sign-in this group disappears while Login is open; without it the router would pick
          the first accessible screen (Change email) instead of Verify email or home. */}
      <Stack.Protected guard={isGuest} redirectTo={isUnverified ? '/verify-email' : '/'}>
        <Stack.Screen name="(auth)" />
      </Stack.Protected>
      <Stack.Protected guard={isUnverified}>
        <Stack.Screen name="verify-email" />
      </Stack.Protected>
      <Stack.Protected guard={showsApp} redirectTo={appRedirect}>
        <Stack.Screen name="(app)" />
      </Stack.Protected>
      <Stack.Protected guard={isUnverified || isVerified}>
        <Stack.Screen name="change-email" />
        <Stack.Screen name="delete-account" />
      </Stack.Protected>
    </Stack>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  errorScreen: { alignItems: 'center', flex: 1, gap: 16, justifyContent: 'center', padding: 24 },
  errorText: { fontSize: 16, textAlign: 'center' },
  retryButton: {
    alignItems: 'center',
    borderRadius: 8,
    justifyContent: 'center',
    minHeight: 48,
    paddingHorizontal: 24,
  },
  retryText: { fontSize: 16, fontWeight: '700' },
});
