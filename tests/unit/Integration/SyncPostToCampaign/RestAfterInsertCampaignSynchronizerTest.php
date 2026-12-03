<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\SyncPostToCampaign;

use Brain\Monkey\Functions;
use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRepository\CampaignRepositoryPort;
use Fundrik\Core\Components\Campaigns\Application\Services\CampaignCommandService;
use Fundrik\Core\Components\Campaigns\Application\UseCases\ChangeCampaignTarget\ChangeCampaignTargetHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\CreateCampaign\CreateCampaignException;
use Fundrik\Core\Components\Campaigns\Application\UseCases\CreateCampaign\CreateCampaignHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\DeleteCampaign\DeleteCampaignHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\DisableCampaignDonations\DisableCampaignDonationsHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\EnableCampaignDonations\EnableCampaignDonationsHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\FindCampaignById\FindCampaignByIdException;
use Fundrik\Core\Components\Campaigns\Application\UseCases\FindCampaignById\FindCampaignByIdHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\RenameCampaign\RenameCampaignHandler;
use Fundrik\Core\Components\Campaigns\Application\UseCases\SyncCampaignFromSnapshot\SyncCampaignFromSnapshotException;
use Fundrik\Core\Components\Campaigns\Application\UseCases\SyncCampaignFromSnapshot\SyncCampaignFromSnapshotHandler;
use Fundrik\Core\Components\Campaigns\Domain\Campaign;
use Fundrik\Core\Components\Campaigns\Domain\CampaignFactory;
use Fundrik\Core\Components\Donations\Application\Ports\DonationRepository\DonationRepositoryPort;
use Fundrik\Core\Components\Shared\Application\Ports\EventBus\ApplicationEventBusPort;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestAfterInsertCampaignSynchronizer;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestCampaignSyncData;
use Fundrik\WordPress\Tests\Fixtures\FakeCampaignRepositoryException;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( RestAfterInsertCampaignSynchronizer::class )]
#[UsesClass( CampaignId::class )]
#[UsesClass( CampaignPostTypeConfig::class )]
#[UsesClass( RestCampaignSyncData::class )]
final class RestAfterInsertCampaignSynchronizerTest extends WordPressTestCase {

	private CampaignRepositoryPort&MockInterface $campaign_repository;
	private DonationRepositoryPort&MockInterface $donation_repository;
	private ApplicationEventBusPort&MockInterface $event_bus;
	private RestAfterInsertCampaignSynchronizer $synchronizer;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->campaign_repository = Mockery::mock( CampaignRepositoryPort::class );
		$this->donation_repository = Mockery::mock( DonationRepositoryPort::class );
		$this->event_bus = Mockery::mock( ApplicationEventBusPort::class );
		$this->synchronizer = new RestAfterInsertCampaignSynchronizer(
			self::make_campaign_command_service(
				$this->campaign_repository,
				$this->donation_repository,
				$this->event_bus,
			),
			new FindCampaignByIdHandler( $this->campaign_repository ),
		);
	}

	#[Test]
	public function sync_creates_campaign_from_snapshot_when_campaign_does_not_exist(): void {

		$data = $this->make_rest_campaign_sync_data(
			id: 10,
			title: 'Created campaign',
			version: 9,
			accepts_donations: false,
			has_target: true,
			target_amount: 1_500,
			target_currency: 'USD',
		);

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( null );

		$created = null;
		$this->campaign_repository
			->shouldReceive( 'insert' )
			->once()
			->with( Mockery::capture( $created ) )
			->andReturnUsing( static fn ( Campaign $campaign ): Campaign => $campaign );

		$this->event_bus->shouldReceive( 'publish' )->once();
		Functions\expect( 'delete_post_meta' )->never();

		$this->synchronizer->sync( $data );

		self::assertInstanceOf( Campaign::class, $created );
		self::assertSame(
			[
				'id' => 10,
				'version' => 1,
				'title' => 'Created campaign',
				'accepts_donations' => false,
				'target_currency' => 'USD',
				'target_amount' => 1_500,
			],
			self::campaign_values( $created ),
		);
	}

	#[Test]
	public function sync_updates_campaign_from_snapshot_when_campaign_exists(): void {

		$data = $this->make_rest_campaign_sync_data(
			id: 15,
			title: 'Updated campaign',
			version: 7,
			accepts_donations: false,
			has_target: true,
			target_amount: 2_500,
			target_currency: 'EUR',
		);
		$persisted = $this->make_campaign(
			id: 15,
			version: 6,
			title: 'Persisted campaign',
			accepts_donations: true,
			currency_code: 'EUR',
			target_amount: null,
		);

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->twice()
			->with( $data->id->to_entity_id() )
			->andReturn( $persisted );

		$updated = null;
		$this->campaign_repository
			->shouldReceive( 'update' )
			->once()
			->with( Mockery::capture( $updated ) )
			->andReturnUsing( static fn ( Campaign $campaign ): Campaign => $campaign );

		$this->event_bus->shouldReceive( 'publish' )->once();
		Functions\expect( 'delete_post_meta' )->never();

		$this->synchronizer->sync( $data );

		self::assertInstanceOf( Campaign::class, $updated );
		self::assertSame(
			[
				'id' => 15,
				'version' => 7,
				'title' => 'Updated campaign',
				'accepts_donations' => false,
				'target_currency' => 'EUR',
				'target_amount' => 2_500,
			],
			self::campaign_values( $updated ),
		);
	}

	#[Test]
	public function sync_clears_target_amount_meta_when_target_is_disabled(): void {

		$data = $this->make_rest_campaign_sync_data( id: 20, version: 4, has_target: false, target_amount: null );
		$persisted = $this->make_campaign(
			id: 20,
			version: 4,
			title: 'Campaign title',
			accepts_donations: true,
			currency_code: 'RUB',
			target_amount: null,
		);

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->twice()
			->with( $data->id->to_entity_id() )
			->andReturn( $persisted );

		Functions\expect( 'delete_post_meta' )
			->once()
			->with( 20, CampaignPostTypeConfig::META_TARGET_AMOUNT );

		$this->synchronizer->sync( $data );
	}

	#[Test]
	public function sync_propagates_campaign_lookup_failure_without_clearing_meta(): void {

		$data = $this->make_rest_campaign_sync_data( id: 30 );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andThrow( new FakeCampaignRepositoryException( 'Database failed.' ) );

		Functions\expect( 'delete_post_meta' )->never();

		$this->expectException( FindCampaignByIdException::class );
		$this->expectExceptionMessage( 'Failed to retrieve campaign "30".' );

		$this->synchronizer->sync( $data );
	}

	#[Test]
	public function sync_propagates_creation_failure_without_clearing_meta(): void {

		$data = $this->make_rest_campaign_sync_data( id: 31 );

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->once()
			->with( $data->id->to_entity_id() )
			->andReturn( null );
		$this->campaign_repository
			->shouldReceive( 'insert' )
			->once()
			->with( Mockery::type( Campaign::class ) )
			->andThrow( new FakeCampaignRepositoryException( 'Database failed.' ) );

		Functions\expect( 'delete_post_meta' )->never();

		$this->expectException( CreateCampaignException::class );
		$this->expectExceptionMessage( 'Failed to create campaign "31".' );

		$this->synchronizer->sync( $data );
	}

	#[Test]
	public function sync_propagates_synchronization_failure_without_clearing_meta(): void {

		$data = $this->make_rest_campaign_sync_data( id: 32, title: 'Updated campaign', version: 5 );
		$persisted = $this->make_campaign(
			id: 32,
			version: 4,
			title: 'Persisted campaign',
			accepts_donations: true,
			currency_code: 'RUB',
			target_amount: null,
		);

		$this->campaign_repository
			->shouldReceive( 'find_by_id' )
			->twice()
			->with( $data->id->to_entity_id() )
			->andReturn( $persisted );
		$this->campaign_repository
			->shouldReceive( 'update' )
			->once()
			->with( Mockery::type( Campaign::class ) )
			->andThrow( new FakeCampaignRepositoryException( 'Database failed.' ) );

		Functions\expect( 'delete_post_meta' )->never();

		$this->expectException( SyncCampaignFromSnapshotException::class );
		$this->expectExceptionMessage( 'Failed to sync campaign "32".' );

		$this->synchronizer->sync( $data );
	}

	/**
	 * Returns campaign values as a comparable scalar snapshot.
	 *
	 * @return array<string, bool|int|string|null> Campaign values.
	 */
	private static function campaign_values( Campaign $campaign ): array {

		return [
			'id' => $campaign->get_id()->get_value(),
			'version' => $campaign->get_version()->get_value(),
			'title' => $campaign->get_title(),
			'accepts_donations' => $campaign->accepts_donations(),
			'target_currency' => $campaign->get_target()->get_currency()->get_code(),
			'target_amount' => $campaign->get_target()->get_amount()?->get_value(),
		];
	}

	private static function make_campaign_command_service(
		CampaignRepositoryPort $campaign_repository,
		DonationRepositoryPort $donation_repository,
		ApplicationEventBusPort $event_bus,
	): CampaignCommandService {

		return new CampaignCommandService(
			new CreateCampaignHandler( $campaign_repository, $event_bus ),
			new CampaignFactory(),
			new SyncCampaignFromSnapshotHandler( $campaign_repository, $event_bus ),
			new RenameCampaignHandler( $campaign_repository, $event_bus ),
			new EnableCampaignDonationsHandler( $campaign_repository, $event_bus ),
			new DisableCampaignDonationsHandler( $campaign_repository, $event_bus ),
			new ChangeCampaignTargetHandler( $campaign_repository, $event_bus ),
			new DeleteCampaignHandler( $campaign_repository, $donation_repository, $event_bus ),
		);
	}
}
