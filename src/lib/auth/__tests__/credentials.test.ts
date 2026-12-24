import { describe, expect, it } from 'vitest';

import {
  createBackend,
  createBrowser,
  createTestAuth,
  httpFailure,
} from './helpers';

function setup() {
  const backend = createBackend();
  return { backend, browser: createBrowser(createTestAuth(backend)) };
}

describe('credentialsPlugin', () => {
  it('hands the credentials to the backend and answers with the user', async () => {
    const { backend, browser } = setup();

    const response = await browser.signIn();

    expect(response.status).toBe(200);
    expect(await response.json()).toMatchObject({
      user: { id: '7', email: 'ann@demo.test', name: 'Ann' },
    });
    expect(backend.signIn).toHaveBeenCalledWith({
      email: 'ann@demo.test',
      password: 'secret',
    });
  });

  it.each([
    [httpFailure(400), 401, { code: 'INVALID_EMAIL_OR_PASSWORD' }],
    [
      httpFailure(429, { headers: new Headers({ 'retry-after': '30' }) }),
      429,
      { code: 'TOO_MANY_ATTEMPTS', retryAfter: 30 },
    ],
    [new Error('network'), 502, { code: 'SERVICE_UNAVAILABLE' }],
  ])('%s → %i and no session', async (failure, status, body) => {
    const { backend, browser } = setup();
    backend.signIn.mockRejectedValueOnce(failure);

    const response = await browser.signIn();

    expect(response.status).toBe(status);
    expect(await response.json()).toMatchObject(body);
    expect(await (await browser.get('/get-session')).json()).toBeNull();
  });

  it.each([
    { email: 'not-an-email', password: 'secret' },
    { email: `${'a'.repeat(250)}@demo.test`, password: 'secret' },
    { email: 'ann@demo.test', password: '' },
    { email: 'ann@demo.test', password: 'p'.repeat(257) },
  ])('bad input never reaches the backend (case %#)', async (body) => {
    const { backend, browser } = setup();

    expect((await browser.post('/sign-in/email', body)).status).toBe(400);
    expect(backend.signIn).not.toHaveBeenCalled();
  });
});
