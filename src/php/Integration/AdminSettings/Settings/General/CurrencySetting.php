<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\AdminSettings\Settings\General;

use Fundrik\Toolbox\TypeCaster;
use Fundrik\WordPress\Integration\AdminSettings\Settings\AdminSettingInterface;
use Fundrik\WordPress\Integration\Helpers\SettingFieldRenderer;
use Fundrik\WordPress\Integration\WpSchemaType;
use InvalidArgumentException;
use Override;

/**
 * Represents the admin setting for the default Fundrik currency.
 *
 * @since 1.0.0
 *
 * @internal
 *
 * @implements AdminSettingInterface<string>
 */
final readonly class CurrencySetting implements AdminSettingInterface {

	private const string ID = 'currency';

	private const string DEFAULT_VALUE = 'RUB';

	/**
	 * Returns the setting ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Setting ID.
	 */
	#[Override]
	public function get_id(): string {

		return self::ID;
	}

	/**
	 * Returns the label displayed for the setting.
	 *
	 * @since 1.0.0
	 *
	 * @return string Setting label.
	 */
	#[Override]
	public function get_label(): string {

		return __( 'Currency', 'fundrik' );
	}

	/**
	 * Returns the default value for the setting.
	 *
	 * @since 1.0.0
	 *
	 * @return string Default setting value.
	 */
	#[Override]
	public function get_default_value(): string {

		return self::DEFAULT_VALUE;
	}

	/**
	 * Returns the expected value type for the setting.
	 *
	 * @since 1.0.0
	 *
	 * @return WpSchemaType Setting value type.
	 */
	#[Override]
	public function get_value_type(): WpSchemaType {

		return WpSchemaType::String;
	}

	/**
	 * Sanitizes the setting value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw setting value.
	 *
	 * @return string Sanitized setting value.
	 *
	 * @throws InvalidArgumentException When the value is not a valid currency code.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	#[Override]
	public function sanitize_value( mixed $value ): string {

		$currency = strtoupper( trim( TypeCaster::to_string( $value ) ) );

		if ( preg_match( '/^[A-Z]{3}$/', $currency ) === 1 ) {
			return $currency;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Settings error is escaped.
		throw new InvalidArgumentException(
			sprintf( 'Currency must contain exactly three Latin letters. Given: %s.', $currency ),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Renders the setting control.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, int|string> $args Rendering arguments.
	 *
	 * @phpstan-param array{
	 *     field_name: string,
	 *     input_id: string,
	 *     value: string
	 * } $args
	 */
	#[Override]
	public function render( array $args ): void {

		SettingFieldRenderer::render_text_field( $args['field_name'], $args['input_id'], $args['value'], maxlength: 3 );

		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Use a three-letter currency code such as RUB or USD.', 'fundrik' ),
		);
	}
}
