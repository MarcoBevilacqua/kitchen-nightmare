/** Spec 002, M1: local pre-checks before upload (server stays authoritative). AC-2, AC-3. */
import { MAX_FILE_BYTES, checkPickedFile } from '../../receipts/limits';

const ok = { uri: 'file:///a.jpg', name: 'a.jpg', mimeType: 'image/jpeg', size: 1000 };

describe('checkPickedFile', () => {
  it('accepts a supported small file', () => {
    expect(checkPickedFile(ok)).toBeNull();
    expect(checkPickedFile({ ...ok, mimeType: 'application/pdf' })).toBeNull();
  });

  it('AC-2 refuses HEIC and HEIF in the MVP (spec 002, 2026-12-14)', () => {
    for (const mimeType of ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence']) {
      expect(checkPickedFile({ ...ok, mimeType })).toBe('Formato non supportato. Formati accettati: JPG, PNG, WebP, PDF.');
    }
  });

  it('AC-2 refuses an unsupported format with the server text', () => {
    expect(checkPickedFile({ ...ok, mimeType: 'image/gif' })).toBe(
      'Formato non supportato. Formati accettati: JPG, PNG, WebP, PDF.',
    );
  });

  it('AC-3 refuses a file over 5 MB with the server text', () => {
    expect(MAX_FILE_BYTES).toBe(5 * 1024 * 1024);
    expect(checkPickedFile({ ...ok, size: MAX_FILE_BYTES + 1 })).toBe('Il file supera il limite di 5 MB.');
    expect(checkPickedFile({ ...ok, size: MAX_FILE_BYTES })).toBeNull();
  });
});
