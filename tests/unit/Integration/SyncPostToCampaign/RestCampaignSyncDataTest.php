<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\SyncPostToCampaign;

use Fundrik\Core\Components\Shared\Domain\EntityVersion;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Integration\SyncPostToCampaign\RestCampaignSyncData;
use Fundrik\WordPress\Tests\FundrikTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( RestCampaignSyncData::class )]
#[UsesClass( CampaignId::class )]
final class RestCampaignSyncDataTest extends FundrikTestCase {

	#[Test]
	public function constructor_assigns_all_fields(): void {

		$id = CampaignId::from_value( 10 );
		$version = EntityVersion::create( 3 );

		$data = new RestCampaignSyncData(
			id: $id,
			title: 'Campaign title',
			version: $version,
			accepts_donations: false,
			has_target: true,
			target_amount: 12_300,
			target_currency: 'USD',
		);

		self::assertSame( $id, $data->id );
		self::assertSame( 'Campaign title', $data->title );
		self::assertSame( $version, $data->version );
		self::assertFalse( $data->accepts_donations );
		self::assertTrue( $data->has_target );
		self::assertSame( 12_300, $data->target_amount );
		self::assertSame( 'USD', $data->target_currency );
	}
}
