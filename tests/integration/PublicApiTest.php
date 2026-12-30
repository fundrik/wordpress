<?php

declare(strict_types=1);

namespace Fundrik\WordPress\IntegrationTests;

use Fundrik\WordPress\Integration\ReadModels\Campaign;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use WP_Block_Type;
use WP_Block_Type_Registry;

#[CoversNothing]
final class PublicApiTest extends WordPressIntegrationTestCase {

	#[Test]
	public function public_functions_read_and_render_a_synchronized_campaign(): void {

		$campaign_id = $this->create_synchronized_campaign( title: 'Public integration campaign' );

		$this->set_option_for_test( 'fundrik_checkout_selected_gateway_setting', 'yookassa' );
		$this->set_option_for_test( 'fundrik_yookassa_shop_id_setting', 'test-shop-id' );
		$this->set_option_for_test( 'fundrik_yookassa_secret_key_setting', 'test-secret-key' );
		$this->set_option_for_test( 'fundrik_yookassa_return_url_setting', 'https://example.test/return' );
		$this->set_option_for_test( 'fundrik_donation_form_default_amount_setting', 25 );
		$this->set_option_for_test( 'fundrik_donation_form_default_amount_label_setting', 'Contribution' );

		$campaign = fundrik_get_campaign( $campaign_id );

		self::assertInstanceOf( Campaign::class, $campaign );
		self::assertSame( $campaign_id, $campaign->get_id() );
		self::assertSame( 'Public integration campaign', $campaign->get_title() );
		self::assertTrue( $campaign->accepts_donations() );
		self::assertSame( 'RUB', $campaign->get_currency_code() );
		self::assertSame( 100_000, $campaign->get_target_amount() );

		$summary = fundrik_get_campaign_summary( $campaign_id );
		$form = fundrik_get_donation_form( $campaign_id );

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( 'fundrik/donation-form' );
		self::assertInstanceOf( WP_Block_Type::class, $block_type );
		self::assertNotEmpty( $block_type->style_handles );
		self::assertNotEmpty( $block_type->view_script_handles );

		foreach ( $block_type->style_handles as $handle ) {
			self::assertTrue( wp_style_is( $handle, 'enqueued' ) );
		}

		foreach ( $block_type->view_script_handles as $handle ) {
			self::assertTrue( wp_script_is( $handle, 'enqueued' ) );
		}

		self::assertStringContainsString( 'data-campaign-id="' . $campaign_id . '"', $summary );
		self::assertStringContainsString( 'data-metric="goal"', $summary );
		self::assertStringContainsString( 'RUB', $summary );
		self::assertStringContainsString( 'class="fundrik-donation-form"', $form );
		self::assertStringContainsString( 'data-campaign-id="' . $campaign_id . '"', $form );
		self::assertStringContainsString( 'value="25"', $form );
		self::assertStringContainsString( '>Contribution</label>', $form );
		self::assertStringContainsString( '/wp-json/fundrik/v1/checkout', $form );
	}

	#[Test]
	public function registered_dynamic_blocks_render_from_current_campaign_context(): void {

		$campaign_id = $this->create_synchronized_campaign( title: 'Block integration campaign' );
		$this->set_option_for_test( 'fundrik_checkout_selected_gateway_setting', 'yookassa' );
		$this->set_option_for_test( 'fundrik_yookassa_shop_id_setting', 'test-shop-id' );
		$this->set_option_for_test( 'fundrik_yookassa_secret_key_setting', 'test-secret-key' );
		$this->set_option_for_test( 'fundrik_yookassa_return_url_setting', 'https://example.test/return' );

		$post = $this->get_post( $campaign_id );

		// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable, WordPress.WP.GlobalVariablesOverride.Prohibited -- Establishes the real WordPress loop context.
		$GLOBALS['post'] = $post;
		setup_postdata( $post );

		$summary = do_blocks( '<!-- wp:fundrik/campaign-summary /-->' );
		$form = do_blocks( '<!-- wp:fundrik/donation-form /-->' );

		self::assertStringContainsString( 'wp-block-fundrik-campaign-summary', $summary );
		self::assertStringContainsString( 'data-campaign-id="' . $campaign_id . '"', $summary );
		self::assertStringContainsString( 'wp-block-fundrik-donation-form', $form );
		self::assertStringContainsString( 'data-campaign-id="' . $campaign_id . '"', $form );
	}
}
