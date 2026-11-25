import { expect, it } from 'vitest';
import { render } from 'vitest-browser-react';

import { Providers } from '@/app/[locale]/providers';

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
