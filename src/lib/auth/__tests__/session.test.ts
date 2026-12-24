import { afterEach, describe, expect, it, vi } from 'vitest';

import { backendSession } from '../plugins';
import {
  createBackend,
  createBrowser,
  createTestAuth,
  httpFailure,
} from './helpers';

function setup() {
  const backend = createBackend();
  const auth = createTestAuth(backend);
  const browser = createBrowser(auth);
  return {
    backend,
    auth,
    browser,
    /** `auth.api.backendRefresh` as the proxy calls it; the new cookie goes back to the browser. */
    refresh: async (headers = browser.headers()) =>
      browser.store(
        await auth.api.backendRefresh({ headers, asResponse: true }),
      ),
    /** What the server sees in the cookie, tokens included. */
    serverSession: async (headers = browser.headers()) =>
      (await auth.api.getSession({ headers }))?.session as
        | Record<string, unknown>
        | undefined,
  };
}

describe('the session cookie', () => {
  it('keeps the tokens for the server and hides them from the browser', async () => {
    const { browser, serverSession } = setup();

    const signIn = await browser.signIn();
    const seen = await browser.get('/get-session');

    expect(await signIn.text()).not.toMatch(/access-1|refresh-1/u);
    const body = await seen.text();
    expect((JSON.parse(body) as { user: unknown }).user).toMatchObject({
      id: '7',
      email: 'ann@demo.test',
      image: null,
    });
    expect(body).not.toMatch(/access-1|refresh-1/u);
    expect(browser.headers().get('cookie')).not.toMatch(/access-1|refresh-1/u);
    expect(await serverSession()).toMatchObject({
      accessToken: 'access-1',
      refreshToken: 'refresh-1',
    });
  });

  it('is null for a visitor who is signed out', async () => {
    const { browser } = setup();

    expect(await (await browser.get('/get-session')).json()).toBeNull();
  });

  it('is gone after sign-out', async () => {
    const { browser, serverSession } = setup();
    await browser.signIn();

    await browser.post('/sign-out', {});

    expect(await serverSession()).toBeUndefined();
  });

  it('a session Better Auth refuses to create is a 500, not a sign-in', async () => {
    const auth = createTestAuth(createBackend(), {
      databaseHooks: {
        session: { create: { before: () => Promise.resolve(false) } },
      },
    });
    const browser = createBrowser(auth);

    expect((await browser.signIn()).status).toBe(500);
    expect(await (await browser.get('/get-session')).json()).toBeNull();
  });
});

describe('closed routes', () => {
  it.each([
    '/sign-up/email',
    '/update-user',
    '/change-password',
    '/delete-user',
  ])('answers 404 to POST %s', async (path) => {
    const { browser } = setup();
    await browser.signIn();

    const response = await browser.post(path, {
      email: 'eve@demo.test',
      name: 'Eve',
      password: 'password-123',
      currentPassword: 'secret',
      newPassword: 'password-123',
    });

    expect(response.status).toBe(404);
  });

  it('the refresh endpoint is not reachable over HTTP', async () => {
    const { browser, backend } = setup();
    await browser.signIn();

    expect((await browser.post('/backend/refresh', {})).status).toBe(404);
    expect(backend.refresh).not.toHaveBeenCalled();
  });

  it('a request without a known path is closed too', () => {
    const [{ matcher }] = backendSession(createBackend()).hooks.before;

    expect(
      matcher({ context: { options: {} } } as Parameters<typeof matcher>[0]),
    ).toBe(true);
  });
});

describe('backendRefresh', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('rotates the tokens inside the cookie and keeps the user', async () => {
    const { browser, backend, refresh, serverSession } = setup();
    await browser.signIn();

    const response = await refresh();

    expect(await response.json()).toEqual({ accessToken: 'access-2' });
    expect(backend.refresh).toHaveBeenCalledWith('refresh-1');
    expect(await serverSession()).toMatchObject({
      accessToken: 'access-2',
      refreshToken: 'refresh-2',
      userId: '7',
    });
  });

  it('parallel requests cause one refresh', async () => {
    const { browser, backend, refresh } = setup();
    await browser.signIn();
    const headers = browser.headers();

    const answers = await Promise.all(
      Array.from({ length: 5 }, async () => {
        const response = await refresh(headers);
        return (await response.json()) as { accessToken: string };
      }),
    );

    expect(backend.refresh).toHaveBeenCalledTimes(1);
    expect(answers).toHaveLength(5);
    expect(new Set(answers.map(({ accessToken }) => accessToken))).toEqual(
      new Set(['access-2']),
    );
  });

  it('answers 401 NO_SESSION when nobody is signed in', async () => {
    const { refresh } = setup();

    const response = await refresh();

    expect(response.status).toBe(401);
    expect(await response.json()).toMatchObject({ code: 'NO_SESSION' });
  });

  it('answers 401 NO_SESSION when the backend gave no refresh token', async () => {
    const { browser, backend, refresh } = setup();
    backend.signIn.mockResolvedValueOnce({
      tokens: { accessToken: 'access-1', refreshToken: '' },
      user: { id: '7', email: 'ann@demo.test', name: 'Ann' },
    });
    await browser.signIn();

    expect(await (await refresh()).json()).toMatchObject({
      code: 'NO_SESSION',
    });
    expect(backend.refresh).not.toHaveBeenCalled();
  });

  it('a rejected refresh token ends the session', async () => {
    const { browser, backend, refresh, serverSession } = setup();
    await browser.signIn();
    backend.refresh.mockRejectedValueOnce(httpFailure(401));

    expect((await refresh()).status).toBe(401);
    expect(await serverSession()).toBeUndefined();
  });

  it.each([
    [429, 429],
    [500, 502],
  ])('a %i from the backend logs nobody out', async (status, answer) => {
    const { browser, backend, refresh, serverSession } = setup();
    await browser.signIn();
    backend.refresh.mockRejectedValueOnce(httpFailure(status));

    expect((await refresh()).status).toBe(answer);
    expect(await serverSession()).toMatchObject({ refreshToken: 'refresh-1' });
  });

  it('a request with the cookie from before the rotation is stale and does not clear the fresh cookie', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    const { browser, refresh, serverSession } = setup();
    await browser.signIn();
    const oldHeaders = browser.headers();
    await refresh();
    vi.setSystemTime(Date.now() + 11_000);

    const response = await refresh(oldHeaders);

    expect(response.status).toBe(401);
    expect(await response.json()).toMatchObject({ code: 'STALE_SESSION' });
    expect(response.headers.getSetCookie()).toEqual([]);
    expect(await serverSession()).toMatchObject({ accessToken: 'access-2' });
  });
});
