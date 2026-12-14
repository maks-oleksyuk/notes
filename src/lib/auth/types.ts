import type { auth } from './auth';

/**
 * The contract between this folder and a backend. Implement `BackendAuth` next to the
 * backend's API layer (`lib/api/<name>/auth/better-auth.ts`) and pass it to the plugins in `auth.ts`.
 *
 * Failures: throw what your HTTP client throws, as long as it has a numeric `status`
 * (see `errors.ts`): 400/401/403/422 = bad credentials / dead refresh token,
 * 429 = throttled (`Retry-After` is passed on), anything else = backend trouble.
 */

export interface BackendTokens {
  accessToken: string;
  refreshToken: string;
}

/** Who the backend says the user is: becomes the user of the session. */
export interface BackendUser {
  id: string;
  email: string;
  name: string;
  image?: string | null;
}

/** A sign-in the backend accepted (password or social): its tokens ride inside the session cookie. */
export interface BackendSession {
  tokens: BackendTokens;
  user: BackendUser;
}

/** What the OAuth provider handed over; `idToken` is already verified where the provider plugin says so (Telegram). */
export interface ProviderTokens {
  accessToken?: string;
  idToken?: string;
}

export interface BackendAuth {
  /** Email + password at the backend. Without it there is no password sign-in. */
  signIn?(credentials: {
    email: string;
    password: string;
  }): Promise<BackendSession>;

  /** Rotate the refresh token: the old one is dead after this. Needed by every session, however it began. */
  refresh(refreshToken: string): Promise<BackendTokens>;

  /**
   * Provider token(s) → backend session, per provider id (`google`, `telegram`).
   * A provider without an entry is off. A backend message like `PROVIDER_INACTIVE_USER`
   * reaches the page as `?error=`.
   */
  social?: Partial<
    Record<string, (tokens: ProviderTokens) => Promise<BackendSession>>
  >;
}

/**
 * Who is signed in: identity only (id, email, name, image). The one user type for server and client,
 * derived from the `betterAuth({...})` config, so a field added there shows up here.
 * Type-only import: no server code reaches the browser bundle.
 * Anything bigger than identity (profile, permissions) is fetched from the backend, not kept in the cookie.
 */
export type SessionUser = typeof auth.$Infer.Session.user;
