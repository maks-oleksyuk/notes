import { mutationOptions } from '@tanstack/react-query';
import { createAuthClient } from 'better-auth/react';

/** Same-origin, so no baseURL: requests go to `/api/auth/*`. */
export const authClient = createAuthClient();

/** A failed sign-in: `message` comes from the server, `retryAfter` is set on 429. */
export type SignInError = Error & { status: number; retryAfter?: number };

// Sign-in/out go through Better Auth (`/api/auth/*`): the password is checked
// by the backend inside the Better Auth plugin, the browser never sees a token.
export const authMutations = {
  signIn: () =>
    mutationOptions<unknown, SignInError, { email: string; password: string }>({
      mutationKey: ['auth', 'sign-in'] as const,
      mutationFn: async (credentials) => {
        const { data, error } = await authClient.signIn.email(credentials);
        if (error) {
          throw Object.assign(new Error(error.message), error);
        }
        return data;
      },
      // A failed login is an answer, not a glitch: never replay a password POST.
      retry: false,
    }),

  signOut: () =>
    mutationOptions({
      mutationKey: ['auth', 'sign-out'] as const,
      mutationFn: () => authClient.signOut(),
    }),
};
