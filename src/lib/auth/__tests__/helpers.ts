import { betterAuth } from 'better-auth';
import { vi } from 'vitest';

import { backendSession, credentialsPlugin, socialPlugin } from '../plugins';

import type { BetterAuthOptions, BetterAuthPlugin } from 'better-auth';
import type { BackendAuth, BackendSession, ProviderTokens } from '../types';

export const SITE = 'http://localhost:3000';

export const BACKEND_SESSION: BackendSession = {
  tokens: { accessToken: 'access-1', refreshToken: 'refresh-1' },
  user: { id: '7', email: 'ann@demo.test', name: 'Ann' },
};

/** What an adapter's HTTP client throws: any error with a numeric `status`. */
export function httpFailure(
  status: number,
  extra: { headers?: Headers; data?: unknown } = {},
) {
  return Object.assign(new Error(`HTTP ${status}`), { status, ...extra });
}

/** A backend that accepts everyone and rotates `refresh-1` → `refresh-2` → … */
export function createBackend() {
  let generation = 1;
  return {
    signIn: vi.fn<NonNullable<BackendAuth['signIn']>>(() =>
      Promise.resolve(BACKEND_SESSION),
    ),
    refresh: vi.fn<BackendAuth['refresh']>(() => {
      generation += 1;
      return Promise.resolve({
        accessToken: `access-${generation}`,
        refreshToken: `refresh-${generation}`,
      });
    }),
    social: {
      fake: vi.fn<(tokens: ProviderTokens) => Promise<BackendSession>>(() =>
        Promise.resolve(BACKEND_SESSION),
      ),
    },
  };
}

/** A real Better Auth around a fake backend, with the same session settings as `auth.ts`. */
export function createTestAuth(
  backend: Required<BackendAuth>,
  {
    plugins = [],
    ...options
  }: Pick<BetterAuthOptions, 'databaseHooks'> & {
    plugins?: BetterAuthPlugin[];
  } = {},
) {
  return betterAuth({
    secret: 'test-secret-test-secret-test-secret',
    baseURL: SITE,
    logger: { disabled: true },
    emailAndPassword: { enabled: true },
    ...options,
    plugins: [
      ...plugins,
      backendSession(backend),
      credentialsPlugin(backend),
      socialPlugin(backend),
    ],
    session: {
      storeSessionInDatabase: false,
      cookieCache: {
        enabled: true,
        maxAge: 24 * 60 * 60,
        strategy: 'jwe',
        refreshCache: true,
      },
    },
  });
}

/** A browser as far as auth cares: keeps cookies between requests to `/api/auth/*`. */
export function createBrowser(auth: {
  handler: (request: Request) => Promise<Response>;
}) {
  const cookies = new Map<string, string>();

  function store(response: Response) {
    for (const line of response.headers.getSetCookie()) {
      const [pair] = line.split(';');
      const name = pair.slice(0, pair.indexOf('='));
      if (/max-age=0/iu.test(line)) {
        cookies.delete(name);
      } else {
        cookies.set(name, pair.slice(name.length + 1));
      }
    }
    return response;
  }

  const headers = () =>
    new Headers({
      origin: SITE,
      cookie: [...cookies]
        .map(([name, value]) => `${name}=${value}`)
        .join('; '),
    });

  async function request(path: string, init: RequestInit = {}) {
    const all = headers();
    const extra = new Headers(init.headers);
    for (const [name, value] of extra) {
      all.set(name, value);
    }
    return store(
      await auth.handler(
        new Request(`${SITE}/api/auth${path}`, { ...init, headers: all }),
      ),
    );
  }

  const post = (path: string, body: unknown, extra?: HeadersInit) =>
    request(path, {
      method: 'POST',
      body: JSON.stringify(body),
      headers: {
        'content-type': 'application/json',
        ...Object.fromEntries(new Headers(extra)),
      },
    });

  return {
    /** The request headers of this browser right now, for server-side `auth.api.*` calls. */
    headers,
    store,
    get: (path: string) => request(path),
    post,
    signIn: (extra?: HeadersInit) =>
      post(
        '/sign-in/email',
        { email: 'ann@demo.test', password: 'secret' },
        extra,
      ),
    /** Starts a social sign-in and returns the `state` the provider would send back. */
    async startSocial(provider: string, body: Record<string, unknown> = {}) {
      const response = await post('/sign-in/social', {
        provider,
        callbackURL: '/uk/demo',
        errorCallbackURL: '/uk/demo',
        ...body,
      });
      const { url } = (await response.json()) as { url: string };
      return {
        url: new URL(url),
        state: new URL(url).searchParams.get('state') ?? '',
      };
    },
  };
}
