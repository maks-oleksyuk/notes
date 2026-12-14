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

export type { TokenProvider } from './types';

/**
 * Attaches `Authorization: Bearer <token>` and recovers from a 401 by refreshing
 * once and replaying the request — see `local/api/auth-plugin.md` for the design.
 *
 * A pure **recovery** plugin (`onError`), the same phase auth-recovery was designed
 * for in the core loop. It never retries transient errors itself — that's the core's
 * job (Phase 2) — it only fixes the *cause* of a 401 and hands back a replayed response.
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
      // `options.headers` is already a plain Record<string, string> by the time
      // onRequest hooks run — `mergeOptions` normalizes it before the attempt loop.
      options.headers = {
        ...headersToRecord(options.headers),
        Authorization: `Bearer ${token}`,
      };
    },

    async onError(error, context) {
      if (!(error instanceof ApiError) || error.status !== 401) {
        return;
      }

      // No refresh configured (static-token provider): the 401 is final.
      // Report the dead session, but return undefined so the original
      // ApiError (status 401, server data) propagates — throwing a "can't
      // refresh" error here would replace it with something less useful.
      const refreshToken = provider.refreshToken?.bind(provider);
      if (!refreshToken) {
        try {
          await provider.onAuthFailure?.(error);
        } catch {
          // onAuthFailure must never break the error path it's reporting on.
        }
        return;
      }

      // Second 401 in a row, after we already refreshed once for this request —
      // the session itself is dead, not just an expired access token. Refreshing
      // again would loop forever if the server keeps saying 401.
      if (context.options.authRetried) {
        try {
          await provider.onAuthFailure?.(error);
        } catch {
          // onAuthFailure must never break the error path it's reporting on.
        }
        return;
      }

      // Refresh failing is reported the same way and propagates as the final
      // error (thrown here, caught by the core's plugin loop as `finalError`).
      let newToken: string;
      try {
        newToken = await singleFlightRefresh(refreshToken);
      } catch (refreshError) {
        try {
          await provider.onAuthFailure?.(
            refreshError instanceof Error
              ? refreshError
              : new Error(String(refreshError)),
          );
        } catch {
          // onAuthFailure must never break the error path it's reporting on.
        }
        throw refreshError;
      }

      context.options.authRetried = true;
      context.options.refreshedToken = newToken;
      return context.retry();
    },
  };
}
