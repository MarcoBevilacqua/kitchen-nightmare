/**
 * Minimal typed client for the Laravel API (`/api/v1`).
 * Screens never call this directly: they use TanStack Query hooks built on top of it.
 */
import { tokenStore } from '../auth/tokenStore';
import type { CodeStatus } from './types';

/** Laravel's standard 422 body: `{ message, errors: { field: [messages] } }`. */
export type ValidationErrors = Record<string, string[]>;

/** Reads `body[key]` from an unknown value without `any`: returns `undefined` unless body is an object. */
function field(body: unknown, key: string): unknown {
  return typeof body === 'object' && body !== null ? (body as Record<string, unknown>)[key] : undefined;
}

export class ApiError extends Error {
  constructor(
    public readonly status: number, // 0 = the request never reached the server
    message: string,
    public readonly errors: ValidationErrors = {},
    public readonly body: unknown = null, // raw parsed JSON, exposed through `data`
  ) {
    super(message);
    this.name = 'ApiError';
  }

  get isValidationError(): boolean {
    return this.status === 422;
  }

  get isUnauthenticated(): boolean {
    return this.status === 401;
  }

  /** True when fetch itself failed (offline, DNS, timeout). */
  get isNetworkError(): boolean {
    return this.status === 0;
  }

  /** Raw response body, for the extra keys the API adds (`code`, ...). */
  get data(): unknown {
    return this.body;
  }

  /** 429: seconds to wait. */
  get retryAfter(): number | null {
    const value = field(this.body, 'retry_after');
    return typeof value === 'number' ? value : null;
  }

  /** 422 code error: why the code was refused. */
  get codeStatus(): CodeStatus | null {
    const value = field(this.body, 'code_status');
    return value === 'invalid' || value === 'exhausted' || value === 'expired' || value === 'rejected' ? value : null;
  }

  get attemptsLeft(): number | null {
    const value = field(this.body, 'attempts_left');
    return typeof value === 'number' ? value : null;
  }

  /** 422 on register: the email already has an account. */
  get emailTaken(): boolean {
    return field(this.body, 'email_taken') === true;
  }
}

// A module-level variable holds the handler: the client is plain code outside React,
// so the SessionProvider registers its callback here instead of the client importing React state.
let unauthenticatedHandler: (() => void) | null = null;

/** Registers what to do when a request that carried a token gets 401 (null to unregister). */
export function setUnauthenticatedHandler(handler: (() => void) | null): void {
  unauthenticatedHandler = handler;
}

/** Lets other network code that bypasses `apiRequest` (file download) end the session the same way on a 401. */
export function notifyUnauthenticated(): void {
  unauthenticatedHandler?.();
}

export type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown; // a FormData is sent as is (multipart); anything else is JSON-encoded
  token?: string | null;
};

export function apiBaseUrl(): string {
  const url = process.env.EXPO_PUBLIC_API_URL;
  if (!url) {
    throw new Error('EXPO_PUBLIC_API_URL is not set (see mobile/.env.example).');
  }
  return `${url.replace(/\/+$/, '')}/api/v1`;
}

/**
 * Calls an API endpoint and returns the parsed JSON as `T`.
 * `T` is a generic: the caller states the expected response type, e.g. `apiRequest<Receipt>('/receipts/1')`.
 */
export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body } = options;
  // `instanceof` narrows `unknown`: FormData must reach fetch untouched so it can set the multipart boundary.
  const isFormData = body instanceof FormData;
  // An explicit token wins; otherwise use the one stored on this device (may be null).
  const token = options.token ?? (await tokenStore.get());

  let response: Response;
  try {
    response = await fetch(`${apiBaseUrl()}${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined && !isFormData ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: isFormData ? body : body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch {
    // fetch only rejects when no response arrived at all.
    throw new ApiError(0, 'Network request failed');
  }

  if (response.status === 204) {
    return undefined as T;
  }

  const payload: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    // Only a 401 on a request that carried a token means "session ended"; a failed login has no token.
    if (response.status === 401 && token) {
      notifyUnauthenticated();
    }
    const message = field(payload, 'message');
    const errors = field(payload, 'errors');
    throw new ApiError(
      response.status,
      typeof message === 'string' ? message : response.statusText,
      typeof errors === 'object' && errors !== null ? (errors as ValidationErrors) : {},
      payload,
    );
  }

  return payload as T;
}
