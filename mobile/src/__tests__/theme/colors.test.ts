/**
 * Follow-up F1 (dark mode): `src/theme/colors.ts`. Both palettes define the same tokens and the text colours stay
 * readable (WCAG AA, 4.5:1) on the backgrounds they are drawn on.
 */
import { darkColors, lightColors, type ThemeColors } from '../../theme/colors';

/** WCAG 2.x relative luminance of a `#rrggbb` colour. */
function luminance(hex: string): number {
  const [red, green, blue] = [1, 3, 5].map((start) => {
    const channel = parseInt(hex.slice(start, start + 2), 16) / 255;
    // sRGB -> linear light
    return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

function contrast(foreground: string, background: string): number {
  const [lighter, darker] = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
  return (lighter + 0.05) / (darker + 0.05);
}

const palettes: [string, ThemeColors][] = [
  ['light', lightColors],
  ['dark', darkColors],
];

// `keyof ThemeColors` is the union of the token names, so a typo here is a compile error.
const textOnPage: (keyof ThemeColors)[] = ['text', 'secondaryText', 'placeholder', 'link', 'error'];

// Foreground/background token pairs that are always drawn together.
const pairs: [keyof ThemeColors, keyof ThemeColors][] = [
  ['onPrimary', 'primary'],
  ['onPrimary', 'destructive'],
  ['errorText', 'errorBackground'],
  ['infoText', 'infoBackground'],
  ['badgeText', 'badgeBackground'],
  ['bannerText', 'bannerBackground'],
];

describe('theme palettes', () => {
  it('define the same tokens in light and dark, all as #rrggbb', () => {
    expect(Object.keys(darkColors).sort()).toEqual(Object.keys(lightColors).sort());
    for (const [, palette] of palettes) {
      for (const value of Object.values(palette)) {
        expect(value).toMatch(/^#[0-9a-f]{6}$/);
      }
    }
  });

  it.each(palettes)('%s: text tokens have contrast >= 4.5 on background and surface', (_name, palette) => {
    for (const token of textOnPage) {
      expect(contrast(palette[token], palette.background)).toBeGreaterThanOrEqual(4.5);
      expect(contrast(palette[token], palette.surface)).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each(palettes)('%s: labels on buttons, banners and badges have contrast >= 4.5', (_name, palette) => {
    for (const [foreground, background] of pairs) {
      expect(contrast(palette[foreground], palette[background])).toBeGreaterThanOrEqual(4.5);
    }
  });
});
