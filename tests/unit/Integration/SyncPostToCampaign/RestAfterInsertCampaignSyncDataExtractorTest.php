<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\SyncPostToCampaign;

use Brain\Monkey\Functions;
use Fundrik\Core\Components\Shared\Domain\Exceptions\InvalidEntityVersionException;
use Fundrik\Toolbox\ArrayExtractionException;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Components\Campaigns\Domain\Exceptions\InvalidCampaignIdException;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Fundrik\WordPress\Integration\AdminSettings\Groups\CampaignSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Groups\GeneralSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Campaign\CampaignDefaultAcceptsDonationsSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Campaign\CampaignDefaultHasTargetSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\General\CurrencySetting;
use Fundrik\WordPress\Integration\Helpers\MetaReader;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestAfterInsertCampaignSyncDataExtractor;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestCampaignSyncData;
use Fundrik\WordPress\Tests\Fixtures\FakeStorage;
use Fundrik\WordPress\Tests\Fixtures\WordPress\WpRestRequest;
use Fundrik\WordPress\Tests\WordPressTestCase;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Throwable;
use UnexpectedValueException;

#[CoversClass( RestAfterInsertCampaignSyncDataExtractor::class )]
#[UsesClass( CampaignId::class )]
#[UsesClass( InvalidCampaignIdException::class )]
#[UsesClass( AdminSettingsReader::class )]
#[UsesClass( CampaignSettingsGroup::class )]
#[UsesClass( GeneralSettingsGroup::class )]
#[UsesClass( CampaignDefaultAcceptsDonationsSetting::class )]
#[UsesClass( CampaignDefaultHasTargetSetting::class )]
#[UsesClass( CurrencySetting::class )]
#[UsesClass( MetaReader::class )]
#[UsesClass( OptionReader::class )]
#[UsesClass( SettingOptionName::class )]
#[UsesClass( CampaignPostTypeConfig::class )]
#[UsesClass( RestCampaignSyncData::class )]
final class RestAfterInsertCampaignSyncDataExtractorTest extends WordPressTestCase {

	private const int POST_ID = 10;

	private FakeStorage $storage;
	private RestAfterInsertCampaignSyncDataExtractor $extractor;

	/**
	 * Stored post meta by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $post_meta = [];

	private int $meta_post_id = self::POST_ID;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->storage = new FakeStorage(
			[
				'fundrik_general_currency_setting' => 'RUB',
				'fundrik_campaign_default_accepts_donations_setting' => true,
				'fundrik_campaign_default_has_target_setting' => false,
			],
		);
		$this->extractor = new RestAfterInsertCampaignSyncDataExtractor(
			new AdminSettingsReader(
				new OptionReader( $this->storage ),
				new GeneralSettingsGroup( new CurrencySetting() ),
				new CampaignSettingsGroup(
					new CampaignDefaultAcceptsDonationsSetting(),
					new CampaignDefaultHasTargetSetting(),
				),
			),
		);

		$this->stub_post_meta();
	}

	#[Test]
	public function extract_returns_data_from_saved_post_request_and_meta(): void {

		$this->post_meta = [
			CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => '',
			CampaignPostTypeConfig::META_HAS_TARGET => '1',
			CampaignPostTypeConfig::META_TARGET_AMOUNT => '123',
			CampaignPostTypeConfig::META_TARGET_CURRENCY => 'USD',
		];

		$result = $this->extractor->extract(
			$this->make_post( id: '10', title: 'Saved campaign' ),
			$this->make_request( version: 7 ),
		);

		self::assertSame(
			[
				'id' => 10,
				'title' => 'Saved campaign',
				'version' => 7,
				'accepts_donations' => false,
				'has_target' => true,
				'target_amount' => 12_300,
				'target_currency' => 'USD',
			],
			self::sync_data_values( $result ),
		);
	}

	#[Test]
	public function extract_uses_settings_when_optional_meta_is_missing(): void {

		$this->storage->set( 'fundrik_general_currency_setting', 'EUR' );
		$this->storage->set( 'fundrik_campaign_default_accepts_donations_setting', false );
		$this->storage->set( 'fundrik_campaign_default_has_target_setting', true );

		$result = $this->extractor->extract(
			$this->make_post( id: self::POST_ID, title: 'Campaign title' ),
			$this->make_request( version: 2 ),
		);

		self::assertSame(
			[
				'id' => 10,
				'title' => 'Campaign title',
				'version' => 2,
				'accepts_donations' => false,
				'has_target' => true,
				'target_amount' => null,
				'target_currency' => 'EUR',
			],
			self::sync_data_values( $result ),
		);
	}

	#[Test]
	public function extract_uses_default_currency_when_stored_currency_is_empty(): void {

		$this->storage->set( 'fundrik_general_currency_setting', 'EUR' );
		$this->post_meta = [ CampaignPostTypeConfig::META_TARGET_CURRENCY => '' ];

		$result = $this->extractor->extract(
			$this->make_post( id: self::POST_ID ),
			$this->make_request(),
		);

		self::assertSame( 'EUR', $result->target_currency );
	}

	#[Test]
	public function extract_ignores_target_amount_when_target_is_disabled(): void {

		$this->post_meta = [
			CampaignPostTypeConfig::META_HAS_TARGET => '',
			CampaignPostTypeConfig::META_TARGET_AMOUNT => 'invalid',
		];

		$result = $this->extractor->extract(
			$this->make_post( id: self::POST_ID ),
			$this->make_request(),
		);

		self::assertFalse( $result->has_target );
		self::assertNull( $result->target_amount );
	}

	#[Test]
	#[DataProvider( 'invalid_request_payload_cases' )]
	public function extract_throws_when_request_payload_is_invalid( array $params, string $message, ): void {

		$this->expectException( ArrayExtractionException::class );
		$this->expectExceptionMessage( $message );

		$this->extractor->extract(
			$this->make_post( id: self::POST_ID ),
			new WpRestRequest( json_params: $params ),
		);
	}

	#[Test]
	#[DataProvider( 'invalid_post_meta_cases' )]
	public function extract_throws_when_post_meta_has_invalid_type( array $post_meta, string $message, ): void {

		$this->post_meta = $post_meta;

		$this->expectException( UnexpectedValueException::class );
		$this->expectExceptionMessage( $message );

		$this->extractor->extract(
			$this->make_post( id: self::POST_ID ),
			$this->make_request(),
		);
	}

	#[Test]
	public function extract_throws_when_post_id_has_invalid_format(): void {

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Value must be int. Given: string.' );

		$this->extractor->extract(
			$this->make_post( id: 'invalid' ),
			$this->make_request(),
		);
	}

	/**
	 * Verifies propagation of invalid domain values.
	 *
	 * @param class-string<Throwable> $exception_class Expected exception class.
	 */
	#[Test]
	#[DataProvider( 'invalid_domain_value_cases' )]
	public function extract_throws_when_domain_value_is_invalid(
		int $id,
		int $version,
		string $exception_class,
		string $message,
	): void {

		$this->meta_post_id = $id;

		$this->expectException( $exception_class );
		$this->expectExceptionMessage( $message );

		$this->extractor->extract(
			$this->make_post( id: $id ),
			$this->make_request( version: $version ),
		);
	}

	/**
	 * Returns request payloads with missing or invalid required fields.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}> Invalid request payload cases.
	 */
	public static function invalid_request_payload_cases(): iterable {

		yield 'missing meta' => [
			[],
			'Key "meta" must be present. Given: missing.',
		];

		yield 'invalid meta type' => [
			[ 'meta' => false ],
			'Key "meta" must be array. Given: bool.',
		];

		yield 'missing entity version' => [
			[ 'meta' => [] ],
			'Key "fundrik_campaign_version" must be present. Given: missing.',
		];

		yield 'invalid entity version type' => [
			[ 'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => false ] ],
			'Key "fundrik_campaign_version" must be int. Given: bool.',
		];
	}

	/**
	 * Returns stored meta values with an invalid type.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}> Invalid post meta cases.
	 */
	public static function invalid_post_meta_cases(): iterable {

		yield 'accepts donations' => [
			[ CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => 'invalid' ],
			'Post meta "fundrik_campaign_accepts_donations" must be bool. Given: string.',
		];

		yield 'has target' => [
			[ CampaignPostTypeConfig::META_HAS_TARGET => 'invalid' ],
			'Post meta "fundrik_campaign_has_target" must be bool. Given: string.',
		];

		yield 'target amount' => [
			[
				CampaignPostTypeConfig::META_HAS_TARGET => '1',
				CampaignPostTypeConfig::META_TARGET_AMOUNT => '',
			],
			'Post meta "fundrik_campaign_target_amount" must be int. Given: string.',
		];

		yield 'target currency' => [
			[ CampaignPostTypeConfig::META_TARGET_CURRENCY => 123 ],
			'Post meta "fundrik_campaign_target_currency" must be string. Given: int.',
		];
	}

	/**
	 * Returns invalid campaign ID and entity version cases.
	 *
	 * @return iterable<string, array{int, int, class-string<Throwable>, string}> Invalid domain value cases.
	 */
	public static function invalid_domain_value_cases(): iterable {

		yield 'campaign ID' => [
			0,
			1,
			InvalidCampaignIdException::class,
			'Campaign ID must be a positive integer. Given: 0.',
		];

		yield 'entity version' => [
			self::POST_ID,
			0,
			InvalidEntityVersionException::class,
			'Entity version must be a positive integer. Given: 0.',
		];
	}

	private function make_request( int $version = 3 ): WpRestRequest {

		return new WpRestRequest(
			json_params: [
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => $version ],
			],
		);
	}

	/**
	 * Returns synchronization data as comparable scalar values.
	 *
	 * @return array<string, bool|int|string|null> Synchronization data values.
	 */
	private static function sync_data_values( RestCampaignSyncData $data ): array {

		return [
			'id' => $data->id->get_value(),
			'title' => $data->title,
			'version' => $data->version->get_value(),
			'accepts_donations' => $data->accepts_donations,
			'has_target' => $data->has_target,
			'target_amount' => $data->target_amount,
			'target_currency' => $data->target_currency,
		];
	}

	/**
	 * Uses the in-memory post meta map for WordPress metadata calls.
	 */
	private function stub_post_meta(): void {

		Functions\when( 'metadata_exists' )->alias(
			function ( string $meta_type, int $post_id, string $meta_key ): bool {

				self::assertSame( 'post', $meta_type );
				self::assertSame( $this->meta_post_id, $post_id );

				return array_key_exists( $meta_key, $this->post_meta );
			},
		);
		Functions\when( 'get_post_meta' )->alias(
			function ( int $post_id, string $meta_key, bool $single ): mixed {

				self::assertSame( $this->meta_post_id, $post_id );
				self::assertTrue( $single );
				self::assertArrayHasKey( $meta_key, $this->post_meta );

				return $this->post_meta[ $meta_key ];
			},
		);
	}
}
