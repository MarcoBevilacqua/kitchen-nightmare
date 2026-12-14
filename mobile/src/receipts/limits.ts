/** Local pre-checks before an upload. The server stays authoritative (same texts as its 422 messages). */
import type { PickedFile } from '../api/types';
import { strings } from '../i18n/it';

export const MAX_FILE_BYTES = 5 * 1024 * 1024;

export const ACCEPTED_MIME_TYPES: readonly string[] = [
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/heic',
  'image/heif',
  'image/heic-sequence', // the server normalises both sequence types (plan S6)
  'image/heif-sequence',
  'application/pdf',
];

/** The error text for a file we would not even send, or `null` when it looks fine. */
export function checkPickedFile(file: PickedFile): string | null {
  if (!ACCEPTED_MIME_TYPES.includes(file.mimeType.toLowerCase())) {
    return strings.receipts.unsupportedFormat;
  }
  if (file.size > MAX_FILE_BYTES) {
    return strings.receipts.fileTooLarge;
  }
  return null;
}
