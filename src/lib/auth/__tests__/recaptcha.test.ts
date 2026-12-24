import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { recaptchaPlugin } from '../plugins';
import { createBackend, createBrowser, createTestAuth } from './helpers';

const { env, getRecaptchaToken } = vi.hoisted(() => ({
  env: { RECAPTCHA_SECRET_KEY: undefined as string | undefined },
  getRecaptchaToken: vi.fn(),
}));
vi.mock('@/lib/env/server', () => ({ serverEnv: env }));
vi.mock('@/lib/recaptcha/client', () => ({ getRecaptchaToken }));

const google = vi.fn<typeof fetch>();

beforeEach(() => {
  env.RECAPTCHA_SECRET_KEY = 'secret';
  google.mockReset();
  vi.stubGlobal('fetch', google);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

function setup() {
  const backend = createBackend();
  const auth = createTestAuth(backend, { plugins: [recaptchaPlugin()] });
  return { backend, auth, browser: createBrowser(auth) };
}

const TOKEN = { 'x-captcha-response': 'token' };

describe('recaptchaPlugin', () => {
  it('lets a good score through', async () => {
    google.mockResolvedValueOnce(
      Response.json({ success: true, action: 'login', score: 0.9 }),
    );
    const { browser } = setup();

    expect((await browser.signIn(TOKEN)).status).toBe(200);
    expect(String(google.mock.calls[0][1]?.body)).toBe(
      'secret=secret&response=token',
    );
  });

  it.each([
    ['a low score', { success: true, action: 'login', score: 0.1 }],
    [
      'a token of another form',
      { success: true, action: 'feedback', score: 1 },
    ],
    ['a bad token', { success: false }],
  ])('%s is 403 and never reaches the backend', async (_name, answer) => {
    google.mockResolvedValueOnce(Response.json(answer));
    const { browser, backend } = setup();

    const response = await browser.signIn(TOKEN);

    expect(response.status).toBe(403);
    expect(await response.json()).toMatchObject({
      code: 'VERIFICATION_FAILED',
    });
    expect(backend.signIn).not.toHaveBeenCalled();
  });

  it('no token is 400', async () => {
    const { browser, backend } = setup();

    const response = await browser.signIn();

    expect(response.status).toBe(400);
    expect(await response.json()).toMatchObject({ code: 'MISSING_RESPONSE' });
    expect(backend.signIn).not.toHaveBeenCalled();
  });

  it('answers 503 when Google is down, not a pass', async () => {
    google.mockRejectedValueOnce(new TypeError('fetch failed'));
    const { browser, backend } = setup();

    const response = await browser.signIn(TOKEN);

    expect(response.status).toBe(503);
    expect(await response.json()).toMatchObject({
      code: 'CAPTCHA_UNAVAILABLE',
    });
    expect(backend.signIn).not.toHaveBeenCalled();
  });

  it('does not ask for a token on other paths or in server-side calls', async () => {
    const { browser, auth, backend } = setup();

    expect((await browser.get('/get-session')).status).toBe(200);
    await auth.api.signInEmail({
      body: { email: 'ann@demo.test', password: 'secret' },
    });

    expect(backend.signIn).toHaveBeenCalledTimes(1);
    expect(google).not.toHaveBeenCalled();
  });

  it('is off without a secret key', async () => {
    env.RECAPTCHA_SECRET_KEY = undefined;
    const { browser } = setup();

    expect((await browser.signIn()).status).toBe(200);
  });
});
