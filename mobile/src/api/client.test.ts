import { ApiError, apiRequest } from './client';

const fetchMock = jest.fn();

beforeEach(() => {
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
