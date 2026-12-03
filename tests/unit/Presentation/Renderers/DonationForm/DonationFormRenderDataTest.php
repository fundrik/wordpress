<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Renderers\DonationForm;

use Fundrik\WordPress\Presentation\Renderers\DonationForm\DonationFormRenderData;
use Fundrik\WordPress\Tests\FundrikTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( DonationFormRenderData::class )]
final class DonationFormRenderDataTest extends FundrikTestCase {

	#[Test]
	public function constructor_assigns_all_fields(): void {

		$data = new DonationFormRenderData(
			campaign_id: 42,
			checkout_url: 'https://example.test/checkout',
			default_amount: 1_500,
			amount_label: 'Donation amount',
		);

		self::assertSame( 42, $data->campaign_id );
		self::assertSame( 'https://example.test/checkout', $data->checkout_url );
		self::assertSame( 1_500, $data->default_amount );
		self::assertSame( 'Donation amount', $data->amount_label );
	}
}
