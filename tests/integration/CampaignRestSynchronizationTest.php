<?php

declare(strict_types=1);

namespace Fundrik\WordPress\IntegrationTests;

use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

#[CoversNothing]
final class CampaignRestSynchronizationTest extends WordPressIntegrationTestCase {

	#[Test]
	public function rest_save_creates_campaign_row_from_persisted_wordpress_state(): void {

		$this->authenticate_as_admin();
		$post_id = $this->create_post( title: 'Campaign before REST save' );

		$response = $this->update_campaign_via_rest(
			$post_id,
			'Campaign created through REST',
			1,
			[
				CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => true,
				CampaignPostTypeConfig::META_HAS_TARGET => true,
				CampaignPostTypeConfig::META_TARGET_AMOUNT => 700,
				CampaignPostTypeConfig::META_TARGET_CURRENCY => 'RUB',
			],
		);

		self::assertSame( 200, $response->get_status() );
		self::assertSame( 1, $this->get_response_campaign_version( $response ) );

		$row = $this->get_campaign_row( $post_id );

		self::assertIsArray( $row );
		self::assertSame( (string) $post_id, $row['id'] );
		self::assertSame( '1', $row['version'] );
		self::assertSame( 'Campaign created through REST', $row['title'] );
		self::assertSame( '1', $row['accepts_donations'] );
		self::assertSame( 'RUB', $row['currency_code'] );
		self::assertSame( '70000', $row['target_amount'] );
		self::assertSame( '0', $row['collected_amount'] );
		self::assertSame( '0', $row['donations_count'] );
		self::assertNotSame( '', $row['created_at'] );
		self::assertNull( $row['updated_at'] );
	}

	#[Test]
	public function rest_save_updates_campaign_and_rejects_a_stale_snapshot(): void {

		$post_id = $this->create_synchronized_campaign(
			title: 'Campaign version one',
			meta: [ CampaignPostTypeConfig::META_TARGET_AMOUNT => 500 ],
		);

		$response = $this->update_campaign_via_rest(
			$post_id,
			'Campaign version two',
			1,
			[
				CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => false,
				CampaignPostTypeConfig::META_HAS_TARGET => false,
				CampaignPostTypeConfig::META_TARGET_CURRENCY => 'RUB',
			],
		);

		self::assertSame( 200, $response->get_status() );
		self::assertSame( 2, $this->get_response_campaign_version( $response ) );

		$row = $this->get_campaign_row( $post_id );

		self::assertIsArray( $row );
		self::assertSame( '2', $row['version'] );
		self::assertSame( 'Campaign version two', $row['title'] );
		self::assertSame( '0', $row['accepts_donations'] );
		self::assertNull( $row['target_amount'] );
		self::assertNotNull( $row['updated_at'] );
		self::assertSame( '', get_post_meta( $post_id, CampaignPostTypeConfig::META_TARGET_AMOUNT, true ) );

		$stale_response = $this->update_campaign_via_rest(
			$post_id,
			'Rejected stale title',
			1,
			[
				CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => true,
				CampaignPostTypeConfig::META_HAS_TARGET => true,
				CampaignPostTypeConfig::META_TARGET_AMOUNT => 100,
				CampaignPostTypeConfig::META_TARGET_CURRENCY => 'RUB',
			],
		);

		self::assertSame( 409, $stale_response->get_status() );

		$error_data = $stale_response->get_data();

		self::assertIsArray( $error_data );
		self::assertSame( 'fundrik_campaign_version_mismatch', $error_data['code'] ?? null );
		self::assertSame( 1, $error_data['data']['expected_version'] ?? null );
		self::assertSame( 2, $error_data['data']['current_version'] ?? null );

		$persisted_post = $this->get_post( $post_id );
		$persisted_row = $this->get_campaign_row( $post_id );

		self::assertSame( 'Campaign version two', $persisted_post->post_title );
		self::assertIsArray( $persisted_row );
		self::assertSame( '2', $persisted_row['version'] );
		self::assertSame( 'Campaign version two', $persisted_row['title'] );
	}

	#[Test]
	public function rest_get_exposes_initial_version_when_campaign_row_is_missing(): void {

		$this->authenticate_as_admin();
		$post_id = $this->create_post( title: 'Unsynchronized campaign', status: 'publish' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/' . CampaignPostTypeConfig::ID . '/' . $post_id );
		$request->set_query_params( [ 'context' => 'edit' ] );

		$response = rest_do_request( $request );

		self::assertInstanceOf( WP_REST_Response::class, $response );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( 1, $this->get_response_campaign_version( $response ) );
	}

	#[Test]
	public function deleting_campaign_post_deletes_synchronized_campaign_row(): void {

		$post_id = $this->create_synchronized_campaign( title: 'Campaign to delete' );

		self::assertIsArray( $this->get_campaign_row( $post_id ) );

		$deleted_post = wp_delete_post( $post_id, true );

		self::assertInstanceOf( WP_Post::class, $deleted_post );
		self::assertNull( $this->get_campaign_row( $post_id ) );
	}

	private function get_response_campaign_version( WP_REST_Response $response ): int {

		$data = $response->get_data();

		self::assertIsArray( $data );
		self::assertIsArray( $data['meta'] ?? null );

		return (int) ( $data['meta'][ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME ] ?? 0 );
	}
}
