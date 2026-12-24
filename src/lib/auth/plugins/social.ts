import { createAuthEndpoint } from 'better-auth/api';
import { parseState } from 'better-auth/oauth2';
import { z } from 'zod';

import { toErrorCode } from '../errors';
import { startSession } from './session';

import type { BetterAuthPlugin } from 'better-auth';
import type { BackendAuth, ProviderTokens } from '../types';

/**
 * Social sign-in over a third-party backend. Better Auth's `/sign-in/social` sends the user
 * to the provider; this plugin replaces its `/callback/:id` (which would create a user in a
 * database we don't have): code → provider tokens → backend session → the same cookie as a password sign-in.
 * Every failure redirects to the `errorCallbackURL` of the sign-in as `?error=<CODE>` (without one: Better Auth's error page).
 */
export const socialPlugin = ({
  social,
}: Required<Pick<BackendAuth, 'social'>>) =>
  ({
    id: 'social',
    endpoints: {
      callbackOAuth: createAuthEndpoint(
        '/callback/:id',
        {
          method: 'GET',
          query: z.object({
            code: z.string().optional(),
            state: z.string().optional(),
            error: z.string().optional(),
          }),
        },
        async (ctx) => {
          const { code, state, error } = ctx.query;
          if (state === undefined) {
            throw ctx.redirect(
              `${ctx.context.baseURL}/error?error=state_not_found`,
            );
          }
          // Checks the state against its cookie; redirects to Better Auth's error page itself if it doesn't match.
          const { codeVerifier, callbackURL, errorURL } = await parseState(ctx);
          const back = (reason: string) => {
            // Optional only in its type: `parseState` fills it in.
            const url = new URL(errorURL as string, ctx.context.baseURL);
            url.searchParams.set('error', reason);
            return ctx.redirect(url.toString());
          };

          if (error !== undefined || code === undefined) {
            throw back(error ?? 'no_code');
          }
          const provider = ctx.context.socialProviders.find(
            (p) => p.id === ctx.params.id,
          );
          // Checked before the code exchange: a provider the backend doesn't take costs no round trip.
          const signIn = social[ctx.params.id];
          if (provider === undefined || signIn === undefined) {
            throw back('provider_not_found');
          }

          let tokens: ProviderTokens | null;
          try {
            tokens = await provider.validateAuthorizationCode({
              code,
              codeVerifier,
              redirectURI: `${ctx.context.baseURL}/callback/${provider.id}`,
            });
          } catch (exchangeError) {
            ctx.context.logger.error(
              'OAuth code exchange failed',
              exchangeError,
            );
            throw back('oauth_exchange_failed');
          }
          if (!(tokens?.accessToken || tokens?.idToken)) {
            throw back('oauth_exchange_failed');
          }

          try {
            await startSession(
              ctx,
              await signIn({
                accessToken: tokens.accessToken,
                idToken: tokens.idToken,
              }),
            );
          } catch (backendError) {
            throw back(toErrorCode(backendError));
          }
          throw ctx.redirect(
            new URL(callbackURL, ctx.context.baseURL).toString(),
          );
        },
      ),
    },
  }) satisfies BetterAuthPlugin;
