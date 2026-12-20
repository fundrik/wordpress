# Integration API

Call the PHP functions after Fundrik has loaded, such as from a theme template.

## PHP functions

Pass a campaign ID to use a specific campaign. Fundrik uses the ID of its associated `fundrik_campaign` post as the campaign ID. If `$campaign_id` is omitted, the functions use the current WordPress post only when its type is `fundrik_campaign`.

The `display_options` parameter is described in [Campaign summary](#campaign-summary).

| Function | What it does |
| --- | --- |
| `fundrik_get_campaign(?int $campaign_id = null)` | Looks up the campaign and returns a `Campaign` object, or `null` if it is unavailable. |
| `fundrik_get_campaign_summary(?int $campaign_id = null, array $display_options = [])` | Returns HTML with the campaign's fundraising status and metrics, or an empty string if the campaign is unavailable. |
| `fundrik_the_campaign_summary(?int $campaign_id = null, array $display_options = [])` | Prints the same campaign summary; prints nothing if the campaign is unavailable. |
| `fundrik_get_donation_form(?int $campaign_id = null)` | Returns donation form HTML, or an empty string if the form is unavailable. |
| `fundrik_the_donation_form(?int $campaign_id = null)` | Prints the same donation form; prints nothing when the form is unavailable. |

### Campaign object

`fundrik_get_campaign()` returns a `Fundrik\WordPress\Integration\ReadModels\Campaign` object. Use these public methods to read campaign data:

| Method | Result |
| --- | --- |
| `get_id(): int` | Campaign ID. |
| `get_title(): string` | Campaign title. |
| `accepts_donations(): bool` | Whether the campaign accepts donations. |
| `get_currency_code(): string` | Three-letter currency code. |
| `has_target(): bool` | Whether the campaign has a target. |
| `get_target_amount(): ?int` | Target amount in minor currency units, or `null` when unset. |
| `get_collected_amount(): int` | Collected amount in minor currency units. |
| `get_donations_count(): int` | Donation count. |
| `get_created_at(): UtcDateTime` | Creation time. |
| `get_updated_at(): ?UtcDateTime` | Update time, or `null` when unavailable. |
| `get_permalink(): ?string` | Campaign permalink, or `null` when unavailable. |
| `get_featured_image_id(): ?int` | Featured image attachment ID, or `null` when unavailable. |

The date methods return `Fundrik\Core\Components\Shared\Domain\UtcDateTime` values in UTC. Use `get_value()` to obtain a `DateTimeImmutable`.

### Campaign summary

The `$display_options` array accepts these boolean keys; each defaults to `true`:

| Option | Controls |
| --- | --- |
| `showStatus` | Fundraising status. |
| `showCollectedAmount` | Collected amount. |
| `showGoal` | Goal, when the campaign has one. |
| `showDonationsCount` | Donation count. |

## WordPress filters

Filters must return the types shown in their signatures; otherwise Fundrik uses the original value.

### `fundrik_campaign_summary_markup`

**Signature:** `(string $html, CampaignSummaryRenderData $data, array $parts): string`

Changes the complete campaign summary HTML after its fragments are joined.

### `fundrik_campaign_summary_markup_parts`

**Signature:** `(array $parts, CampaignSummaryRenderData $data): array`

Changes individual summary fragments before they are joined. `$parts` contains `wrapper_open`, `status`, `metrics`, and `wrapper_close`. Return an array with string keys and string values.

### `fundrik_campaign_summary_render_data`

**Signature:** `(CampaignSummaryRenderData $data, Campaign $campaign): CampaignSummaryRenderData`

Changes the values used to render the summary. The data type is [CampaignSummaryRenderData](../src/php/Presentation/Renderers/CampaignSummary/CampaignSummaryRenderData.php); its amounts are in minor currency units.

### `fundrik_donation_form_markup`

**Signature:** `(string $html, DonationFormRenderData $data, array $parts): string`

Changes the complete donation form HTML after its fragments are joined.

### `fundrik_donation_form_markup_parts`

**Signature:** `(array $parts, DonationFormRenderData $data): array`

Changes individual form fragments before they are joined. `$parts` contains `form_open`, `amount_field`, `submit_button`, `message`, and `form_close`. Return an array with string keys and string values.

### `fundrik_donation_form_render_data`

**Signature:** `(DonationFormRenderData $data, Campaign $campaign): DonationFormRenderData`

Changes the values used to render the form. The data type is [DonationFormRenderData](../src/php/Presentation/Renderers/DonationForm/DonationFormRenderData.php).

### `fundrik_fundrik_campaign_post_type_labels`

**Signature:** `(array $labels): array`

Changes the campaign post type labels before registration. Return an array with string keys and string values.

### `fundrik_fundrik_campaign_post_type_slug`

**Signature:** `(string $slug): string`

Changes the campaign post type URL slug before registration. The default is `campaigns`. Refresh WordPress permalinks after changing the slug.

### `fundrik_get_campaign`

**Signature:** `(Campaign $campaign, int $campaign_id): Campaign`

Changes the `Campaign` object before `fundrik_get_campaign()` returns it. This filter runs only when a campaign is found.

### `fundrik_yookassa_notification_verified_by_ip`

**Signature:** `(bool $verified_by_ip, WP_REST_Request $request, array $payload): bool`

Changes the source IP verification result for a YooKassa notification. Return `true` only after independently verifying the sender; an accepted notification can change donation status.

## WordPress actions

Campaign actions receive `int $campaign_id`; donation actions receive `string $donation_id` (UUID).

| Action | When it fires |
| --- | --- |
| `fundrik_campaign_created` | After a campaign is created. |
| `fundrik_campaign_donations_enabled` | After donations are enabled for a campaign. |
| `fundrik_campaign_donations_disabled` | After donations are disabled for a campaign. |
| `fundrik_campaign_renamed` | After a campaign is renamed. |
| `fundrik_campaign_target_changed` | After a campaign's target changes. |
| `fundrik_campaign_synchronized` | After an existing campaign is updated from a saved WordPress campaign post. |
| `fundrik_campaign_deleted` | After a campaign is deleted. |
| `fundrik_donation_created` | After a donation is created. |
| `fundrik_donation_succeeded` | After a donation succeeds. |
| `fundrik_donation_rejected` | After a donation is rejected. |
| `fundrik_donation_refunded` | After a donation is refunded. |

## REST API

The route namespace is `fundrik/v1`. Use WordPress `rest_url()` to obtain full URLs. Both routes are accessible without a WordPress login.

### `POST /checkout`

Creates a donation and starts checkout. Send JSON with `donation_id` (UUID), `campaign_id` (positive integer), and `amount` (positive integer in minor currency units).

On success, returns HTTP 201 with `donation_id`, `campaign_id`, `amount`, `currency`, `payment_id`, and `redirect_url`. The response `amount` is also in minor currency units. Send the donor to `redirect_url` to complete payment. Invalid request data and unknown campaigns return HTTP 400. Campaigns that do not accept donations return HTTP 409. Other checkout failures return HTTP 500.

### `POST /gateways/yookassa/notify`

Receives YooKassa server notifications for `payment.succeeded`, `payment.canceled`, and `refund.succeeded`. Returns HTTP 200 with `status` set to `processed` or `ignored`. Invalid payloads return HTTP 400, rejected notifications return HTTP 403, and processing failures return HTTP 500.
