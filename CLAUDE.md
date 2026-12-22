# Notes (Laravel)

## Commands run in DDEV

PHP, Composer, Node and the database live in the DDEV containers, and the host versions differ, so run project tooling through `ddev`. This also applies to commands quoted in skills and package docs (`php artisan …`, `vendor/bin/…`). Git, `gh` and file search run on the host.

Prefer the tasks in `taskfile.yml` (`ddev t <task>`), because they pass the config files from `config/utils/`. Otherwise use `ddev art`, `ddev co`, `ddev pnpm` or `ddev . <command>`.

## Tests

- Changed code: `ddev t t:f -- <path or --filter=…>` for feature tests, `ddev t t:u -- …` for unit tests.
- Everything (types, feature, unit, mutation): `ddev t t`.

Don't run `vendor/bin/pest` without `--configuration=config/utils/pest.xml`. The test database is set only in that file; without it Pest uses the one from `.env` and wipes the development data. `ddev art test` doesn't work here, because it looks for a `phpunit.xml` in the project root.

`ddev t db:fresh` and `ddev t i` also drop and reseed the development database, so ask before running them.

## Checking your work

- After a PHP change, run `ddev t f:rector` and then `ddev t f:pint`; after a Blade, JS, CSS, JSON, YAML or Markdown change, `ddev t f:prettier`. The combined `ddev t f` also updates `composer.lock` and bumps the constraints in `composer.json`, so keep it for dependency work.
- Run the tests for the code you changed, then `ddev t l` and `ddev t t` once at the end. Don't re-run checks that already passed unless the code changed. Migrations and bugs that are hard to reproduce deserve more checking.
- Do what was asked, and list other problems you notice at the end instead of fixing them.

## Project facts

- The app runs on Octane: one process serves many requests, so request state kept in singletons or static properties leaks between users. Use `scoped()` bindings for per-request services.
- For Laravel, Filament, Livewire and Pest APIs, check the installed version with `search-docs` from the Laravel Boost MCP server; several of these packages are newer than what you may remember.
- Ask before adding or removing dependencies, deleting tests, or creating documentation files.
- This repository holds several unrelated projects on separate branches. Laravel work targets the `laravel` branch, not the default `gh-pages`.
- Commit messages are a single Conventional Commits subject line, and branches are named `feature/…`, `fix/…`, `hotfix/…` or `chore/…`. `ddev t l` checks both.

<!-- Laravel Boost guidelines are turned off in boost.json ("guidelines": false): they repeated defaults and gave host commands, including the bare Pest run. Skills and the MCP server stay on. -->
