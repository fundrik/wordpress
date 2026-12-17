<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\Gateways\SettingFields;

use Fundrik\WordPress\Integration\Gateways\SettingFields\GatewaySettingUrlField;
use Fundrik\WordPress\Integration\Helpers\SettingFieldRenderer;
use Fundrik\WordPress\Integration\WpSchemaType;
use Fundrik\WordPress\Tests\WordPressTestCase;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( GatewaySettingUrlField::class )]
#[UsesClass( SettingFieldRenderer::class )]
final class GatewaySettingUrlFieldTest extends WordPressTestCase {

	private GatewaySettingUrlField $setting;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->setting = new GatewaySettingUrlField( 'return_url', 'Return URL', '' );
	}

	#[Test]
	public function get_id_returns_return_url(): void {

		self::assertSame( 'return_url', $this->setting->get_id() );
	}

	#[Test]
	public function get_label_returns_return_url_label(): void {

		self::assertSame( 'Return URL', $this->setting->get_label() );
	}

	#[Test]
	public function get_default_value_returns_empty_string(): void {

		self::assertSame( '', $this->setting->get_default_value() );
	}

	#[Test]
	public function get_value_type_returns_string_type(): void {

		self::assertSame( WpSchemaType::String, $this->setting->get_value_type() );
	}

	#[Test]
	public function sanitize_value_returns_valid_url(): void {

		$url = 'https://example.com/checkout/return?donation=42';

		self::assertSame( $url, $this->setting->sanitize_value( $url ) );
	}

	#[Test]
	public function sanitize_value_returns_empty_string_when_not_configured(): void {

		self::assertSame( '', $this->setting->sanitize_value( '' ) );
	}

	#[Test]
	#[DataProvider( 'invalid_url_cases' )]
	public function sanitize_value_throws_for_invalid_url( string $value ): void {

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( sprintf( 'Return URL must be a valid URL. Given: %s.', $value ) );

		$this->setting->sanitize_value( $value );
	}

	#[Test]
	public function sanitize_value_throws_when_value_is_not_string(): void {

		$this->expectException( InvalidArgumentException::class );

		$this->setting->sanitize_value( 42 );
	}

	#[Test]
	public function render_outputs_return_url_field(): void {

		ob_start();
		$this->setting->render(
			[
				'field_name' => 'fundrik_yookassa_return_url',
				'input_id' => 'fundrik_yookassa_return_url',
				'value' => 'https://example.com/return',
			],
		);
		$output = ob_get_clean();

		self::assertSame(
			'<input type="text" name="fundrik_yookassa_return_url" class="regular-text"'
			. ' id="fundrik_yookassa_return_url" value="https://example.com/return">',
			$output,
		);
	}

	/**
	 * Returns invalid URL cases.
	 *
	 * @return iterable<string, array{string}> Invalid URL cases.
	 */
	public static function invalid_url_cases(): iterable {

		yield 'relative URL' => [ '/checkout/return' ];
	}
}
