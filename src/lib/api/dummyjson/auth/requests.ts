import { dummyJsonApi } from '../client';
import { dummyJsonUrls } from '../urls';

import type { RequestOverrides } from '../client';
import type { AuthUser } from './types';

/** Raw request functions — one HTTP call each, throw-style (see
 * core/safe.ts for the error-as-value alternative). Sign-in/out and refresh
 * live in `lib/auth` (Better Auth + `better-auth.ts`), not here. */

/** Who is signed in. Browser: the `/api/dummyjson` proxy adds the token from the session cookie. */
export function getCurrentUser(overrides?: RequestOverrides) {
  return dummyJsonApi.get<AuthUser>(dummyJsonUrls.auth.me(), overrides);
}
