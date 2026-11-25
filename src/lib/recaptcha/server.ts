import { serverEnv } from '@/lib/env/server';

/**
 * Checks a reCAPTCHA v3 token with Google, for any form (auth: `lib/auth/plugins/recaptcha.ts`;
 * feedback, contact…: call it first thing in the Server Action / Route Handler).
 *
 * Without `RECAPTCHA_SECRET_KEY` reCAPTCHA is off and every check passes (the browser then has
 * no site key either). The origin is checked by Google itself ("Verify the origin of reCAPTCHA
 * solutions", on by default in the key's settings).
 */

const SITEVERIFY = 'https://www.google.com/recaptcha/api/siteverify';

interface SiteverifyAnswer {
  success: boolean;
  score?: number;
  action?: string;
  'error-codes'?: string[];
}

async function siteverify(secret: string, token: string) {
  try {
    const response = await fetch(SITEVERIFY, {
      method: 'POST',
      body: new URLSearchParams({ secret, response: token }),
      signal: AbortSignal.timeout(5000),
    });
    return response.ok ? ((await response.json()) as SiteverifyAnswer) : null;
  } catch {
    return null;
  }
}

export type RecaptchaResult =
  | { ok: true }
  /** missing: no token; rejected: bad/expired token, wrong action or low score; unavailable: Google didn't answer. */
  | { ok: false; reason: 'missing' | 'rejected' | 'unavailable' };

/** `action` must be the one the browser asked the token for (`getRecaptchaToken(action)`). */
export async function verifyRecaptcha(
  token: string | null | undefined,
  action: string,
  { minScore = 0.5 } = {},
): Promise<RecaptchaResult> {
  const secret = serverEnv.RECAPTCHA_SECRET_KEY;
  if (secret === undefined) {
    return { ok: true };
  }
  if (token === undefined || token === null || token === '') {
    return { ok: false, reason: 'missing' };
  }
  // Fails closed: no answer from Google is not a pass.
  const answer = await siteverify(secret, token);
  if (answer === null) {
    return { ok: false, reason: 'unavailable' };
  }
  const passed =
    answer.success &&
    answer.action === action &&
    (answer.score ?? 0) >= minScore;
  return passed ? { ok: true } : { ok: false, reason: 'rejected' };
}
