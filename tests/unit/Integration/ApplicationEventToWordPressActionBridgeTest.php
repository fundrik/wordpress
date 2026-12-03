<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration;

use Brain\Monkey\Actions;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignCreatedEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignDeletedEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignDonationsDisabledEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignDonationsEnabledEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignRenamedEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignSynchronizedEvent;
use Fundrik\Core\Components\Campaigns\Application\Events\CampaignTargetChangedEvent;
use Fundrik\Core\Components\Donations\Application\Events\DonationCreatedEvent;
use Fundrik\Core\Components\Donations\Application\Events\DonationRefundedEvent;
use Fundrik\Core\Components\Donations\Application\Events\DonationRejectedEvent;
use Fundrik\Core\Components\Donations\Application\Events\DonationSucceededEvent;
use Fundrik\Core\Components\Shared\Application\Events\ApplicationEventInterface;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Components\Campaigns\Domain\Exceptions\InvalidCampaignIdException;
use Fundrik\WordPress\Components\Donations\Domain\DonationId;
use Fundrik\WordPress\Components\Donations\Domain\Exceptions\InvalidDonationIdException;
use Fundrik\WordPress\Integration\ApplicationEventToWordPressActionBridge;
use Fundrik\WordPress\Tests\Fixtures\DummyApplicationEvent;
use Fundrik\WordPress\Tests\Fixtures\DummyCampaignApplicationEvent;
use Fundrik\WordPress\Tests\Fixtures\DummyDonationApplicationEvent;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;

#[CoversClass( ApplicationEventToWordPressActionBridge::class )]
#[UsesClass( CampaignId::class )]
#[UsesClass( InvalidCampaignIdException::class )]
#[UsesClass( DonationId::class )]
#[UsesClass( InvalidDonationIdException::class )]
final class ApplicationEventToWordPressActionBridgeTest extends WordPressTestCase {

	private const int CAMPAIGN_ID = 42;
	private const string DONATION_ID = '123e4567-e89b-42d3-a456-426614174000';

	private LoggerInterface&MockInterface $logger;
	private ApplicationEventToWordPressActionBridge $bridge;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->logger = Mockery::mock( LoggerInterface::class );
		$this->bridge = new ApplicationEventToWordPressActionBridge( $this->logger );
	}

	#[Test]
	#[DataProvider( 'supported_campaign_event_cases' )]
	public function consume_publishes_campaign_event_to_matching_wordpress_action(
		ApplicationEventInterface $event,
		string $action,
	): void {

		Actions\expectDone( $action )
			->once()
			->with( self::CAMPAIGN_ID );

		$this->bridge->consume( $event );
	}

	#[Test]
	#[DataProvider( 'supported_donation_event_cases' )]
	public function consume_publishes_donation_event_to_matching_wordpress_action(
		ApplicationEventInterface $event,
		string $action,
	): void {

		Actions\expectDone( $action )
			->once()
			->with( self::DONATION_ID );

		$this->bridge->consume( $event );
	}

	#[Test]
	#[DataProvider( 'invalid_event_id_cases' )]
	public function consume_logs_warning_and_skips_action_when_event_id_is_invalid(
		ApplicationEventInterface $event,
		string $action,
		string $message,
		string $reason,
	): void {

		$this->logger
			->shouldReceive( 'warning' )
			->once()
			->with(
				$message,
				[
					'service_class' => ApplicationEventToWordPressActionBridge::class,
					'component' => 'event_bus',
					'layer' => 'integration',
					'system' => 'wordpress',
					'operation' => 'publish',
					'outcome' => 'invalid',
					'event_class' => $event::class,
					'reason' => $reason,
				],
			);

		Actions\expectDone( $action )->never();

		$this->bridge->consume( $event );
	}

	#[Test]
	public function consume_ignores_unsupported_application_event(): void {

		$this->expect_no_campaign_actions();
		$this->expect_no_donation_actions();

		$this->bridge->consume( new DummyApplicationEvent() );
	}

	#[Test]
	public function consume_ignores_unsupported_campaign_event(): void {

		$this->expect_no_campaign_actions();

		$this->bridge->consume(
			new DummyCampaignApplicationEvent( EntityId::create( self::CAMPAIGN_ID ) ),
		);
	}

	#[Test]
	public function consume_ignores_unsupported_donation_event(): void {

		$this->expect_no_donation_actions();

		$this->bridge->consume(
			new DummyDonationApplicationEvent( EntityId::create( self::DONATION_ID ) ),
		);
	}

	/**
	 * Returns supported campaign events and their WordPress actions.
	 *
	 * @return iterable<string, array{ApplicationEventInterface, string}> Supported campaign event cases.
	 */
	public static function supported_campaign_event_cases(): iterable {

		$id = EntityId::create( self::CAMPAIGN_ID );

		yield 'created' => [ new CampaignCreatedEvent( $id ), 'fundrik_campaign_created' ];
		yield 'donations enabled' => [
			new CampaignDonationsEnabledEvent( $id ),
			'fundrik_campaign_donations_enabled',
		];
		yield 'donations disabled' => [
			new CampaignDonationsDisabledEvent( $id ),
			'fundrik_campaign_donations_disabled',
		];
		yield 'renamed' => [ new CampaignRenamedEvent( $id ), 'fundrik_campaign_renamed' ];
		yield 'target changed' => [
			new CampaignTargetChangedEvent( $id ),
			'fundrik_campaign_target_changed',
		];
		yield 'synchronized' => [
			new CampaignSynchronizedEvent( $id ),
			'fundrik_campaign_synchronized',
		];
		yield 'deleted' => [ new CampaignDeletedEvent( $id ), 'fundrik_campaign_deleted' ];
	}

	/**
	 * Returns supported donation events and their WordPress actions.
	 *
	 * @return iterable<string, array{ApplicationEventInterface, string}> Supported donation event cases.
	 */
	public static function supported_donation_event_cases(): iterable {

		$id = EntityId::create( self::DONATION_ID );

		yield 'created' => [ new DonationCreatedEvent( $id ), 'fundrik_donation_created' ];
		yield 'succeeded' => [ new DonationSucceededEvent( $id ), 'fundrik_donation_succeeded' ];
		yield 'rejected' => [ new DonationRejectedEvent( $id ), 'fundrik_donation_rejected' ];
		yield 'refunded' => [ new DonationRefundedEvent( $id ), 'fundrik_donation_refunded' ];
	}

	/**
	 * Returns supported events containing an ID of the wrong domain type.
	 *
	 * @return iterable<string, array{ApplicationEventInterface, string, string, string}> Invalid event ID cases.
	 */
	public static function invalid_event_id_cases(): iterable {

		yield 'campaign UUID' => [
			new CampaignCreatedEvent( EntityId::create( self::DONATION_ID ) ),
			'fundrik_campaign_created',
			'Publishing WordPress action skipped due to invalid campaign ID.',
			'campaign_id_not_int',
		];

		yield 'donation integer' => [
			new DonationSucceededEvent( EntityId::create( self::CAMPAIGN_ID ) ),
			'fundrik_donation_succeeded',
			'Publishing WordPress action skipped due to invalid donation ID.',
			'donation_id_not_uuid',
		];
	}

	private function expect_no_campaign_actions(): void {

		foreach (
			[
				'fundrik_campaign_created',
				'fundrik_campaign_donations_enabled',
				'fundrik_campaign_donations_disabled',
				'fundrik_campaign_renamed',
				'fundrik_campaign_target_changed',
				'fundrik_campaign_synchronized',
				'fundrik_campaign_deleted',
			] as $action
		) {
			Actions\expectDone( $action )->never();
		}
	}

	private function expect_no_donation_actions(): void {

		foreach (
			[
				'fundrik_donation_created',
				'fundrik_donation_succeeded',
				'fundrik_donation_rejected',
				'fundrik_donation_refunded',
			] as $action
		) {
			Actions\expectDone( $action )->never();
		}
	}
}
