# Using Fundrik

## Installation

Fundrik requires WordPress 6.8 or newer and PHP 8.3 or newer.

1. In your WordPress admin area, open **Plugins → Add New**.
2. Search for **Fundrik**, then click **Install Now** and **Activate**.
3. Open **Fundrik → Settings** to configure your campaign and payment defaults.

No build tools are needed when installing from the WordPress Plugin Directory. If you are developing from the repository source, use the separate [build instructions](DEVELOPMENT.md).

## Configuration

Open **Fundrik → Settings**. All settings are saved from this page.

| Section | Field | Default | Purpose |
| --- | --- | --- | --- |
| General | Currency | `RUB` | Three-letter Latin currency code for new campaigns; ISO 4217 membership is not checked. |
| Campaign | Default accepts donations | On | Initial setting for new campaigns. |
| Campaign | Default has target | Off | Whether new campaigns have a fundraising target. |
| Donation Form | Default donation amount | `10` | Initial amount in whole currency units. |
| Donation Form | Default amount label | `Amount` | Label for the amount field. |
| Checkout | Payment gateway | Do not accept donations | Select `YooKassa` to accept donations. |
| Checkout | Return URL | Empty | Page to which YooKassa returns visitors after payment or an unsuccessful attempt. |
| YooKassa | YooKassa shop ID | Empty | YooKassa shop ID. |
| YooKassa | YooKassa secret key | Empty | YooKassa API secret key. |

Set the Return URL before testing checkout; an empty value prevents payment creation. Point it to a neutral page, since Fundrik does not show the payment result there automatically. The donation form can appear before the URL is set, but checkout will fail. Selecting YooKassa without a shop ID and secret key does not display the form.

## Create a campaign

1. Open **Fundrik → Campaigns**, then click **Add New**.
2. Enter a title. In **Campaign Settings**, choose whether to accept donations and, if needed, set a target amount and currency.
3. Publish the campaign. The new post template contains **Campaign Settings**, **Campaign Summary**, and **Donation Form** blocks.
4. Open the public page. The summary shows status, collected amount, a goal when configured, and the donation count. The form appears when the campaign accepts donations and YooKassa is selected with a shop ID and secret key.

Enter target and donation amounts in whole units of the campaign currency (rubles for RUB). Fundrik currently supports currencies with 100 minor units per whole unit. Developers using the PHP or REST API can see [Amount units](API.md#amount-units).

## YooKassa notifications and payment status

In your YooKassa account, configure HTTP notifications for `https://example.com/wp-json/fundrik/v1/gateways/yookassa/notify`. Use a publicly reachable HTTPS URL. If your site's REST URL differs from this example, obtain the exact address with `rest_url( 'fundrik/v1/gateways/yookassa/notify' )`. Enable `payment.succeeded`, `payment.canceled`, and `refund.succeeded` events.

When a visitor submits the form, Fundrik creates a payment and redirects them to YooKassa. YooKassa notifications update donation status; a visitor reaching the Return URL does not confirm payment. Fundrik checks the notification's source IP. If your site uses a reverse proxy, configure it so Fundrik can see the sender's actual IP.

View donations under **Fundrik → Donations**. For payment testing, use [YooKassa test shop credentials](https://yookassa.ru/developers/payment-acceptance/testing-and-going-live/testing) and a test site with a publicly reachable HTTPS notification URL.

## If the donation form is missing

- On a campaign page, check that the campaign is published, accepts donations, and contains the **Donation Form** block.
- In a theme template, `fundrik_get_donation_form()` and `fundrik_the_donation_form()` do not require the block.
- In either case, verify that YooKassa is selected and both the shop ID and secret key are entered.
- If you installed from source, check that `assets/js/blocks/` was built.

A plugin startup error appears as an admin notice; `WP_DEBUG` shows additional details.

## If a campaign save fails

If the editor reports a version conflict, copy any unsaved changes, reload the campaign, and apply them again.
