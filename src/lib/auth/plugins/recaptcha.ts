import { defineErrorCodes } from 'better-auth';
import { APIError, createAuthMiddleware } from 'better-auth/api';

import { verifyRecaptcha } from '@/lib/recaptcha/server';

import { RECAPTCHA_ACTIONS } from './recaptcha-client';

import type { BetterAuthPlugin } from 'better-auth';

/**
 * reCAPTCHA v3 on auth endpoints: each protected path (`RECAPTCHA_ACTIONS`) is checked with its
 * own action before its handler runs, so the backend never sees a request that failed.
 * Only HTTP requests: a server-side `auth.api.*` call has no browser behind it (a Server Action
 * that calls it on a user's behalf checks `verifyRecaptcha` itself).
 * Without `RECAPTCHA_SECRET_KEY` every check passes.
 */

const ERROR_CODES = defineErrorCodes({
  MISSING_RESPONSE: 'Missing CAPTCHA response',
  VERIFICATION_FAILED: 'Captcha verification failed',
  CAPTCHA_UNAVAILABLE: 'Captcha service unavailable',
});

export const recaptchaPlugin = () =>
  ({
    id: 'recaptcha',
    $ERROR_CODES: ERROR_CODES,
    hooks: {
      before: [
        {
          matcher: (ctx) =>
            ctx.request !== undefined &&
            ctx.path !== undefined &&
            Object.hasOwn(RECAPTCHA_ACTIONS, ctx.path),
          handler: createAuthMiddleware(async (ctx) => {
            const result = await verifyRecaptcha(
              ctx.headers?.get('x-captcha-response'),
              RECAPTCHA_ACTIONS[ctx.path],
            );
            if (result.ok) {
              return;
            }
            if (result.reason === 'missing') {
              throw new APIError('BAD_REQUEST', ERROR_CODES.MISSING_RESPONSE);
            }
            if (result.reason === 'unavailable') {
              throw new APIError(
                'SERVICE_UNAVAILABLE',
                ERROR_CODES.CAPTCHA_UNAVAILABLE,
              );
            }
            throw new APIError('FORBIDDEN', ERROR_CODES.VERIFICATION_FAILED);
          }),
        },
      ],
    },
  }) satisfies BetterAuthPlugin;
