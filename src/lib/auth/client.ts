import { mutationOptions } from '@tanstack/react-query';
import { createAuthClient } from 'better-auth/react';

import { recaptchaClient } from './plugins/recaptcha-client';

/** Same-origin, so no baseURL: requests go to `/api/auth/*`. */
export const authClient = createAuthClient({
  plugins: [recaptchaClient()],
});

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

  /** Redirects to the provider; the page comes back with the session cookie (or `?error=`). */
  signInSocial: () =>
    mutationOptions<
      unknown,
      Error,
      { provider: 'google' | 'telegram'; callbackURL: string; locale: string }
    >({
      mutationKey: ['auth', 'sign-in', 'social'] as const,
      mutationFn: async ({ locale, ...params }) => {
        const { data, error } = await authClient.signIn.social({
          ...params,
          // The provider's own pages in the site's language (Google: hl, Telegram: lang).
          additionalParams: {
            [params.provider === 'google' ? 'hl' : 'lang']: locale,
          },
          // Failures come back to the same page as `?error=`, not to Better Auth's own error page.
          errorCallbackURL: params.callbackURL,
        });
        if (error) {
          throw new Error(error.message);
        }
        return data;
      },
      retry: false,
    }),

  /** Then clear the app's query cache (`queryClient.clear()` in `onSuccess`): it holds the previous user's data. */
  signOut: () =>
    mutationOptions({
      mutationKey: ['auth', 'sign-out'] as const,
      mutationFn: () => authClient.signOut(),
    }),
};
