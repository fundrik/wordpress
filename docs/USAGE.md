# Using Fundrik

## Installation

Fundrik requires WordPress 6.8 or newer and PHP 8.3 or newer.

1. Install a packaged Fundrik ZIP through **Plugins → Add New → Upload Plugin**, then activate it. To install from the repository source, follow the [build instructions](DEVELOPMENT.md).
2. Open **Fundrik → Settings** to configure your campaign and payment defaults.

A packaged release includes the dependencies and built assets needed to run Fundrik.

## Configuration

Open **Fundrik → Settings**. All settings are saved from this page.

| Section | Field | Default | Purpose |
| --- | --- | --- | --- |
| General | Currency | `RUB` | Three-letter currency code for new campaigns. |
| Campaign | Default accepts donations | On | Initial setting for new campaigns. |
| Campaign | Default has target | Off | Whether new campaigns have a fundraising target. |
| Donation Form | Default donation amount | `10` | Initial amount in whole currency units. |
| Donation Form | Default amount label | `Amount` | Label for the amount field. |
| Checkout | Payment gateway | Do not accept donations | Select `YooKassa` to accept donations. |
| YooKassa | YooKassa shop ID | Empty | YooKassa shop ID. |
| YooKassa | YooKassa secret key | Empty | YooKassa API secret key. |
| YooKassa | Return URL | Empty | Page YooKassa may send visitors to after checkout. |

[YooKassa accepts payments in RUB](https://yookassa.ru/questions/q275/). Fundrik does not convert currencies, so keep `RUB` for campaigns that accept donations through YooKassa.

Choose a Return URL page that does not announce payment success.

## Create a campaign

1. Open **Fundrik → Campaigns**, then click **Add New**.
2. Enter a title. In **Campaign Settings**, choose whether to accept donations and, if needed, set a target amount and currency.
3. Publish the campaign. The new post template contains **Campaign Settings**, **Campaign Summary**, and **Donation Form** blocks.
4. Open the public page. The summary shows status, collected amount, a goal when configured, and the donation count. The form appears when the campaign accepts donations and YooKassa is selected with a shop ID, secret key, and valid Return URL.

Enter target and donation amounts in whole units of the campaign currency (rubles for RUB). Fundrik currently supports currencies with 100 minor units per whole unit. The [PHP API](API.md#campaign-object) and [checkout REST API](API.md#post-checkout) document the units used by their amount fields.

## YooKassa notifications and payment status

In your YooKassa account, configure HTTP notifications for `https://example.com/wp-json/fundrik/v1/gateways/yookassa/notify`. Use a publicly reachable HTTPS URL. If your site's REST URL differs from this example, obtain the exact address with `rest_url( 'fundrik/v1/gateways/yookassa/notify' )`. Enable `payment.succeeded`, `payment.canceled`, and `refund.succeeded` events.

Valid YooKassa notifications update donation status. A visitor reaching the Return URL does not confirm payment.

Fundrik checks each notification's source IP. If your site uses a reverse proxy, configure the web server so PHP's `REMOTE_ADDR` contains YooKassa's IP.

View donations under **Fundrik → Donations**. For payment testing, use [YooKassa test shop credentials](https://yookassa.ru/developers/payment-acceptance/testing-and-going-live/testing).

## If the donation form is missing

- On a campaign page, check that the campaign is published, accepts donations, and contains the **Donation Form** block.
- In a theme template, `fundrik_get_donation_form()` and `fundrik_the_donation_form()` do not require the block.
- In either case, verify that YooKassa is selected and its shop ID, secret key, and valid Return URL are configured.
- If you installed from source, complete the [build steps](DEVELOPMENT.md) so the form assets are available.

If Fundrik fails to start, administrators see an error notice. Enable `WP_DEBUG` to see the failure message.

## If a campaign save fails

If the editor reports a version conflict, copy any unsaved changes, reload the campaign, and apply them again.
