import {
  APIError,
  createAuthEndpoint,
  createAuthMiddleware,
  getSessionFromCtx,
} from 'better-auth/api';
import { deleteSessionCookie, setSessionCookie } from 'better-auth/cookies';

import { ERROR_CODES, isRejected, toAuthError } from '../errors';
import { createRotator, StaleRefreshTokenError } from './rotator';

import type { BetterAuthPlugin } from 'better-auth';
import type { BackendAuth, BackendSession, BackendTokens } from '../types';

/**
 * The core: Better Auth as a session cookie around a third-party backend. Required, whatever
 * the sign-in methods are. It
 * - keeps the backend's tokens inside the encrypted session cookie (session fields),
 * - never lets them reach the browser's JS (`get-session` is stripped of them),
 * - rotates them (`auth.api.backendRefresh`, server-only, single-flight),
 * - closes every Better Auth route the backend doesn't serve (sign-up, update-user…):
 *   without a database they would run against an in-memory one and hand out sessions
 *   the backend never saw.
 *
 * Sign-in plugins (`credentials`, `social`) open the session with `startSession` from here
 * and never import each other.
 */

// Better Auth's own routes we keep. Every plugin endpoint is open too (that's how
// `credentials` and `social` replace /sign-in/email and /callback/:id).
const CORE_PATHS = [
  '/sign-in/social',
  '/get-session',
  '/sign-out',
  '/error',
  '/ok',
];

type Ctx = Parameters<typeof setSessionCookie>[0];
interface Found {
  session: Partial<BackendTokens> & Record<string, unknown>;
  user: { id: string } & Record<string, unknown>;
}

async function readSession(ctx: Ctx) {
  return (await getSessionFromCtx(ctx)) as Found | null;
}

/** The one place that writes the cookie (`as never`: our extra session fields aren't in Better Auth's type). */
function writeSession(ctx: Ctx, { session, user }: Found) {
  return setSessionCookie(ctx, { session, user } as never);
}

/** Sign-in succeeded at the backend: open the session (the tokens ride inside it) and set the cookie. */
export async function startSession(
  ctx: Ctx,
  { tokens, user: profile }: BackendSession,
) {
  const user = {
    ...profile,
    emailVerified: true,
    image: profile.image ?? null,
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
  await writeSession(ctx, { session: { ...session, ...tokens }, user });
  return user;
}

export const backendSession = ({ refresh }: Pick<BackendAuth, 'refresh'>) => {
  const rotateTokens = createRotator(refresh);
  let allowed: Set<string> | undefined;

  return {
    id: 'backend-session',
    $ERROR_CODES: ERROR_CODES,
    init: () => ({
      options: {
        session: {
          additionalFields: {
            accessToken: { type: 'string', required: false },
            refreshToken: { type: 'string', required: false },
          },
        },
      },
    }),
    hooks: {
      before: [
        {
          matcher: (ctx) => {
            allowed ??= new Set([
              ...CORE_PATHS,
              ...(ctx.context.options.plugins ?? []).flatMap((plugin) =>
                Object.values(plugin.endpoints ?? {}).map(
                  (endpoint) => endpoint.path,
                ),
              ),
            ]);
            return ctx.path === undefined || !allowed.has(ctx.path);
          },
          handler: createAuthMiddleware(() =>
            Promise.reject(new APIError('NOT_FOUND')),
          ),
        },
      ],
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
      // Server-only (no HTTP route): called as `auth.api.backendRefresh({ headers })`
      // from proxy.ts, so the new access token never travels to the browser.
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
            if (error instanceof StaleRefreshTokenError) {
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
