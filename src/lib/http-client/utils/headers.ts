import { isRawBody } from './body';

// Keys come out lowercase, so spreading two records overrides a header instead of sending both
// (`Accept` + `accept` would reach the server as "a, b").
export function headersToRecord(headers?: HeadersInit): Record<string, string> {
  return Object.fromEntries(new Headers(headers));
}

export function buildHeaders(
  headersInit?: HeadersInit,
  body?: unknown,
  requestId?: string,
): Headers {
  const headers = new Headers(headersInit);

  // Auto-set Content-Type for objects, but never for raw bodies (FormData,
  // URLSearchParams, Blob, binary, stream) — fetch supplies the right one
  // itself where it can (e.g., form-urlencoded for URLSearchParams), and a
  // wrong `application/json` here would make the server misparse the body.
  if (
    body !== undefined &&
    body !== null &&
    !headers.has('Content-Type') &&
    !isRawBody(body)
  ) {
    headers.set('Content-Type', 'application/json');
  }

  // Forward the correlation id so the backend can tie its logs to ours.
  if (
    requestId !== undefined &&
    requestId !== '' &&
    !headers.has('X-Request-Id')
  ) {
    headers.set('X-Request-Id', requestId);
  }

  return headers;
}
