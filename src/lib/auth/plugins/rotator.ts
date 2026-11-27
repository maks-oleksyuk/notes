import type { BackendAuth, BackendTokens } from '../types';

// Refresh tokens are single-use. Parallel requests carry the same OLD cookie: the first
// one rotates the token, the rest must reuse that result instead of replaying the burnt one.
// An entry outlives that reuse window as a tombstone: a request that started before the
// rotation and arrives late is "stale", not a dead session, so it must not clear the fresh
// cookie the browser already has.
// ponytail: per-process map — several Next instances need a shared store (Redis) or a lock.
// ponytail: a refresh whose answer is lost (timeout) burns the token for good — only the backend can make that idempotent.
const REUSE_MS = 10_000;
const TOMBSTONE_MS = 10 * 60_000;

export class StaleRefreshTokenError extends Error {
  override name = 'StaleRefreshTokenError';
}

export function createRotator(refresh: BackendAuth['refresh']) {
  const rotations = new Map<
    string,
    { result: Promise<BackendTokens>; at: number; done: boolean }
  >();

  return function rotateTokens(token: string) {
    const now = Date.now();
    for (const [key, entry] of rotations) {
      if (now - entry.at > TOMBSTONE_MS) {
        rotations.delete(key);
      }
    }
    const hit = rotations.get(token);
    if (hit) {
      if (now - hit.at <= REUSE_MS) {
        return hit.result;
      }
      if (hit.done) {
        throw new StaleRefreshTokenError();
      }
    }
    const entry = { result: refresh(token), at: now, done: false };
    rotations.set(token, entry);
    // biome-ignore lint/nursery/useAwaitInsteadOfThen: observes the promise without delaying the caller.
    entry.result.then(
      () => {
        entry.done = true;
      },
      // A failed refresh must not stick: the next request tries the backend again.
      () => {
        if (rotations.get(token) === entry) {
          rotations.delete(token);
        }
      },
    );
    return entry.result;
  };
}
