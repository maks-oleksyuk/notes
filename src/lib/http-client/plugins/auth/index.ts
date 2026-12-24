// Import from `@/lib/http-client/core` directly — a root barrel re-exporting both
// `clients/*` (which construct `HttpClient` at a module load) and this plugin
// created a real circular import (root -> clients -> core -> back here) that
// threw "HttpClient is not a constructor" depending on load order (review.md
// A4; caught live by this file's own test suite). The root barrel was removed
// for exactly that reason — import subpackages, never re-add a root index.
import { ApiError } from '@/lib/http-client/core';
import { headersToRecord } from '@/lib/http-client/utils/headers';

import type { ApiPlugin } from '@/lib/http-client/core';
import type { TokenProvider } from './types';

function isUnauthorized(error: unknown) {
  return error instanceof ApiError && error.status === 401;
}

export type { TokenProvider } from './types';

/**
 * Attaches `Authorization: Bearer <token>` and recovers from a 401 by refreshing
 * once and replaying the request — see `local/api/auth-plugin.md` for the design.
 *
 * A pure **recovery** plugin (`onError`), the same phase auth-recovery was designed
 * for in the core loop. It never retries transient errors itself — that's the core's
 * job (Phase 2) — it only fixes the *cause* of a 401 and hands back a replayed response.
 *
 * On the server build the client per request (see `createBackendApi` in `lib/auth/proxy.ts`):
 * the single-flight refresh below lives as long as the client, and a shared one would hand
 * user A's new token to user B.
 */
export function auth(provider: TokenProvider): ApiPlugin {
  // Lives in the closure of this call, not module scope: two `auth(provider)`
  // instances (e.g., two clients, or tests) never share a refresh in flight.
  let refreshPromise: Promise<string> | null = null;
  function singleFlightRefresh(
    refreshToken: () => Promise<string>,
  ): Promise<string> {
    // `.finally`, not an async helper: after a synchronous throw its `finally` would run before
    // the assignment and cache the rejected promise forever.
    // biome-ignore lint/nursery/useAwaitInsteadOfThen: see above.
    refreshPromise ??= refreshToken().finally(() => {
      refreshPromise = null;
    });
    return refreshPromise;
  }

  // onAuthFailure must never break the error path it's reporting on.
  async function reportFailure(error: unknown) {
    try {
      await provider.onAuthFailure?.(
        error instanceof Error ? error : new Error(String(error)),
      );
    } catch {
      // See above.
    }
  }

  return {
    name: 'auth',

    async onRequest(options) {
      // Prefer a token a just-completed refresh (this same call chain) handed us
      // directly over calling `provider.getToken()` again — see `refreshedToken`'s doc
      // in `core/types.ts` for why re-reading isn't reliable here.
      const token = options.refreshedToken ?? (await provider.getToken());
      if (!token) {
        return;
      }
      options.headers = {
        ...headersToRecord(options.headers),
        authorization: `Bearer ${token}`,
      };
    },

    async onError(error, context) {
      if (!isUnauthorized(error)) {
        return;
      }

      // Final 401: nothing to refresh with (static-token provider), or this request was already
      // refreshed once. Returning undefined lets the original ApiError (status, data) propagate.
      const refreshToken = provider.refreshToken?.bind(provider);
      if (!refreshToken || context.options.authRetried) {
        await reportFailure(error);
        return;
      }

      // A failed refresh is reported the same way and becomes the final error.
      let newToken: string;
      try {
        newToken = await singleFlightRefresh(refreshToken);
      } catch (refreshError) {
        await reportFailure(refreshError);
        throw refreshError;
      }

      context.options.authRetried = true;
      context.options.refreshedToken = newToken;
      try {
        return await context.retry();
      } catch (replayError) {
        // A fresh token rejected too: the session itself is dead.
        if (isUnauthorized(replayError)) {
          await reportFailure(replayError);
        }
        throw replayError;
      }
    },
  };
}
