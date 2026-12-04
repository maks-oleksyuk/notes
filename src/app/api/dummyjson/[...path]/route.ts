import { getDummyJsonBaseUrl } from '@/lib/api/dummyjson/base-url';
import { createBackendProxy } from '@/lib/auth/proxy';

// The browser talks to this route, never to dummyjson.com: the token is added
// server-side from the session cookie. The folder name is the browser-side prefix.
export const { GET, POST, PUT, PATCH, DELETE } = createBackendProxy(
  getDummyJsonBaseUrl(),
);
