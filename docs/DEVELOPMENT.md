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

`checks` runs Composer validation, lint, Rector, PHPStan, Deptrac, and unit tests. Integration and E2E tests use the local `wp-env` environment.
