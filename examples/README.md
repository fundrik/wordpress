# Integration examples

These examples assume WordPress has loaded an active Fundrik plugin. Put PHP code in a theme template or your own plugin. Replace example IDs with IDs of existing `fundrik_campaign` posts.

## Show a summary on a campaign page

Within the WordPress loop on a campaign page, you may omit the campaign ID:

```php
<?php
if ( function_exists( 'fundrik_get_campaign_summary' ) ) {
    echo fundrik_get_campaign_summary(
        display_options: [
            'showStatus' => true,
            'showGoal' => true,
            'showCollectedAmount' => true,
            'showDonationsCount' => false,
        ],
    );
}
```

The function returns ready to display HTML. To use a block with its registered styles, keep `fundrik/campaign-summary` in the campaign content.

## Show a specific campaign on another page

```php
<?php
$campaign_id = 123;

if ( function_exists( 'fundrik_get_campaign_summary' ) ) {
    $summary = fundrik_get_campaign_summary( $campaign_id );

    if ( $summary !== '' ) {
        echo $summary;
    }
}
```

For a donation form managed in the block editor, keep the Donation Form block in the campaign content.

## Show a donation form in a template

Pass a campaign ID to display its form on another page. The PHP function includes the form's styles and checkout behavior:

```php
<?php
$campaign_id = 123;

if ( function_exists( 'fundrik_the_donation_form' ) ) {
    fundrik_the_donation_form( $campaign_id );
}
```

On a campaign page, you may omit the ID. Avoid displaying the PHP form alongside the Donation Form block from the campaign content. The function prints nothing when the campaign does not accept donations or the payment gateway is not configured.

## Read campaign data

`fundrik_get_campaign()` returns a `Campaign` object when the campaign exists:

```php
<?php
$campaign_id = 123;

if ( function_exists( 'fundrik_get_campaign' ) ) {
    $campaign = fundrik_get_campaign( $campaign_id );

    if ( $campaign !== null ) {
        echo esc_html( $campaign->get_title() );
    }
}
```

The object also exposes the campaign's currency, target, collected amount, donation count, and timestamps. See the [API reference](../docs/API.md) for its methods.

## React to a successful donation

Register this listener when your own plugin loads:

```php
<?php
add_action(
    'fundrik_donation_succeeded',
    static function ( string $donation_id ): void {
        // For example, queue the UUID in your notification system.
        error_log( 'Fundrik donation succeeded: ' . $donation_id );
    },
);
```

This action runs after the gateway notification changes the donation status. Use the UUID to match the event with a record in an external system.

## Change the campaign URL slug

Add the filter before post types are registered, such as in a plugin loaded before the `init` hook. Refresh WordPress permalinks after changing the slug.

```php
<?php
add_filter(
    'fundrik_fundrik_campaign_post_type_slug',
    static fn ( string $slug ): string => 'fundraising',
);
```

See the [API reference](../docs/API.md) for hook names, signatures, and REST fields.
