import { z } from 'zod';

/**
 * Real secrets — required, only ever read here.
 */

const schema = z.object({
  BETTER_AUTH_SECRET: z.string().min(1),
  BETTER_AUTH_URL: z.string().min(1),
  // Optional: Google sign-in is switched on only when both are set.
  GOOGLE_CLIENT_ID: z.string().min(1).optional(),
  GOOGLE_CLIENT_SECRET: z.string().min(1).optional(),
  // Same for Telegram (bot client ID + secret from BotFather → Web Login).
  TELEGRAM_CLIENT_ID: z.string().min(1).optional(),
  TELEGRAM_CLIENT_SECRET: z.string().min(1).optional(),
  // Same for reCAPTCHA v3 on email sign-in (the secret; the site key is NEXT_PUBLIC_*).
  RECAPTCHA_SECRET_KEY: z.string().min(1).optional(),
});

// `||`: an empty value (`GOOGLE_CLIENT_ID=`, as in .env.example) means "not set".
export const serverEnv = schema.parse({
  BETTER_AUTH_SECRET: process.env.BETTER_AUTH_SECRET,
  BETTER_AUTH_URL: process.env.BETTER_AUTH_URL,
  GOOGLE_CLIENT_ID: process.env.GOOGLE_CLIENT_ID || undefined,
  GOOGLE_CLIENT_SECRET: process.env.GOOGLE_CLIENT_SECRET || undefined,
  TELEGRAM_CLIENT_ID: process.env.TELEGRAM_CLIENT_ID || undefined,
  TELEGRAM_CLIENT_SECRET: process.env.TELEGRAM_CLIENT_SECRET || undefined,
  RECAPTCHA_SECRET_KEY: process.env.RECAPTCHA_SECRET_KEY || undefined,
});
