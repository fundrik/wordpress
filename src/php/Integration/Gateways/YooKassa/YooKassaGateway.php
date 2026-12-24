<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways\YooKassa;

use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRepository\CampaignRepositoryPort;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutRequest;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayCheckoutResult;
use Fundrik\Core\Components\Donations\Domain\PaymentId;
use Fundrik\Core\Components\Shared\Application\Url;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\Money;
use Fundrik\WordPress\Components\Donations\Domain\DonationId;
use Fundrik\WordPress\Integration\Gateways\GatewayInterface;
use Fundrik\WordPress\Integration\Gateways\SettingFields\GatewaySettingFieldInterface;
use Fundrik\WordPress\Integration\Gateways\SettingFields\GatewaySettingTextField;
use Fundrik\WordPress\Integration\Gateways\SettingFields\GatewaySettingUrlField;
use Override;
use Throwable;
use UnexpectedValueException;
use YooKassa\Client;
use YooKassa\Model\Payment\ConfirmationType;
use YooKassa\Request\Payments\CreatePaymentRequest;
use YooKassa\Request\Payments\CreatePaymentRequestInterface;

/**
 * Creates YooKassa donation checkout sessions.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class YooKassaGateway implements GatewayInterface {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Client $client YooKassa API client.
	 * @param YooKassaSettingsReader $settings Reads YooKassa runtime settings.
	 * @param CampaignRepositoryPort $campaigns Reads campaign titles for payment descriptions.
	 */
	public function __construct(
		private Client $client,
		private YooKassaSettingsReader $settings,
		private CampaignRepositoryPort $campaigns,
	) {}

	/**
	 * Returns the gateway ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string Gateway ID.
	 */
	#[Override]
	public function get_id(): string {

		return 'yookassa';
	}

	/**
	 * Returns the gateway label.
	 *
	 * @since 1.0.0
	 *
	 * @return string Gateway label.
	 */
	#[Override]
	public function get_label(): string {

		return 'YooKassa';
	}

	/**
	 * Checks whether YooKassa credentials and a return URL are configured.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True when shop ID, secret key, and return URL are configured.
	 */
	#[Override]
	public function is_configured(): bool {

		return $this->settings->get_shop_id() !== null
			&& $this->settings->get_secret_key() !== null
			&& $this->settings->get_return_url() !== null;
	}

	/**
	 * Renders the YooKassa settings description.
	 *
	 * @since 1.0.0
	 */
	#[Override]
	public function render_settings_description(): void {

		echo '<p>' . esc_html__( 'Configure YooKassa payment gateway settings.', 'fundrik' ) . '</p>';
	}

	/**
	 * Returns the gateway settings fields.
	 *
	 * @since 1.0.0
	 *
	 * @return list<GatewaySettingFieldInterface> Gateway settings fields.
	 */
	#[Override]
	public function get_settings_fields(): array {

		return [
			new GatewaySettingTextField(
				id: 'shop_id',
				label: __( 'YooKassa shop ID', 'fundrik' ),
				default_value: '',
			),
			new GatewaySettingTextField(
				id: 'secret_key',
				label: __( 'YooKassa secret key', 'fundrik' ),
				default_value: '',
			),
			new GatewaySettingUrlField(
				id: 'return_url',
				label: __( 'Return URL', 'fundrik' ),
				default_value: '',
			),
		];
	}

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Creates a YooKassa checkout session.
	 *
	 * @since 1.0.0
	 *
	 * @param DonationGatewayCheckoutRequest $request Normalized checkout input.
	 *
	 * @return DonationGatewayCheckoutResult Normalized checkout output.
	 *
	 * @throws YooKassaGatewayException When checkout creation fails.
	 */
	#[Override]
	public function create_checkout( DonationGatewayCheckoutRequest $request ): DonationGatewayCheckoutResult {

		$donation_id = DonationId::from_entity_id( $request->get_donation_id() );

		try {
			$shop_id = $this->settings->get_shop_id();
			$secret_key = $this->settings->get_secret_key();
			$return_url = $this->settings->get_return_url();

			if ( $shop_id === null || $secret_key === null || $return_url === null ) {

				throw new UnexpectedValueException(
					sprintf(
						'Cannot create checkout for donation "%s": gateway is not configured.',
						$donation_id->get_value(),
					),
				);
			}

			$this->client->setAuth( $shop_id, $secret_key );

			// @infection-ignore Throw_
			// A missing response still fails as a gateway error; only its nested cause changes.
			$payment = $this->client->createPayment(
				$this->create_payment_request( $request, $return_url ),
				$donation_id->get_value(),
			) ?? throw new UnexpectedValueException( 'YooKassa returned no payment response.' );

			return new DonationGatewayCheckoutResult(
				PaymentId::create( $payment->getId() ?? '' ),
				// @infection-ignore NullSafeMethodCall
				// A missing confirmation changes only the nested cause of the gateway failure.
				Url::create( $payment->getConfirmation()?->getConfirmationUrl() ?? '' ),
			);
		} catch ( Throwable $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST 500 fixed; error logged.
			throw new YooKassaGatewayException(
				sprintf( 'Failed to create checkout for donation "%s".', $donation_id->get_value() ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}
	// phpcs:enable

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Creates a YooKassa payment request.
	 *
	 * @since 1.0.0
	 *
	 * @param DonationGatewayCheckoutRequest $request Normalized checkout input.
	 * @param Url $return_url Configured payment return URL.
	 *
	 * @return CreatePaymentRequestInterface YooKassa payment request.
	 *
	 * @throws UnexpectedValueException When the SDK returns an unsupported request type.
	 */
	private function create_payment_request(
		DonationGatewayCheckoutRequest $request,
		Url $return_url,
	): CreatePaymentRequestInterface {

		$money = $request->get_money();

		$payment_request = CreatePaymentRequest::builder()
			->setCapture( true )
			->setConfirmation(
				[
					'type' => ConfirmationType::REDIRECT,
					'return_url' => $return_url->get_value(),
				],
			)
			->setDescription( $this->create_payment_description( $request->get_campaign_id() ) )
			->setMetadata(
				[
					'donation_id' => $request->get_donation_id()->get_value(),
					'campaign_id' => $request->get_campaign_id()->get_value(),
				],
			)
			->setAmount( $this->format_amount( $money ), $money->get_currency()->get_code() )
			->build();

		// The SDK declares a broad build() return type despite this concrete builder creating a payment request.
		if ( ! $payment_request instanceof CreatePaymentRequestInterface ) {

			// @codeCoverageIgnoreStart
			throw new UnexpectedValueException(
				'YooKassa payment request builder returned an unsupported request type.',
			);
			// @codeCoverageIgnoreEnd
		}

		return $payment_request;
	}
	// phpcs:enable

	/**
	 * Creates the YooKassa payment description from the campaign title.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $campaign_id Campaign ID.
	 *
	 * @return string Payment description.
	 *
	 * @throws UnexpectedValueException When the campaign is unavailable.
	 */
	private function create_payment_description( EntityId $campaign_id ): string {

		$campaign = $this->campaigns->find_by_id( $campaign_id );

		if ( $campaign === null ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST 500 fixed; error logged.
			throw new UnexpectedValueException(
				sprintf(
					'Cannot create checkout for campaign "%s": campaign does not exist.',
					$campaign_id->get_value(),
				),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return sprintf( 'Donation for campaign "%s"', $campaign->get_title() );
	}

	/**
	 * Formats a donation amount in minor units for YooKassa.
	 *
	 * @since 1.0.0
	 *
	 * @param Money $money Donation money.
	 *
	 * @return numeric-string Amount formatted for YooKassa.
	 */
	private function format_amount( Money $money ): string {

		return number_format(
			$money->get_amount()->get_value() / 100,
			// @infection-ignore IncrementInteger
			// The SDK normalizes an added trailing zero to the same amount in minor units.
			2,
			'.',
			'',
		);
	}
}
