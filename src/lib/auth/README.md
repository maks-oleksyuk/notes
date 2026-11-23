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
    N->>API: backendAuth.signIn(email, password)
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
    N->>API: backendAuth.refresh(refreshToken)
    API-->>N: new tokens
    N->>API: GET /orders (new token)
    N-->>B: 200 + Set-Cookie (new tokens)
```

The browser only ever talks to Next.js. Next.js adds the token, refreshes it on a 401 and replays the request.

## Files

```text
src/lib/auth/                    generic: copy as is
  auth.ts                        betterAuth({...}): no DB, JWE cookie, plugins   (1 line names the backend)
  proxy.ts                       createBackendProxy(baseUrl): Bearer from the cookie, refresh on 401, Origin check
  client.ts                      browser side: authClient + signIn/signOut mutations
  plugins/backend/
    index.ts                     the Better Auth plugin: sign-in, refresh, error codes
    rotator.ts                   refresh tokens are single-use: parallel requests share one refresh
    types.ts                     the BackendAuth contract: signIn() and refresh()
```

The backend-specific part lives next to the backend's API layer, not here:

```text
src/lib/api/<name>/auth/backend-auth.ts      implements BackendAuth with the backend's requests
src/app/api/auth/[...all]/route.ts           toNextJsHandler(auth)
src/app/api/<name>/[...path]/route.ts        createBackendProxy(<backend base URL>); the folder name is the browser prefix
```

## New project

1. Copy `lib/auth/` and the two route files.
2. Set `BETTER_AUTH_SECRET` and `BETTER_AUTH_URL` (read through `serverEnv`).
3. Write the backend's API layer in `lib/api/<name>/`: login, refresh-token, and a "who am I" request.
4. Write `lib/api/<name>/auth/backend-auth.ts`: a `BackendAuth` with `signIn()` and `refresh()`
   (see `lib/api/evexia/auth/backend-auth.ts`). Throw `ApiError` as it comes: 400/401/403/422 = bad
   credentials or a dead refresh token, 429 = throttled (`Retry-After` is passed on), anything else = backend trouble.
5. Wire it: pass it to `backendAuthPlugin(...)` in `auth.ts` and the base URL to `createBackendProxy(...)` in the proxy route.
6. In the UI: `useMutation(authMutations.signIn())` and `authClient.useSession()`.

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

- **Rotation memory is per process.** Several Next instances need a shared store (Redis) or a lock.
- **A lost refresh answer burns the token.** The backend rotated it, our timeout fired, and the next request logs the user out. Only the backend can make refresh idempotent.
- **Sign-out can't revoke a copied cookie** (stateless): it lives until `cookieCache.maxAge` (24 h). Call a backend logout in `backend-auth.ts` if one exists.
- **Refresh only works in a Route Handler or Server Action** (an RSC render can't write cookies), which is why data goes through the proxy.
