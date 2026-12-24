import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { createBrowser, SITE } from './helpers';

vi.mock('next/headers', () => ({
  headers: () => Promise.resolve(new Headers()),
  cookies: () => Promise.resolve({ set: () => undefined }),
}));

/** `auth.ts` reads the env when it is loaded. */
async function loadAuth(env: Record<string, string> = {}) {
  for (const [name, value] of Object.entries(env)) {
    vi.stubEnv(name, value);
  }
  const { auth } = await import('../auth');
  return createBrowser(auth);
}

const GOOGLE = { GOOGLE_CLIENT_ID: 'g-id', GOOGLE_CLIENT_SECRET: 'g-secret' };
const TELEGRAM = {
  TELEGRAM_CLIENT_ID: 't-id',
  TELEGRAM_CLIENT_SECRET: 't-secret',
};

beforeEach(() => {
  vi.resetModules();
  for (const name of [
    ...Object.keys(GOOGLE),
    ...Object.keys(TELEGRAM),
    'RECAPTCHA_SECRET_KEY',
  ]) {
    vi.stubEnv(name, '');
  }
});

afterEach(() => {
  vi.unstubAllEnvs();
  vi.unstubAllGlobals();
});

describe('auth.ts', () => {
  it.each(['google', 'telegram'])(
    '%s is off without its credentials',
    async (provider) => {
      const browser = await loadAuth();

      const response = await browser.post('/sign-in/social', {
        provider,
        callbackURL: '/',
      });

      expect(response.status).toBe(404);
    },
  );

  it('telegram is on with its credentials', async () => {
    const browser = await loadAuth(TELEGRAM);

    const { url } = await browser.startSocial('telegram');

    expect(url.origin).toBe('https://oauth.telegram.org');
    expect(url.searchParams.get('client_id')).toBe('t-id');
  });

  it('google signs in through the whole chain: Google → dummyjson → cookie', async () => {
    const browser = await loadAuth(GOOGLE);
    vi.stubGlobal('fetch', (input: RequestInfo | URL) =>
      Promise.resolve(
        String(input).startsWith('https://oauth2.googleapis.com/token')
          ? Response.json({ access_token: 'google-access' })
          : Response.json({
              accessToken: 'a',
              refreshToken: 'r',
              id: 1,
              username: 'emilys',
              email: 'emily@demo.test',
              firstName: 'Emily',
              lastName: 'Johnson',
              gender: 'female',
              image: 'https://demo.test/emily.png',
            }),
      ),
    );

    const { url, state } = await browser.startSocial('google');
    const response = await browser.get(
      `/callback/google?code=x&state=${state}`,
    );

    expect(url.origin).toBe('https://accounts.google.com');
    expect(url.searchParams.get('prompt')).toBe('select_account');
    expect(response.headers.get('location')).toBe(`${SITE}/uk/demo`);
    expect(await (await browser.get('/get-session')).json()).toMatchObject({
      user: { id: '1', name: 'Emily Johnson' },
    });
  });
});
