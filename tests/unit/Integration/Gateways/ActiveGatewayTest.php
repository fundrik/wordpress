<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\Gateways;

use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutRequest;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutResult;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayExceptionInterface;
use Fundrik\Core\Components\Donations\Domain\PaymentId;
use Fundrik\Core\Components\Shared\Application\Url;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\Money;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Fundrik\WordPress\Integration\AdminSettings\Groups\CheckoutSettingsGroup;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\CheckoutCancelUrlSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\CheckoutSuccessUrlSetting;
use Fundrik\WordPress\Integration\AdminSettings\Settings\Checkout\PaymentGatewaySetting;
use Fundrik\WordPress\Integration\Gateways\ActiveGateway;
use Fundrik\WordPress\Integration\Gateways\GatewayInterface;
use Fundrik\WordPress\Integration\Gateways\GatewayResolutionException;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Fundrik\WordPress\Tests\Fixtures\FakeStorage;
use Fundrik\WordPress\Tests\MockeryTestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( ActiveGateway::class )]
#[UsesClass( AdminSettingsReader::class )]
#[UsesClass( CheckoutCancelUrlSetting::class )]
#[UsesClass( CheckoutSettingsGroup::class )]
#[UsesClass( CheckoutSuccessUrlSetting::class )]
#[UsesClass( GatewayResolutionException::class )]
#[UsesClass( OptionReader::class )]
#[UsesClass( PaymentGatewaySetting::class )]
#[UsesClass( SettingOptionName::class )]
final class ActiveGatewayTest extends MockeryTestCase {

	#[Test]
	public function create_checkout_resolves_active_gateway_and_delegates_request(): void {

		$request = $this->make_checkout_request();
		$result = new DonationGatewayCheckoutResult(
			PaymentId::create( 'payment-123' ),
			Url::create( 'https://example.test/checkout' ),
		);
		$gateway = $this->make_gateway();
		$gateway
			->shouldReceive( 'create_checkout' )
			->once()
			->with( $request )
			->andReturn( $result );

		$configured_gateway = $this->make_configured_gateway(
			new FakeStorage( [ 'fundrik_checkout_selected_gateway_setting' => 'example' ] ),
			$gateway,
		);

		self::assertSame( $result, $configured_gateway->create_checkout( $request ) );
	}

	#[Test]
	public function create_checkout_throws_when_no_gateway_is_selected(): void {

		$configured_gateway = $this->make_configured_gateway(
			new FakeStorage(),
			$this->make_gateway(),
		);

		$this->expectException( DonationGatewayExceptionInterface::class );
		$this->expectExceptionMessage( 'Cannot resolve gateway: no gateway is selected.' );

		$configured_gateway->create_checkout( $this->make_checkout_request() );
	}

	#[Test]
	public function create_checkout_throws_when_selected_gateway_is_not_configured(): void {

		$gateway = $this->make_gateway( configured: false );

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage( [ 'fundrik_checkout_selected_gateway_setting' => 'example' ] ),
			$gateway,
		);

		$this->expectException( DonationGatewayExceptionInterface::class );
		$this->expectExceptionMessage( 'Cannot resolve gateway "example": gateway is not configured.' );

		$active_gateway->create_checkout( $this->make_checkout_request() );
	}

	#[Test]
	public function has_active_gateway_returns_true_for_selected_configured_gateway(): void {

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage( [ 'fundrik_checkout_selected_gateway_setting' => 'example' ] ),
			$this->make_gateway(),
		);

		self::assertTrue( $active_gateway->has_active_gateway() );
	}

	#[Test]
	public function has_active_gateway_returns_false_when_no_gateway_is_selected(): void {

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage(),
			$this->make_gateway(),
		);

		self::assertFalse( $active_gateway->has_active_gateway() );
	}

	#[Test]
	public function has_active_gateway_returns_false_when_selected_gateway_is_not_configured(): void {

		$gateway = $this->make_gateway( configured: false );

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage( [ 'fundrik_checkout_selected_gateway_setting' => 'example' ] ),
			$gateway,
		);

		self::assertFalse( $active_gateway->has_active_gateway() );
	}

	#[Test]
	public function has_active_gateway_returns_false_when_selected_gateway_is_not_registered(): void {

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage(
				[
					'fundrik_checkout_selected_gateway_setting' => 'unknown',
				],
			),
			$this->make_gateway(),
		);

		self::assertFalse( $active_gateway->has_active_gateway() );
	}

	#[Test]
	public function has_active_gateway_ignores_other_configured_gateways(): void {

		$first_gateway = $this->make_gateway( id: 'first' );
		$first_gateway->shouldNotReceive( 'is_configured' );

		$active_gateway = $this->make_configured_gateway(
			new FakeStorage( [ 'fundrik_checkout_selected_gateway_setting' => 'example' ] ),
			$first_gateway,
			$this->make_gateway(),
		);

		self::assertTrue( $active_gateway->has_active_gateway() );
	}

	private function make_gateway( string $id = 'example', bool $configured = true ): GatewayInterface&MockInterface {

		$gateway = Mockery::mock( GatewayInterface::class );
		$gateway->shouldReceive( 'get_id' )->andReturn( $id );
		$gateway->shouldReceive( 'is_configured' )->andReturn( $configured );

		return $gateway;
	}

	private function make_configured_gateway( FakeStorage $storage, GatewayInterface ...$gateways ): ActiveGateway {

		$option_reader = new OptionReader( $storage );

		return new ActiveGateway(
			new AdminSettingsReader(
				$option_reader,
				new CheckoutSettingsGroup(
					new PaymentGatewaySetting( ...$gateways ),
					new CheckoutSuccessUrlSetting(),
					new CheckoutCancelUrlSetting(),
				),
			),
			...$gateways,
		);
	}

	private function make_checkout_request(): DonationGatewayCheckoutRequest {

		return new DonationGatewayCheckoutRequest(
			EntityId::create( '123e4567-e89b-42d3-a456-426614174001' ),
			EntityId::create( 901 ),
			Money::create( 1_250, 'RUB' ),
			'Donation for campaign "Campaign"',
			Url::create( 'https://example.test/success' ),
			Url::create( 'https://example.test/cancel' ),
		);
	}
}
