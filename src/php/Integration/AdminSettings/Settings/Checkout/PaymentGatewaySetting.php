<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout;

use Fundrik\Toolbox\TypeCaster;
use Fundrik\WordPress\Integration\AdminSettings\Settings\AdminSettingInterface;
use Fundrik\WordPress\Integration\Gateways\GatewayInterface;
use Fundrik\WordPress\Integration\Helpers\SettingFieldRenderer;
use Fundrik\WordPress\Integration\WpSchemaType;
use InvalidArgumentException;
use Override;

/**
 * Represents the admin setting for the payment gateway.
 *
 * @since 1.0.0
 *
 * @internal
 *
 * @implements AdminSettingInterface<string>
 */
final readonly class PaymentGatewaySetting implements AdminSettingInterface {

	private const string ID = 'selected_gateway';

	/**
	 * Gateway instances.
	 *
	 * @var array<GatewayInterface>
	 */
	private array $gateways;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param GatewayInterface ...$gateways Gateway instances.
	 */
	public function __construct(
		GatewayInterface ...$gateways,
	) {

		$this->gateways = $gateways;
	}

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

		return __( 'Payment gateway', 'fundrik' );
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

		return '';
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
	 * @throws InvalidArgumentException When the value is not one of the configured gateway IDs.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	#[Override]
	public function sanitize_value( mixed $value ): string {

		$gateway_id = trim( TypeCaster::to_string( $value ) );

		if ( $gateway_id === '' ) {
			return '';
		}

		foreach ( $this->gateways as $gateway ) {

			if ( $gateway->get_id() === $gateway_id ) {
				return $gateway_id;
			}
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Settings error is escaped.
		throw new InvalidArgumentException(
			sprintf(
				'Payment gateway must be one of: %s. Given: %s.',
				implode( ', ', $this->get_gateway_ids() ),
				$gateway_id,
			),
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

		SettingFieldRenderer::render_select_field(
			$args['field_name'],
			$args['input_id'],
			$args['value'],
			$this->get_gateway_options(),
		);

		printf(
			'<p class="description">%s</p>',
			esc_html__( 'The donation form appears once the selected gateway is configured.', 'fundrik' ),
		);
	}

	/**
	 * Returns the configured gateway options.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Gateway options keyed by gateway ID.
	 */
	private function get_gateway_options(): array {

		$options = [ '' => __( 'Do not accept donations', 'fundrik' ) ];

		foreach ( $this->gateways as $gateway ) {
			$options[ $gateway->get_id() ] = $gateway->get_label();
		}

		return $options;
	}

	/**
	 * Returns the configured gateway IDs.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string> Gateway IDs.
	 */
	private function get_gateway_ids(): array {

		return array_map(
			static fn ( GatewayInterface $gateway ): string => $gateway->get_id(),
			$this->gateways,
		);
	}
}
