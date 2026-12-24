import { MutationObserver, QueryClient } from '@tanstack/react-query';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { SITE } from './helpers';

import type { MutationObserverOptions } from '@tanstack/react-query';

const { getRecaptchaToken } = vi.hoisted(() => ({
  getRecaptchaToken: vi.fn<(action: string) => Promise<string | undefined>>(),
}));
vi.mock('@/lib/recaptcha/client', () => ({ getRecaptchaToken }));

const server = vi.fn<(request: Request) => Response>();

// The client reads `window` when it is created, so it is imported after the stub.
async function loadMutations() {
  const { authMutations } = await import('../client');
  return authMutations;
}

function run<TData, TError, TVariables>(
  options: MutationObserverOptions<TData, TError, TVariables>,
  variables: TVariables,
) {
  return new MutationObserver(new QueryClient(), options).mutate(variables);
}

beforeEach(() => {
  vi.resetModules();
  server.mockReset();
  getRecaptchaToken.mockReset().mockResolvedValue(undefined);
  vi.stubGlobal('window', { location: new URL(SITE) });
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input), SITE);
    return Promise.resolve(server(new Request(url, init)));
  });
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('signIn', () => {
  const credentials = { email: 'ann@demo.test', password: 'secret' };

  it('posts the credentials with a reCAPTCHA token for the login action', async () => {
    getRecaptchaToken.mockResolvedValueOnce('captcha');
    server.mockReturnValueOnce(Response.json({ user: { id: '7' } }));
    const { signIn } = await loadMutations();

    await expect(run(signIn(), credentials)).resolves.toMatchObject({
      user: { id: '7' },
    });

    const [request] = server.mock.calls[0];
    expect(request.url).toBe(`${SITE}/api/auth/sign-in/email`);
    expect(await request.json()).toEqual(credentials);
    expect(request.headers.get('x-captcha-response')).toBe('captcha');
    expect(getRecaptchaToken).toHaveBeenCalledWith('login');
  });

  it('sends no captcha header when reCAPTCHA is off', async () => {
    server.mockReturnValueOnce(Response.json({}));
    const { signIn } = await loadMutations();

    await run(signIn(), credentials);

    expect(server.mock.calls[0][0].headers.has('x-captcha-response')).toBe(
      false,
    );
  });

  it('rejects with the status and retryAfter, without repeating the request', async () => {
    server.mockImplementation(() =>
      Response.json(
        { message: 'Too many attempts', retryAfter: 30 },
        { status: 429 },
      ),
    );
    const { signIn } = await loadMutations();

    await expect(run(signIn(), credentials)).rejects.toMatchObject({
      message: 'Too many attempts',
      status: 429,
      retryAfter: 30,
    });
    expect(server).toHaveBeenCalledTimes(1);
  });
});

describe('signInSocial', () => {
  it.each([
    ['google', { hl: 'uk' }],
    ['telegram', { lang: 'uk' }],
  ] as const)(
    '%s: asks for its pages in the site language and for errors on the same page',
    async (provider, additionalParams) => {
      server.mockReturnValueOnce(Response.json({ redirect: false }));
      const { signInSocial } = await loadMutations();

      await run(signInSocial(), {
        provider,
        callbackURL: '/uk/demo',
        locale: 'uk',
      });

      const [request] = server.mock.calls[0];
      expect(await request.json()).toMatchObject({
        provider,
        callbackURL: '/uk/demo',
        errorCallbackURL: '/uk/demo',
        additionalParams,
      });
      expect(getRecaptchaToken).not.toHaveBeenCalled();
    },
  );

  it("rejects with the server's message", async () => {
    server.mockReturnValueOnce(
      Response.json({ message: 'Provider not found' }, { status: 404 }),
    );
    const { signInSocial } = await loadMutations();

    await expect(
      run(signInSocial(), {
        provider: 'google',
        callbackURL: '/',
        locale: 'uk',
      }),
    ).rejects.toThrow('Provider not found');
  });
});

it('signOut posts to /sign-out', async () => {
  server.mockReturnValueOnce(Response.json({ success: true }));
  const { signOut } = await loadMutations();

  await run(signOut(), undefined);

  expect(server.mock.calls[0][0].url).toBe(`${SITE}/api/auth/sign-out`);
});
