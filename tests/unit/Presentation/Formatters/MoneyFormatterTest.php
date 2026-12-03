<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Formatters;

use Brain\Monkey\Functions;
use Fundrik\WordPress\Presentation\Formatters\MoneyFormatter;
use Fundrik\WordPress\Tests\WordPressTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( MoneyFormatter::class )]
final class MoneyFormatterTest extends WordPressTestCase {

	#[Test]
	public function format_localizes_minor_unit_amount_and_uppercases_currency_code(): void {

		Functions\expect( 'number_format_i18n' )
			->once()
			->with( 1_234.56, 2 )
			->andReturn( '1 234,56' );

		self::assertSame(
			'1 234,56 USD',
			( new MoneyFormatter() )->format( 123_456, 'usd' ),
		);
	}
}
