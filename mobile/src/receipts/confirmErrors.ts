/** Reads the confirm 422 (AC-31, AC-32): keys look like `lines.{lineId}.description`. */
import { ApiError } from '../api/client';

/** Messages per line id. `error` is `unknown` because a `catch` can receive anything. */
export function lineErrors(error: unknown): Record<string, string[]> {
  const result: Record<string, string[]> = {};
  if (!(error instanceof ApiError) || !error.isValidationError) {
    return result;
  }
  for (const [key, messages] of Object.entries(error.errors)) {
    const match = /^lines\.([^.]+)\./.exec(key);
    const lineId = match?.[1];
    if (lineId !== undefined) {
      result[lineId] = [...(result[lineId] ?? []), ...messages];
    }
  }
  return result;
}
