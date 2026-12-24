import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { getCurrentUser } from '../requests';

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('dummyjson auth requests', () => {
  let fetchMock: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('getCurrentUser GETs /auth/me without adding a token itself', async () => {
    const user = {
      id: 1,
      username: 'emilys',
      email: 'emily@x.dummyjson.com',
      firstName: 'Emily',
      lastName: 'Johnson',
      gender: 'female',
      image: 'https://dummyjson.com/icon/emilys/128',
    };
    fetchMock.mockResolvedValueOnce(jsonResponse(user));

    const res = await getCurrentUser();

    expect(res.data).toEqual(user);
    const [url, init] = fetchMock.mock.calls[0];
    expect(String(url)).toBe('https://dummyjson.com/auth/me');
    expect((init.headers as Headers).get('Authorization')).toBeNull();
  });
});
