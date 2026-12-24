import { beforeEach, describe, expect, it, vi } from 'vitest';

import { getUser, requireSession } from '../server';
import { createBrowser } from './helpers';

const request = vi.hoisted(() => ({ headers: new Headers() }));
vi.mock('next/headers', () => ({
  headers: () => Promise.resolve(request.headers),
}));
vi.mock('../auth', async () => {
  const { createBackend, createTestAuth } = await import('./helpers');
  return { auth: createTestAuth(createBackend()) };
});

async function signIn() {
  const { auth } = await import('../auth');
  const browser = createBrowser(auth);
  await browser.signIn();
  request.headers = browser.headers();
}

beforeEach(() => {
  request.headers = new Headers();
});

describe('getUser', () => {
  it('is the signed-in user, without tokens', async () => {
    await signIn();

    const user = await getUser();

    expect(user).toMatchObject({ id: '7', name: 'Ann' });
    expect(JSON.stringify(user)).not.toMatch(/access-1|refresh-1/u);
  });

  it('is null when signed out', async () => {
    expect(await getUser()).toBeNull();
  });
});

describe('requireSession', () => {
  it('returns the session', async () => {
    await signIn();

    await expect(requireSession('/uk/login')).resolves.toMatchObject({
      user: { id: '7' },
    });
  });

  it('redirects to the login page when signed out', async () => {
    await expect(requireSession('/uk/login')).rejects.toMatchObject({
      digest: expect.stringMatching(/^NEXT_REDIRECT;.*;\/uk\/login;/u),
    });
  });
});
