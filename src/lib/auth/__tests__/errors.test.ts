import { APIError } from 'better-auth/api';
import { describe, expect, it } from 'vitest';

import { isRejected, toAuthError, toErrorCode } from '../errors';
import { httpFailure } from './helpers';

describe('isRejected', () => {
  it.each([400, 401, 403, 422])('%i is a rejection', (status) => {
    expect(isRejected(httpFailure(status))).toBe(true);
  });

  it.each([
    httpFailure(429),
    httpFailure(500),
    new Error('network'),
    'down',
    null,
  ])('%s is not', (error) => {
    expect(isRejected(error)).toBe(false);
  });
});

describe('toAuthError', () => {
  it('passes an APIError through', () => {
    const error = new APIError('FORBIDDEN');
    expect(toAuthError(error)).toBe(error);
  });

  it('answers 401 without telling what exactly was wrong', () => {
    expect(toAuthError(httpFailure(422))).toMatchObject({
      statusCode: 401,
      body: { code: 'INVALID_EMAIL_OR_PASSWORD' },
    });
  });

  it.each([
    ['30', 30],
    ['0', undefined],
    ['Wed, 21 Oct 2026 07:28:00 GMT', undefined],
  ])('answers 429 with Retry-After %j as %j', (header, retryAfter) => {
    const headers = new Headers({ 'retry-after': header });
    const error = toAuthError(httpFailure(429, { headers }));

    expect(error.statusCode).toBe(429);
    expect(error.body).toMatchObject({ code: 'TOO_MANY_ATTEMPTS' });
    expect(error.body?.retryAfter).toBe(retryAfter);
  });

  it('answers 429 without headers too', () => {
    expect(toAuthError(httpFailure(429)).body?.retryAfter).toBeUndefined();
  });

  it.each([httpFailure(500), new Error('network')])(
    'answers 502 when the backend is in trouble: %s',
    (error) => {
      expect(toAuthError(error)).toMatchObject({
        statusCode: 502,
        body: { code: 'SERVICE_UNAVAILABLE' },
      });
    },
  );
});

describe('toErrorCode', () => {
  it.each([
    [new APIError('FORBIDDEN', { code: 'OWN', message: 'x' }), 'OWN'],
    [new APIError('FORBIDDEN'), 'SERVICE_UNAVAILABLE'],
    [
      httpFailure(403, { data: { message: 'PROVIDER_INACTIVE_USER' } }),
      'PROVIDER_INACTIVE_USER',
    ],
    // Free text from the backend never lands in the URL.
    [
      httpFailure(403, { data: { message: 'User is blocked' } }),
      'SOCIAL_LOGIN_REJECTED',
    ],
    [httpFailure(400, { data: null }), 'SOCIAL_LOGIN_REJECTED'],
    [httpFailure(429), 'TOO_MANY_ATTEMPTS'],
    [httpFailure(503), 'SERVICE_UNAVAILABLE'],
    [new Error('network'), 'SERVICE_UNAVAILABLE'],
  ])('%s → %s', (error, code) => {
    expect(toErrorCode(error)).toBe(code);
  });
});
