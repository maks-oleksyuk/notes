import { dummyJsonApi } from '../client';
import { dummyJsonUrls } from '../urls';
import { authUserSchema } from './types';

import type { RequestOverrides } from '../client';

/** Raw request functions — one HTTP call each, throw-style (see
 * core/safe.ts for the error-as-value alternative). Sign-in/out and refresh
 * live in `lib/auth` (Better Auth + `better-auth.ts`), not here. */

/** Who is signed in. Browser: the `/api/dummyjson` proxy adds the token from the session cookie. */
export function getCurrentUser(overrides?: RequestOverrides) {
  return dummyJsonApi.get(dummyJsonUrls.auth.me(), {
    ...overrides,
    schema: authUserSchema,
  });
}
