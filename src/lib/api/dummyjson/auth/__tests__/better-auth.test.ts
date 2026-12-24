import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { dummyJsonAuth } from '../better-auth';

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

const loginBody = {
  id: 1,
  username: 'emilys',
  email: 'emily.johnson@x.dummyjson.com',
  firstName: 'Emily',
  lastName: 'Johnson',
  gender: 'female',
  image: 'https://dummyjson.com/icon/emilys/128',
  accessToken: 'access-1',
  refreshToken: 'refresh-1',
};

describe('dummyjson better-auth', () => {
  let fetchMock: ReturnType<typeof vi.fn>;

  beforeEach(() => {
    fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('signIn uses the part before the @ as the username and maps the answer', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse(loginBody));

    const session = await dummyJsonAuth.signIn({
      email: 'emilys@demo.test',
      password: 'emilyspass',
    });

    expect(JSON.parse(fetchMock.mock.calls[0][1].body as string)).toEqual({
      username: 'emilys',
      password: 'emilyspass',
    });
    expect(session).toEqual({
      tokens: { accessToken: 'access-1', refreshToken: 'refresh-1' },
      user: {
        id: '1',
        email: 'emily.johnson@x.dummyjson.com',
        name: 'Emily Johnson',
        image: 'https://dummyjson.com/icon/emilys/128',
      },
    });
  });

  it('signIn rejects bad credentials with the backend ApiError (400)', async () => {
    fetchMock.mockResolvedValueOnce(
      jsonResponse({ message: 'Invalid credentials' }, 400),
    );

    await expect(
      dummyJsonAuth.signIn({ email: 'x@y.z', password: 'nope' }),
    ).rejects.toMatchObject({ status: 400 });
  });

  it('refresh posts the refresh token and returns the new pair', async () => {
    fetchMock.mockResolvedValueOnce(
      jsonResponse({ accessToken: 'access-2', refreshToken: 'refresh-2' }),
    );

    const tokens = await dummyJsonAuth.refresh('refresh-1');

    expect(JSON.parse(fetchMock.mock.calls[0][1].body as string)).toEqual({
      refreshToken: 'refresh-1',
    });
    expect(tokens).toEqual({
      accessToken: 'access-2',
      refreshToken: 'refresh-2',
    });
  });

  it('refresh rejects a 200 without tokens instead of saving undefined into the session', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ accessToken: 'access-2' }));

    await expect(dummyJsonAuth.refresh('refresh-1')).rejects.toMatchObject({
      name: 'ValidationError',
    });
  });

  it('social providers sign in as the demo user', async () => {
    fetchMock.mockImplementation(() => jsonResponse(loginBody));

    const google = await dummyJsonAuth.social.google();
    const telegram = await dummyJsonAuth.social.telegram();

    expect(google?.user.name).toBe('Emily Johnson');
    expect(telegram?.tokens.accessToken).toBe('access-1');
  });
});
