import { APIError } from 'better-auth/api';
import { headers } from 'next/headers';

import { serverEnv } from '@/lib/env/server';
import { ApiError, HttpClient } from '@/lib/http-client/core';
import { toNextJsProxyHandler } from '@/lib/http-client/next-proxy';
import { auth as authPlugin, logger } from '@/lib/http-client/plugins';

import { auth } from './auth';
import { clientIpHeaders } from './client-ip';

import type { TokenProvider } from '@/lib/http-client/plugins';
import type { BackendTokens } from './types';

/**
 * Server-only glue between the http-client `auth` plugin and the Better Auth
 * session cookie. Refresh only works in a Route Handler / Server Action (RSC
 * render can't write cookies) — here it always runs inside the proxy handler.
 */
const sessionTokens: TokenProvider = {
  async getToken() {
    // The tokens are session fields added by plugins/session.ts, not in Better Auth's type.
    // Not server.ts's cached getSession: after a refresh in this request the cookie is new.
    const found = await auth.api.getSession({ headers: await headers() });
    const session = found?.session as Partial<BackendTokens> | undefined;
    return session?.accessToken ?? null;
  },

  async refreshToken() {
    try {
      const { accessToken } = await auth.api.backendRefresh({
        headers: await headers(),
      });
      return accessToken;
    } catch (error) {
      // Dead session (401) vs transient failure (everything else → 503, session lives on).
      const status =
        error instanceof APIError && error.statusCode === 401 ? 401 : 503;
      throw new ApiError('Token refresh failed', {
        status,
        statusText: 'Token refresh failed',
        url: 'backend/refresh-token',
        method: 'POST',
        cause: error,
      });
    }
  },
};

/**
 * The client that carries the session: Bearer from the cookie, 401 → refresh → replay.
 *
 * A factory, not a singleton: the `auth` plugin keeps its single-flight refresh promise
 * in its closure, so one shared instance would let user B reuse user A's refresh result.
 */
function createBackendApi(baseUrl: string) {
  return new HttpClient(baseUrl, {
    timeout: 10_000,
    headers: { Accept: 'application/json' }, // Laravel: without it a 401 becomes a 302
    plugins: [logger({ prefix: 'backend' }), authPlugin(sessionTokens)],
  });
}

/**
 * Route Handlers for `app/api/<name>/[...path]/route.ts`; `baseUrl` is where the server reaches the backend.
 * `forwardClientIp`: only for your own backend, a third party has no business with visitors' addresses.
 */
export function createBackendProxy(
  baseUrl: string,
  { forwardClientIp = false }: { forwardClientIp?: boolean } = {},
) {
  return toNextJsProxyHandler(() => createBackendApi(baseUrl), {
    // The session lives in a cookie: writes must come from our own site.
    allowedOrigin: new URL(serverEnv.BETTER_AUTH_URL).origin,
    // The token comes from the cookie only, never from an Authorization header the browser sends.
    headers: (req) => (forwardClientIp ? clientIpHeaders(req.headers) : {}),
  });
}
