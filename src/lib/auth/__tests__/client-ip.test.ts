import { describe, expect, it } from 'vitest';

import { clientIpHeaders } from '../client-ip';

describe('clientIpHeaders', () => {
  it('takes the entry our reverse proxy wrote, not the ones the browser sent', () => {
    const incoming = new Headers({ 'X-Forwarded-For': '6.6.6.6, 203.0.113.7' });
    expect(clientIpHeaders(incoming)).toEqual({
      'X-Forwarded-For': '203.0.113.7',
    });
  });

  it('adds nothing when there is no address', () => {
    expect(clientIpHeaders(new Headers())).toEqual({});
  });
});
