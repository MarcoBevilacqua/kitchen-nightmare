/**
 * Minimal typed client for the Laravel API (`/api/v1`).
 * Screens never call this directly: they use TanStack Query hooks built on top of it.
 */

/** Laravel's standard 422 body: `{ message, errors: { field: [messages] } }`. */
export type ValidationErrors = Record<string, string[]>;

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: ValidationErrors = {},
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
}

export type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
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
  const { method = 'GET', body, token } = options;

  const response = await fetch(`${apiBaseUrl()}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  if (response.status === 204) {
    return undefined as T;
  }

  const payload: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    const data = (payload ?? {}) as { message?: string; errors?: ValidationErrors };
    throw new ApiError(response.status, data.message ?? response.statusText, data.errors ?? {});
  }

  return payload as T;
}
