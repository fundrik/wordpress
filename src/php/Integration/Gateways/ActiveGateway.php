<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways;

use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutRequest;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutResult;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayPort;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Override;
use UnexpectedValueException;

/**
 * Provides donation checkout through the currently active gateway.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class ActiveGateway implements DonationGatewayPort {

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
	 * @param OptionReader $option_reader Reads gateway enabled options.
	 * @param GatewayInterface ...$gateways Configured gateway instances.
	 */
	public function __construct(
		private AdminSettingsReader $admin_settings_reader,
		private OptionReader $option_reader,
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
	 * @throws GatewayResolutionException When the selected gateway is not configured or enabled.
	 */
	private function resolve_active_gateway(): GatewayInterface {

		$selected_gateway_id = $this->admin_settings_reader->get_selected_gateway_id();

		foreach ( $this->gateways as $gateway ) {

			if ( $gateway->get_id() !== $selected_gateway_id ) {
				continue;
			}

			if ( ! $this->is_gateway_enabled( $gateway ) ) {
				throw new GatewayResolutionException(
					sprintf( 'Cannot resolve gateway "%s": gateway is disabled.', $selected_gateway_id ),
				);
			}

			return $gateway;
		}

		throw new GatewayResolutionException(
			sprintf( 'Cannot resolve gateway "%s": gateway is not registered.', $selected_gateway_id ),
		);
	}

	/**
	 * Checks whether a gateway is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @param GatewayInterface $gateway Gateway definition.
	 *
	 * @return bool True when the gateway is enabled.
	 */
	private function is_gateway_enabled( GatewayInterface $gateway ): bool {

		$option_name = SettingOptionName::create( $gateway->get_id(), 'enabled' );

		try {
			return $this->option_reader->find_bool_option( $option_name ) ?? false;
		} catch ( UnexpectedValueException ) {
			return false;
		}
	}
}
