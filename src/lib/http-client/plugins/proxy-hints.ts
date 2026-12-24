import type { ApiPlugin } from '@/lib/http-client/core';

/**
 * For a client whose browser half talks to our own proxy (`next-proxy.ts`): `responseType` and
 * `expectedStatuses` are options of this client and never travel over HTTP, so the proxy has to be told.
 * Also asks for the page's language (`<html lang>`), not the browser's. Does nothing on the server.
 */
export function proxyHints(): ApiPlugin {
  return {
    name: 'proxy-hints',
    onRequest(options) {
      if (typeof window === 'undefined') {
        return;
      }
      const headers = new Headers(options.headers);
      const { lang } = document.documentElement;
      if (lang && !headers.has('Accept-Language')) {
        headers.set('Accept-Language', lang);
      }
      if (options.responseType && options.responseType !== 'json') {
        headers.set('x-proxy-response', 'raw');
      }
      if (options.expectedStatuses?.length) {
        headers.set(
          'x-proxy-expected-statuses',
          options.expectedStatuses.join(','),
        );
      }
      options.headers = Object.fromEntries(headers);
    },
  };
}
