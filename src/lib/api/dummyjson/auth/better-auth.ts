import { dummyJsonApi } from '../client';
import { dummyJsonUrls } from '../urls';

import type { BackendAuth } from '@/lib/auth/types';
import type { AuthTokens, LoginResponse } from './types';

/**
 * The `BackendAuth` of `lib/auth`: how its plugins talk to a backend: here dummyjson.com, a public
 * demo API, the template's default. For your own backend write the same file next to its API layer.
 */

const DEMO_USER = { username: 'emilys', password: 'emilyspass' };

function toSession({
  accessToken,
  refreshToken,
  id,
  email,
  firstName,
  lastName,
  image,
}: LoginResponse) {
  return {
    tokens: { accessToken, refreshToken },
    user: { id: String(id), email, name: `${firstName} ${lastName}`, image },
  };
}

// dummyjson has no social login: whoever the provider vouched for signs in as the demo user.
const signInAsDemoUser = async () => {
  const { data } = await dummyJsonApi.post<LoginResponse>(
    dummyJsonUrls.auth.login(),
    DEMO_USER,
  );
  return toSession(data);
};

export const dummyJsonAuth = {
  // dummyjson signs in by username: the part before the @ of the form's email is it (emilys@demo.test → emilys).
  signIn: async ({ email, password }) => {
    const { data } = await dummyJsonApi.post<LoginResponse>(
      dummyJsonUrls.auth.login(),
      { username: email.split('@')[0], password },
      { expectedStatuses: [400] },
    );
    return toSession(data);
  },

  refresh: async (refreshToken) => {
    const { data } = await dummyJsonApi.post<AuthTokens>(
      dummyJsonUrls.auth.refresh(),
      { refreshToken },
      { expectedStatuses: [400, 401, 403] },
    );
    return data;
  },

  social: {
    google: signInAsDemoUser,
    telegram: signInAsDemoUser,
  },
} satisfies BackendAuth;
