import { z } from 'zod';

/**
 * `NEXT_PUBLIC_*` vars — safe to import from client components.
 */

const schema = z.object({
  SENTRY_DSN: z.string().optional(),
  RECAPTCHA_SITE_KEY: z.string().optional(),
});

export const clientEnv = schema.parse({
  SENTRY_DSN: process.env.NEXT_PUBLIC_SENTRY_DSN,
  RECAPTCHA_SITE_KEY: process.env.NEXT_PUBLIC_RECAPTCHA_SITE_KEY,
});
