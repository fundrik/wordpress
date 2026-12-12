<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\AdminSettings\Groups;

use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsGroupInterface;
use Fundrik\WordPress\Integration\AdminSettings\Settings\AdminSettingInterface;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\CheckoutReturnUrlSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\PaymentGatewaySetting;
use Override;

/**
 * Represents the checkout settings group registered for the Fundrik plugin.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class CheckoutSettingsGroup implements AdminSettingsGroupInterface {

	private const string ID = 'checkout';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param PaymentGatewaySetting $payment_gateway_setting Provides the payment gateway setting.
	 * @param CheckoutReturnUrlSetting $return_url_setting Provides the checkout return URL setting.
	 */
	public function __construct(
		private PaymentGatewaySetting $payment_gateway_setting,
		private CheckoutReturnUrlSetting $return_url_setting,
	) {}

	/**
	 * Returns the group ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Group ID.
	 */
	#[Override]
	public function get_id(): string {

		return self::ID;
	}

	/**
	 * Returns the section title displayed on the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Section title.
	 */
	#[Override]
	public function get_section_title(): string {

		return __( 'Checkout', 'fundrik' );
	}

	/**
	 * Renders the settings section description.
	 *
	 * @since 1.0.0
	 */
	#[Override]
	public function render_section_description(): void {

		echo '<p>' . esc_html__( 'Configure checkout settings.', 'fundrik' ) . '</p>';
	}

	/**
	 * Returns the settings declared within the group.
	 *
	 * @since 1.0.0
	 *
	 * @return list<AdminSettingInterface> Group settings.
	 */
	#[Override]
	public function get_settings(): array {

		return [
			$this->payment_gateway_setting,
			$this->return_url_setting,
		];
	}
}
