<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\AdminSettings\Groups;

use Fundrik\WordPress\Integration\AdminSettings\Groups\CheckoutSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\CheckoutReturnUrlSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\PaymentGatewaySetting;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( CheckoutSettingsGroup::class )]
#[UsesClass( CheckoutReturnUrlSetting::class )]
#[UsesClass( PaymentGatewaySetting::class )]
final class CheckoutSettingsGroupTest extends WordPressTestCase {

	private CheckoutSettingsGroup $group;
	private PaymentGatewaySetting $payment_gateway_setting;
	private CheckoutReturnUrlSetting $return_url_setting;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->payment_gateway_setting = new PaymentGatewaySetting();
		$this->return_url_setting = new CheckoutReturnUrlSetting();
		$this->group = new CheckoutSettingsGroup(
			$this->payment_gateway_setting,
			$this->return_url_setting,
		);
	}

	#[Test]
	public function get_id_returns_checkout(): void {

		self::assertSame( 'checkout', $this->group->get_id() );
	}

	#[Test]
	public function get_section_title_returns_checkout(): void {

		self::assertSame( 'Checkout', $this->group->get_section_title() );
	}

	#[Test]
	public function render_section_description_outputs_checkout_description(): void {

		ob_start();
		$this->group->render_section_description();
		$output = ob_get_clean();

		self::assertSame( '<p>Configure checkout settings.</p>', $output );
	}

	#[Test]
	public function get_settings_returns_checkout_settings_in_registration_order(): void {

		self::assertSame(
			[
				$this->payment_gateway_setting,
				$this->return_url_setting,
				],
			$this->group->get_settings(),
		);
	}
}
