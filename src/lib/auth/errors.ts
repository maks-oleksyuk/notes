import { BASE_ERROR_CODES, defineErrorCodes } from 'better-auth';
import { APIError } from 'better-auth/api';

/**
 * How a backend failure becomes an answer. One classification for every plugin:
 * wrong password, throttling and an outage must look different to the user.
 *
 * Adapters throw whatever their HTTP client throws: anything with a numeric `status`
 * (and optionally `headers`, `data`) is read as a backend answer, no client is assumed.
 * An `APIError` thrown by an adapter passes through as it is.
 */

interface HttpFailure {
  status: number;
  headers?: Headers;
  data?: unknown;
}

function asHttpFailure(error: unknown) {
  // APIError has a string `status` ('UNAUTHORIZED'), so it never matches.
  return typeof error === 'object' &&
    error !== null &&
    typeof (error as HttpFailure).status === 'number'
    ? (error as HttpFailure)
    : undefined;
}

// The backend rejects credentials/tokens with these. Anything else but 429 is "backend trouble".
const REJECTED = new Set([400, 401, 403, 422]);

function isThrottled(error: unknown) {
  return asHttpFailure(error)?.status === 429;
}

function retryAfterSeconds(error: unknown) {
  const seconds = Number(asHttpFailure(error)?.headers?.get('retry-after'));
  return Number.isFinite(seconds) && seconds > 0 ? seconds : undefined;
}

const BACKEND_CODE = /^PROVIDER_[A-Z_]+$/u;

// Codes Better Auth doesn't have; the base ones (INVALID_EMAIL_OR_PASSWORD…) come from BASE_ERROR_CODES.
export const ERROR_CODES = defineErrorCodes({
  TOO_MANY_ATTEMPTS: 'Too many attempts',
  SERVICE_UNAVAILABLE: 'Backend unavailable',
  TWO_FACTOR_NOT_SUPPORTED:
    'Backend wants an email OTP (2FA) — not supported here',
  NO_SESSION: 'No session',
  STALE_SESSION: 'Session was refreshed by another request',
});

/** Bad credentials or a dead refresh token (not throttling, not an outage). */
export function isRejected(error: unknown) {
  const status = asHttpFailure(error)?.status;
  return status !== undefined && REJECTED.has(status);
}

/** For endpoints that answer with JSON: sign-in, refresh. */
export function toAuthError(error: unknown) {
  if (error instanceof APIError) {
    return error;
  }
  if (isRejected(error)) {
    return new APIError(
      'UNAUTHORIZED',
      BASE_ERROR_CODES.INVALID_EMAIL_OR_PASSWORD,
    );
  }
  if (isThrottled(error)) {
    return new APIError('TOO_MANY_REQUESTS', {
      ...ERROR_CODES.TOO_MANY_ATTEMPTS,
      retryAfter: retryAfterSeconds(error),
    });
  }
  return new APIError('BAD_GATEWAY', ERROR_CODES.SERVICE_UNAVAILABLE);
}

/** For redirects (the OAuth callback): the code the page gets as `?error=`. */
export function toErrorCode(error: unknown) {
  if (error instanceof APIError) {
    const code = (error.body as { code?: unknown } | undefined)?.code;
    return typeof code === 'string' ? code : 'SERVICE_UNAVAILABLE';
  }
  // The backend's own code (`PROVIDER_INACTIVE_USER`) is passed on as it is.
  const message = (asHttpFailure(error)?.data as { message?: unknown } | null)
    ?.message;
  if (typeof message === 'string' && BACKEND_CODE.test(message)) {
    return message;
  }
  if (isThrottled(error)) {
    return 'TOO_MANY_ATTEMPTS';
  }
  if (isRejected(error)) {
    return 'SOCIAL_LOGIN_REJECTED';
  }
  return 'SERVICE_UNAVAILABLE';
}
