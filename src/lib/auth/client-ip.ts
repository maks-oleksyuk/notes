/**
 * The visitor's IP as an `X-Forwarded-For` header for the backend. Every request reaches it from our
 * server, so without this its per-IP limits and logs see one visitor. The backend uses the header only
 * when it trusts our server as a proxy (Laravel: `trustProxies`).
 *
 * The last entry: the reverse proxy in front of Next wrote it, everything before it the browser can forge.
 */
// ponytail: assumes one reverse proxy; behind a CDN + proxy the last entry is the CDN, read the CDN's own header then.
export function clientIpHeaders(incoming: Headers): Record<string, string> {
  const ip = incoming.get('x-forwarded-for')?.split(',').at(-1)?.trim();
  return ip ? { 'X-Forwarded-For': ip } : {};
}
