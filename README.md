# Fundrik for WordPress

Fundrik adds campaign based fundraising to WordPress: a campaign editor, public progress summaries, donation forms, an admin donation list, and payments through YooKassa.

## Requirements

- WordPress 6.8 or newer.
- PHP 8.3 or newer.
- Composer dependencies in `vendor/` and built blocks in `assets/js/blocks/` when installing from source.

## Quick start

1. In WordPress, go to **Plugins → Add New**, search for **Fundrik**, then click **Install Now** and **Activate**.
2. Open **Fundrik → Settings** and choose a currency if the default does not suit your site.
3. Create a campaign under **Fundrik → Campaigns**. Enter a title and optionally set a fundraising target. The new campaign template includes the summary and donation form blocks.
4. Publish the campaign and check its public page. The summary works without a payment gateway.
5. To accept donations, enable them for the campaign. In **Fundrik → Settings**, set a valid **Return URL**, select **YooKassa**, and enter its **shop ID** and **secret key**. Configure YooKassa notifications for your site's `/fundrik/v1/gateways/yookassa/notify` REST endpoint; use `rest_url()` to find the exact URL. View donations under **Fundrik → Donations**.

See the [usage guide](docs/USAGE.md) for settings and payment flow details.

## Features in 1.0.0

- A `fundrik_campaign` post type, with campaign data synchronized when the block editor saves through the WordPress REST API.
- Dynamic `fundrik/campaign-summary` and `fundrik/donation-form` blocks for campaign pages.
- Settings for currency, campaign and form defaults, checkout return URL, and the payment gateway.
- YooKassa checkout creation and notifications for successful, canceled, and refunded payments.
- PHP functions, WordPress hooks, and REST endpoints for integrations.

## Documentation

- [WordPress Plugin Directory listing](readme.txt)
- [Installation and configuration](docs/USAGE.md)
- [PHP API, hooks, and REST API](docs/API.md)
- [Theme and integration examples](examples/README.md)
- [Development and builds](docs/DEVELOPMENT.md)
- [Changelog](CHANGELOG.md)

## Support and license

Report issues or suggest improvements in [GitHub Issues](https://github.com/fundrik/wordpress/issues). Fundrik is licensed under [GPL-3.0-or-later](LICENSE).
