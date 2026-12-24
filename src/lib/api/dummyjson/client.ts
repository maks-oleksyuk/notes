// Import from `@/lib/http-client/core` / `@/lib/http-client/plugins` directly —
// a barrel that re-exported both core and this client would be a circular
// import (review.md A4); the root barrel was removed for exactly that reason.

import { sharedEnv } from '@/lib/env/shared';
import { HttpClient } from '@/lib/http-client/core';
import {
  logger,
  proxyHints,
  resolveLevel,
  sentry,
  validation,
} from '@/lib/http-client/plugins';

import { getDummyJsonBaseUrl } from './base-url';

import type { ApiRequestOptions } from '@/lib/http-client/core';

const { DUMMYJSON_API_LOG_LEVEL } = sharedEnv();

/**
 * The one `HttpClient` instance for the dummyjson.com demo API: the default
 * backend of the Better Auth template (`lib/auth`), a real live API, not a mock.
 *
 * In the browser this talks to our own `/api/dummyjson` proxy, which adds the
 * token from the session cookie (see `base-url.ts`, `app/api/dummyjson`); on the
 * server it talks to dummyjson.com directly. No token ever lives in browser JS.
 */
export const dummyJsonApi = new HttpClient(getDummyJsonBaseUrl(), {
  timeout: 10_000,
  retry: { limit: 3 },
  plugins: [
    logger({
      level: resolveLevel(DUMMYJSON_API_LOG_LEVEL),
      prefix: 'dummyjson',
    }),
    validation(),
    proxyHints(),
    sentry(),
  ],
});

/** Only what callers (e.g., a `queries.ts` threading a TanStack Query `signal`)
 * need to override per call — not the full `ApiRequestOptions`, so a caller
 * can't accidentally clobber `params` an entity's request already sets. */
export type RequestOverrides = Pick<ApiRequestOptions, 'signal'>;
