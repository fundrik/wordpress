<?php

declare(strict_types=1);

namespace Fundrik\WordPress\IntegrationTests;

use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Override;
use PHPUnit\Framework\TestCase;
use stdClass;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use wpdb;

/**
 * Provides shared helpers and cleanup for tests using the real WordPress runtime.
 */
abstract class WordPressIntegrationTestCase extends TestCase {

	protected const string CAMPAIGNS_TABLE = 'fundrik_campaigns';
	protected const string DONATIONS_TABLE = 'fundrik_donations';

	/**
	 * Post IDs scheduled for cleanup.
	 *
	 * @var list<int>
	 */
	private array $post_ids = [];

	/**
	 * Donation IDs scheduled for cleanup.
	 *
	 * @var list<string>
	 */
	private array $donation_ids = [];

	/**
	 * Original option values restored after each test.
	 *
	 * @var array<string, array{exists: bool, value: mixed}>
	 */
	private array $option_backups = [];

	#[Override]
	protected function tearDown(): void {

		wp_set_current_user( 0 );
		wp_reset_postdata();

		$this->delete_test_donations();
		$this->delete_test_campaigns();
		$this->delete_test_posts();
		$this->restore_test_options();

		parent::tearDown();
	}

	protected function authenticate_as_admin(): void {

		$admin_ids = get_users(
			[
				'role' => 'administrator',
				'number' => 1,
				'fields' => 'ids',
			],
		);

		if ( ! is_array( $admin_ids ) || ! isset( $admin_ids[0] ) ) {
			self::fail( 'Administrator user was not found for an integration request.' );
		}

		wp_set_current_user( (int) $admin_ids[0] );
	}

	protected function create_post(
		string $post_type = CampaignPostTypeConfig::ID,
		string $title = 'Integration campaign',
		string $status = 'draft',
	): int {

		$post_id = wp_insert_post(
			[
				'post_type' => $post_type,
				'post_status' => $status,
				'post_title' => $title,
			],
			true,
		);

		self::assertNotInstanceOf( WP_Error::class, $post_id );
		self::assertIsInt( $post_id );
		self::assertGreaterThan( 0, $post_id );

		$this->post_ids[] = $post_id;

		return $post_id;
	}

	/**
	 * Updates a campaign through its registered WordPress REST route.
	 *
	 * @param array<string, bool|int|string> $meta Campaign REST meta.
	 */
	protected function update_campaign_via_rest(
		int $post_id,
		string $title,
		int $version,
		array $meta,
		string $status = 'publish',
	): WP_REST_Response {

		$request = new WP_REST_Request( 'POST', '/wp/v2/' . CampaignPostTypeConfig::ID . '/' . $post_id );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = wp_json_encode(
			[
				'id' => $post_id,
				'title' => $title,
				'status' => $status,
				'meta' => [
					CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => $version,
					...$meta,
				],
			],
		);

		self::assertIsString( $body );
		$request->set_body( $body );

		$response = rest_do_request( $request );

		self::assertInstanceOf( WP_REST_Response::class, $response );

		return $response;
	}

	/**
	 * Creates a campaign post and synchronizes it through WordPress REST.
	 *
	 * @param array<string, bool|int|string> $meta Campaign REST meta.
	 */
	protected function create_synchronized_campaign( string $title = 'Integration campaign', array $meta = [] ): int {

		$this->authenticate_as_admin();

		$post_id = $this->create_post( title: $title );
		$response = $this->update_campaign_via_rest(
			$post_id,
			$title,
			1,
			[
				CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => true,
				CampaignPostTypeConfig::META_HAS_TARGET => true,
				CampaignPostTypeConfig::META_TARGET_AMOUNT => 1_000,
				CampaignPostTypeConfig::META_TARGET_CURRENCY => 'RUB',
				...$meta,
			],
		);

		self::assertSame( 200, $response->get_status() );

		return $post_id;
	}

	protected function get_post( int $post_id ): WP_Post {

		$post = get_post( $post_id );

		self::assertInstanceOf( WP_Post::class, $post );

		return $post;
	}

	/**
	 * Returns a persisted campaign row.
	 *
	 * @return array<string, string|null>|null
	 */
	protected function get_campaign_row( int $campaign_id ): ?array {

		return $this->get_table_row( self::CAMPAIGNS_TABLE, $campaign_id );
	}

	/**
	 * Returns a persisted donation row.
	 *
	 * @return array<string, string|null>|null
	 */
	protected function get_donation_row( string $donation_id ): ?array {

		return $this->get_table_row( self::DONATIONS_TABLE, $donation_id );
	}

	protected function track_donation( string $donation_id ): void {

		$this->donation_ids[] = $donation_id;
	}

	protected function set_option_for_test( string $option_name, bool|int|string $value ): void {

		if ( ! isset( $this->option_backups[ $option_name ] ) ) {
			$missing = new stdClass();
			$current = get_option( $option_name, $missing );

			$this->option_backups[ $option_name ] = [
				'exists' => $current !== $missing,
				'value' => $current,
			];
		}

		update_option( $option_name, $value );
	}

	protected function table_name( string $table ): string {

		return $this->wpdb()->prefix . $table;
	}

	protected function wpdb(): wpdb {

		// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
		$wpdb = $GLOBALS['wpdb'] ?? null;

		self::assertInstanceOf( wpdb::class, $wpdb );

		return $wpdb;
	}

	/**
	 * Returns a persisted row from the given plugin table.
	 *
	 * @return array<string, string|null>|null
	 */
	private function get_table_row( string $table, int|string $id ): ?array {

		$wpdb = $this->wpdb();
		$query = $wpdb->prepare(
			'SELECT * FROM %i WHERE id = %s LIMIT 1',
			$this->table_name( $table ),
			(string) $id,
		);

		self::assertIsString( $query );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $query, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	private function delete_test_donations(): void {

		$wpdb = $this->wpdb();

		foreach ( array_unique( $this->donation_ids ) as $donation_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $this->table_name( self::DONATIONS_TABLE ), [ 'id' => $donation_id ], [ '%s' ] );
		}
	}

	private function delete_test_campaigns(): void {

		$wpdb = $this->wpdb();

		foreach ( array_unique( $this->post_ids ) as $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $this->table_name( self::CAMPAIGNS_TABLE ), [ 'id' => $post_id ], [ '%d' ] );
		}
	}

	private function delete_test_posts(): void {

		$wpdb = $this->wpdb();

		foreach ( array_unique( $this->post_ids ) as $post_id ) {
			// Direct cleanup avoids firing the production delete synchronization hook a second time.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $wpdb->postmeta, [ 'post_id' => $post_id ], [ '%d' ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $wpdb->posts, [ 'ID' => $post_id ], [ '%d' ] );
			clean_post_cache( $post_id );
		}
	}

	private function restore_test_options(): void {

		foreach ( $this->option_backups as $option_name => $backup ) {

			if ( $backup['exists'] ) {
				update_option( $option_name, $backup['value'] );
			} else {
				delete_option( $option_name );
			}
		}
	}
}
