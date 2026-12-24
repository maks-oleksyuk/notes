# Better Auth over a third-party backend

Better Auth is used only as a **session-cookie layer**. The password and the tokens belong to the
backend; there is no database. The backend's access/refresh tokens sit inside an encrypted cookie
(JWE) and never reach browser JS.

## How it works

```mermaid
sequenceDiagram
    participant B as Browser
    participant N as Next.js
    participant API as Backend

    Note over B,API: 1. Sign in
    B->>N: POST /api/auth/sign-in/email
    N->>API: BackendAuth.signIn(email, password)
    API-->>N: access + refresh token
    N-->>B: Set-Cookie (tokens inside, encrypted)

    Note over B,API: 2. Data request
    B->>N: GET /api/<name>/orders (cookie)
    N->>API: GET /orders + Bearer token from the cookie
    API-->>N: 200
    N-->>B: 200

    Note over B,API: 3. Token expired
    B->>N: GET /api/<name>/orders
    N->>API: GET /orders (old token)
    API-->>N: 401
    N->>API: BackendAuth.refresh(refreshToken)
    API-->>N: new tokens
    N->>API: GET /orders (new token)
    N-->>B: 200 + Set-Cookie (new tokens)
```

The browser only ever talks to Next.js. Next.js adds the token, refreshes it on a 401 and replays the request.

### Social sign-in (Google)

```mermaid
sequenceDiagram
    participant B as Browser
    participant N as Next.js
    participant G as Google
    participant API as Backend

    B->>N: POST /api/auth/sign-in/social {provider: google}
    N-->>B: Google URL + state cookie
    B->>G: user signs in at Google
    G-->>B: redirect /api/auth/callback/google?code&state
    B->>N: GET /api/auth/callback/google
    N->>G: code → Google access token
    N->>API: POST /social-login/google {token}
    API-->>N: access + refresh token
    N-->>B: 302 to the page + Set-Cookie (the same session as a password sign-in)
```

### Telegram (OpenID Connect)

The same flow, one more provider. `plugins/telegram.ts` adds `telegram` to Better Auth's `/sign-in/social`; the callback is
`plugins/social.ts` again. The difference is what is checked: Telegram signs an `id_token`, and the plugin verifies it against
Telegram's JWKS (signature, issuer, audience, expiry) before the backend ever sees it: map it to a backend call in `social.telegram` of your `BackendAuth` (it gets `{ idToken }`; Google gets `{ accessToken, idToken }`). Telegram gives no email.

After this the session is identical to a password one: the proxy, refresh and `get-session` don't care how you signed in.
A failure redirects back to the page as `?error=<CODE>`: the backend's own code if it sends one
(`PROVIDER_INACTIVE_USER`), else `TOO_MANY_ATTEMPTS`, `SOCIAL_LOGIN_REJECTED`, `SERVICE_UNAVAILABLE`, `oauth_exchange_failed`.

## Files

```text
src/lib/auth/                    generic: copy as is
  auth.ts                        THE one file a project edits: which BackendAuth, which sign-in methods, env switches
  types.ts                       the contract: BackendAuth (refresh, signIn?, social?), BackendSession, SessionUser
  errors.ts                      ERROR_CODES + how a backend failure becomes an answer (any error with a numeric status)
  server.ts                      the session in the app: getSession() (cached per request), getUser(), requireSession(loginUrl)
  proxy.ts                       createBackendProxy(baseUrl): Bearer from the cookie, refresh on 401, Origin check
  client-ip.ts                   clientIpHeaders(): the visitor's IP for your own backend's limits (createBackendProxy: forwardClientIp)
  client.ts                      browser side: authClient + signIn/signInSocial/signOut mutations
  plugins/index.ts               one import for all plugins (server-only)
  plugins/session.ts             the core, always on: tokens in the cookie, stripped from get-session, backendRefresh,
                                 every Better Auth route nobody serves closed (404); startSession() for sign-in plugins
  plugins/rotator.ts             refresh tokens are single-use: parallel requests share one refresh
  plugins/credentials.ts         /sign-in/email → BackendAuth.signIn
  plugins/social.ts              /callback/:id: code → provider tokens → BackendAuth.social[provider]
  plugins/telegram.ts            Telegram as a provider of /sign-in/social (code + PKCE, id_token checked via JWKS)
  plugins/recaptcha.ts           reCAPTCHA v3 on auth paths: verifyRecaptcha before the handler, per-path action
  plugins/recaptcha-client.ts    its browser half (client-only) + RECAPTCHA_ACTIONS, the path → action map both halves read
```

Outside this folder, copy along: `lib/recaptcha/` (reCAPTCHA v3 for any form: `client.ts` gets tokens, `server.ts` verifies them; auth uses it too) and `lib/http-client` (proxy.ts).

`text`

Sign-in plugins import `startSession` from `plugins/session.ts` and never each other.

### Closed routes

Without a database Better Auth runs on an in-memory one, so its own `/sign-up/email`, `/update-user`,
`/change-password`… would work and hand out sessions the backend never saw. `backendSession` answers 404
to every route except `/sign-in/social`, `/get-session`, `/sign-out`, `/error`, `/ok` and the endpoints of the
plugins in `auth.ts` (a plugin you add is open automatically).

The backend-specific part lives next to the backend's API layer, not here:

```text
src/lib/api/<name>/auth/better-auth.ts       a BackendAuth: the backend's requests behind refresh/signIn/social
src/app/api/auth/[...all]/route.ts           toNextJsHandler(auth)
src/app/api/<name>/[...path]/route.ts        createBackendProxy(<backend base URL>); the folder name is the browser prefix
```

## New project

Out of the box it signs in against the public dummyjson.com (email `emilys@demo.test`, password `emilyspass`; Google and Telegram
sign in as that user), so you can try everything before writing an adapter. Data calls: `/api/dummyjson/auth/me`.

1. Copy `lib/auth/` and the two route files.
2. Set `BETTER_AUTH_SECRET` and `BETTER_AUTH_URL` (read through `serverEnv`).
3. Write the backend's API layer in `lib/api/<name>/`: login, refresh-token, and a "who am I" request.
4. Write `lib/api/<name>/auth/better-auth.ts`: `export const myAuth = { refresh, signIn, social } satisfies BackendAuth`
   (see `lib/api/dummyjson/auth/better-auth.ts`, the demo backend this template ships with). Throw your HTTP client's error
   as it comes, it only needs a numeric `status`: 400/401/403/422 = bad credentials or a dead refresh token,
   429 = throttled (`Retry-After` is passed on), anything else = backend trouble.
5. Wire it: pass it to `backendSession(...)`, `credentialsPlugin(...)` and `socialPlugin(...)` in `auth.ts` and the base URL to `createBackendProxy(...)` in the proxy route.
6. Google (optional): in Google Cloud Console create an OAuth client and register the redirect URI
   `<BETTER_AUTH_URL>/api/auth/callback/google`; set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`
   (without them Google stays off). The button: `useMutation(authMutations.signInSocial())`.
7. Telegram (optional): in BotFather open the bot → Bot Settings → Web Login, add the redirect URI
   `<BETTER_AUTH_URL>/api/auth/callback/telegram`, copy the client ID and secret into `TELEGRAM_CLIENT_ID` and
   `TELEGRAM_CLIENT_SECRET`. The button: `signInSocial` with `provider: 'telegram'`.
8. reCAPTCHA v3 (optional): set `NEXT_PUBLIC_RECAPTCHA_SITE_KEY` and `RECAPTCHA_SECRET_KEY` (both or none; without them it is off).
   `RECAPTCHA_ACTIONS` in `plugins/recaptcha-client.ts` maps each protected auth path to its action (`/sign-in/email` → `login`;
   sign-up would be `'/sign-up/email': 'register'`). The browser half (`recaptchaClient` in `client.ts`) sends a token for that
   action as `x-captcha-response`; the server half (`recaptchaPlugin` in `auth.ts`) checks it with `verifyRecaptcha` (min score 0.5)
   before the backend is called: no token → 400 `MISSING_RESPONSE`, a bad one → 403 `VERIFICATION_FAILED`, Google down → 503.
   Call `preloadRecaptcha()` (`lib/recaptcha/client.ts`) when the form mounts or gets focus: v3 scores better with time to watch.
   Social sign-in is not covered (the callback is a GET without headers; the provider screens bots itself).
9. In the UI: `useMutation(authMutations.signIn())` and `authClient.useSession()`. On sign-out call `queryClient.clear()`:
   the query cache still holds the previous user's data.

## Where the user lives

- **In the session (cookie): identity only**: `id`, `email`, `name`, `image`. Type: `SessionUser` from `lib/auth/types.ts`, the same on server and client.
  Need one more field (a role, say)? Add it to `BackendUser`, set it in the adapter's `toSession`, declare it in `auth.ts` as
  `user: { additionalFields: { role: { type: 'string', required: true, input: false } } }` and pass `plugins: [inferAdditionalFields<typeof auth>()]`
  to `createAuthClient` in `client.ts`; `SessionUser` picks it up. Such a field is a snapshot for up to 24 h: fine for the UI (menus, redirects),
  the backend must still enforce access on every call.
- **Image:** `BackendUser.image` (an avatar URL) goes into `user.image`; never put the image itself in the cookie (size limit).
- **Date:** `additionalFields: { x: { type: 'date' } }` works: on the server it is a real `Date`, over HTTP an ISO string. A date
  without a time (a birthday) drifts by the time zone as a `Date` (`1996-05-30` became `1996-05-29T21:00Z`): keep it as a string `YYYY-MM-DD`.
- **Everything bigger (profile, permissions, clinic…) is fetched from the backend**, with its type in the backend's API layer.
  The cookie is a snapshot for up to 24 h and has a size limit (the tokens already take most of it).
- Server: `getUser()` / `getSession()` / `requireSession('/uk/login')`. The server-side session also carries the backend's tokens
  (its type hides them): pass `getUser()` or `session.user` to Client Components, never the whole session.
- Client: `authClient.useSession().data.user`.

## What it guarantees

Each point was tested against a mock backend.

- `get-session` never returns the tokens; server-side `auth.api.getSession({ headers })` still sees them.
- 5–50 parallel requests with an expired token cause **one** refresh.
- A failed refresh doesn't stick. 429/5xx never log anyone out; only a rejected refresh token does.
- A stale cookie (a request that started before a rotation) gets 401 `STALE_SESSION` and doesn't clear the fresh cookie.
- The proxy rejects `..` and slashes in the path and re-encodes segments; writes need the site's own `Origin` (`allowedOrigin`).
- Sign-in input is bounded (email 254, password 256). Wrong password, throttling and an outage are 401, 429 and 502.
- A tampered, missing or truncated cookie ends as a plain 401, not a 500.

## Known limits

- **One backend per app.** The plugins override Better Auth's own `signInEmail` and `callbackOAuth`, the session holds one token pair and the proxy one base URL. Two backends in one app need a plugin per backend (own paths, tokens kept per backend id); the adapter contract would not change.
- **Rotation memory is per process.** Several Next instances need a shared store (Redis) or a lock.
- **A lost refresh answer burns the token.** The backend rotated it, our timeout fired, and the next request logs the user out. Only the backend can make refresh idempotent.
- **Sign-out can't revoke a copied cookie** (stateless): it lives until `cookieCache.maxAge` (24 h). Call a backend logout in `better-auth.ts` if one exists.
- **Refresh only works in a Route Handler or Server Action** (an RSC render can't write cookies), which is why data goes through the proxy.
