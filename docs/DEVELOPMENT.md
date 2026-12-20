# Development and builds

## Local setup

You need PHP 8.3 or newer, Composer, Node.js, and npm. From the repository root, run:

```sh
composer install
npm ci
npm run build
```

`npm run build` creates `assets/js/blocks/` and the block manifest. This directory and `vendor/` are ignored by Git, but both are required to run the plugin from source. Copy the built plugin to `wp-content/plugins/fundrik` and activate it in WordPress.

## Project checks

The runnable commands are defined in `composer.json` and `package.json`:

```sh
composer run checks
npm run test:integration
npm run test:e2e
```

`checks` runs Composer validation and audit, lint, Rector, PHPStan, Deptrac, and unit tests. `test:integration` starts the local `wp-env` environment and runs WordPress integration tests. `test:e2e` builds the blocks, starts `wp-env` if needed, and runs Playwright tests.

For a release, run `composer run release-checks`. It runs the PHP checks with unit-test coverage, checks the coverage threshold, and runs mutation tests.
