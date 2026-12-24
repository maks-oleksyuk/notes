import path from 'node:path';

import { defineConfig } from 'vitest/config';

// Mirrors tsconfig.json's "@/*" -> "./src/*" path alias, since vitest resolves
// modules through Vite, not tsc — the tsconfig mapping alone doesn't apply here.
const rootDir = path.resolve(import.meta.dirname, '../..');
const isCI = Boolean(process.env.CI);

export default defineConfig({
  root: rootDir,
  resolve: {
    alias: {
      '@': path.resolve(rootDir, './src'),
    },
  },
  test: {
    environment: 'node',
    // Required by lib/env/server.ts as soon as it is imported.
    env: {
      BETTER_AUTH_URL: 'http://localhost:3000',
      BETTER_AUTH_SECRET: 'test-secret-test-secret-test-secret',
    },
    fsModuleCache: true,
    // Migrating off the mirrored `tests/<type>/` tree towards colocated
    // `__tests__/` folders next to source (React/Next.js convention). `lib/api`
    // hasn't moved yet, so both patterns are needed until that migrates too.
    include: ['tests/unit/**/*.test.ts', 'src/**/__tests__/**/*.test.ts'],
    // Hides passing tests' console output (e.g. the logger plugin's request/
    // response lines) — only surfaces it for failing tests, where it's
    // actually needed to debug. Applies locally too, not just CI.
    silent: 'passed-only',
    // 'dot' (CI) vs 'default' (local) trade per-file breakdown for shorter
    // logs; JUnit XML feeds Codecov's test-results upload either way.
    reporters: isCI ? ['dot', 'github-actions', 'junit'] : ['default', 'junit'],
    outputFile: {
      junit: path.resolve(rootDir, 'var/report/junit.xml'),
    },
    coverage: {
      provider: 'v8',
      // 'lcov' is what Codecov's coverage upload reads; 'text'/'html' stay for
      // local runs (`task test:coverage` prints text, opens coverage/index.html).
      reporter: ['text', 'html', 'lcov'],
      reportsDirectory: path.resolve(rootDir, 'var/report/coverage'),
      // Only the trees that actually have tests — not the whole `src/` tree
      // (pages, routes, etc. aren't under test yet).
      include: [
        'src/lib/http-client/**/*.ts',
        'src/lib/api/**/*.ts',
        'src/lib/auth/**/*.ts',
        'src/lib/recaptcha/*.ts',
        'src/i18n/*.ts',
      ],
      // Only the pure re-export barrels — NOT `plugins/auth/index.ts` or
      // `plugins/logger/index.ts`, which are real implementations that happen
      // to be named index.ts, not barrels.
      exclude: [
        'src/lib/http-client/core/index.ts',
        'src/lib/http-client/utils/index.ts',
        'src/lib/http-client/plugins/index.ts',
        'src/lib/api/index.ts',
        'src/lib/api/*/index.ts',
        // Entity barrels nested one level deeper, e.g. clients/blog/posts/index.ts.
        'src/lib/api/*/*/index.ts',
        // Pure type/interface declarations — no runtime statements to cover.
        'src/lib/http-client/core/types.ts',
        'src/lib/http-client/plugins/auth/types.ts',
        'src/lib/api/*/*/types.ts',
        'src/lib/auth/types.ts',
        'src/lib/auth/plugins/index.ts',
        '**/__tests__/**',
        // Local experiment, not in git.
        'src/lib/api/evexia/**',
        // Pure re-export of next-intl's `createNavigation(routing)` factory —
        // no logic of our own, testing it would just test next-intl itself.
        'src/i18n/navigation.ts',
      ],
    },
  },
});
