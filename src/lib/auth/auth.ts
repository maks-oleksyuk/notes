import { betterAuth } from 'better-auth';
import { nextCookies } from 'better-auth/next-js';

import { evexiaBackendAuth } from '@/lib/api/evexia/auth/backend-auth';
import { serverEnv } from '@/lib/env/server';

import { backendAuthPlugin } from './plugins/backend';

/**
 * Better Auth is only a session-cookie layer around a third-party backend: no
 * database, the session (with the backend's tokens in additionalFields) lives
 * in an encrypted JWE cookie. Sign-in/refresh logic: ./plugins/backend/; the backend itself: lib/api/evexia/auth/backend-auth.ts.
 */
export const auth = betterAuth({
  secret: serverEnv.BETTER_AUTH_SECRET,
  baseURL: serverEnv.BETTER_AUTH_URL,
  emailAndPassword: { enabled: true },
  // nextCookies must be last: it copies Set-Cookie into Next's cookie store.
  plugins: [backendAuthPlugin(evexiaBackendAuth), nextCookies()],
  session: {
    additionalFields: {
      accessToken: { type: 'string', required: false },
      refreshToken: { type: 'string', required: false },
    },
    storeSessionInDatabase: false,
    cookieCache: {
      enabled: true,
      // Stateless: a copied cookie can't be revoked, so keep it short (refreshCache slides it while in use).
      maxAge: 24 * 60 * 60,
      strategy: 'jwe',
      refreshCache: true,
    },
  },
});
