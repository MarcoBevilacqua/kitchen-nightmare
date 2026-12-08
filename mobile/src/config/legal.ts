/**
 * Links to the Terms of Service and the Privacy Policy (spec 000, R8).
 *
 * Expo inlines `process.env.EXPO_PUBLIC_*` at build time, so these values come from `mobile/.env`.
 * Each variable must be read with its full, literal name: `process.env[name]` would not be inlined.
 */
export const legalLinks = {
  termsUrl: process.env.EXPO_PUBLIC_TERMS_URL ?? '',
  privacyUrl: process.env.EXPO_PUBLIC_PRIVACY_URL ?? '',
} as const;
