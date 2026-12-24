import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { createRotator, StaleRefreshTokenError } from '../plugins/rotator';

import type { BackendTokens } from '../types';

const NEW: BackendTokens = { accessToken: 'a2', refreshToken: 'r2' };
const SECOND = 1000;

describe('createRotator', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('parallel requests with one token share one refresh', async () => {
    const refresh = vi.fn(() => Promise.resolve(NEW));
    const rotate = createRotator(refresh);

    const results = await Promise.all(
      Array.from({ length: 50 }, () => rotate('r1')),
    );

    expect(refresh).toHaveBeenCalledTimes(1);
    expect(new Set(results)).toEqual(new Set([NEW]));
  });

  it('different tokens (users) never share a result', async () => {
    const rotate = createRotator((token) =>
      Promise.resolve({ accessToken: `for-${token}`, refreshToken: 'x' }),
    );

    const [ann, bob] = await Promise.all([rotate('ann'), rotate('bob')]);

    expect(ann.accessToken).toBe('for-ann');
    expect(bob.accessToken).toBe('for-bob');
  });

  it('reuses the result for 10 s, then calls the old token stale without asking the backend', async () => {
    const refresh = vi.fn(() => Promise.resolve(NEW));
    const rotate = createRotator(refresh);
    await rotate('r1');

    vi.advanceTimersByTime(10 * SECOND);
    await expect(rotate('r1')).resolves.toBe(NEW);

    vi.advanceTimersByTime(1);
    expect(() => rotate('r1')).toThrow(StaleRefreshTokenError);
    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('forgets a rotated token after 10 minutes', async () => {
    const refresh = vi.fn(() => Promise.resolve(NEW));
    const rotate = createRotator(refresh);
    await rotate('r1');

    vi.advanceTimersByTime(10 * 60 * SECOND + 1);
    await rotate('r1');

    expect(refresh).toHaveBeenCalledTimes(2);
  });

  it('a failed refresh does not stick', async () => {
    const refresh = vi
      .fn(() => Promise.resolve(NEW))
      .mockRejectedValueOnce(new Error('down'));
    const rotate = createRotator(refresh);

    await expect(rotate('r1')).rejects.toThrow('down');
    await expect(rotate('r1')).resolves.toBe(NEW);
  });

  it('a refresh hanging past the reuse window is replaced, and its late failure leaves the new one alone', async () => {
    let failFirst!: (error: Error) => void;
    const refresh = vi
      .fn(() => Promise.resolve(NEW))
      .mockImplementationOnce(
        () =>
          new Promise((_resolve, reject) => {
            failFirst = reject;
          }),
      );
    const rotate = createRotator(refresh);
    const first = rotate('r1');

    vi.advanceTimersByTime(10 * SECOND + 1);
    await expect(rotate('r1')).resolves.toBe(NEW);
    failFirst(new Error('late'));
    await expect(first).rejects.toThrow('late');

    await expect(rotate('r1')).resolves.toBe(NEW);
    expect(refresh).toHaveBeenCalledTimes(2);
  });
});
