import { betterAuth } from 'better-auth';
import { nextCookies } from 'better-auth/next-js';

import { dummyJsonAuth } from '@/lib/api/dummyjson/auth/better-auth';
import { serverEnv } from '@/lib/env/server';

import {
  backendSession,
  credentialsPlugin,
  recaptchaPlugin,
  socialPlugin,
  telegramPlugin,
} from './plugins';

/**
 * The one file a project edits: which backend (`dummyJsonAuth`) and which sign-in methods.
 * Better Auth is only a session-cookie layer around that backend: no database, the session
 * (with the backend's tokens) lives in an encrypted JWE cookie. Core: ./plugins/session.ts.
 */
export const auth = betterAuth({
  secret: serverEnv.BETTER_AUTH_SECRET,
  baseURL: serverEnv.BETTER_AUTH_URL,
  emailAndPassword: { enabled: true },
  // Google is on only when its credentials are set.
  socialProviders:
    serverEnv.GOOGLE_CLIENT_ID !== undefined &&
    serverEnv.GOOGLE_CLIENT_SECRET !== undefined
      ? {
          google: {
            clientId: serverEnv.GOOGLE_CLIENT_ID,
            clientSecret: serverEnv.GOOGLE_CLIENT_SECRET,
            // Always show the account chooser, even with a single signed-in Google account.
            prompt: 'select_account',
          },
        }
      : {},
  // nextCookies must be last: it copies Set-Cookie into Next's cookie store.
  plugins: [
    // reCAPTCHA v3 on the paths of RECAPTCHA_ACTIONS (a no-op without RECAPTCHA_SECRET_KEY).
    recaptchaPlugin(),
    backendSession(dummyJsonAuth),
    credentialsPlugin(dummyJsonAuth),
    socialPlugin(dummyJsonAuth),
    // Telegram is on only when its credentials are set.
    ...(serverEnv.TELEGRAM_CLIENT_ID !== undefined &&
    serverEnv.TELEGRAM_CLIENT_SECRET !== undefined
      ? [
          telegramPlugin({
            clientId: serverEnv.TELEGRAM_CLIENT_ID,
            clientSecret: serverEnv.TELEGRAM_CLIENT_SECRET,
          }),
        ]
      : []),
    nextCookies(),
  ],
  session: {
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
