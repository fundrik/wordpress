<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\SyncPostToCampaign;

use Brain\Monkey\Functions;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Fundrik\WordPress\Integration\AdminSettings\Groups\CampaignSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Groups\GeneralSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Campaign\CampaignDefaultAcceptsDonationsSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Campaign\CampaignDefaultHasTargetSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\General\CurrencySetting;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestCampaignSyncData;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestPreInsertCampaignSyncDataExtractor;
use Fundrik\WordPress\Tests\Fixtures\FakeStorage;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use stdClass;
use WP_Error;
use WP_REST_Request;

#[CoversClass( RestPreInsertCampaignSyncDataExtractor::class )]
#[UsesClass( CampaignId::class )]
#[UsesClass( AdminSettingsReader::class )]
#[UsesClass( CampaignSettingsGroup::class )]
#[UsesClass( GeneralSettingsGroup::class )]
#[UsesClass( CampaignDefaultAcceptsDonationsSetting::class )]
#[UsesClass( CampaignDefaultHasTargetSetting::class )]
#[UsesClass( CurrencySetting::class )]
#[UsesClass( OptionReader::class )]
#[UsesClass( SettingOptionName::class )]
#[UsesClass( CampaignPostTypeConfig::class )]
#[UsesClass( RestCampaignSyncData::class )]
final class RestPreInsertCampaignSyncDataExtractorTest extends WordPressTestCase {

	private FakeStorage $storage;
	private RestPreInsertCampaignSyncDataExtractor $extractor;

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
		$this->extractor = new RestPreInsertCampaignSyncDataExtractor(
			new AdminSettingsReader(
				new OptionReader( $this->storage ),
				new GeneralSettingsGroup( new CurrencySetting() ),
				new CampaignSettingsGroup(
					new CampaignDefaultAcceptsDonationsSetting(),
					new CampaignDefaultHasTargetSetting(),
				),
			),
		);
	}

	#[Test]
	public function extract_or_error_returns_normalized_data_for_explicit_payload(): void {

		$result = $this->extract(
			[
				'id' => 15,
				'title' => 'Campaign title',
				'meta' => [
					CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 7,
					CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => false,
					CampaignPostTypeConfig::META_HAS_TARGET => true,
					CampaignPostTypeConfig::META_TARGET_AMOUNT => 123,
					CampaignPostTypeConfig::META_TARGET_CURRENCY => 'USD',
				],
			],
		);

		self::assertInstanceOf( RestCampaignSyncData::class, $result );
		self::assertSame(
			[
				'id' => 15,
				'title' => 'Campaign title',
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
	public function extract_or_error_uses_persisted_title_and_settings_when_optional_fields_are_missing(): void {

		$this->storage->set( 'fundrik_general_currency_setting', 'EUR' );
		$this->storage->set( 'fundrik_campaign_default_accepts_donations_setting', false );
		$this->storage->set( 'fundrik_campaign_default_has_target_setting', true );
		Functions\expect( 'get_post_field' )
			->once()
			->with( 'post_title', 10, 'raw' )
			->andReturn( 'Persisted title' );

		$result = $this->extract(
			[
				'id' => 10,
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 3 ],
			],
		);

		self::assertInstanceOf( RestCampaignSyncData::class, $result );
		self::assertSame(
			[
				'id' => 10,
				'title' => 'Persisted title',
				'version' => 3,
				'accepts_donations' => false,
				'has_target' => true,
				'target_amount' => null,
				'target_currency' => 'EUR',
			],
			self::sync_data_values( $result ),
		);
	}

	#[Test]
	public function extract_or_error_ignores_target_amount_when_target_is_disabled(): void {

		$result = $this->extract(
			[
				'id' => 15,
				'title' => 'Campaign title',
				'meta' => [
					CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 7,
					CampaignPostTypeConfig::META_HAS_TARGET => false,
					CampaignPostTypeConfig::META_TARGET_AMOUNT => 'invalid',
				],
			],
		);

		self::assertInstanceOf( RestCampaignSyncData::class, $result );
		self::assertFalse( $result->has_target );
		self::assertNull( $result->target_amount );
	}

	#[Test]
	public function extract_or_error_uses_null_amount_and_default_currency_when_target_fields_are_cleared(): void {

		$result = $this->extract(
			[
				'id' => 15,
				'title' => 'Campaign title',
				'meta' => [
					CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 7,
					CampaignPostTypeConfig::META_HAS_TARGET => true,
					CampaignPostTypeConfig::META_TARGET_AMOUNT => '',
					CampaignPostTypeConfig::META_TARGET_CURRENCY => '',
				],
			],
		);

		self::assertInstanceOf( RestCampaignSyncData::class, $result );
		self::assertTrue( $result->has_target );
		self::assertNull( $result->target_amount );
		self::assertSame( 'RUB', $result->target_currency );
	}

	#[Test]
	#[DataProvider( 'missing_required_field_cases' )]
	public function extract_or_error_returns_error_when_required_field_is_missing(
		array $params,
		string $message,
	): void {

		$result = $this->extract( $params );

		self::assert_invalid_payload_error( $result, $message );
	}

	#[Test]
	#[DataProvider( 'invalid_field_type_cases' )]
	public function extract_or_error_returns_error_when_field_has_invalid_type(
		array $params,
		string $message,
	): void {

		$result = $this->extract( $params );

		self::assert_invalid_payload_error( $result, $message );
	}

	#[Test]
	#[DataProvider( 'invalid_domain_value_cases' )]
	public function extract_or_error_returns_error_when_domain_value_is_invalid(
		array $params,
		string $message,
	): void {

		$result = $this->extract( $params );

		self::assert_invalid_payload_error( $result, $message );
	}

	#[Test]
	public function extract_or_error_returns_error_when_persisted_title_has_invalid_type(): void {

		Functions\expect( 'get_post_field' )
			->once()
			->with( 'post_title', 10, 'raw' )
			->andReturn( false );

		$result = $this->extract(
			[
				'id' => 10,
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 3 ],
			],
		);

		self::assert_invalid_payload_error( $result, 'Value must be string. Given: bool.' );
	}

	/**
	 * Returns payloads with a missing required synchronization field.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}> Missing field cases.
	 */
	public static function missing_required_field_cases(): iterable {

		yield 'campaign ID' => [
			[
				'title' => 'Campaign title',
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 3 ],
			],
			'Key "id" must be present. Given: missing.',
		];

		yield 'meta' => [
			[
				'id' => 10,
				'title' => 'Campaign title',
			],
			'Key "meta" must be present. Given: missing.',
		];

		yield 'entity version' => [
			[
				'id' => 10,
				'title' => 'Campaign title',
				'meta' => [],
			],
			'Key "fundrik_campaign_version" must be present. Given: missing.',
		];
	}

	/**
	 * Returns payloads containing a field with an invalid type.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}> Invalid field type cases.
	 */
	public static function invalid_field_type_cases(): iterable {

		$payload = [
			'id' => 10,
			'title' => 'Campaign title',
			'meta' => [
				CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 3,
				CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => true,
				CampaignPostTypeConfig::META_HAS_TARGET => false,
				CampaignPostTypeConfig::META_TARGET_AMOUNT => 100,
				CampaignPostTypeConfig::META_TARGET_CURRENCY => 'RUB',
			],
		];

		yield 'campaign ID' => [
			[
				...$payload,
				'id' => false,
			],
			'Key "id" must be int. Given: bool.',
		];

		yield 'title' => [
			[
				...$payload,
				'title' => false,
			],
			'Key "title" must be string. Given: bool.',
		];

		yield 'meta' => [
			[
				...$payload,
				'meta' => false,
			],
			'Key "meta" must be array. Given: bool.',
		];

		yield 'entity version' => [
			[
				...$payload,
				'meta' => [
					...$payload['meta'],
					CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => false,
				],
			],
			'Key "fundrik_campaign_version" must be int. Given: bool.',
		];

		yield 'accepts donations' => [
			[
				...$payload,
				'meta' => [
					...$payload['meta'],
					CampaignPostTypeConfig::META_ACCEPTS_DONATIONS => 'invalid',
				],
			],
			'Key "fundrik_campaign_accepts_donations" must be bool. Given: string.',
		];

		yield 'has target' => [
			[
				...$payload,
				'meta' => [
					...$payload['meta'],
					CampaignPostTypeConfig::META_HAS_TARGET => 'invalid',
				],
			],
			'Key "fundrik_campaign_has_target" must be bool. Given: string.',
		];

		yield 'target amount' => [
			[
				...$payload,
				'meta' => [
					...$payload['meta'],
					CampaignPostTypeConfig::META_HAS_TARGET => true,
					CampaignPostTypeConfig::META_TARGET_AMOUNT => false,
				],
			],
			'Key "fundrik_campaign_target_amount" must be int. Given: bool.',
		];

		yield 'target currency' => [
			[
				...$payload,
				'meta' => [
					...$payload['meta'],
					CampaignPostTypeConfig::META_TARGET_CURRENCY => false,
				],
			],
			'Key "fundrik_campaign_target_currency" must be string. Given: bool.',
		];
	}

	/**
	 * Returns payloads containing an invalid domain value.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}> Invalid domain value cases.
	 */
	public static function invalid_domain_value_cases(): iterable {

		yield 'campaign ID' => [
			[
				'id' => 0,
				'title' => 'Campaign title',
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 3 ],
			],
			'Campaign ID must be a positive integer. Given: 0.',
		];

		yield 'entity version' => [
			[
				'id' => 15,
				'title' => 'Campaign title',
				'meta' => [ CampaignPostTypeConfig::ENTITY_VERSION_FIELD_NAME => 0 ],
			],
			'Entity version must be a positive integer. Given: 0.',
		];
	}

	/**
	 * Extracts synchronization data from the given REST payload.
	 *
	 * @param array<string, mixed> $params REST payload.
	 */
	private function extract( array $params ): RestCampaignSyncData|WP_Error {

		$request = new WP_REST_Request();

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $this->extractor->extract_or_error( new stdClass(), $request );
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

	private static function assert_invalid_payload_error(
		RestCampaignSyncData|WP_Error $result,
		string $message,
	): void {

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'fundrik_campaign_invalid_payload', $result->get_error_code() );
		self::assertSame( $message, $result->get_error_message() );
		self::assertSame( [ 'status' => 422 ], $result->get_error_data() );
	}
}
