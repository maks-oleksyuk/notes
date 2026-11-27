import { QueryClientProvider } from '@tanstack/react-query';
import { expect, it, vi } from 'vitest';
import { render } from 'vitest-browser-react';

import { Providers } from '@/app/[locale]/providers';
import { makeQueryClient } from '@/lib/http-client/query-client';

import DummyJsonDemoPage from '../page';

it('loads the public product list', async () => {
  const screen = await render(
    <Providers>
      <DummyJsonDemoPage />
    </Providers>,
  );

  await expect
    .element(
      screen.getByRole('heading', { name: 'dummyjson.com — http-client demo' }),
    )
    .toBeVisible();

  await expect
    .poll(() => screen.container.querySelectorAll('table tbody tr').length)
    .toBeGreaterThan(0);

  await screen.getByRole('combobox', { name: 'Sort by' }).click();
  await screen.getByRole('option', { name: 'Sort: Price' }).click();

  await screen.getByRole('button', { name: 'Next →' }).click();
  await expect
    .element(screen.getByRole('button', { name: '← Prev' }))
    .toBeEnabled();
  await screen.getByRole('button', { name: '← Prev' }).click();

  await screen.getByRole('button', { name: 'Reload' }).click();
});

it('shows the error when the product list fails to load', async () => {
  // 404: the HttpClient doesn't retry it, so the error shows at once.
  const fetchSpy = vi
    .spyOn(globalThis, 'fetch')
    .mockImplementation(async () =>
      Response.json({ message: 'Nope' }, { status: 404 }),
    );
  // An own QueryClient: the one in Providers is per tab and already holds page 1.
  const screen = await render(
    <Providers>
      <QueryClientProvider client={makeQueryClient()}>
        <DummyJsonDemoPage />
      </QueryClientProvider>
    </Providers>,
  );

  await expect.element(screen.getByRole('alert')).toBeVisible();
  fetchSpy.mockRestore();
});
