import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { verifyRecaptcha } from '../server';

const { env } = vi.hoisted(() => ({
  env: { RECAPTCHA_SECRET_KEY: undefined as string | undefined },
}));
vi.mock('@/lib/env/server', () => ({ serverEnv: env }));

const google = vi.fn<typeof fetch>();

beforeEach(() => {
  env.RECAPTCHA_SECRET_KEY = 'secret';
  google.mockReset();
  vi.stubGlobal('fetch', google);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('verifyRecaptcha', () => {
  it('asks Google about the token and passes a good answer', async () => {
    google.mockResolvedValueOnce(
      Response.json({ success: true, action: 'feedback', score: 0.5 }),
    );

    await expect(verifyRecaptcha('token', 'feedback')).resolves.toEqual({
      ok: true,
    });

    const [url, init] = google.mock.calls[0];
    expect(url).toBe('https://www.google.com/recaptcha/api/siteverify');
    expect(init?.method).toBe('POST');
    expect(String(init?.body)).toBe('secret=secret&response=token');
  });

  it.each([
    ['a bad token', { success: false }],
    ['a score below 0.5', { success: true, action: 'feedback', score: 0.49 }],
    ['an answer without a score', { success: true, action: 'feedback' }],
    ['a token of another form', { success: true, action: 'login', score: 0.9 }],
  ])('rejects %s', async (_name, answer) => {
    google.mockResolvedValueOnce(Response.json(answer));

    await expect(verifyRecaptcha('token', 'feedback')).resolves.toEqual({
      ok: false,
      reason: 'rejected',
    });
  });

  it('takes a stricter minScore', async () => {
    google.mockResolvedValueOnce(
      Response.json({ success: true, action: 'feedback', score: 0.7 }),
    );

    await expect(
      verifyRecaptcha('token', 'feedback', { minScore: 0.8 }),
    ).resolves.toEqual({ ok: false, reason: 'rejected' });
  });

  it.each([undefined, null, ''])(
    'calls the token %j missing without asking Google',
    async (token) => {
      await expect(verifyRecaptcha(token, 'feedback')).resolves.toEqual({
        ok: false,
        reason: 'missing',
      });
      expect(google).not.toHaveBeenCalled();
    },
  );

  it.each([
    ['is unreachable', () => Promise.reject(new TypeError('fetch failed'))],
    [
      'answers with an error',
      () => Promise.resolve(new Response('', { status: 500 })),
    ],
    [
      'answers with something that is not JSON',
      () => Promise.resolve(new Response('<html>')),
    ],
  ])('does not pass anyone when Google %s', async (_name, answer) => {
    google.mockImplementationOnce(answer);

    await expect(verifyRecaptcha('token', 'feedback')).resolves.toEqual({
      ok: false,
      reason: 'unavailable',
    });
  });

  it('passes everyone when there is no secret key', async () => {
    env.RECAPTCHA_SECRET_KEY = undefined;

    await expect(verifyRecaptcha(undefined, 'feedback')).resolves.toEqual({
      ok: true,
    });
    expect(google).not.toHaveBeenCalled();
  });
});
