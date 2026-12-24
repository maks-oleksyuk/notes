import { withSentryConfig } from '@sentry/nextjs/config';
import createNextIntlPlugin from 'next-intl/plugin';

import type { NextConfig } from 'next';

const withNextIntl = createNextIntlPlugin('./src/i18n/request.ts');

const getBrowserLogging: () => boolean | 'warn' | 'error' = ():
  | boolean
  | 'warn'
  | 'error' => {
  const env = process.env.NEXT_LOGGING_BROWSER;
  if (env === 'true') {
    return true;
  }
  if (env === 'false') {
    return false;
  }
  if (env === 'warn' || env === 'error') {
    return env;
  }
  return 'error';
};

const nextConfig: NextConfig = {
  output: 'standalone',
  reactCompiler: true,
  cacheComponents: true,
  partialPrefetching: true,
  allowedDevOrigins: ['*.ddev.site'],
  logging: {
    browserToTerminal: getBrowserLogging(),
    fetches: {
      fullUrl: true,
      hmrRefreshes: false,
    },
  },
  experimental: {
    useTypeScriptCli: true,
    optimizePackageImports: ['@mantine/core', '@mantine/hooks'],
    turbopackRustReactCompiler: true,
    requestInsights: true,
    turbopackLazyDynamicImports: true,
  },
};

export default withSentryConfig(withNextIntl(nextConfig), {
  org: process.env.SENTRY_ORG,
  project: process.env.SENTRY_PROJECT,
  silent: true,
});
