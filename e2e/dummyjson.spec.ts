import { expect, test as it } from '@playwright/test';

// No mocks: goes through the app's /api/dummyjson route handler to the live dummyjson.com.
it('browses products', async ({ page }) => {
  await page.goto('/en/demo/dummyjson');

  await expect(page.locator('table tbody tr')).not.toHaveCount(0);
  await page.getByRole('button', { name: 'Next →' }).click();
  await expect(page.getByRole('button', { name: '← Prev' })).toBeEnabled();
});
