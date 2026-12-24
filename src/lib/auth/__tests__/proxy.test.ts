import { NextRequest } from 'next/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { createBackendProxy } from '../proxy';
import { BACKEND_SESSION, createBrowser, httpFailure, SITE } from './helpers';

const { request, backendSignIn, refresh } = vi.hoisted(() => ({
  request: { headers: new Headers() },
  backendSignIn: vi.fn(),
  refresh: vi.fn(),
}));
vi.mock('next/headers', () => ({
  headers: () => Promise.resolve(request.headers),
}));
vi.mock('../auth', async () => {
  const { createBackend, createTestAuth } = await import('./helpers');
  return {
    auth: createTestAuth({
      ...createBackend(),
      signIn: backendSignIn,
      refresh,
    }),
  };
});

const upstream = vi.fn<(url: string, init: RequestInit) => Response>();
const sent = (index: number) =>
  upstream.mock.calls[index][1].headers as Headers;

/** A browser request to `/api/backend/orders`, with the session cookie of the last `signIn()`. */
function call(
  method: 'GET' | 'POST',
  headers: Record<string, string> = {},
  options?: Parameters<typeof createBackendProxy>[1],
) {
  const handlers = createBackendProxy('https://backend.test/v1', options);
  return handlers[method](
    new NextRequest(`${SITE}/api/backend/orders`, { method, headers }),
    { params: Promise.resolve({ path: ['orders'] }) },
  );
}

// The rotator remembers the refresh tokens it has seen, so every session gets its own.
let sessions = 0;
async function signIn() {
  sessions += 1;
  backendSignIn.mockResolvedValueOnce({
    ...BACKEND_SESSION,
    tokens: { accessToken: 'access', refreshToken: `refresh-${sessions}` },
  });
  const { auth } = await import('../auth');
  const browser = createBrowser(auth);
  await browser.signIn();
  request.headers = browser.headers();
}

beforeEach(() => {
  request.headers = new Headers();
  refresh.mockReset();
  upstream.mockReset().mockImplementation(() => Response.json({ ok: true }));
  vi.stubGlobal('fetch', (url: string, init: RequestInit) =>
    Promise.resolve(upstream(url, init)),
  );
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('createBackendProxy', () => {
  it('adds the token from the cookie and ignores the one the browser sends', async () => {
    await signIn();

    const response = await call('GET', { authorization: 'Bearer forged' });

    expect(response.status).toBe(200);
    expect(upstream.mock.calls[0][0]).toBe('https://backend.test/v1/orders');
    expect(sent(0).get('authorization')).toBe('Bearer access');
    expect(sent(0).get('accept')).toBe('application/json');
  });

  it('sends no Authorization for a visitor, forged or not', async () => {
    await call('GET', { authorization: 'Bearer forged' });

    expect(sent(0).has('authorization')).toBe(false);
  });

  it('refreshes on a 401 and repeats the request with the new token', async () => {
    await signIn();
    upstream.mockReturnValueOnce(Response.json({}, { status: 401 }));
    refresh.mockResolvedValueOnce({
      accessToken: 'fresh',
      refreshToken: 'next',
    });

    const response = await call('GET');

    expect(response.status).toBe(200);
    expect(sent(1).get('authorization')).toBe('Bearer fresh');
  });

  it.each([
    ['a dead refresh token is 401', 401, 401],
    ['a backend outage during the refresh is 503, not a sign-out', 500, 503],
  ])('%s', async (_name, failure, status) => {
    await signIn();
    upstream.mockReturnValueOnce(Response.json({}, { status: 401 }));
    refresh.mockRejectedValueOnce(httpFailure(failure));

    expect((await call('GET')).status).toBe(status);
    expect(upstream).toHaveBeenCalledTimes(1);
  });

  it.each<Record<string, string>>([{}, { origin: 'https://evil.test' }])(
    'refuses a write with the headers %j',
    async (headers) => {
      expect((await call('POST', headers)).status).toBe(403);
      expect(upstream).not.toHaveBeenCalled();
    },
  );

  it('accepts a write from our own site', async () => {
    expect((await call('POST', { origin: SITE })).status).toBe(200);
  });

  it("forwards the visitor's IP only when asked to", async () => {
    const headers = { 'x-forwarded-for': '203.0.113.7' };

    await call('GET', headers);
    await call('GET', headers, { forwardClientIp: true });

    expect(sent(0).has('x-forwarded-for')).toBe(false);
    expect(sent(1).get('x-forwarded-for')).toBe('203.0.113.7');
  });
});
