<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Formatters;

use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;
use Fundrik\WordPress\Presentation\Formatters\DateTimeFormatter;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( DateTimeFormatter::class )]
final class DateTimeFormatterTest extends WordPressTestCase {

	private DateTimeFormatter $formatter;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->formatter = new DateTimeFormatter();
	}

	#[Test]
	public function format_formats_datetime_with_microseconds_using_wordpress_formats(): void {

		$this->expect_display_formats( 'd.m.Y', 'H:i' );

		Functions\expect( 'wp_date' )
			->once()
			->with( 'd.m.Y H:i', $this->timestamp( '2026-06-20 10:15:00' ) )
			->andReturn( '20.06.2026 10:15' );

		self::assertSame(
			'20.06.2026 10:15',
			$this->formatter->format( '2026-06-20 10:15:00.809865' ),
		);
	}

	#[Test]
	public function format_formats_datetime_without_microseconds_using_default_formats(): void {

		$this->expect_display_formats( false, '' );

		Functions\expect( 'wp_date' )
			->once()
			->with( 'Y-m-d H:i:s', $this->timestamp( '2026-06-20 10:15:00' ) )
			->andReturn( '2026-06-20 10:15:00' );

		self::assertSame(
			'2026-06-20 10:15:00',
			$this->formatter->format( '2026-06-20 10:15:00' ),
		);
	}

	#[Test]
	public function format_returns_original_value_when_datetime_is_invalid(): void {

		Functions\expect( 'get_option' )->never();
		Functions\expect( 'wp_date' )->never();

		self::assertSame( 'not-a-date', $this->formatter->format( 'not-a-date' ) );
	}

	#[Test]
	public function format_returns_original_value_when_wordpress_formatting_fails(): void {

		$this->expect_display_formats( 'Y-m-d', 'H:i:s' );

		Functions\expect( 'wp_date' )
			->once()
			->with( 'Y-m-d H:i:s', $this->timestamp( '2026-06-20 10:15:00' ) )
			->andReturn( false );

		self::assertSame(
			'2026-06-20 10:15:00',
			$this->formatter->format( '2026-06-20 10:15:00' ),
		);
	}

	private function expect_display_formats( string|false $date_format, string|false $time_format ): void {

		Functions\expect( 'get_option' )
			->once()
			->with( 'date_format' )
			->andReturn( $date_format );

		Functions\expect( 'get_option' )
			->once()
			->with( 'time_format' )
			->andReturn( $time_format );
	}

	private function timestamp( string $datetime ): int {

		return ( new DateTimeImmutable( $datetime, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}
}
