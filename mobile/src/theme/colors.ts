import { useColorScheme } from 'react-native';

/**
 * Colour tokens. Screens never write a hex value: they ask `useThemeColors()` for a token, so light and dark
 * mode stay in sync (think of it as a CSS-variables file with a `prefers-color-scheme: dark` override).
 * Text tokens keep a contrast ratio of at least 4.5:1 on `background` and `surface` (WCAG AA); the test
 * `src/__tests__/theme/colors.test.ts` checks it.
 */
export type ThemeColors = {
  /** Screen background. */
  background: string;
  /** Raised areas: headers, cards. */
  surface: string;
  /** Main text and input text. */
  text: string;
  /** Less important text (hints, details, source line). */
  secondaryText: string;
  /** Input placeholder text. */
  placeholder: string;
  /** Text buttons and links. */
  link: string;
  /** Inline field error text. */
  error: string;
  /** Input and checkbox outline. */
  border: string;
  /** Thin separators between list rows. */
  divider: string;
  /** Filled primary button (and the checked checkbox) with its label colour. */
  primary: string;
  onPrimary: string;
  primaryDisabled: string;
  /** Filled destructive button (reuses `onPrimary` for its label). */
  destructive: string;
  destructiveDisabled: string;
  /** Error banner (FormMessage). */
  errorBackground: string;
  errorBorder: string;
  errorText: string;
  /** Info banner (FormMessage). */
  infoBackground: string;
  infoBorder: string;
  infoText: string;
  /** "Il tuo prezzo" badge. */
  badgeBackground: string;
  badgeText: string;
  /** Offline banner. */
  bannerBackground: string;
  bannerText: string;
};

export const lightColors: ThemeColors = {
  background: '#f2f2f2',
  surface: '#ffffff',
  text: '#1c1c1c',
  secondaryText: '#444444',
  placeholder: '#6b6b6b',
  link: '#1a56b0',
  error: '#b3261e',
  border: '#767676',
  divider: '#dddddd',
  primary: '#1a56b0',
  onPrimary: '#ffffff',
  primaryDisabled: '#7f9cc9',
  destructive: '#b3261e',
  destructiveDisabled: '#d9908b',
  errorBackground: '#fdecea',
  errorBorder: '#b3261e',
  errorText: '#7a1712',
  infoBackground: '#e8f0fe',
  infoBorder: '#1a56b0',
  infoText: '#0f3a7d',
  badgeBackground: '#e8f0fe',
  badgeText: '#0f3a7d',
  bannerBackground: '#444444',
  bannerText: '#ffffff',
};

export const darkColors: ThemeColors = {
  background: '#121212',
  surface: '#1e1e1e',
  text: '#ececec',
  secondaryText: '#bdbdbd',
  placeholder: '#9e9e9e',
  link: '#8ab4f8',
  error: '#f2b8b5',
  border: '#8c8c8c',
  divider: '#333333',
  primary: '#1a56b0',
  onPrimary: '#ffffff',
  primaryDisabled: '#2f4670',
  destructive: '#b3261e',
  destructiveDisabled: '#6e3733',
  errorBackground: '#3b1a18',
  errorBorder: '#f2b8b5',
  errorText: '#f9dedc',
  infoBackground: '#1c2b45',
  infoBorder: '#8ab4f8',
  infoText: '#d3e3fd',
  badgeBackground: '#1c2b45',
  badgeText: '#d3e3fd',
  bannerBackground: '#3a3a3a',
  bannerText: '#ffffff',
};

/** The palette for the current appearance. `useColorScheme()` re-renders the component when the phone switches mode. */
export function useThemeColors(): ThemeColors {
  return useColorScheme() === 'dark' ? darkColors : lightColors;
}
