import { createServer } from 'node:http';

import {
  afterAll,
  beforeAll,
  beforeEach,
  describe,
  expect,
  it,
  vi,
} from 'vitest';

import { auth } from '@/lib/http-client/plugins';

import { HttpClient } from '../client';
import { NetworkError, TimeoutError } from '../errors';
import { safe } from '../safe';

import type { IncomingHttpHeaders } from 'node:http';
import type { AddressInfo } from 'node:net';

// A real server, not a mocked `fetch`: these are failures of the body read and of the signal,
// which a mock that resolves a ready-made Response can't reproduce.
describe('httpClient over a real connection', () => {
  let baseUrl = '';
  let hits = 0;
  let lastHeaders: IncomingHttpHeaders = {};

  const server = createServer((req, res) => {
    hits += 1;
    lastHeaders = req.headers;
    switch (req.url) {
      case '/hang':
        break;
      case '/slow-body':
        res.write('{"a":');
        break;
      case '/cut-body':
        res.writeHead(200, { 'Content-Length': '100' });
        res.write('{"a":');
        setTimeout(() => res.destroy(), 10);
        break;
      case '/unauthorized':
        res.writeHead(401).end('{}');
        break;
      default:
        res.end();
    }
  });

  beforeAll(async () => {
    await new Promise<void>((resolve) => {
      server.listen(0, '127.0.0.1', resolve);
    });
    baseUrl = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
  });

  beforeEach(() => {
    hits = 0;
  });

  afterAll(() => {
    server.closeAllConnections();
    server.close();
  });

  it('a timeout while the body arrives is a retryable TimeoutError, not a ParseError', async () => {
    const client = new HttpClient(baseUrl, {
      timeout: 100,
      retry: { limit: 1, delay: 1 },
    });

    await expect(client.get('/slow-body')).rejects.toBeInstanceOf(TimeoutError);
    expect(hits).toBe(2);
  });

  it('a connection dropped mid-body is a NetworkError', async () => {
    await expect(
      new HttpClient(baseUrl).get('/cut-body'),
    ).rejects.toBeInstanceOf(NetworkError);
  });

  it('an empty 200 resolves to null', async () => {
    const res = await new HttpClient(baseUrl).post('/empty', {});
    expect(res.data).toBeNull();
  });

  it("the caller's own AbortSignal.timeout is a cancellation: passed through, never retried", async () => {
    const client = new HttpClient(baseUrl, { retry: { limit: 2, delay: 1 } });

    const { error } = await safe(
      client.get('/hang', { signal: AbortSignal.timeout(50) }),
    );

    expect(error).toMatchObject({ name: 'TimeoutError' });
    expect(error).not.toBeInstanceOf(TimeoutError);
    expect(hits).toBe(1);
  });

  it('abort("why") is reported as an AbortError', async () => {
    const controller = new AbortController();
    setTimeout(() => controller.abort('why'), 20);

    await expect(
      new HttpClient(baseUrl).get('/hang', { signal: controller.signal }),
    ).rejects.toMatchObject({ name: 'AbortError', message: 'why' });
  });

  it('a request header overrides the default one whatever its casing', async () => {
    const client = new HttpClient(baseUrl, {
      headers: { Accept: 'application/json' },
    });

    await client.get('/x', { headers: new Headers({ Accept: 'text/csv' }) });

    expect(lastHeaders.accept).toBe('text/csv');
  });

  it('a failed auth replay notifies observers once', async () => {
    const onFinalError = vi.fn();
    const onAuthFailure = vi.fn();
    const client = new HttpClient(baseUrl, {
      plugins: [
        auth({
          getToken: () => 'old',
          refreshToken: () => Promise.resolve('new'),
          onAuthFailure,
        }),
        { name: 'observer', onFinalError },
      ],
    });

    await expect(client.get('/unauthorized')).rejects.toMatchObject({
      status: 401,
    });
    expect(hits).toBe(2);
    expect(onAuthFailure).toHaveBeenCalledTimes(1);
    expect(onFinalError).toHaveBeenCalledTimes(1);
  });

  it("a throwing observer doesn't replace the request's error", async () => {
    const client = new HttpClient(baseUrl, {
      plugins: [
        {
          name: 'broken',
          onFinalError() {
            throw new Error('observer bug');
          },
        },
      ],
    });

    await expect(client.get('/unauthorized')).rejects.toMatchObject({
      status: 401,
    });
  });
});
