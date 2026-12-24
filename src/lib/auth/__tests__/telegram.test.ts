import { generateKeyPair as generateKeyPairCallback, sign } from 'node:crypto';
import { promisify } from 'node:util';

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { telegramPlugin } from '../plugins';
import {
  BACKEND_SESSION,
  createBackend,
  createBrowser,
  createTestAuth,
  SITE,
} from './helpers';

const ISSUER = 'https://telegram.test';
const generateKeyPair = promisify(generateKeyPairCallback);
const keys = await generateKeyPair('rsa', { modulusLength: 2048 });
const foreignKeys = await generateKeyPair('rsa', { modulusLength: 2048 });

const encode = (value: unknown) =>
  Buffer.from(JSON.stringify(value)).toString('base64url');

function idToken(claims: Record<string, unknown> = {}, { privateKey } = keys) {
  const now = Math.floor(Date.now() / 1000);
  const content = `${encode({ alg: 'RS256', kid: 'k1' })}.${encode({
    iss: ISSUER,
    aud: 'bot-1',
    sub: '42',
    iat: now,
    exp: now + 60,
    ...claims,
  })}`;
  const signature = sign('sha256', Buffer.from(content), privateKey);
  return `${content}.${signature.toString('base64url')}`;
}

const plugin = () =>
  telegramPlugin({
    clientId: 'bot-1',
    clientSecret: 'bot-secret',
    issuer: ISSUER,
  });

describe('telegramPlugin', () => {
  const tokenRequest = vi.fn<(request: Request) => unknown>();

  beforeEach(() => {
    tokenRequest.mockReset();
    vi.stubGlobal(
      'fetch',
      async (input: RequestInfo | URL, init?: RequestInit) => {
        const request = new Request(input, init);
        if (request.url === `${ISSUER}/token`) {
          return Response.json(await tokenRequest(request));
        }
        if (request.url === `${ISSUER}/.well-known/jwks.json`) {
          const jwk = keys.publicKey.export({ format: 'jwk' });
          return Response.json({ keys: [{ ...jwk, kid: 'k1', alg: 'RS256' }] });
        }
        throw new Error(`unexpected request: ${request.url}`);
      },
    );
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  function setup() {
    const telegram = vi.fn(() => Promise.resolve(BACKEND_SESSION));
    const backend = createBackend();
    const auth = createTestAuth(
      { ...backend, social: { ...backend.social, telegram } },
      { plugins: [plugin()] },
    );
    return { telegram, browser: createBrowser(auth) };
  }

  it('sends the user to Telegram with PKCE and the page language', async () => {
    const { browser } = setup();

    const { url } = await browser.startSocial('telegram', {
      additionalParams: { lang: 'uk' },
    });

    expect(url.origin + url.pathname).toBe(`${ISSUER}/auth`);
    expect(Object.fromEntries(url.searchParams)).toMatchObject({
      client_id: 'bot-1',
      scope: 'openid profile',
      code_challenge_method: 'S256',
      redirect_uri: `${SITE}/api/auth/callback/telegram`,
      lang: 'uk',
    });
  });

  it('gives the backend the verified id_token', async () => {
    const { telegram, browser } = setup();
    const token = idToken();
    tokenRequest.mockReturnValueOnce({ access_token: 'a', id_token: token });
    const { state } = await browser.startSocial('telegram');

    const response = await browser.get(
      `/callback/telegram?code=x&state=${state}`,
    );

    expect(response.headers.get('location')).toBe(`${SITE}/uk/demo`);
    expect(telegram).toHaveBeenCalledWith({ accessToken: 'a', idToken: token });
    expect(tokenRequest.mock.calls[0][0].headers.get('authorization')).toBe(
      `Basic ${btoa('bot-1:bot-secret')}`,
    );
  });

  it.each([
    ['is missing', () => undefined],
    ['is for another bot', () => idToken({ aud: 'bot-2' })],
    ['is from another issuer', () => idToken({ iss: 'https://evil.test' })],
    ['has expired', () => idToken({ exp: 1000 })],
    ['is signed with a foreign key', () => idToken({}, foreignKeys)],
  ])('refuses when the id_token %s', async (_name, createToken) => {
    const { telegram, browser } = setup();
    tokenRequest.mockReturnValueOnce({
      access_token: 'a',
      id_token: createToken(),
    });
    const { state } = await browser.startSocial('telegram');

    const response = await browser.get(
      `/callback/telegram?code=x&state=${state}`,
    );

    expect(response.headers.get('location')).toBe(
      `${SITE}/uk/demo?error=oauth_exchange_failed`,
    );
    expect(telegram).not.toHaveBeenCalled();
  });

  it('talks to the real Telegram by default and claims no profile of its own', async () => {
    const { init } = telegramPlugin({ clientId: 'b', clientSecret: 's' });
    const [provider] = init({ socialProviders: [] } as unknown as Parameters<
      typeof init
    >[0]).context.socialProviders;

    const url = await provider.createAuthorizationURL({
      state: 's',
      codeVerifier: 'v'.repeat(43),
      redirectURI: SITE,
    });

    expect(String(url)).toMatch(/^https:\/\/oauth\.telegram\.org\/auth\?/u);
    expect(await provider.getUserInfo({})).toBeNull();
    expect(provider.accountSubject({} as never)).toBe('');
  });
});
