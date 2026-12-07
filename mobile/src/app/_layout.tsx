import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { DarkTheme, DefaultTheme, Stack, ThemeProvider } from 'expo-router';
import { useState } from 'react';
import { useColorScheme } from 'react-native';

/**
 * Root layout: wraps every screen with the theme and the TanStack Query client
 * (server-state cache, comparable to a per-session cache of API responses).
 */
export default function RootLayout() {
  const colorScheme = useColorScheme();
  // useState with an initializer creates the client once per app launch, not on every render.
  const [queryClient] = useState(() => new QueryClient());

  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider value={colorScheme === 'dark' ? DarkTheme : DefaultTheme}>
        <Stack />
      </ThemeProvider>
    </QueryClientProvider>
  );
}
