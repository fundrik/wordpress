<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Renderers\CampaignSummary;

use Fundrik\WordPress\Presentation\Renderers\CampaignSummary\CampaignSummaryRenderData;
use Fundrik\WordPress\Tests\FundrikTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( CampaignSummaryRenderData::class )]
final class CampaignSummaryRenderDataTest extends FundrikTestCase {

	#[Test]
	public function constructor_assigns_all_fields(): void {

		$data = new CampaignSummaryRenderData(
			campaign_id: 42,
			campaign_status: 'active',
			currency_code: 'RUB',
			collected_amount: 25_000,
			target_amount: 100_000,
			donations_count: 17,
			show_status: true,
			show_goal: false,
			show_collected_amount: true,
			show_donations_count: false,
		);

		self::assertSame( 42, $data->campaign_id );
		self::assertSame( 'active', $data->campaign_status );
		self::assertSame( 'RUB', $data->currency_code );
		self::assertSame( 25_000, $data->collected_amount );
		self::assertSame( 100_000, $data->target_amount );
		self::assertSame( 17, $data->donations_count );
		self::assertTrue( $data->show_status );
		self::assertFalse( $data->show_goal );
		self::assertTrue( $data->show_collected_amount );
		self::assertFalse( $data->show_donations_count );
	}
}
