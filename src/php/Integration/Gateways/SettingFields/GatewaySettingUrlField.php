<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways\SettingFields;

use Fundrik\Core\Components\Shared\Application\Exceptions\InvalidUrlException;
use Fundrik\Core\Components\Shared\Application\Url;
use Fundrik\Toolbox\TypeCaster;
use Fundrik\WordPress\Integration\Helpers\SettingFieldRenderer;
use Fundrik\WordPress\Integration\WpSchemaType;
use InvalidArgumentException;
use Override;

/**
 * Represents a URL gateway settings field definition.
 *
 * @implements GatewaySettingFieldInterface<string>
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class GatewaySettingUrlField implements GatewaySettingFieldInterface {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $id Field ID.
	 * @param string $label Field label.
	 * @param string $default_value Default field value.
	 */
	public function __construct(
		private string $id,
		private string $label,
		private string $default_value,
	) {}

	/**
	 * Returns the field ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Field ID.
	 */
	#[Override]
	public function get_id(): string {

		return $this->id;
	}

	/**
	 * Returns the field label.
	 *
	 * @since 1.0.0
	 *
	 * @return string Field label.
	 */
	#[Override]
	public function get_label(): string {

		return $this->label;
	}

	/**
	 * Returns the default field value.
	 *
	 * @since 1.0.0
	 *
	 * @return string Default field value.
	 */
	#[Override]
	public function get_default_value(): string {

		return $this->default_value;
	}

	/**
	 * Returns the field value type.
	 *
	 * @since 1.0.0
	 *
	 * @return WpSchemaType Field value type.
	 */
	#[Override]
	public function get_value_type(): WpSchemaType {

		return WpSchemaType::String;
	}

	/**
	 * Sanitizes a URL field value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw field value.
	 *
	 * @return string URL, or empty string when not configured.
	 *
	 * @throws InvalidArgumentException When the value is neither empty nor a valid URL.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	#[Override]
	public function sanitize_value( mixed $value ): string {

		$url = TypeCaster::to_string( $value );

		if ( $url === '' ) {
			return '';
		}

		try {
			return Url::create( $url )->get_value();
		} catch ( InvalidUrlException $e ) {

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Settings error is escaped.
			throw new InvalidArgumentException(
				sprintf( 'Return URL must be a valid URL. Given: %s.', $url ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Renders the URL field control.
	 *
	 * @since 1.0.0
	 *
	 * @param array{field_name: string, input_id: string, value: string} $args Rendering arguments.
	 */
	#[Override]
	public function render( array $args ): void {

		SettingFieldRenderer::render_text_field( $args['field_name'], $args['input_id'], $args['value'] );
	}
}
