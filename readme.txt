=== Fundrik ===
Contributors: denisco
Tags: fundraising, donations, crowdfunding, charity
Requires at least: 6.8
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 8.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Create fundraising campaigns, show progress, and accept donations through YooKassa.

== Description ==

Fundrik lets you create fundraising campaigns in the WordPress block editor. Each new campaign includes a progress summary and a donation form. You can set a fundraising target, view donations in the admin area, and connect a YooKassa shop to accept payments.

The donation form appears when the campaign accepts donations and YooKassa is selected with a shop ID, secret key, and valid Return URL. Fundrik updates donation status after processing a valid YooKassa notification.

= External service: YooKassa =

Fundrik uses [YooKassa](https://yookassa.ru/) to accept payments. A YooKassa merchant account is required. For each donation, Fundrik sends YooKassa the amount and currency, a description based on the campaign title, the donation and campaign IDs, and the configured Return URL. The visitor is sent to YooKassa to complete payment; YooKassa sends status notifications to Fundrik.

See the [YooKassa service rules](https://yoomoney.ru/document/pravila-raboti-servisa-yookassa?lang=ru) and [privacy policy](https://yoomoney.ru/document/politika-konfidencialnosti-ooo-nko-yoomoney).

= Source code and support =

The human-readable PHP and JavaScript source, build configuration, and instructions for building bundled assets are available at [github.com/fundrik/wordpress](https://github.com/fundrik/wordpress). Report issues at [GitHub Issues](https://github.com/fundrik/wordpress/issues).

== Installation ==

1. In WordPress, upload a packaged Fundrik ZIP through Plugins > Add New > Upload Plugin, then activate it.
2. Go to Fundrik > Settings. Keep the default RUB currency if you plan to accept payments through YooKassa.
3. Go to Fundrik > Campaigns, click Add New, then configure and publish a campaign. Its summary works without a payment gateway.
4. To accept donations, enable them for the campaign. In Fundrik > Settings, select YooKassa and set its Return URL, shop ID, and secret key.
5. If accepting donations, configure notifications in your YooKassa account for `payment.succeeded`, `payment.canceled`, and `refund.succeeded` at your site's `/fundrik/v1/gateways/yookassa/notify` REST endpoint. The full URL depends on the site's permalink configuration.

Fundrik requires WordPress 6.8 or newer and PHP 8.3 or newer. A packaged release includes the dependencies and built assets needed to run the plugin.

== Frequently Asked Questions ==

= Can I use campaigns without YooKassa? =

Yes. You can create campaigns and display their summaries without a payment gateway. The donation form is shown only after YooKassa is selected and configured.

= Why is the donation form missing? =

On a campaign page, check that the campaign is published, accepts donations, and contains the Donation Form block. The block is not required when using the PHP functions in a theme template. In Fundrik > Settings, select YooKassa and configure its shop ID, secret key, and Return URL.

= Does the Return URL confirm a payment? =

No. Fundrik changes donation status when it processes a valid notification from YooKassa.

== Changelog ==

= 1.0.0 =

* Initial release with campaigns, progress summaries, donation forms, YooKassa checkout and notifications, an admin donation list, and integration hooks.
