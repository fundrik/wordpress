<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways\SettingFields;

use Fundrik\Toolbox\TypeCaster;
use Fundrik\WordPress\Integration\Helpers\SettingFieldRenderer;
use Fundrik\WordPress\Integration\WpSchemaType;
use Override;

/**
 * Represents a checkbox gateway settings field definition.
 *
 * @implements GatewaySettingFieldInterface<bool>
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class GatewaySettingCheckboxField implements GatewaySettingFieldInterface {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $id Field ID.
	 * @param string $label Field label.
	 * @param bool $default_value Default field value.
	 */
	public function __construct(
		private string $id,
		private string $label,
		private bool $default_value,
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
	 * @return bool Default field value.
	 */
	#[Override]
	public function get_default_value(): bool {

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

		return WpSchemaType::Boolean;
	}

	/**
	 * Sanitizes a checkbox field value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw field value.
	 *
	 * @return bool Sanitized field value.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	#[Override]
	public function sanitize_value( mixed $value ): bool {

		return TypeCaster::to_bool( $value );
	}

	/**
	 * Renders the checkbox field control.
	 *
	 * @since 1.0.0
	 *
	 * @param array{field_name: string, input_id: string, value: bool} $args Rendering arguments.
	 */
	#[Override]
	public function render( array $args ): void {

		SettingFieldRenderer::render_checkbox_field(
			$args['field_name'],
			$args['input_id'],
			$args['value'],
			$this->label,
		);
	}
}
