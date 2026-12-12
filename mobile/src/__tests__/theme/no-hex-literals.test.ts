/**
 * Follow-up F1 (dark mode): colours come from `src/theme/` tokens. A hard-coded colour in a screen or component
 * looks fine in light mode and breaks in dark mode, so this scan fails on any colour literal outside `src/theme/`.
 */
// The project has no @types/node (no new dependencies), so the few Node APIs used here are typed by hand.
declare const __dirname: string;
/* eslint-disable @typescript-eslint/no-require-imports */
const { readdirSync, readFileSync, statSync } = require('fs') as {
  readdirSync: (path: string) => string[];
  readFileSync: (path: string, encoding: 'utf8') => string;
  statSync: (path: string) => { isDirectory: () => boolean };
};
const { join } = require('path') as { join: (...parts: string[]) => string };
/* eslint-enable @typescript-eslint/no-require-imports */

const SRC = join(__dirname, '..', '..');

function sourceFiles(directory: string): string[] {
  return readdirSync(directory).flatMap((name) => {
    const path = join(directory, name);
    if (statSync(path).isDirectory()) {
      return sourceFiles(path);
    }
    return /\.tsx?$/.test(name) ? [path] : [];
  });
}

const hexColour = /#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/;
const functionColour = /\b(?:rgb|rgba|hsl|hsla)\(/;
// A colour prop set to a CSS name such as color: "white". String.raw keeps the backslashes of the pattern.
const namedColour = new RegExp(
  String.raw`[cC]olor["']?\s*[:=]\s*\{?\s*["'](white|black|gray|grey|red|blue|green)["']`,
);

describe('no hard-coded colours', () => {
  const files = [...sourceFiles(join(SRC, 'app')), ...sourceFiles(join(SRC, 'components'))];

  it('scans the screens and components', () => {
    expect(files.length).toBeGreaterThan(20);
  });

  it.each(files.map((file) => [file.slice(SRC.length + 1).replaceAll(String.fromCharCode(92), '/'), file]))(
    '%s uses theme tokens only',
    (_label, file) => {
      const offending = readFileSync(file, 'utf8')
        .split('\n')
        .filter((line) => hexColour.test(line) || functionColour.test(line) || namedColour.test(line));
      expect(offending).toEqual([]);
    },
  );
});
