import { createAuthEndpoint } from 'better-auth/api';
import { z } from 'zod';

import { toAuthError } from '../errors';
import { startSession } from './session';

import type { BetterAuthPlugin } from 'better-auth';
import type { BackendAuth } from '../types';

/** Email + password: replaces Better Auth's own /sign-in/email, the password goes to the backend. */
export const credentialsPlugin = ({
  signIn,
}: Required<Pick<BackendAuth, 'signIn'>>) =>
  ({
    id: 'credentials',
    endpoints: {
      signInEmail: createAuthEndpoint(
        '/sign-in/email',
        {
          method: 'POST',
          // Bounded: the body is relayed to the backend as is.
          body: z.object({
            email: z.email().max(254),
            password: z.string().min(1).max(256),
          }),
        },
        async (ctx) => {
          try {
            const user = await startSession(ctx, await signIn(ctx.body));
            return ctx.json({ user });
          } catch (error) {
            throw toAuthError(error);
          }
        },
      ),
    },
  }) satisfies BetterAuthPlugin;
