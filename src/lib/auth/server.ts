import { headers } from 'next/headers';
import { redirect } from 'next/navigation';
import { cache } from 'react';

import { auth } from './auth';

/**
 * Reading the session in the app. Server only (Server Components, Route Handlers, Server Actions).
 * `cache`: one cookie decryption per request, however many components ask.
 *
 * At runtime the session also carries the backend's tokens (its type doesn't show them):
 * never pass the whole object to a Client Component, pass `getUser()` / `session.user`.
 */
export const getSession = cache(async () =>
  auth.api.getSession({ headers: await headers() }),
);

/** Who is signed in, or null. Safe to hand to a Client Component. */
export async function getUser() {
  return (await getSession())?.user ?? null;
}

/** The session, or a redirect to `loginUrl` (include the locale yourself: `/uk/login`). */
export async function requireSession(loginUrl: string) {
  const session = await getSession();
  if (session === null) {
    redirect(loginUrl);
  }
  return session;
}
