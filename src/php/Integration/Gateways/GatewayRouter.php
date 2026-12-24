<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways;

use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutRequest;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutResult;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayPort;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Override;

/**
 * Provides donation checkout routing through the currently active gateway.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class GatewayRouter implements DonationGatewayPort {

	/**
	 * Configured gateway instances.
	 *
	 * @var array<GatewayInterface>
	 */
	private array $gateways;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param AdminSettingsReader $admin_settings_reader Reads the selected gateway setting.
	 * @param GatewayInterface ...$gateways Configured gateway instances.
	 */
	public function __construct(
		private AdminSettingsReader $admin_settings_reader,
		GatewayInterface ...$gateways,
	) {

		$this->gateways = $gateways;
	}

	/**
	 * Creates checkout through the active gateway.
	 *
	 * @since 1.0.0
	 *
	 * @param DonationGatewayCheckoutRequest $request Normalized checkout input.
	 *
	 * @return DonationGatewayCheckoutResult Normalized checkout output.
	 *
	 * @throws GatewayResolutionException When no configured gateway is available.
	 */
	#[Override]
	public function create_checkout( DonationGatewayCheckoutRequest $request ): DonationGatewayCheckoutResult {

		return $this->resolve_active_gateway()
			->create_checkout( $request );
	}

	/**
	 * Checks whether an active gateway is available.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True when an active gateway is available.
	 */
	public function has_active_gateway(): bool {

		try {
			$this->resolve_active_gateway();
		} catch ( GatewayResolutionException ) {
			return false;
		}

		return true;
	}

	/**
	 * Returns the active gateway.
	 *
	 * @since 1.0.0
	 *
	 * @return GatewayInterface Active gateway.
	 *
	 * @throws GatewayResolutionException When no configured gateway is selected.
	 */
	private function resolve_active_gateway(): GatewayInterface {

		$selected_gateway_id = $this->get_selected_gateway_id();

		foreach ( $this->gateways as $gateway ) {

			if ( $gateway->get_id() !== $selected_gateway_id ) {
				continue;
			}

			if ( ! $gateway->is_configured() ) {
				// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST 500 fixed; error logged.
				throw new GatewayResolutionException(
					sprintf( 'Cannot resolve gateway "%s": gateway is not configured.', $selected_gateway_id ),
				);
				// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			return $gateway;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST 500 fixed; error logged.
		throw new GatewayResolutionException(
			sprintf( 'Cannot resolve gateway "%s": gateway is not registered.', $selected_gateway_id ),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Returns the selected gateway ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Selected gateway ID.
	 *
	 * @throws GatewayResolutionException When no gateway is selected.
	 */
	private function get_selected_gateway_id(): string {

		$selected_gateway_id = $this->admin_settings_reader->get_selected_gateway_id();

		if ( $selected_gateway_id === '' ) {
			throw new GatewayResolutionException( 'Cannot resolve gateway: no gateway is selected.' );
		}

		return $selected_gateway_id;
	}
}
