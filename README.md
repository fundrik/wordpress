# Fundrik for WordPress

[![Checks](https://github.com/fundrik/wordpress/actions/workflows/checks.yml/badge.svg?branch=main)](https://github.com/fundrik/wordpress/actions/workflows/checks.yml?query=branch%3Amain)
![License](https://img.shields.io/github/license/fundrik/wordpress)
![Packagist](https://img.shields.io/packagist/v/fundrik/wordpress)
![PHP Version](https://img.shields.io/badge/PHP-8.3+-blue)
![CodeStyle](https://img.shields.io/badge/Code%20Style-FundrikStandard-blueviolet)

![PHPStan](https://img.shields.io/badge/PHPStan-level%2010-brightgreen)
![PHPUnit](https://img.shields.io/badge/PHPUnit-100%25%20coverage-brightgreen)
![Infection](https://img.shields.io/badge/Infection-100%25%20killed-brightgreen)
![Deptrac](https://img.shields.io/badge/Deptrac-100%25%20allowed-brightgreen)

![Required WordPress](https://img.shields.io/badge/WordPress%20required-6.8%2B-21759B?logo=wordpress&logoColor=white)
![Tested WordPress](https://img.shields.io/badge/WordPress%20tested%20up%20to-7.2-21759B?logo=wordpress&logoColor=white)

Fundrik adds fundraising campaigns to WordPress, with progress summaries, donation forms, an admin donation list, and payments through YooKassa.

## Requirements

- WordPress 6.8 or newer.
- PHP 8.3 or newer.
- Composer dependencies in `vendor/` and built blocks in `assets/js/blocks/` when installing from source.

## Quick start

1. Install a packaged Fundrik ZIP through **Plugins → Add New → Upload Plugin**, then activate it. To install from the repository source, follow the [build instructions](docs/DEVELOPMENT.md).
2. Open **Fundrik → Settings**. Keep the default `RUB` currency if you plan to accept payments through YooKassa.
3. Create a campaign under **Fundrik → Campaigns**. Enter a title and optionally set a fundraising target. The new campaign template includes the summary and donation form blocks.
4. Publish the campaign and check its public page. The summary works without a payment gateway.
5. To accept donations, enable them for the campaign. In **Fundrik → Settings**, select **YooKassa** and set its **Return URL**, **shop ID**, and **secret key**. [Set up YooKassa notifications](docs/USAGE.md#yookassa-notifications-and-payment-status) so donation statuses update. View donations under **Fundrik → Donations**.

See the [usage guide](docs/USAGE.md) for settings and payment flow details.

## Features in 1.0.0

- Campaign editing in the WordPress block editor, with donation acceptance and optional fundraising targets.
- Progress summaries and donation forms for campaign pages.
- Settings for currency, campaign and form defaults, and YooKassa credentials and Return URL.
- YooKassa payments with status updates for successful payments, cancellations, and refunds.
- PHP functions, WordPress hooks, and REST endpoints for integrations.

## Documentation

- [WordPress.org listing text](readme.txt)
- [Installation and configuration](docs/USAGE.md)
- [PHP API, hooks, and REST API](docs/API.md)
- [Theme and integration examples](examples/README.md)
- [Development and builds](docs/DEVELOPMENT.md)
- [Changelog](CHANGELOG.md)

## Support and license

Report issues or suggest improvements in [GitHub Issues](https://github.com/fundrik/wordpress/issues). Fundrik is licensed under [GPL-3.0-or-later](LICENSE).
