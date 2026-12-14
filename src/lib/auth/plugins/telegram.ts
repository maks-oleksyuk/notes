import {
  createAuthorizationURL,
  validateAuthorizationCode,
  validateToken,
} from 'better-auth/oauth2';

import type { BetterAuthPlugin } from 'better-auth';
import type { OAuthProvider } from 'better-auth/oauth2';

interface TelegramOptions {
  /** The bot's client ID (BotFather → Bot Settings → Web Login). */
  clientId: string;
  clientSecret: string;
  /** Overridable only for tests. */
  issuer?: string;
}

/**
 * "Log in with Telegram" (OpenID Connect, code + PKCE) as one more provider of Better Auth's
 * `/sign-in/social`; `./social` then handles the callback. The code is exchanged here and the
 * signed `id_token` is checked against Telegram's JWKS (signature, issuer, audience, expiry).
 * The backend's `social.telegram` gets that verified `idToken` (Telegram gives no email).
 */
export const telegramPlugin = ({
  clientId,
  clientSecret,
  issuer = 'https://oauth.telegram.org',
}: TelegramOptions) => {
  const options = { clientId, clientSecret };
  const provider: OAuthProvider = {
    id: 'telegram',
    name: 'Telegram',
    // Never read: our callback takes no profile from the provider, the backend identifies the user.
    accountSubject: () => '',
    getUserInfo: () => Promise.resolve(null),
    createAuthorizationURL: ({
      state,
      codeVerifier,
      redirectURI,
      additionalParams,
    }) =>
      createAuthorizationURL({
        id: 'telegram',
        options,
        authorizationEndpoint: `${issuer}/auth`,
        state,
        codeVerifier,
        redirectURI,
        scopes: ['openid', 'profile'],
        additionalParams,
      }),
    validateAuthorizationCode: async ({ code, codeVerifier, redirectURI }) => {
      const tokens = await validateAuthorizationCode({
        code,
        codeVerifier,
        redirectURI,
        options,
        tokenEndpoint: `${issuer}/token`,
        authentication: 'basic',
      });
      if (tokens.idToken === undefined) {
        throw new Error('Telegram sent no id_token');
      }
      await validateToken(tokens.idToken, `${issuer}/.well-known/jwks.json`, {
        issuer,
        audience: clientId,
      });
      return tokens;
    },
  };

  return {
    id: 'telegram',
    init: (ctx) => ({
      context: { socialProviders: [...ctx.socialProviders, provider] },
    }),
  } satisfies BetterAuthPlugin;
};
