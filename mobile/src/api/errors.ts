import { strings } from '../i18n/it';
import { ApiError } from './client';

/**
 * Text for the failures every form treats the same way, or `null` when the screen handles the error itself.
 * - no answer from the server (status 0): the network text;
 * - 5xx or anything that is not an `ApiError`: the generic server text;
 * - 422 (field errors) and 429 (throttle) are left to the screen; so are other 4xx.
 * `error` is `unknown` on purpose: a `catch` can receive any value, so we narrow it with `instanceof`.
 */
export function formErrorMessage(error: unknown): string | null {
  if (error === null || error === undefined) {
    return null;
  }
  if (!(error instanceof ApiError)) {
    return strings.common.serverError;
  }
  if (error.isNetworkError) {
    return strings.common.networkError;
  }
  return error.status >= 500 ? strings.common.serverError : null;
}
