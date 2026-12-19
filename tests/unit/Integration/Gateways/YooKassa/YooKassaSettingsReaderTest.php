<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\Gateways\YooKassa;

use Fundrik\WordPress\Integration\Gateways\YooKassa\YooKassaSettingsReader;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Fundrik\WordPress\Tests\Fixtures\FakeStorage;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass( YooKassaSettingsReader::class )]
#[UsesClass( OptionReader::class )]
#[UsesClass( SettingOptionName::class )]
final class YooKassaSettingsReaderTest extends WordPressTestCase {

	private YooKassaSettingsReader $reader;
	private FakeStorage $storage;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->storage = new FakeStorage();
		$this->reader = new YooKassaSettingsReader( new OptionReader( $this->storage ), new NullLogger() );
	}

	#[Test]
	public function returns_configured_settings(): void {

		$this->set_complete_settings();

		self::assertSame( 'shop-123', $this->reader->get_shop_id() );
		self::assertSame( 'secret-key', $this->reader->get_secret_key() );
		self::assertSame( 'https://example.test/return', $this->reader->get_return_url()?->get_value() );
	}

	#[Test]
	public function trims_stored_credentials(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_shop_id_setting', ' shop-123 ' );
		$this->storage->set( 'fundrik_yookassa_secret_key_setting', ' secret-key ' );

		self::assertSame( 'shop-123', $this->reader->get_shop_id() );
		self::assertSame( 'secret-key', $this->reader->get_secret_key() );
	}

	#[Test]
	public function returns_null_when_each_setting_is_missing(): void {

		self::assertNull( $this->reader->get_shop_id() );
		self::assertNull( $this->reader->get_secret_key() );
		self::assertNull( $this->reader->get_return_url() );

		$this->storage->set( 'fundrik_yookassa_shop_id_setting', 'shop-123' );
		self::assertSame( 'shop-123', $this->reader->get_shop_id() );

		$this->storage->set( 'fundrik_yookassa_secret_key_setting', 'secret-key' );
		self::assertSame( 'secret-key', $this->reader->get_secret_key() );

		$this->storage->set( 'fundrik_yookassa_return_url_setting', 'https://example.test/return' );
		self::assertSame( 'https://example.test/return', $this->reader->get_return_url()?->get_value() );
	}

	#[Test]
	public function returns_null_for_blank_credentials(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_shop_id_setting', '' );
		self::assertNull( $this->reader->get_shop_id() );

		$this->storage->set( 'fundrik_yookassa_shop_id_setting', 'shop-123' );
		$this->storage->set( 'fundrik_yookassa_secret_key_setting', '' );
		self::assertNull( $this->reader->get_secret_key() );

		$this->storage->set( 'fundrik_yookassa_secret_key_setting', '   ' );
		self::assertNull( $this->reader->get_secret_key() );
	}

	#[Test]
	public function get_secret_key_logs_invalid_type(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_secret_key_setting', false );
		$logger = Mockery::mock( LoggerInterface::class );
		$logger->shouldReceive( 'warning' )
			->once()
			->with(
				'YooKassa setting is invalid.',
				Mockery::on(
					static fn ( array $context ): bool => $context['option_name'] === 'fundrik_yookassa_secret_key_setting'
						&& $context['reason'] === 'invalid_type'
						&& ! array_key_exists( 'value', $context ),
				),
			);
		$reader = new YooKassaSettingsReader( new OptionReader( $this->storage ), $logger );

		self::assertNull( $reader->get_secret_key() );
	}

	#[Test]
	public function get_shop_id_returns_null_for_invalid_type(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_shop_id_setting', false );

		self::assertNull( $this->reader->get_shop_id() );
	}

	#[Test]
	public function get_return_url_returns_null_for_empty_value(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_return_url_setting', '' );

		self::assertNull( $this->reader->get_return_url() );
	}

	#[Test]
	public function get_return_url_logs_invalid_url(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_return_url_setting', 'invalid-url' );
		$logger = Mockery::mock( LoggerInterface::class );
		$logger->shouldReceive( 'warning' )
			->once()
			->with(
				'YooKassa setting is invalid.',
				Mockery::on(
					static fn ( array $context ): bool => $context['option_name'] === 'fundrik_yookassa_return_url_setting'
						&& $context['reason'] === 'invalid_url'
						&& ! array_key_exists( 'value', $context ),
				),
			);
		$reader = new YooKassaSettingsReader( new OptionReader( $this->storage ), $logger );

		self::assertNull( $reader->get_return_url() );
	}

	#[Test]
	public function get_return_url_logs_invalid_type(): void {

		$this->set_complete_settings();
		$this->storage->set( 'fundrik_yookassa_return_url_setting', [ 'https://example.test/return' ] );
		$logger = Mockery::mock( LoggerInterface::class );
		$logger->shouldReceive( 'warning' )
			->once()
			->with(
				'YooKassa setting is invalid.',
				[
					'service_class' => YooKassaSettingsReader::class,
					'component' => 'gateways',
					'layer' => 'integration',
					'system' => 'wordpress',
					'operation' => 'read_setting',
					'outcome' => 'invalid',
					'option_name' => 'fundrik_yookassa_return_url_setting',
					'reason' => 'invalid_type',
				],
			);
		$reader = new YooKassaSettingsReader( new OptionReader( $this->storage ), $logger );

		self::assertNull( $reader->get_return_url() );
	}

	private function set_complete_settings(): void {

		$this->storage->set( 'fundrik_yookassa_shop_id_setting', 'shop-123' );
		$this->storage->set( 'fundrik_yookassa_secret_key_setting', 'secret-key' );
		$this->storage->set( 'fundrik_yookassa_return_url_setting', 'https://example.test/return' );
	}
}
