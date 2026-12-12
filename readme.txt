=== Fundrik ===
Contributors: denisco
Tags: fundraising, donations, crowdfunding, charity
Requires at least: 6.8
Tested up to: 7.1
Stable tag: 1.0.0
Requires PHP: 8.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Create fundraising campaigns, show progress, and accept donations through YooKassa.

== Description ==

Fundrik lets you create fundraising campaigns in the WordPress block editor. Each new campaign includes a progress summary and a donation form. You can set a fundraising target, view donations in the admin area, and connect a YooKassa shop to accept payments.

The donation form is displayed only when the campaign accepts donations and a selected YooKassa gateway has a shop ID and secret key. Checkout also requires a valid return URL. Payment status is updated from YooKassa notifications, not from the visitor returning to your site.

= External service: YooKassa =

Fundrik uses [YooKassa](https://yookassa.ru/) to create payments when a visitor submits a donation. A YooKassa merchant account is required to accept payments. The plugin sends the donation amount and currency, the campaign title in the payment description, the donation and campaign IDs as metadata, and the Return URL as the checkout return URL to YooKassa. The visitor is redirected to YooKassa to complete payment. YooKassa sends payment status notifications back to your site's REST endpoint.

See the [YooKassa service rules](https://yoomoney.ru/document/pravila-raboti-servisa-yookassa?lang=ru) and [privacy policy](https://yoomoney.ru/document/politika-konfidencialnosti-ooo-nko-yoomoney?lang=ru).

= Source code and support =

The human-readable PHP and JavaScript source, build configuration, and instructions for building bundled assets are available at [github.com/fundrik/wordpress](https://github.com/fundrik/wordpress). Report issues at [GitHub Issues](https://github.com/fundrik/wordpress/issues).

== Installation ==

1. In WordPress, go to Plugins > Add New, search for Fundrik, and click Install Now, then Activate.
2. Go to Fundrik > Settings and choose a currency if needed.
3. Go to Fundrik > Campaigns, click Add New, then configure and publish a campaign. Its summary works without a payment gateway.
4. To accept donations, enable them for the campaign. In Fundrik > Settings, set a valid Return URL, select YooKassa, and enter your shop ID and secret key.
5. If accepting donations, configure notifications in your YooKassa account for `payment.succeeded`, `payment.canceled`, and `refund.succeeded` at your site's `/fundrik/v1/gateways/yookassa/notify` REST endpoint. The full URL depends on the site's permalink configuration.

Fundrik requires WordPress 6.8 or newer and PHP 8.3 or newer. No Composer or npm commands are needed when installing from the WordPress Plugin Directory.

== Frequently Asked Questions ==

= Can I use campaigns without YooKassa? =

Yes. You can create campaigns and display their summaries without a payment gateway. The donation form is shown only after YooKassa is selected and configured.

= Why is the donation form missing? =

Check that the campaign accepts donations and contains the Donation Form block. In Fundrik > Settings, select YooKassa and enter a shop ID and secret key.

= Does a visit to the success page confirm a payment? =

No. Fundrik changes donation status when it processes a valid notification from YooKassa.

== Changelog ==

= 1.0.0 =

* Initial release with campaigns, progress summaries, donation forms, YooKassa checkout and notifications, an admin donation list, and integration hooks.
