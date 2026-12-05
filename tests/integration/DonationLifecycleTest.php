<?php

declare(strict_types=1);

namespace Fundrik\WordPress\IntegrationTests;

use Fundrik\Core\Components\Donations\Application\Commands\CreateDonationCommand;
use Fundrik\Core\Components\Donations\Application\Ports\DonationRepository\DonationRepositoryPort;
use Fundrik\Core\Components\Donations\Application\Services\DonationCommandService;
use Fundrik\Core\Components\Donations\Application\Services\DonationQueryService;
use Fundrik\Core\Components\Donations\Domain\Donation;
use Fundrik\Core\Components\Donations\Domain\DonationStatus;
use Fundrik\Core\Components\Donations\Domain\PaymentId;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\EntityVersion;
use Fundrik\Core\Components\Shared\Domain\Money;
use Fundrik\WordPress\Kernel\Container\RuntimeContainer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

#[CoversNothing]
final class DonationLifecycleTest extends WordPressIntegrationTestCase {

	private const string CREATED_DONATION_ID = '123e4567-e89b-42d3-a456-426614174001';
	private const string PAID_DONATION_ID = '123e4567-e89b-42d3-a456-426614174002';

	#[Test]
	public function donation_command_persists_readable_donation_and_publishes_wordpress_action(): void {

		$campaign_id = $this->create_synchronized_campaign( title: 'Donation campaign' );
		$this->track_donation( self::CREATED_DONATION_ID );

		$published = new stdClass();
		$published->donation_id = null;
		$listener = static function ( string $donation_id ) use ( $published ): void {

			$published->donation_id = $donation_id;
		};

		add_action( 'fundrik_donation_created', $listener );

		try {
			$this->donation_commands()->create(
				new CreateDonationCommand(
					id: self::CREATED_DONATION_ID,
					campaign_id: $campaign_id,
					amount: 2_500,
				),
			);
		} finally {
			remove_action( 'fundrik_donation_created', $listener );
		}

		$row = $this->get_donation_row( self::CREATED_DONATION_ID );

		self::assertIsArray( $row );
		self::assertSame( '1', $row['version'] );
		self::assertSame( (string) $campaign_id, $row['campaign_id'] );
		self::assertSame( '2500', $row['amount'] );
		self::assertSame( 'RUB', $row['currency_code'] );
		self::assertSame( DonationStatus::Created->value, $row['status'] );
		self::assertNull( $row['payment_id'] );
		self::assertNotSame( '', $row['created_at'] );
		self::assertNull( $row['updated_at'] );
		self::assertSame( self::CREATED_DONATION_ID, $published->donation_id );

		$donation = $this->donation_queries()->find_by_id( self::CREATED_DONATION_ID );

		self::assertNotNull( $donation );
		self::assertSame( self::CREATED_DONATION_ID, $donation->get_id() );
		self::assertSame( $campaign_id, $donation->get_campaign_id() );
		self::assertSame( 2_500, $donation->get_amount() );
		self::assertSame( DonationStatus::Created->value, $donation->get_status() );
	}

	#[Test]
	public function donation_success_and_refund_update_campaign_summary_and_publish_wordpress_actions(): void {

		$campaign_id = $this->create_synchronized_campaign( title: 'Campaign summary lifecycle' );
		$this->track_donation( self::PAID_DONATION_ID );

		$this->donation_repository()->insert(
			new Donation(
				id: EntityId::create( self::PAID_DONATION_ID ),
				version: EntityVersion::initial(),
				campaign_id: EntityId::create( $campaign_id ),
				money: Money::create( 4_200, 'RUB' ),
				status: DonationStatus::Pending,
				payment_id: PaymentId::create( 'integration-payment-4200' ),
			),
		);

		$published = new stdClass();
		$published->succeeded_id = null;
		$published->refunded_id = null;

		$succeeded_listener = static function ( string $donation_id ) use ( $published ): void {

			$published->succeeded_id = $donation_id;
		};
		$refunded_listener = static function ( string $donation_id ) use ( $published ): void {

			$published->refunded_id = $donation_id;
		};

		add_action( 'fundrik_donation_succeeded', $succeeded_listener );
		add_action( 'fundrik_donation_refunded', $refunded_listener );

		try {
			$this->donation_commands()->succeed( self::PAID_DONATION_ID );

			$succeeded_row = $this->get_donation_row( self::PAID_DONATION_ID );
			$succeeded_campaign = $this->get_campaign_row( $campaign_id );

			self::assertIsArray( $succeeded_row );
			self::assertSame( '2', $succeeded_row['version'] );
			self::assertSame( DonationStatus::Succeeded->value, $succeeded_row['status'] );
			self::assertNotNull( $succeeded_row['updated_at'] );
			self::assertIsArray( $succeeded_campaign );
			self::assertSame( '4200', $succeeded_campaign['collected_amount'] );
			self::assertSame( '1', $succeeded_campaign['donations_count'] );
			self::assertSame( self::PAID_DONATION_ID, $published->succeeded_id );

			$this->donation_commands()->refund( self::PAID_DONATION_ID );
		} finally {
			remove_action( 'fundrik_donation_succeeded', $succeeded_listener );
			remove_action( 'fundrik_donation_refunded', $refunded_listener );
		}

		$refunded_row = $this->get_donation_row( self::PAID_DONATION_ID );
		$refunded_campaign = $this->get_campaign_row( $campaign_id );

		self::assertIsArray( $refunded_row );
		self::assertSame( '3', $refunded_row['version'] );
		self::assertSame( DonationStatus::Refunded->value, $refunded_row['status'] );
		self::assertIsArray( $refunded_campaign );
		self::assertSame( '0', $refunded_campaign['collected_amount'] );
		self::assertSame( '0', $refunded_campaign['donations_count'] );
		self::assertSame( self::PAID_DONATION_ID, $published->refunded_id );
	}

	private function donation_commands(): DonationCommandService {

		return RuntimeContainer::get()->make( DonationCommandService::class );
	}

	private function donation_queries(): DonationQueryService {

		return RuntimeContainer::get()->make( DonationQueryService::class );
	}

	private function donation_repository(): DonationRepositoryPort {

		return RuntimeContainer::get()->make( DonationRepositoryPort::class );
	}
}
