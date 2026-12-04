import { getRecaptchaToken } from '@/lib/recaptcha/client';

import type { BetterAuthClientPlugin } from 'better-auth/client';

/**
 * The browser half of `./recaptcha.ts`: adds a reCAPTCHA v3 token (`lib/recaptcha/client.ts`) as
 * `x-captcha-response` to every auth request on a protected path, asked for that path's action.
 * When to load the script is the page's call: `preloadRecaptcha()`.
 * Not in `plugins/index.ts` (that barrel is server-only): `client.ts` imports it by path.
 */

/**
 * Protected auth paths and their reCAPTCHA action. Both halves read this map, so a new
 * protected path is one line here (`'/sign-up/email': 'register'`). No server imports: the browser loads it.
 */
export const RECAPTCHA_ACTIONS: Record<string, string> = {
  '/sign-in/email': 'login',
};

export const recaptchaClient = () =>
  ({
    id: 'recaptcha',
    fetchPlugins: [
      {
        id: 'recaptcha',
        name: 'recaptcha',
        hooks: {
          async onRequest(context) {
            const { pathname } = new URL(context.url, window.location.origin);
            const path = Object.keys(RECAPTCHA_ACTIONS).find((protectedPath) =>
              pathname.endsWith(protectedPath),
            );
            if (path === undefined) {
              return context;
            }
            const token = await getRecaptchaToken(RECAPTCHA_ACTIONS[path]);
            if (token !== undefined) {
              context.headers.set('x-captcha-response', token);
            }
            return context;
          },
        },
      },
    ],
  }) satisfies BetterAuthClientPlugin;
