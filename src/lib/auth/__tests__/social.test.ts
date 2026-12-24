import { describe, expect, it, vi } from 'vitest';

import {
  createBackend,
  createBrowser,
  createTestAuth,
  httpFailure,
  SITE,
} from './helpers';

import type { OAuthProvider } from 'better-auth/oauth2';

function fakeProvider(id: string) {
  return {
    id,
    name: id,
    accountSubject: () => '',
    getUserInfo: () => Promise.resolve(null),
    createAuthorizationURL: ({ state }) =>
      Promise.resolve(new URL(`https://provider.test/auth?state=${state}`)),
    validateAuthorizationCode: vi.fn<
      OAuthProvider['validateAuthorizationCode']
    >(() => Promise.resolve({ accessToken: 'provider-access' })),
  } satisfies OAuthProvider;
}

function setup() {
  const backend = createBackend();
  const provider = fakeProvider('fake');
  const auth = createTestAuth(backend, {
    plugins: [
      {
        id: 'fake-providers',
        init: () => ({
          // `unserved`: configured in Better Auth, but the backend has no entry for it.
          context: { socialProviders: [provider, fakeProvider('unserved')] },
        }),
      },
    ],
  });
  const browser = createBrowser(auth);
  return {
    backend,
    provider,
    browser,
    location: (response: Response) => response.headers.get('location'),
    user: async () => (await browser.get('/get-session')).json(),
  };
}

describe('callback route', () => {
  it('exchanges the code, signs in at the backend and returns to the page', async () => {
    const { backend, provider, browser, location, user } = setup();
    const { state } = await browser.startSocial('fake');

    const response = await browser.get(
      `/callback/fake?code=the-code&state=${state}`,
    );

    expect(location(response)).toBe(`${SITE}/uk/demo`);
    expect(provider.validateAuthorizationCode).toHaveBeenCalledWith(
      expect.objectContaining({
        code: 'the-code',
        redirectURI: `${SITE}/api/auth/callback/fake`,
      }),
    );
    expect(backend.social.fake).toHaveBeenCalledWith({
      accessToken: 'provider-access',
      idToken: undefined,
    });
    expect(await user()).toMatchObject({ user: { id: '7' } });
  });

  it('without a state goes to the error page', async () => {
    const { browser, location } = setup();

    expect(location(await browser.get('/callback/fake?code=x'))).toBe(
      `${SITE}/api/auth/error?error=state_not_found`,
    );
  });

  it('a state from another browser (login CSRF) signs nobody in', async () => {
    const { backend, provider, browser, location } = setup();
    const attacker = createBrowser(createTestAuth(backend));
    const { state } = await browser.startSocial('fake');

    // The victim's browser never started this sign-in, so it has no state cookie.
    const response = await attacker.get(`/callback/fake?code=x&state=${state}`);

    expect(location(response)).toContain('/error?');
    expect(provider.validateAuthorizationCode).not.toHaveBeenCalled();
    expect(backend.social.fake).not.toHaveBeenCalled();
  });

  it.each([
    ['fake', 'error=access_denied', 'access_denied'],
    ['fake', '', 'no_code'],
    ['unserved', 'code=x', 'provider_not_found'],
    ['unknown', 'code=x', 'provider_not_found'],
  ])(
    '/callback/%s?%s returns to the page with ?error=%s',
    async (id, query, error) => {
      const { provider, browser, location } = setup();
      const { state } = await browser.startSocial('fake');

      const response = await browser.get(
        `/callback/${id}?state=${state}&${query}`,
      );

      expect(location(response)).toBe(`${SITE}/uk/demo?error=${error}`);
      expect(provider.validateAuthorizationCode).not.toHaveBeenCalled();
    },
  );

  it.each([
    ['the exchange fails', () => Promise.reject(new Error('bad code'))],
    ['the provider sends no tokens', () => Promise.resolve({})],
    ['the provider sends nothing', () => Promise.resolve(null)],
  ])('%s → oauth_exchange_failed', async (_name, exchange) => {
    const { backend, provider, browser, location, user } = setup();
    provider.validateAuthorizationCode.mockImplementationOnce(exchange);
    const { state } = await browser.startSocial('fake');

    const response = await browser.get(`/callback/fake?code=x&state=${state}`);

    expect(location(response)).toBe(
      `${SITE}/uk/demo?error=oauth_exchange_failed`,
    );
    expect(backend.social.fake).not.toHaveBeenCalled();
    expect(await user()).toBeNull();
  });

  it("without an errorCallbackURL a failure goes to Better Auth's error page", async () => {
    const { browser, location } = setup();
    const { state } = await browser.startSocial('fake', {
      errorCallbackURL: undefined,
    });

    const response = await browser.get(
      `/callback/fake?error=access_denied&state=${state}`,
    );

    expect(location(response)).toBe(
      `${SITE}/api/auth/error?error=access_denied`,
    );
  });

  it("a backend refusal reaches errorCallbackURL with the backend's code", async () => {
    const { backend, browser, location, user } = setup();
    backend.social.fake.mockRejectedValueOnce(
      httpFailure(403, { data: { message: 'PROVIDER_INACTIVE_USER' } }),
    );
    const { state } = await browser.startSocial('fake', {
      errorCallbackURL: '/uk/login',
    });

    const response = await browser.get(`/callback/fake?code=x&state=${state}`);

    expect(location(response)).toBe(
      `${SITE}/uk/login?error=PROVIDER_INACTIVE_USER`,
    );
    expect(await user()).toBeNull();
  });
});
