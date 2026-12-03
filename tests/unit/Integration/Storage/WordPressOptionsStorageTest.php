<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\Storage;

use Brain\Monkey\Functions;
use Fundrik\WordPress\Integration\Storage\WordPressOptionNotFoundException;
use Fundrik\WordPress\Integration\Storage\WordPressOptionsStorage;
use Fundrik\WordPress\Integration\Storage\WordPressOptionsStorageException;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use stdClass;

#[CoversClass( WordPressOptionsStorage::class )]
#[CoversClass( WordPressOptionNotFoundException::class )]
final class WordPressOptionsStorageTest extends WordPressTestCase {

	private const string OPTION_KEY = 'fundrik_option_key';

	private WordPressOptionsStorage $storage;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->storage = new WordPressOptionsStorage();
	}

	#[Test]
	public function get_returns_stored_value_even_when_it_is_false(): void {

		Functions\expect( 'get_option' )
			->once()
			->with( self::OPTION_KEY, Mockery::type( stdClass::class ) )
			->andReturn( false );

		self::assertFalse( $this->storage->get( self::OPTION_KEY ) );
	}

	#[Test]
	public function get_throws_when_option_does_not_exist(): void {

		Functions\expect( 'get_option' )
			->once()
			->with( self::OPTION_KEY, Mockery::type( stdClass::class ) )
			->andReturnUsing(
				// phpcs:ignore SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
				static fn ( string $key, stdClass $missing ): stdClass => $missing,
			);

		$this->expectException( WordPressOptionNotFoundException::class );
		$this->expectExceptionMessage( 'Cannot read option "fundrik_option_key": option not found.' );

		$this->storage->get( self::OPTION_KEY );
	}

	#[Test]
	public function set_stores_value_when_wordpress_reports_success(): void {

		Functions\when( 'get_option' )->justReturn( 'old-value' );
		Functions\expect( 'update_option' )
			->once()
			->with( self::OPTION_KEY, 'new-value' )
			->andReturn( true );

		$this->storage->set( self::OPTION_KEY, 'new-value' );
	}

	#[Test]
	public function set_succeeds_when_value_is_unchanged(): void {

		Functions\expect( 'get_option' )
			->once()
			->with( self::OPTION_KEY, Mockery::type( stdClass::class ) )
			->andReturn( 'stored-value' );
		Functions\expect( 'update_option' )
			->once()
			->with( self::OPTION_KEY, 'stored-value' )
			->andReturn( false );

		$this->storage->set( self::OPTION_KEY, 'stored-value' );
	}

	#[Test]
	#[DataProvider( 'failed_write_cases' )]
	public function set_throws_when_value_cannot_be_stored( bool $option_exists ): void {

		Functions\expect( 'get_option' )
			->once()
			->with( self::OPTION_KEY, Mockery::type( stdClass::class ) )
			->andReturnUsing(
				// phpcs:ignore SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
				static fn ( string $key, stdClass $missing ): string|stdClass => $option_exists
					? 'old-value'
					: $missing,
			);
		Functions\expect( 'update_option' )
			->once()
			->with( self::OPTION_KEY, 'new-value' )
			->andReturn( false );

		$this->expectException( WordPressOptionsStorageException::class );
		$this->expectExceptionMessage( 'Failed to write option "fundrik_option_key".' );

		$this->storage->set( self::OPTION_KEY, 'new-value' );
	}

	/**
	 * Returns cases in which WordPress cannot store an option value.
	 *
	 * @return iterable<string, array{bool}> Failed write cases.
	 */
	public static function failed_write_cases(): iterable {

		yield 'existing option' => [ true ];
		yield 'missing option' => [ false ];
	}
}
