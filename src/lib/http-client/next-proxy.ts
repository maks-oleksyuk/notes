import { NextResponse } from 'next/server';

import { ApiError, TimeoutError } from './core';

import type { NextRequest } from 'next/server';
import type { HttpClient, HttpMethod } from './core';

const HTTP_METHODS: readonly string[] = [
  'HEAD',
  'QUERY',
  'GET',
  'POST',
  'PUT',
  'PATCH',
  'DELETE',
];

function isHttpMethod(method: string): method is HttpMethod {
  return HTTP_METHODS.includes(method);
}

const SLASHES = /[\\/]/u;

const SAFE_METHODS = new Set(['GET', 'HEAD']);

const BODY_METHODS = new Set(['POST', 'PUT', 'PATCH', 'QUERY']);

// Statuses the HTTP spec forbids a body on — `new Response(body, ...)` throws for them,
// and `NextResponse.json` always produces a body (even `null` serializes to the string "null").
const NULL_BODY_STATUSES = new Set([204, 205, 304]);

/** Repeated query keys (`?tag=a&tag=b`) forward as arrays — a plain
 * `[key, value]` loop would keep only the last value. */
function collectSearchParams(
  req: NextRequest,
): Record<string, string | string[]> {
  const params = req.nextUrl.searchParams;
  const keys = new Set(params.keys());
  const out: Record<string, string | string[]> = {};
  for (const key of keys) {
    const values = params.getAll(key);
    out[key] = values.length > 1 ? values : values[0];
  }
  return out;
}

function defaultHeaders(req: NextRequest): Record<string, string> {
  const authorization = req.headers.get('authorization');
  return authorization ? { Authorization: authorization } : {};
}

export interface NextProxyOptions {
  /**
   * Headers to forward upstream.
   * Defaults to relaying the browser's own `Authorization` header as-is.
   */
  headers?: (req: NextRequest) => Record<string, string>;
  /**
   * Accept `multipart/form-data` bodies and an `x-proxy-response: raw` request header
   * that returns the upstream body as a Blob instead of JSON (file uploads/downloads). Default false.
   */
  supportsFiles?: boolean;
  /**
   * CSRF guard for cookie-authenticated proxies: every method except GET/HEAD must carry
   * this exact `Origin` (e.g. `new URL(siteUrl).origin`); missing or foreign → 403.
   * Needed because SameSite=Lax doesn't stop sibling subdomains. Default: no check.
   */
  allowedOrigin?: string;
}

/**
 * Turns an `HttpClient` into a Next.js catch-all Route Handler that proxies
 * every method to it — the `toNextJsHandler(auth)` pattern from better-auth,
 * for our own server-side API clients.
 */
export function toNextJsProxyHandler(
  api: HttpClient | (() => HttpClient),
  options: NextProxyOptions = {},
) {
  // Not destructuring defaults: Biome's useStrictBooleanExpressions ignores them
  // and still types `supportsFiles` as `boolean | undefined` (biomejs/biome#12335).
  const buildHeaders = options.headers ?? defaultHeaders;
  const supportsFiles = options.supportsFiles ?? false;
  const { allowedOrigin } = options;

  async function handle(
    req: NextRequest,
    { params }: { params: Promise<{ path: string[] }> },
  ) {
    if (!isHttpMethod(req.method)) {
      return NextResponse.json(
        { message: 'Method not allowed' },
        { status: 405 },
      );
    }

    if (
      allowedOrigin !== undefined &&
      !SAFE_METHODS.has(req.method) &&
      req.headers.get('origin') !== allowedOrigin
    ) {
      return NextResponse.json({ message: 'Invalid origin' }, { status: 403 });
    }

    const { path } = await params;
    // `..%2F..%2Fx` decodes to ONE segment containing slashes; joined into the
    // upstream URL it would climb out of the client's base path.
    if (path.some((s) => s === '.' || s === '..' || SLASHES.test(s))) {
      return NextResponse.json({ message: 'Invalid path' }, { status: 400 });
    }
    // Re-encode each segment: Next decoded them once, and a raw `%2e%2e` or `?` in the
    // upstream URL would be read as `..` / a query string by `fetch`.
    const targetPath = `/${path.map(encodeURIComponent).join('/')}`;

    let body: unknown;
    if (BODY_METHODS.has(req.method)) {
      const contentType = req.headers.get('content-type') ?? '';
      if (supportsFiles && contentType.includes('multipart/form-data')) {
        body = await req.formData();
      } else {
        const text = await req.text();
        if (text !== '') {
          try {
            body = JSON.parse(text);
          } catch {
            return NextResponse.json(
              { message: 'Invalid JSON body' },
              { status: 400 },
            );
          }
        }
      }
    }

    const shouldReturnRaw =
      supportsFiles && req.headers.get('x-proxy-response') === 'raw';

    try {
      const client = typeof api === 'function' ? api() : api;
      const response = await client.request<Blob>(targetPath, {
        method: req.method,
        params: collectSearchParams(req),
        headers: buildHeaders(req),
        body,
        responseType: shouldReturnRaw ? 'blob' : 'json',
        // Tie the upstream call to the browser's own lifetime: tab closed /
        // TanStack aborting an unmounted query cancels it too.
        signal: req.signal,
      });
      if (NULL_BODY_STATUSES.has(response.status) || response.data === null) {
        return new NextResponse(null, { status: response.status });
      }
      if (shouldReturnRaw) {
        const headers = new Headers();
        const contentType = response.headers.get('content-type');
        const contentDisposition = response.headers.get('content-disposition');
        if (contentType !== null) {
          headers.set('Content-Type', contentType);
        }
        if (contentDisposition) {
          headers.set('Content-Disposition', contentDisposition);
        }
        return new NextResponse(response.data, {
          status: response.status,
          headers,
        });
      }
      return NextResponse.json(response.data, { status: response.status });
    } catch (error) {
      if (error instanceof ApiError) {
        const errorBody =
          error.data !== null && typeof error.data === 'object'
            ? error.data
            : { message: error.message };
        const headers = new Headers();
        // `Retry-After` is the one upstream header the browser side acts on
        // (its retry policy honors it on 429/503) — everything else stays behind the proxy on purpose.
        const retryAfter = error.headers?.get('retry-after');
        if (retryAfter) {
          headers.set('Retry-After', retryAfter);
        }
        return NextResponse.json(errorBody, { status: error.status, headers });
      }
      // The browser aborted (see `signal` above) — nobody is listening for this response.
      // 499 is nginx's "client closed request" convention.
      if (error instanceof Error && error.name === 'AbortError') {
        return new NextResponse(null, { status: 499 });
      }
      if (error instanceof TimeoutError) {
        return NextResponse.json(
          { message: 'Upstream timeout' },
          { status: 504 },
        );
      }
      return NextResponse.json({ message: 'Proxy error' }, { status: 502 });
    }
  }

  return {
    GET: handle,
    POST: handle,
    PATCH: handle,
    PUT: handle,
    DELETE: handle,
  };
}
