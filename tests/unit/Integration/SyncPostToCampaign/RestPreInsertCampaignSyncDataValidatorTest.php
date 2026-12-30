<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\SyncPostToCampaign;

use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRepository\CampaignRepositoryPort;
use Fundrik\Core\Components\Campaigns\Application\UseCases\FindCampaignById\FindCampaignByIdException;
use Fundrik\Core\Components\Campaigns\Application\UseCases\FindCampaignById\FindCampaignByIdHandler;
use Fundrik\Core\Components\Campaigns\Domain\CampaignFactory;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestCampaignSyncData;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestPreInsertCampaignSyncDataValidator;
use Fundrik\WordPress\Tests\Fixtures\FakeCampaignRepositoryException;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use WP_Error;

#[CoversClass( RestPreInsertCampaignSyncDataValidator::class )]
#[UsesClass( CampaignId::class )]
#[UsesClass( RestCampaignSyncData::class )]
final class RestPreInsertCampaignSyncDataValidatorTest extends WordPressTestCase {

	private CampaignRepositoryPort&MockInterface $campaign_repository;
	private LoggerInterface&MockInterface $logger;
	private RestPreInsertCampaignSyncDataValidator $validator;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->campaign_repository = Mockery::mock( CampaignRepositoryPort::class );
		$this->logger = Mockery::mock( LoggerInterface::class );
		$this->validator = new RestPreInsertCampaignSyncDataValidator(
			new CampaignFactory(),
			new FindCampaignByIdHandler( $this->campaign_repository ),
			$this->logger,
		);
	}

	#[Test]
	public function validate_or_error_accepts_valid_data_when_campaign_versions_match(): void {

		$data = $this->make_rest_campaign_sync_data(
			version: 5,
			accepts_donations: false,
			has_target: true,
			target_amount: 12_300,
			target_currency: 'USD',
		);

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( $this->make_campaign( id: 10, version: 5 ) );

		$result = $this->validator->validate_or_error( $data );

		self::assertNull( $result );
	}

	#[Test]
	public function validate_or_error_accepts_initial_version_when_campaign_does_not_exist(): void {

		$data = $this->make_rest_campaign_sync_data( version: 1 );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( null );

		$result = $this->validator->validate_or_error( $data );

		self::assertNull( $result );
	}

	#[Test]
	#[DataProvider( 'non_positive_target_amount_cases' )]
	public function validate_or_error_rejects_enabled_target_without_positive_amount(
		?int $target_amount,
		string $given,
	): void {

		$data = $this->make_rest_campaign_sync_data( has_target: true, target_amount: $target_amount );

		$this->campaign_repository->shouldNotReceive( 'find_by_id' );

		$result = $this->validator->validate_or_error( $data );

		self::assert_error(
			$result,
			'fundrik_campaign_validation_failed',
			'Target amount must be positive when targeting is enabled. Given: ' . $given . '.',
			[ 'status' => 422 ],
		);
	}

	#[Test]
	#[DataProvider( 'invalid_campaign_data_cases' )]
	public function validate_or_error_returns_error_when_data_violates_campaign_invariants(
		string $title,
		string $target_currency,
		string $message,
	): void {

		$data = $this->make_rest_campaign_sync_data( title: $title, target_currency: $target_currency );

		$this->campaign_repository->shouldNotReceive( 'find_by_id' );

		$result = $this->validator->validate_or_error( $data );

		self::assert_error(
			$result,
			'fundrik_campaign_validation_failed',
			$message,
			[ 'status' => 422 ],
		);
	}

	#[Test]
	public function validate_or_error_returns_error_when_campaign_lookup_fails(): void {

		$data = $this->make_rest_campaign_sync_data();
		$low_level_failure = new FakeCampaignRepositoryException( '<script>raw database error</script>' );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andThrow( $low_level_failure );
		$this->logger
			->shouldReceive( 'error' )
			->once()
			->with(
				'Failed to verify campaign version before REST save.',
				Mockery::on(
					static function ( array $context ) use ( $low_level_failure ): bool {

						$exception = $context['exception'] ?? null;

						return ( $context['service_class'] ?? null ) === RestPreInsertCampaignSyncDataValidator::class
							&& ( $context['operation'] ?? null ) === 'validate_version'
							&& ( $context['campaign_id'] ?? null ) === 10
							&& $exception instanceof FindCampaignByIdException
							&& $exception->getPrevious() === $low_level_failure;
					},
				),
			);

		$result = $this->validator->validate_or_error( $data );

		self::assert_error(
			$result,
			'fundrik_campaign_version_check_failed',
			'Failed to verify campaign version.',
			[ 'status' => 500 ],
		);
	}

	#[Test]
	public function validate_or_error_returns_error_when_campaign_versions_do_not_match(): void {

		$data = $this->make_rest_campaign_sync_data( version: 3 );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( $this->make_campaign( id: 10, version: 5 ) );

		$result = $this->validator->validate_or_error( $data );

		self::assert_error(
			$result,
			'fundrik_campaign_version_mismatch',
			'Campaign data is out of date. Refresh the page and try again. Expected version 3, current version 5.',
			[
				'status' => 409,
				'expected_version' => 3,
				'current_version' => 5,
			],
		);
	}

	#[Test]
	public function validate_or_error_returns_error_when_missing_campaign_has_non_initial_version(): void {

		$data = $this->make_rest_campaign_sync_data( version: 2 );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( null );

		$result = $this->validator->validate_or_error( $data );

		self::assert_error(
			$result,
			'fundrik_campaign_version_mismatch',
			'Campaign data is out of date. Refresh the page and try again. Expected version 2, current version 1.',
			[
				'status' => 409,
				'expected_version' => 2,
				'current_version' => 1,
			],
		);
	}

	/**
	 * Returns target amounts that are invalid when targeting is enabled.
	 *
	 * @return iterable<string, array{int|null, string}> Invalid target amount cases.
	 */
	public static function non_positive_target_amount_cases(): iterable {

		yield 'missing amount' => [ null, 'null' ];
		yield 'zero amount' => [ 0, '0' ];
		yield 'negative amount' => [ -1, '-1' ];
	}

	/**
	 * Returns synchronization values that violate Campaign invariants.
	 *
	 * @return iterable<string, array{string, string, string}> Invalid campaign data cases.
	 */
	public static function invalid_campaign_data_cases(): iterable {

		yield 'empty title' => [
			'',
			'RUB',
			'Campaign title must not be empty or whitespace.',
		];

		yield 'invalid currency' => [
			'Campaign title',
			'INVALID',
			'Campaign currency code must contain exactly three Latin letters. Given: "INVALID".',
		];
	}

	/**
	 * Asserts the complete WordPress error contract.
	 *
	 * @param array<string, int> $data Expected error data.
	 */
	private static function assert_error( ?WP_Error $error, string $code, string $message, array $data, ): void {

		self::assertInstanceOf( WP_Error::class, $error );
		self::assertSame( $code, $error->get_error_code() );
		self::assertSame( $message, $error->get_error_message() );
		self::assertSame( $data, $error->get_error_data() );
	}
}
