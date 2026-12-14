import { ApiError } from '../api/client';

/** 403 `{ code: "receipt_consent_required" }`: the consent is missing or was given for another provider. */
export function isConsentRequired(error: unknown): boolean {
  if (!(error instanceof ApiError) || error.status !== 403) {
    return false;
  }
  const body = error.data;
  // `data` is `unknown`: narrow it to an object before reading `code`.
  return typeof body === 'object' && body !== null && (body as Record<string, unknown>).code === 'receipt_consent_required';
}
