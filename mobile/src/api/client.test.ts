import { ApiError, apiRequest, setUnauthenticatedHandler } from './client';
import { tokenStore } from '../auth/tokenStore';

jest.mock('../auth/tokenStore', () => ({
  tokenStore: { get: jest.fn(), set: jest.fn(), clear: jest.fn() },
}));

const fetchMock = jest.fn();
const getTokenMock = jest.mocked(tokenStore.get);

beforeEach(() => {
  getTokenMock.mockReset();
  getTokenMock.mockResolvedValue(null);
  setUnauthenticatedHandler(null);
  process.env.EXPO_PUBLIC_API_URL = 'http://api.test/';
  globalThis.fetch = fetchMock;
  fetchMock.mockReset();
});

function jsonResponse(status: number, body: unknown): Response {
  return {
    ok: status >= 200 && status < 300,
    status,
    statusText: 'status',
    json: () => Promise.resolve(body),
  } as Response;
}

describe('apiRequest', () => {
  it('calls the versioned API with JSON headers and the bearer token', async () => {
    fetchMock.mockResolvedValue(jsonResponse(200, { id: 1 }));

    const result = await apiRequest<{ id: number }>('/receipts', {
      method: 'POST',
      body: { a: 1 },
      token: 'secret',
    });

    expect(result).toEqual({ id: 1 });
    expect(fetchMock).toHaveBeenCalledWith('http://api.test/api/v1/receipts', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: 'Bearer secret',
      },
      body: '{"a":1}',
    });
  });

  it('turns a Laravel 422 response into an ApiError with field errors', async () => {
    fetchMock.mockResolvedValue(
      jsonResponse(422, { message: 'Invalid.', errors: { name: ['Required.'] } }),
    );

    const error = await apiRequest('/x').catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).isValidationError).toBe(true);
    expect((error as ApiError).errors).toEqual({ name: ['Required.'] });
  });

  it('flags 401 responses as unauthenticated', async () => {
    fetchMock.mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

    await expect(apiRequest('/me')).rejects.toMatchObject({ isUnauthenticated: true });
  });
});

async function failure(path = '/x'): Promise<ApiError> {
  const error = await apiRequest(path).catch((e: unknown) => e);
  expect(error).toBeInstanceOf(ApiError);
  return error as ApiError;
}

describe('apiRequest auth handling', () => {
  it('AC-11 sends the token held by tokenStore as a bearer token', async () => {
    getTokenMock.mockResolvedValue('stored-token');
    fetchMock.mockResolvedValue(jsonResponse(200, {}));

    await apiRequest('/me');

    const init = fetchMock.mock.calls[0][1] as { headers: Record<string, string> };
    expect(init.headers.Authorization).toBe('Bearer stored-token');
  });

  it('AC-11 sends no Authorization header when tokenStore is empty', async () => {
    fetchMock.mockResolvedValue(jsonResponse(200, {}));

    await apiRequest('/public');

    const init = fetchMock.mock.calls[0][1] as { headers: Record<string, string> };
    expect(init.headers).not.toHaveProperty('Authorization');
  });

  it('AC-11 a 401 on a request with a token calls the unauthenticated handler', async () => {
    const handler = jest.fn();
    setUnauthenticatedHandler(handler);
    getTokenMock.mockResolvedValue('stored-token');
    fetchMock.mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

    const error = await failure('/me');

    expect(error.isUnauthenticated).toBe(true);
    expect(handler).toHaveBeenCalledTimes(1);
  });

  it('AC-11 a 401 on a request with an explicit token also calls the handler', async () => {
    const handler = jest.fn();
    setUnauthenticatedHandler(handler);
    fetchMock.mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

    await apiRequest('/me', { token: 'explicit' }).catch(() => undefined);

    expect(handler).toHaveBeenCalledTimes(1);
  });

  it('AC-13 a 401 on a request without a token (login failure) does not call the handler', async () => {
    const handler = jest.fn();
    setUnauthenticatedHandler(handler);
    fetchMock.mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

    const error = await failure('/auth/login');

    expect(error.status).toBe(401);
    expect(handler).not.toHaveBeenCalled();
  });

  it('AC-13 non-401 errors on a request with a token do not call the handler', async () => {
    const handler = jest.fn();
    setUnauthenticatedHandler(handler);
    getTokenMock.mockResolvedValue('stored-token');
    fetchMock.mockResolvedValue(jsonResponse(403, { message: 'x', code: 'email_unverified' }));

    await failure('/me');

    expect(handler).not.toHaveBeenCalled();
  });
});

describe('ApiError details', () => {
  it('turns a fetch rejection into an ApiError with status 0 and isNetworkError', async () => {
    fetchMock.mockRejectedValue(new TypeError('Network request failed'));

    const error = await failure();

    expect(error.status).toBe(0);
    expect(error.isNetworkError).toBe(true);
  });

  it('does not flag server errors as network errors', async () => {
    fetchMock.mockResolvedValue(jsonResponse(500, { message: 'Boom' }));

    expect((await failure()).isNetworkError).toBe(false);
  });

  it('exposes the raw body as data', async () => {
    fetchMock.mockResolvedValue(jsonResponse(403, { message: 'x', code: 'email_unverified' }));

    expect((await failure()).data).toEqual({ message: 'x', code: 'email_unverified' });
  });

  it('AC-20 a 422 code error exposes codeStatus and attemptsLeft', async () => {
    fetchMock.mockResolvedValue(
      jsonResponse(422, {
        message: 'Il codice non e corretto.',
        errors: { code: ['Il codice non e corretto. Tentativi rimasti: 3.'] },
        code_status: 'invalid',
        attempts_left: 3,
      }),
    );

    const error = await failure();

    expect(error.isValidationError).toBe(true);
    expect(error.codeStatus).toBe('invalid');
    expect(error.attemptsLeft).toBe(3);
    expect(error.errors.code).toHaveLength(1);
  });

  it('AC-20 an exhausted code error has null attemptsLeft', async () => {
    fetchMock.mockResolvedValue(
      jsonResponse(422, {
        message: 'x',
        errors: { code: ['x'] },
        code_status: 'exhausted',
        attempts_left: null,
      }),
    );

    const error = await failure();

    expect(error.codeStatus).toBe('exhausted');
    expect(error.attemptsLeft).toBeNull();
  });

  it('AC-3 a 422 registration with email_taken exposes emailTaken', async () => {
    fetchMock.mockResolvedValue(
      jsonResponse(422, { message: 'x', errors: { email: ['taken'] }, email_taken: true }),
    );

    const error = await failure('/auth/register');

    expect(error.emailTaken).toBe(true);
    expect(error.errors.email).toEqual(['taken']);
  });

  it('AC-3 emailTaken is false for ordinary validation errors', async () => {
    fetchMock.mockResolvedValue(jsonResponse(422, { message: 'x', errors: { name: ['r'] } }));

    const error = await failure();

    expect(error.emailTaken).toBe(false);
    expect(error.codeStatus).toBeNull();
    expect(error.attemptsLeft).toBeNull();
    expect(error.retryAfter).toBeNull();
  });

  it('AC-8 a 429 exposes retryAfter in seconds', async () => {
    fetchMock.mockResolvedValue(
      jsonResponse(429, { message: 'Troppi tentativi. Riprova tra 42 secondi.', retry_after: 42 }),
    );

    const error = await failure();

    expect(error.status).toBe(429);
    expect(error.retryAfter).toBe(42);
  });

  it('exposes safe defaults when the body is not JSON', async () => {
    fetchMock.mockResolvedValue({
      ok: false,
      status: 502,
      statusText: 'Bad Gateway',
      json: () => Promise.reject(new SyntaxError('bad json')),
    } as Response);

    const error = await failure();

    expect(error.status).toBe(502);
    expect(error.message).toBe('Bad Gateway');
    expect(error.retryAfter).toBeNull();
  });
});

describe('apiRequest FormData', () => {
  it('FormData body is sent without JSON encoding or Content-Type', async () => {
    fetchMock.mockResolvedValue(jsonResponse(201, { data: {} }));
    const form = new FormData();
    form.append('file', 'x');

    await apiRequest('/receipts', { method: 'POST', body: form, token: 'secret' });

    const init = fetchMock.mock.calls[0][1] as { headers: Record<string, string>; body: unknown };
    expect(init.body).toBe(form); // the same object, not a JSON string
    expect(init.headers).not.toHaveProperty('Content-Type'); // fetch adds the multipart boundary itself
    expect(init.headers.Authorization).toBe('Bearer secret');
  });
});
