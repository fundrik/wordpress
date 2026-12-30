<?php

declare(strict_types=1);

namespace Fundrik\WordPress\IntegrationTests;

use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Fundrik\WordPress\Kernel\Container\RuntimeContainer;
use Illuminate\Contracts\Container\Container;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use WP_Block_Type_Registry;
use WP_Post_Type;
use WP_REST_Request;

#[CoversNothing]
final class PluginBootTest extends WordPressIntegrationTestCase {

	#[Test]
	public function plugin_bootstraps_runtime_container_and_database_schema(): void {

		self::assertInstanceOf( Container::class, RuntimeContainer::get() );
		self::assertSame( '2026_03_21_02', get_option( 'fundrik_db_version' ) );

		self::assertSame(
			[
				'id',
				'version',
				'title',
				'accepts_donations',
				'currency_code',
				'target_amount',
				'collected_amount',
				'donations_count',
				'created_at',
				'updated_at',
			],
			$this->get_table_columns( self::CAMPAIGNS_TABLE ),
		);
		self::assertSame(
			[
				'id',
				'version',
				'campaign_id',
				'amount',
				'currency_code',
				'status',
				'payment_id',
				'created_at',
				'updated_at',
			],
			$this->get_table_columns( self::DONATIONS_TABLE ),
		);
	}

	#[Test]
	public function plugin_registers_campaign_post_type_meta_and_blocks(): void {

		$post_type = get_post_type_object( CampaignPostTypeConfig::ID );

		self::assertInstanceOf( WP_Post_Type::class, $post_type );
		self::assertTrue( $post_type->public );
		self::assertTrue( $post_type->show_in_rest );
		self::assertSame( 'campaigns', $post_type->rewrite['slug'] ?? null );

		$registered_meta = get_registered_meta_keys( 'post', CampaignPostTypeConfig::ID );
		$expected_meta_types = [
			CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => 'boolean',
			CampaignPostTypeConfig::META_HAS_TARGET => 'boolean',
			CampaignPostTypeConfig::META_TARGET_AMOUNT => 'integer',
			CampaignPostTypeConfig::META_TARGET_CURRENCY => 'string',
		];

		self::assertCount( count( $expected_meta_types ), $registered_meta );

		foreach ( $expected_meta_types as $meta_key => $type ) {
			self::assertArrayHasKey( $meta_key, $registered_meta );
			self::assertSame( $type, $registered_meta[ $meta_key ]['type'] );
			self::assertTrue( $registered_meta[ $meta_key ]['single'] );
			self::assertTrue( $registered_meta[ $meta_key ]['show_in_rest'] );
		}

		$blocks = WP_Block_Type_Registry::get_instance();

		self::assertTrue( $blocks->is_registered( 'fundrik/campaign-settings' ) );
		self::assertTrue( $blocks->is_registered( 'fundrik/campaign-summary' ) );
		self::assertTrue( $blocks->is_registered( 'fundrik/donation-form' ) );
	}

	#[Test]
	public function activation_refreshes_campaign_rewrite_rules_after_post_type_registration(): void {

		$this->set_option_for_test( 'fundrik_rewrite_rules_flush_pending', '0' );
		$original_rules = get_option( 'rewrite_rules' );
		self::assertIsArray( $original_rules );

		$rules_without_campaign = array_filter(
			$original_rules,
			static fn ( string $rule ): bool => ! str_starts_with( $rule, 'campaigns/' ),
			ARRAY_FILTER_USE_KEY,
		);

		try {
			update_option( 'rewrite_rules', $rules_without_campaign );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dispatches the plugin activation hook.
			do_action( 'activate_' . FUNDRIK_BASENAME );
			self::assertSame( '1', get_option( 'fundrik_rewrite_rules_flush_pending' ) );

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Simulates the next WordPress init after activation.
			do_action( 'init' );
			self::assertFalse( get_option( 'fundrik_rewrite_rules_flush_pending' ) );

			$rules = get_option( 'rewrite_rules' );
			self::assertIsArray( $rules );
			self::assertNotEmpty(
				array_filter(
					array_keys( $rules ),
					static fn ( string $rule ): bool => str_starts_with( $rule, 'campaigns/' ),
				),
			);
		} finally {
			update_option( 'rewrite_rules', $original_rules );
		}
	}

	#[Test]
	public function plugin_registers_and_dispatches_public_rest_routes(): void {

		$routes = rest_get_server()->get_routes();

		self::assertArrayHasKey( '/fundrik/v1/checkout', $routes );
		self::assertArrayHasKey( '/fundrik/v1/gateways/yookassa/notify', $routes );

		$checkout_request = new WP_REST_Request( 'POST', '/fundrik/v1/checkout' );
		$checkout_response = rest_do_request( $checkout_request );

		self::assertSame( 400, $checkout_response->get_status() );

		$data = $checkout_response->get_data();

		self::assertIsArray( $data );
		self::assertSame( 'rest_missing_callback_param', $data['code'] ?? null );

		$notify_request = new WP_REST_Request( 'POST', '/fundrik/v1/gateways/yookassa/notify' );
		$notify_request->set_body( '{' );
		$notify_response = rest_do_request( $notify_request );

		self::assertSame( 400, $notify_response->get_status() );

		$notify_data = $notify_response->get_data();

		self::assertIsArray( $notify_data );
		self::assertSame( 'fundrik_yookassa_invalid_notification_payload', $notify_data['code'] ?? null );
	}

	#[Test]
	public function plugin_registers_admin_settings_with_wordpress(): void {

		require_once ABSPATH . 'wp-admin/includes/template.php';

		if ( did_action( 'admin_init' ) === 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invokes a WordPress core hook in an integration test.
			do_action( 'admin_init' );
		}

		$registered_settings = get_registered_settings();
		$expected_settings = [
			'fundrik_general_currency_setting',
			'fundrik_checkout_selected_gateway_setting',
			'fundrik_campaign_default_accepts_donations_setting',
			'fundrik_campaign_default_has_target_setting',
			'fundrik_donation_form_default_amount_setting',
			'fundrik_donation_form_default_amount_label_setting',
			'fundrik_yookassa_shop_id_setting',
			'fundrik_yookassa_secret_key_setting',
			'fundrik_yookassa_return_url_setting',
		];

		foreach ( $expected_settings as $option_name ) {
			self::assertArrayHasKey( $option_name, $registered_settings );
		}
	}

	#[Test]
	public function plugin_registers_admin_pages_with_wordpress(): void {

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$this->authenticate_as_admin();

		if ( did_action( 'admin_menu' ) === 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invokes a WordPress core hook in an integration test.
			do_action( 'admin_menu' );
		}

		// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
		$menu = $GLOBALS['menu'];
		// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
		$submenu = $GLOBALS['submenu']['fundrik'];

		self::assertContains( 'fundrik', array_column( $menu, 2 ) );
		self::assertContains( 'fundrik_donations', array_column( $submenu, 2 ) );
		self::assertContains( 'fundrik_settings', array_column( $submenu, 2 ) );
	}

	/**
	 * Returns database column names for a plugin table.
	 *
	 * @return list<string>
	 */
	private function get_table_columns( string $table ): array {

		$wpdb = $this->wpdb();
		$query = $wpdb->prepare( 'SHOW COLUMNS FROM %i', $this->table_name( $table ) );

		self::assertIsString( $query );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$columns = $wpdb->get_col( $query );

		self::assertIsArray( $columns );

		return array_values(
			array_filter( $columns, is_string( ... ) ),
		);
	}
}
