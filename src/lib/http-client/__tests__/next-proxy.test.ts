import { NextRequest } from 'next/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { HttpClient } from '@/lib/http-client/core';
import { toNextJsProxyHandler } from '@/lib/http-client/next-proxy';
import { proxyHints } from '@/lib/http-client/plugins';

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

function req(
  url: string,
  init?: Omit<RequestInit, 'signal'>,
  path: string[] = ['x'],
): { req: NextRequest; params: Promise<{ path: string[] }> } {
  return { req: new NextRequest(url, init), params: Promise.resolve({ path }) };
}

describe('toNextJsProxyHandler', () => {
  let fetchMock: ReturnType<typeof vi.fn>;
  let api: HttpClient;

  beforeEach(() => {
    fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    // No `retry` option — resolveRetry(undefined) disables retries, so every
    // error-path test below resolves in exactly one fetch call.
    api = new HttpClient('https://api.test');
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('joins the path segments and forwards the method', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req(
      'http://localhost/proxy/x',
      undefined,
      ['products', '1'],
    );
    await GET(request, { params });

    const [url, init] = fetchMock.mock.calls[0];
    expect(String(url)).toBe('https://api.test/products/1');
    expect(init.method).toBe('GET');
  });

  it.each([['..', 'x'], ['a/../b'], ['a\\b'], ['.']])(
    'rejects a path that could leave the base path: %j',
    async (...segments) => {
      const { GET } = toNextJsProxyHandler(api);
      const { req: request, params } = req(
        'http://localhost/proxy/x',
        undefined,
        segments,
      );

      const response = await GET(request, { params });

      expect(response.status).toBe(400);
      expect(fetchMock).not.toHaveBeenCalled();
    },
  );

  it.each([
    ['%2e%2e', 'https://api.test/%252e%252e'],
    ['a?b=1', 'https://api.test/a%3Fb%3D1'],
  ])(
    're-encodes segment %j so it cannot change the upstream path',
    async (segment, expected) => {
      fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
      const { GET } = toNextJsProxyHandler(api);
      const { req: request, params } = req(
        'http://localhost/proxy/x',
        undefined,
        [segment],
      );

      await GET(request, { params });

      expect(String(fetchMock.mock.calls[0][0])).toBe(expected);
    },
  );

  it('resolves a client factory per request, not when the handler is built', async () => {
    fetchMock.mockImplementation(() => Promise.resolve(jsonResponse({})));
    const factory = vi.fn(() => api);
    const { GET } = toNextJsProxyHandler(factory);
    expect(factory).not.toHaveBeenCalled();

    const first = req('http://localhost/proxy/x');
    await GET(first.req, { params: first.params });
    const second = req('http://localhost/proxy/x');
    await GET(second.req, { params: second.params });

    expect(factory).toHaveBeenCalledTimes(2);
  });

  it('forwards repeated query keys as arrays and single keys as strings', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req(
      'http://localhost/proxy/x?tag=a&tag=b&limit=2',
    );
    await GET(request, { params });

    const [url] = fetchMock.mock.calls[0];
    const searchParams = new URL(String(url)).searchParams;
    expect(searchParams.getAll('tag')).toEqual(['a', 'b']);
    expect(searchParams.get('limit')).toBe('2');
  });

  it('forwards the Authorization header by default', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      headers: { Authorization: 'Bearer abc' },
    });
    await GET(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect((init.headers as Headers).get('Authorization')).toBe('Bearer abc');
  });

  it('sends no Authorization header when the browser sent none', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x');
    await GET(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect((init.headers as Headers).has('Authorization')).toBe(false);
  });

  it('uses a custom headers option instead of the default', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api, {
      headers: () => ({ 'X-Custom': 'yes' }),
    });

    const { req: request, params } = req('http://localhost/proxy/x', {
      headers: { Authorization: 'Bearer abc' },
    });
    await GET(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    const headers = init.headers as Headers;
    expect(headers.get('X-Custom')).toBe('yes');
    expect(headers.has('Authorization')).toBe(false);
  });

  it('lets the headers option override Accept-Language, whatever its casing', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { GET } = toNextJsProxyHandler(api, {
      headers: () => ({ 'Accept-Language': 'en' }),
    });

    const { req: request, params } = req('http://localhost/proxy/x', {
      headers: { 'Accept-Language': 'uk' },
    });
    await GET(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect((init.headers as Headers).get('Accept-Language')).toBe('en');
  });

  it('forwards the QUERY method together with its body', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'QUERY',
      body: JSON.stringify({ q: 'phone' }),
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(init.method).toBe('QUERY');
    expect(JSON.parse(init.body as string)).toEqual({ q: 'phone' });
  });

  it('answers 405 for an unsupported method without calling fetch', async () => {
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'OPTIONS',
    });
    const response = await GET(request, { params });

    expect(response.status).toBe(405);
    expect(await response.json()).toEqual({ message: 'Method not allowed' });
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('forwards a JSON body on POST', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ id: 1 }));
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
      body: JSON.stringify({ a: 1 }),
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(JSON.parse(init.body as string)).toEqual({ a: 1 });
  });

  it('sends no body for a body-method request with an empty payload', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
      body: '',
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(init.body).toBeNull();
  });

  it('treats a body-method request with no Content-Type header as non-multipart', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(init.body).toBeNull();
  });

  it('rejects an invalid JSON body without calling fetch', async () => {
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
      body: '{not json',
    });
    const res = await POST(request, { params });

    expect(res.status).toBe(400);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('forwards a multipart body as FormData', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { POST } = toNextJsProxyHandler(api);

    const form = new FormData();
    form.set('file', new Blob(['hi']), 'hi.txt');
    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
      body: form,
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(init.body).toBeInstanceOf(FormData);
  });

  it('passes through a null-body status without parsing JSON', async () => {
    fetchMock.mockResolvedValueOnce(new Response(null, { status: 204 }));
    const { DELETE } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'DELETE',
    });
    const res = await DELETE(request, { params });

    expect(res.status).toBe(204);
    expect(await res.text()).toBe('');
  });

  it('passes through a 200 with a null body without parsing JSON', async () => {
    fetchMock.mockResolvedValueOnce(new Response(null, { status: 200 }));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x');
    const res = await GET(request, { params });

    expect(res.status).toBe(200);
    expect(await res.text()).toBe('');
  });

  it('returns the upstream JSON body and status', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ products: [] }, 201));
    const { GET } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x');
    const res = await GET(request, { params });

    expect(res.status).toBe(201);
    await expect(res.json()).resolves.toEqual({ products: [] });
  });

  describe('raw/blob passthrough', () => {
    it('streams back a Blob with Content-Type and Content-Disposition', async () => {
      fetchMock.mockResolvedValueOnce(
        new Response(new Blob(['pdf-bytes']), {
          status: 200,
          headers: {
            'Content-Type': 'application/pdf',
            'Content-Disposition': 'attachment; filename="x.pdf"',
          },
        }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x', {
        headers: { 'x-proxy-response': 'raw' },
      });
      const res = await GET(request, { params });

      expect(res.status).toBe(200);
      expect(res.headers.get('Content-Type')).toBe('application/pdf');
      expect(res.headers.get('Content-Disposition')).toBe(
        'attachment; filename="x.pdf"',
      );
      expect(await res.text()).toBe('pdf-bytes');
    });

    it('omits Content-Disposition when upstream did not send one', async () => {
      fetchMock.mockResolvedValueOnce(
        new Response(new Blob(['x']), {
          status: 200,
          headers: { 'Content-Type': 'application/octet-stream' },
        }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x', {
        headers: { 'x-proxy-response': 'raw' },
      });
      const res = await GET(request, { params });

      expect(res.headers.has('Content-Disposition')).toBe(false);
    });

    it('omits Content-Type when upstream did not send one', async () => {
      fetchMock.mockResolvedValueOnce(
        new Response(new Blob(['x']), { status: 200 }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x', {
        headers: { 'x-proxy-response': 'raw' },
      });
      const res = await GET(request, { params });

      expect(res.headers.has('Content-Type')).toBe(false);
    });
  });

  it('forwards a form-urlencoded body as URLSearchParams', async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
    const { POST } = toNextJsProxyHandler(api);

    const { req: request, params } = req('http://localhost/proxy/x', {
      method: 'POST',
      body: new URLSearchParams({ socket_id: '1.2', channel_name: 'a b' }),
    });
    await POST(request, { params });

    const [, init] = fetchMock.mock.calls[0];
    expect(init.body).toBeInstanceOf(URLSearchParams);
    expect(String(init.body)).toBe('socket_id=1.2&channel_name=a+b');
    expect((init.headers as Headers).has('Content-Type')).toBe(false);
  });

  describe('with a browser client using proxyHints', () => {
    const onFinalError = vi.fn();
    let browser: HttpClient;

    // The browser client's fetch lands in the handler, the handler's fetch in `fetchMock`.
    beforeEach(() => {
      onFinalError.mockReset();
      vi.stubGlobal('window', {});
      vi.stubGlobal('document', { documentElement: { lang: 'uk' } });
      const upstream = new HttpClient('https://api.test', {
        plugins: [{ name: 'observer', onFinalError }],
      });
      const { GET } = toNextJsProxyHandler(upstream, { headers: () => ({}) });
      const upstreamFetch = globalThis.fetch;
      vi.stubGlobal('fetch', (url: string, init: RequestInit) =>
        url.startsWith('http://localhost/')
          ? GET(new NextRequest(url, { headers: init.headers }), {
              params: Promise.resolve({ path: ['x'] }),
            })
          : upstreamFetch(url, init),
      );
      browser = new HttpClient('http://localhost/proxy', {
        plugins: [proxyHints()],
      });
    });

    it('downloads a file', async () => {
      fetchMock.mockResolvedValueOnce(new Response('%PDF-1.7'));

      const { data } = await browser.get<Blob>('/x', { responseType: 'blob' });

      expect(await data.text()).toBe('%PDF-1.7');
    });

    it("sends the page's language upstream unless the caller set one", async () => {
      fetchMock.mockImplementation(() => Promise.resolve(jsonResponse({})));

      await browser.get('/x');
      await browser.get('/x', { headers: { 'Accept-Language': 'en' } });

      const languages = fetchMock.mock.calls.map(([, init]) =>
        (init.headers as Headers).get('Accept-Language'),
      );
      expect(languages).toEqual(['uk', 'en']);
    });

    it('passes expectedStatuses on to the server-side client', async () => {
      fetchMock.mockResolvedValueOnce(jsonResponse({}, 404));

      await expect(
        browser.get('/x', { expectedStatuses: [404, 409] }),
      ).rejects.toMatchObject({ status: 404 });

      expect(onFinalError.mock.calls[0][1].expectedStatuses).toEqual([
        404, 409,
      ]);
    });
  });

  describe('error mapping', () => {
    it('relays an upstream ApiError with its JSON body and status', async () => {
      fetchMock.mockResolvedValueOnce(
        jsonResponse({ message: 'Not found' }, 404),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.status).toBe(404);
      await expect(res.json()).resolves.toEqual({ message: 'Not found' });
    });

    it('falls back to the error message when the upstream body is not JSON', async () => {
      fetchMock.mockResolvedValueOnce(
        new Response('<html>bad gateway page</html>', {
          status: 500,
          headers: { 'Content-Type': 'text/html' },
        }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.status).toBe(500);
      const body = await res.json();
      expect(body.message).toMatch(/HTTP Error 500/u);
    });

    it('forwards Retry-After from a 429', async () => {
      fetchMock.mockResolvedValueOnce(
        new Response(JSON.stringify({ message: 'Too many requests' }), {
          status: 429,
          headers: { 'Content-Type': 'application/json', 'Retry-After': '30' },
        }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.headers.get('Retry-After')).toBe('30');
    });

    it('omits Retry-After when the upstream error did not send one', async () => {
      fetchMock.mockResolvedValueOnce(jsonResponse({ message: 'nope' }, 400));
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.headers.has('Retry-After')).toBe(false);
    });

    it('maps an aborted request to 499', async () => {
      fetchMock.mockRejectedValueOnce(
        Object.assign(new Error('aborted'), { name: 'AbortError' }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.status).toBe(499);
      expect(await res.text()).toBe('');
    });

    it('maps a timed-out upstream call to 504', async () => {
      fetchMock.mockRejectedValueOnce(
        Object.assign(new Error('timeout'), { name: 'TimeoutError' }),
      );
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.status).toBe(504);
    });

    it('maps an unclassified network failure to 502', async () => {
      fetchMock.mockRejectedValueOnce(new Error('DNS lookup failed'));
      const { GET } = toNextJsProxyHandler(api);

      const { req: request, params } = req('http://localhost/proxy/x');
      const res = await GET(request, { params });

      expect(res.status).toBe(502);
    });
  });

  describe('allowedOrigin', () => {
    const site = 'https://site.test';

    it.each([
      ['a foreign Origin', { Origin: 'https://evil.test' }],
      ['no Origin', {}],
    ])(
      'rejects a write with %s and never reaches upstream',
      async (_, headers) => {
        const { POST } = toNextJsProxyHandler(api, { allowedOrigin: site });
        const { req: request, params } = req('http://localhost/proxy/x', {
          method: 'POST',
          headers,
        });

        const response = await POST(request, { params });

        expect(response.status).toBe(403);
        expect(fetchMock).not.toHaveBeenCalled();
      },
    );

    it("lets a write with the site's own Origin through", async () => {
      fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
      const { POST } = toNextJsProxyHandler(api, { allowedOrigin: site });
      const { req: request, params } = req('http://localhost/proxy/x', {
        method: 'POST',
        headers: { Origin: site },
      });

      expect((await POST(request, { params })).status).toBe(200);
    });

    it('does not check reads', async () => {
      fetchMock.mockResolvedValueOnce(jsonResponse({ ok: true }));
      const { GET } = toNextJsProxyHandler(api, { allowedOrigin: site });
      const { req: request, params } = req('http://localhost/proxy/x');

      expect((await GET(request, { params })).status).toBe(200);
    });
  });
});
