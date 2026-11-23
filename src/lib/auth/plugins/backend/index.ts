import { BASE_ERROR_CODES, defineErrorCodes } from 'better-auth';
import {
  APIError,
  createAuthEndpoint,
  createAuthMiddleware,
  getSessionFromCtx,
} from 'better-auth/api';
import { deleteSessionCookie, setSessionCookie } from 'better-auth/cookies';
import { z } from 'zod';

import { ApiError } from '@/lib/http-client/core';

import { createRotator, StaleRefreshToken } from './rotator';

import type { BetterAuthPlugin } from 'better-auth';
import type { BackendAuth, BackendTokens } from './types';

/**
 * Better Auth as a cookie layer around a third-party backend. The backend's
 * access/refresh tokens live inside the encrypted session cookie and never
 * reach the browser's JS (the `get-session` answer is stripped of them).
 */

type Ctx = Parameters<typeof setSessionCookie>[0];
interface Found {
  session: BackendTokens & Record<string, unknown>;
  user: { id: string } & Record<string, unknown>;
}

// The backend rejects credentials/tokens with these. Anything else is "backend trouble".
const REJECTED = [400, 401, 403, 422];

function isRejected(error: unknown) {
  return error instanceof ApiError && REJECTED.includes(error.status);
}

function retryAfterSeconds(error: ApiError) {
  const seconds = Number(error.headers?.get('retry-after'));
  return Number.isFinite(seconds) && seconds > 0 ? seconds : undefined;
}

/** Wrong password, throttling and an outage must look different to the user. */
function toAuthError(error: unknown) {
  if (error instanceof APIError) {
    return error;
  }
  if (isRejected(error)) {
    return new APIError(
      'UNAUTHORIZED',
      BASE_ERROR_CODES.INVALID_EMAIL_OR_PASSWORD,
    );
  }
  if (error instanceof ApiError && error.status === 429) {
    return new APIError('TOO_MANY_REQUESTS', {
      ...ERROR_CODES.TOO_MANY_ATTEMPTS,
      retryAfter: retryAfterSeconds(error),
    });
  }
  return new APIError('BAD_GATEWAY', ERROR_CODES.SERVICE_UNAVAILABLE);
}

// Codes Better Auth doesn't have; the base ones (INVALID_EMAIL_OR_PASSWORD…) come from BASE_ERROR_CODES.
export const ERROR_CODES = defineErrorCodes({
  TOO_MANY_ATTEMPTS: 'Too many attempts',
  SERVICE_UNAVAILABLE: 'Backend unavailable',
  TWO_FACTOR_NOT_SUPPORTED:
    'Backend wants an email OTP (2FA) — not supported here',
  NO_SESSION: 'No session',
  STALE_SESSION: 'Session was refreshed by another request',
});

export async function readSession(ctx: Ctx) {
  return (await getSessionFromCtx(ctx)) as Found | null;
}

/** The one place that writes the cookie (`as never`: our extra session fields aren't in Better Auth's type). */
export function writeSession(ctx: Ctx, { session, user }: Found) {
  return setSessionCookie(ctx, { session, user } as never);
}

export const backendAuthPlugin = (backend: BackendAuth) => {
  const rotateTokens = createRotator(backend.refresh);
  return {
    id: 'backend',
    $ERROR_CODES: ERROR_CODES,
    hooks: {
      after: [
        {
          // The browser gets the user, never the backend's tokens. Server-side
          // `auth.api.getSession({ headers })` has no `request`, so it still sees them.
          matcher: (ctx) => ctx.path === '/get-session',
          handler: createAuthMiddleware(async (ctx) => {
            const returned = ctx.context.returned as
              | { session?: Record<string, unknown> }
              | null
              | undefined;
            if (ctx.request === undefined || !returned?.session) {
              return;
            }
            const { accessToken, refreshToken, ...session } = returned.session;
            return await ctx.json({ ...returned, session });
          }),
        },
      ],
    },
    endpoints: {
      // Overrides Better Auth's own /sign-in/email: the password goes to the backend.
      signInEmail: createAuthEndpoint(
        '/sign-in/email',
        {
          method: 'POST',
          // Bounded: the body is relayed to the backend as is.
          body: z.object({
            email: z.email().max(254),
            password: z.string().min(1).max(256),
          }),
        },
        async (ctx) => {
          try {
            const { tokens, user: profile } = await backend.signIn(ctx.body);
            const user = {
              ...profile,
              emailVerified: true,
              image: null,
              createdAt: new Date(),
              updatedAt: new Date(),
            };
            const session = await ctx.context.internalAdapter.createSession(
              user.id,
              false,
            );
            if (!session) {
              throw new APIError('INTERNAL_SERVER_ERROR');
            }
            await writeSession(ctx, {
              session: { ...session, ...tokens },
              user,
            });
            return ctx.json({ user });
          } catch (error) {
            throw toAuthError(error);
          }
        },
      ),

      // Server-only (no HTTP route): called as `auth.api.backendRefresh({ headers })`
      // from token-provider.ts, so the new access token never travels to the browser.
      backendRefresh: createAuthEndpoint(
        '/backend/refresh',
        { method: 'POST', metadata: { SERVER_ONLY: true } },
        async (ctx) => {
          const found = await readSession(ctx);
          const current = found?.session.refreshToken;
          if (found === null || current === undefined || current === '') {
            throw new APIError('UNAUTHORIZED', ERROR_CODES.NO_SESSION);
          }
          try {
            const tokens = await rotateTokens(current);
            await writeSession(ctx, {
              session: { ...found.session, ...tokens },
              user: found.user,
            });
            return ctx.json({ accessToken: tokens.accessToken });
          } catch (error) {
            if (error instanceof StaleRefreshToken) {
              // Rotated by another request: the browser's cookie is (or is about to be) the fresh one — leave it.
              // biome-ignore lint/style/useErrorCause: APIError takes no `cause`.
              throw new APIError('UNAUTHORIZED', ERROR_CODES.STALE_SESSION);
            }
            // Only a rejected refresh token ends the session; a 5xx/429 must not log anyone out.
            if (isRejected(error)) {
              deleteSessionCookie(ctx);
            }
            throw toAuthError(error);
          }
        },
      ),
    },
  } satisfies BetterAuthPlugin;
};
