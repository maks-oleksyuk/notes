export interface BackendTokens {
  accessToken: string;
  refreshToken: string;
}

export interface BackendUser {
  id: string;
  email: string;
  name: string;
}

/**
 * Everything the auth layer needs to know about a backend. Implement it next to
 * the backend's API layer: `lib/api/<name>/auth/backend-auth.ts`.
 *
 * Failures: throw the `ApiError` of `@/lib/http-client/core` as it comes.
 * 400/401/403/422 = bad credentials / dead refresh token, 429 = throttled
 * (`Retry-After` is passed on), anything else = backend trouble.
 */
export interface BackendAuth {
  /** Check the credentials; return the backend's tokens and who the user is. */
  signIn(credentials: {
    email: string;
    password: string;
  }): Promise<{ tokens: BackendTokens; user: BackendUser }>;
  /** Rotate the refresh token: the old one is dead after this. */
  refresh(refreshToken: string): Promise<BackendTokens>;
}
