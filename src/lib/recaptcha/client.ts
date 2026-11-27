import { clientEnv } from '@/lib/env/client';

/**
 * reCAPTCHA v3 in the browser, for any form: sign-in, sign-up, feedback, contact…
 * Invisible (no widget): Google scores the visitor, the server checks the score.
 *
 * - `preloadRecaptcha()`: the page decides WHEN the script loads (a form mounts or gets focus).
 *   v3 scores better when it has watched the page for a while before the submit.
 * - `getRecaptchaToken(action)`: a fresh token per submit (single-use, lives 2 minutes).
 *   Loads the script itself if nobody preloaded it, so a form never breaks, it only scores worse.
 *
 * Without `NEXT_PUBLIC_RECAPTCHA_SITE_KEY` both do nothing (token: undefined).
 * Auth requests get their token from `lib/auth/plugins/recaptcha-client.ts`; other forms call
 * `getRecaptchaToken` and send it along to their Server Action / Route Handler, which checks it
 * with `verifyRecaptcha` from `./server.ts` (same action name on both sides).
 */

const siteKey = clientEnv.RECAPTCHA_SITE_KEY || undefined;

interface Grecaptcha {
  ready: (callback: () => void) => void;
  execute: (siteKey: string, options: { action: string }) => Promise<string>;
}

let recaptchaScript: Promise<void> | undefined;

function loadRecaptcha(key: string) {
  recaptchaScript ??= new Promise<void>((resolve, reject) => {
    const script = document.createElement('script');
    script.src = `https://www.google.com/recaptcha/api.js?render=${key}`;
    script.onload = () => resolve();
    script.onerror = () => {
      // Not cached: the next call (a retry, the submit) loads it again.
      recaptchaScript = undefined;
      script.remove();
      reject(new Error('reCAPTCHA failed to load'));
    };
    document.head.append(script);
  });
  return recaptchaScript;
}

export function preloadRecaptcha() {
  if (siteKey !== undefined) {
    // A failed preload is retried by getRecaptchaToken at submit.
    // biome-ignore lint/nursery/useAwaitInsteadOfThen: fire-and-forget, callers don't await a preload.
    loadRecaptcha(siteKey).catch(() => undefined);
  }
}

/** `action` names the form (`login`, `feedback`; letters, `_` and `/` only): Google reports it back, the server checks it. */
export async function getRecaptchaToken(action: string) {
  if (siteKey === undefined) {
    return;
  }
  await loadRecaptcha(siteKey);
  const { grecaptcha } = window as unknown as { grecaptcha: Grecaptcha };
  await new Promise<void>((resolve) => {
    grecaptcha.ready(resolve);
  });
  return grecaptcha.execute(siteKey, { action });
}
