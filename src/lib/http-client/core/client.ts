import {
  buildBody,
  buildHeaders,
  buildUrl,
  generateRequestId,
  headersToRecord,
  parseErrorData,
  parseResponseData,
  toRequestInit,
} from '@/lib/http-client/utils';

import { ApiError, NetworkError, ParseError, TimeoutError } from './errors';
import { nextRetry, resolveRetry } from './retry-policy';

import type {
  ApiPlugin,
  ApiRequestOptions,
  ApiResponse,
  HttpMethod,
  InferSchema,
} from './types';

const TRAILING_SLASHES_RE = /\/+$/u;

// Backoff wait that the caller's AbortSignal can interrupt — otherwise a canceled request
// sits out the full backoff (Retry-After can ask for minutes) before one more doomed attempt.
const sleep = (ms: number, signal?: AbortSignal) =>
  new Promise<void>((resolve, reject) => {
    if (signal?.aborted) {
      reject(toAbortError(signal.reason));
      return;
    }
    const onAbort = () => {
      clearTimeout(timer);
      reject(toAbortError(signal?.reason));
    };
    const timer = setTimeout(() => {
      signal?.removeEventListener('abort', onAbort);
      resolve();
    }, ms);
    signal?.addEventListener('abort', onAbort, { once: true });
  });

// The caller's abort reason as an Error. Anything that isn't one already (`abort('why')`) becomes an
// 'AbortError': observers tell a cancellation from a failure by that name.
function toAbortError(reason: unknown): Error {
  if (reason instanceof Error) {
    return reason;
  }
  const error = new Error(
    typeof reason === 'string' ? reason : 'This operation was aborted',
    { cause: reason },
  );
  error.name = 'AbortError';
  return error;
}

// Types whatever `fetch` or a body read rejected with. The caller's own signal comes first: its reason
// can be anything, including a 'TimeoutError' (AbortSignal.timeout), and must never look retryable.
function toTransportError(
  error: unknown,
  url: string,
  { signal, timeout }: ApiRequestOptions,
): Error {
  if (signal?.aborted) {
    return toAbortError(signal.reason);
  }
  // `name` check, not `instanceof DOMException` — some runtimes reject with a plain Error.
  if (error instanceof Error && error.name === 'AbortError') {
    return error;
  }
  if (error instanceof Error && error.name === 'TimeoutError') {
    return new TimeoutError(url, timeout ?? 0, error);
  }
  return new NetworkError(
    error instanceof Error ? error.message : 'Unknown network error',
    url,
    error,
  );
}

// Observers can't change the outcome: one that throws must not replace the request's own error.
function notify(plugins: ApiPlugin[], call: (plugin: ApiPlugin) => unknown) {
  return Promise.allSettled(plugins.map(async (plugin) => await call(plugin)));
}

// Per-attempt timeout combined with the caller's own signal (either may be absent).
function withTimeout(
  signal: AbortSignal | null | undefined,
  timeoutMs: number | undefined,
): AbortSignal | null | undefined {
  if (timeoutMs === undefined || timeoutMs === 0) {
    return signal;
  }
  const timeout = AbortSignal.timeout(timeoutMs);
  return signal ? AbortSignal.any([signal, timeout]) : timeout;
}

// Errors reaching here are already typed at their source (TimeoutError/AbortError/
// NetworkError from attempt(), ApiError/ParseError thrown typed, ValidationError from the
// validation plugin). A user hook's own error passes through unwrapped — wrapping it in
// NetworkError would misclassify a request whose network part already succeeded. Only one
// guarantee is enforced here: non-Error throws become an Error.
function normalizeError(err: unknown): Error {
  return err instanceof Error ? err : new Error(String(err));
}

// Concatenates default + request-level plugins, deduped by `name` (first wins) — see mergeOptions().
function mergePlugins(
  defaults: ApiRequestOptions['plugins'],
  requested: ApiRequestOptions['plugins'],
): NonNullable<ApiRequestOptions['plugins']> {
  const combined = [...(defaults ?? []), ...(requested ?? [])];
  const seen = new Set<string>();
  return combined.filter((plugin) => {
    if (seen.has(plugin.name)) {
      return false;
    }
    seen.add(plugin.name);
    return true;
  });
}

// mergeOptions() always sets these — required here, so callers skip the non-null assertion.
type ResolvedOptions = ApiRequestOptions & {
  method: HttpMethod;
  path: string;
  requestId: string;
  plugins: NonNullable<ApiRequestOptions['plugins']>;
};

type MethodOptions = Omit<ApiRequestOptions, 'method' | 'body'>;

export class HttpClient {
  readonly #baseUrl: string;
  readonly #defaultOptions: ApiRequestOptions;

  constructor(baseUrl = '', defaultOptions: ApiRequestOptions = {}) {
    this.#baseUrl = baseUrl.replace(TRAILING_SLASHES_RE, '');
    this.#defaultOptions = {
      responseType: 'json',
      ...defaultOptions,
    };
  }

  /** The main method that wraps the native fetch. */
  async request<T = unknown>(
    path: string,
    options: ApiRequestOptions = {},
  ): Promise<ApiResponse<T>> {
    const mergedOptions = this.mergeOptions(path, options);
    const retryPolicy = resolveRetry(mergedOptions.retry);
    const plugins = mergedOptions.plugins;

    // Core retry loop. Each iteration is one attempt; `continue` retries.
    for (let attempt = 0; ; attempt++) {
      mergedOptions.retryAttempt = attempt;

      try {
        // biome-ignore lint/performance/noAwaitInLoops: each attempt only happens after the previous one failed and backed off — parallel attempts would defeat retry semantics.
        return await this.attempt<T>(mergedOptions);
      } catch (error) {
        let finalError = normalizeError(error);

        // Phase 1 — recovery: a plugin (e.g., auth) may fix the cause and return a response.
        // The first that returns short-circuits the rest.
        for (const plugin of plugins) {
          if (!plugin.onError) {
            continue;
          }
          try {
            // biome-ignore lint/performance/noAwaitInLoops: first-match-wins — must stop at the first plugin that recovers, not fire every plugin's recovery attempt concurrently.
            const result = await plugin.onError(finalError, {
              // `mergedOptions`, not the original `options` — a recovery plugin (e.g., auth)
              // mutates it to mark the replay (the `authRetried` guard), and that mark must
              // survive into the replay below.
              options: mergedOptions,
              // One bare attempt: its failure comes back here, so Phase 2 keeps the only retry
              // budget and observers hear about the final error once.
              retry: () => this.attempt<T>(mergedOptions),
            });
            if (result !== undefined) {
              return result as ApiResponse<T>;
            }
          } catch (pluginError) {
            if (pluginError instanceof Error) {
              finalError = pluginError;
            }
          }
        }

        // Phase 2 — transient retry, owned by the core (not a plugin).
        // A status the caller expects is an answer, not a failure: repeating it is pointless.
        const isExpected =
          finalError instanceof ApiError &&
          mergedOptions.expectedStatuses?.includes(finalError.status);
        if (retryPolicy && !isExpected) {
          const decision = nextRetry(
            finalError,
            attempt,
            retryPolicy,
            mergedOptions.method,
          );
          if (decision) {
            await notify(plugins, (plugin) =>
              plugin.onRetry?.({
                attempt: attempt + 1,
                limit: retryPolicy.limit,
                wait: decision.wait,
                fromRetryAfter: decision.fromRetryAfter,
                error: finalError,
                requestId: mergedOptions.requestId,
                method: mergedOptions.method,
                path: mergedOptions.path,
              }),
            );
            try {
              // `?? undefined`: RequestInit types `signal` as possibly null.
              await sleep(decision.wait, mergedOptions.signal ?? undefined);
              continue;
            } catch (abortError) {
              // Caller canceled during the backoff wait. Fall through to Phase 3 with the
              // abort as the final error, so observers (logger) still see the request end
              // — same path a mid-fetch abort takes.
              finalError = normalizeError(abortError);
            }
          }
        }

        // Phase 3 — final failure. Notify observers, then throw.
        await notify(plugins, (plugin) =>
          plugin.onFinalError?.(finalError, mergedOptions),
        );
        if (mergedOptions.onResponseError && finalError instanceof ApiError) {
          await mergedOptions.onResponseError(finalError);
        }
        throw finalError;
      }
    }
  }

  /** A single request attempt: hooks, fetch, response parsing. */
  private async attempt<T>(
    mergedOptions: ResolvedOptions,
  ): Promise<ApiResponse<T>> {
    const { plugins } = mergedOptions;
    for (const plugin of plugins) {
      if (plugin.onRequest) {
        // biome-ignore lint/performance/noAwaitInLoops: plugins share (and mutate) `mergedOptions` — e.g., auth attaches a header a later plugin may read — order must be preserved.
        await plugin.onRequest(mergedOptions);
      }
    }
    if (mergedOptions.onRequest) {
      await mergedOptions.onRequest(mergedOptions);
    }

    // mergeOptions() always sets path/method — no fallback needed here.
    const url = buildUrl(
      mergedOptions.baseUrl ?? this.#baseUrl,
      mergedOptions.path,
      mergedOptions.params,
    );
    const headers = buildHeaders(
      mergedOptions.headers,
      mergedOptions.body,
      mergedOptions.sendRequestIdHeader === false
        ? undefined
        : mergedOptions.requestId,
    );
    const body = buildBody(mergedOptions.body);

    // Per-attempt timeout, combined with the caller's own signal. Built fresh each attempt
    // (never stored on mergedOptions, which is shared across retries) — an abort here must
    // not poison later attempts.
    const signal = withTimeout(mergedOptions.signal, mergedOptions.timeout);

    const start = performance.now();
    let response: Response;
    try {
      response = await fetch(
        url,
        toRequestInit(mergedOptions, {
          method: mergedOptions.method,
          headers,
          body,
          signal,
        }),
      );
    } catch (error) {
      // Classified here (not a catch-all around the whole attempt) so a throwing user hook
      // downstream can't get mislabeled as a retryable network failure.
      throw toTransportError(error, url, mergedOptions);
    }

    if (!response.ok) {
      const errorData = await parseErrorData(response);
      throw new ApiError(
        `HTTP Error ${response.status}: ${response.statusText}`,
        {
          status: response.status,
          statusText: response.statusText,
          url,
          method: mergedOptions.method,
          data: errorData,
          headers: response.headers,
        },
      );
    }
    const duration = Math.round(performance.now() - start);

    let data: T;
    try {
      data = await parseResponseData<T>(
        response,
        mergedOptions.responseType ?? 'json',
      );
    } catch (error) {
      // The timeout and the connection can also fail while the body is still arriving.
      throw error instanceof ParseError
        ? error
        : toTransportError(error, url, mergedOptions);
    }

    const apiResponse: ApiResponse<T> = {
      data,
      status: response.status,
      statusText: response.statusText,
      headers: response.headers,
      url,
      duration,
    };

    for (const plugin of plugins) {
      if (plugin.onResponse) {
        // biome-ignore lint/performance/noAwaitInLoops: plugins share (and mutate) `apiResponse.data` — e.g., validation replaces it with the parsed value before a later plugin (logger) reads it — order must be preserved.
        await plugin.onResponse(apiResponse, mergedOptions);
      }
    }
    if (mergedOptions.onResponse) {
      await mergedOptions.onResponse(apiResponse as ApiResponse);
    }

    return apiResponse;
  }

  // --- Convenience Methods ---
  // `O` carries the option object's literal type so InferSchema can pick up a `schema`
  // field; `T` is the fallback for the schema-less call shape (`get<Post[]>('/posts')`).

  get<T = unknown, O extends MethodOptions = MethodOptions>(
    path: string,
    options?: O,
  ): Promise<ApiResponse<InferSchema<O, T>>> {
    return this.request(path, { ...options, method: 'GET' }) as Promise<
      ApiResponse<InferSchema<O, T>>
    >;
  }

  /**
   * A HEAD response never has a body (`response.body === null`),
   * so `data` resolves to `null` — the useful parts are `status` and `headers`.
   */
  head<O extends MethodOptions = MethodOptions>(
    path: string,
    options?: O,
  ): Promise<ApiResponse<null>> {
    return this.request(path, { ...options, method: 'HEAD' }) as Promise<
      ApiResponse<null>
    >;
  }

  post<T = unknown, O extends MethodOptions = MethodOptions>(
    path: string,
    body?: unknown,
    options?: O,
  ): Promise<ApiResponse<InferSchema<O, T>>> {
    return this.request(path, { ...options, method: 'POST', body }) as Promise<
      ApiResponse<InferSchema<O, T>>
    >;
  }

  put<T = unknown, O extends MethodOptions = MethodOptions>(
    path: string,
    body?: unknown,
    options?: O,
  ): Promise<ApiResponse<InferSchema<O, T>>> {
    return this.request(path, { ...options, method: 'PUT', body }) as Promise<
      ApiResponse<InferSchema<O, T>>
    >;
  }

  patch<T = unknown, O extends MethodOptions = MethodOptions>(
    path: string,
    body?: unknown,
    options?: O,
  ): Promise<ApiResponse<InferSchema<O, T>>> {
    return this.request(path, { ...options, method: 'PATCH', body }) as Promise<
      ApiResponse<InferSchema<O, T>>
    >;
  }

  delete<T = unknown, O extends MethodOptions = MethodOptions>(
    path: string,
    options?: O,
  ): Promise<ApiResponse<InferSchema<O, T>>> {
    return this.request(path, { ...options, method: 'DELETE' }) as Promise<
      ApiResponse<InferSchema<O, T>>
    >;
  }

  // --- Private Helpers ---

  private mergeOptions(
    path: string,
    options: ApiRequestOptions,
  ): ResolvedOptions {
    const method = (
      options.method ??
      this.#defaultOptions.method ??
      'GET'
    ).toUpperCase() as HttpMethod;

    return {
      ...this.#defaultOptions,
      ...options,
      path,
      method,
      // Fresh per request so every lifecycle hook shares one id — not inherited from
      // defaultOptions, which would collide across requests.
      requestId: options.requestId ?? generateRequestId(),
      headers: {
        ...headersToRecord(this.#defaultOptions.headers),
        ...headersToRecord(options.headers),
      },
      // Concatenated, not replaced, so a per-request `plugins` array doesn't drop the
      // client's defaults (e.g., logger). Deduped by name: a plugin given twice must not run twice.
      plugins: mergePlugins(this.#defaultOptions.plugins, options.plugins),
    };
  }
}
