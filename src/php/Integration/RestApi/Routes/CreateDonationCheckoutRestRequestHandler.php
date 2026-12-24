<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\RestApi\Routes;

use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonation\CreateDonationException;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonation\CreateDonationPreconditionReason;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonation\DonationCreationData;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonationCheckout\CreateDonationCheckoutData;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonationCheckout\CreateDonationCheckoutException;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonationCheckout\CreateDonationCheckoutHandler;
use Fundrik\Core\Components\Donations\Application\UseCases\CreateDonationCheckout\CreateDonationCheckoutResult;
use Fundrik\Core\Components\Shared\Application\Url;
use Fundrik\Core\Components\Shared\Domain\Amount;
use Fundrik\Core\Components\Shared\Domain\Exceptions\FundrikDomainException;
use Fundrik\Toolbox\TypeCaster;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Components\Donations\Domain\DonationId;
use Fundrik\WordPress\Integration\RestApi\RestRouteHandlerLogger;
use InvalidArgumentException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Handles donation checkout REST requests.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class CreateDonationCheckoutRestRequestHandler {

	// Public text for unexpected checkout failures.
	private const string CHECKOUT_FAILURE_MESSAGE = 'Failed to create checkout.';

	// Temporary URL required by the current core checkout DTO.
	private const string CORE_CHECKOUT_URL_PLACEHOLDER = 'https://example.invalid/';

	// Temporary description required by the current core checkout DTO.
	private const string CORE_PAYMENT_DESCRIPTION_PLACEHOLDER = '';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param RestRouteHandlerLogger $logger Writes structured log entries for REST route handler operations.
	 * @param CreateDonationCheckoutHandler $create_donation_checkout Creates payment checkouts.
	 */
	public function __construct(
		private RestRouteHandlerLogger $logger,
		private CreateDonationCheckoutHandler $create_donation_checkout,
	) {

		$this->logger->set_rest_route_handler_class( self::class );
	}

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Creates a checkout from REST request payload.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 *
	 * @return WP_REST_Response|WP_Error Checkout result payload or error details.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response|WP_Error {

		try {
			$data = $this->create_checkout_data( $request );
		} catch ( FundrikDomainException | InvalidArgumentException $e ) {
			$this->log_invalid_request( $e );
			return new WP_Error( 'rest_invalid_param', $e->getMessage(), [ 'status' => 400 ] );
		} catch ( Throwable $e ) {
			$this->log_unexpected_failure( 'normalize_request', $e );
			return new WP_Error( 'fundrik_checkout_failed', self::CHECKOUT_FAILURE_MESSAGE, [ 'status' => 500 ] );
		}

		try {
			$result = $this->create_donation_checkout->handle( $data );
		} catch ( CreateDonationCheckoutException $e ) {
			$donation_creation_data = $data->get_donation_creation_data();
			$campaign_id = CampaignId::from_entity_id( $donation_creation_data->get_campaign_id() )->get_value();

			return $this->handle_checkout_failure(
				$e,
				$campaign_id,
				$donation_creation_data->get_amount()->get_value(),
			);
		} catch ( Throwable $e ) {
			$this->log_unexpected_failure( 'create_donation', $e );

			return new WP_Error( 'fundrik_checkout_failed', self::CHECKOUT_FAILURE_MESSAGE, [ 'status' => 500 ] );
		}

		return $this->create_checkout_response( $result );
	}
	// phpcs:enable

	/**
	 * Logs a checkout failure and returns its HTTP error.
	 *
	 * @since 1.0.0
	 *
	 * @param CreateDonationCheckoutException $exception Checkout failure.
	 * @param int $campaign_id Campaign ID.
	 * @param int $amount Donation amount in minor units.
	 *
	 * @return WP_Error REST error.
	 */
	private function handle_checkout_failure(
		CreateDonationCheckoutException $exception,
		int $campaign_id,
		int $amount,
	): WP_Error {

		$previous = $exception->getPrevious();
		$reason = $previous instanceof CreateDonationException ? $previous->get_reason() : null;

		[ $error_code, $message, $status ] = match ( $reason ) {
			CreateDonationPreconditionReason::CampaignNotFound => [
				'rest_invalid_param',
				sprintf( 'Campaign must exist. Given: %d.', $campaign_id ),
				400,
			],
			CreateDonationPreconditionReason::CampaignDoesNotAcceptDonations => [
				'fundrik_campaign_not_accepting_donations',
				sprintf(
					'Cannot create donation for campaign "%d": campaign does not accept donations.',
					$campaign_id,
				),
				409,
			],
			default => [ 'fundrik_checkout_failed', self::CHECKOUT_FAILURE_MESSAGE, 500 ],
		};

		$this->log_create_donation_failed( $campaign_id, $amount, $exception, $status < 500 );

		return new WP_Error( $error_code, $message, [ 'status' => $status ] );
	}

	/**
	 * Creates checkout input data from the REST request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 *
	 * @return CreateDonationCheckoutData Checkout input data.
	 *
	 * @throws FundrikDomainException When a donation ID, campaign ID, or amount is invalid.
	 * @throws InvalidArgumentException When a request value cannot be converted.
	 */
	private function create_checkout_data( WP_REST_Request $request ): CreateDonationCheckoutData {

		$donation_id = DonationId::from_value( TypeCaster::to_string( $request->get_param( 'donation_id' ) ) );
		$campaign_id = CampaignId::from_value( TypeCaster::to_int( $request->get_param( 'campaign_id' ) ) );
		$amount = TypeCaster::to_int( $request->get_param( 'amount' ) );

		$placeholder_url = Url::create( self::CORE_CHECKOUT_URL_PLACEHOLDER );

		return new CreateDonationCheckoutData(
			new DonationCreationData(
				donation_id: $donation_id->to_entity_id(),
				campaign_id: $campaign_id->to_entity_id(),
				amount: Amount::create( $amount ),
			),
			self::CORE_PAYMENT_DESCRIPTION_PLACEHOLDER,
			$placeholder_url,
			$placeholder_url,
		);
	}

	/**
	 * Creates the checkout response payload.
	 *
	 * @since 1.0.0
	 *
	 * @param CreateDonationCheckoutResult $result Checkout result.
	 *
	 * @return WP_REST_Response Checkout response.
	 */
	private function create_checkout_response( CreateDonationCheckoutResult $result ): WP_REST_Response {

		return new WP_REST_Response(
			[
				'donation_id' => $result->get_donation_id()->get_value(),
				'campaign_id' => $result->get_campaign_id()->get_value(),
				'amount' => $result->get_money()->get_amount()->get_value(),
				'currency' => $result->get_money()->get_currency()->get_code(),
				'payment_id' => $result->get_payment_id()->get_value(),
				'redirect_url' => $result->get_redirect_url()->get_value(),
			],
			201,
		);
	}

	/**
	 * Logs an invalid create-donation request payload (warning).
	 *
	 * @since 1.0.0
	 *
	 * @param Throwable $exception Original payload normalization exception.
	 */
	private function log_invalid_request( Throwable $exception ): void {

		$this->logger->log_warning(
			'Create-donation REST request payload is invalid.',
			[
				'operation' => 'normalize_request',
				'outcome' => 'invalid',
				'exception' => $exception,
			],
		);
	}

	/**
	 * Logs an unexpected failure for create-donation checkout requests (error).
	 *
	 * @since 1.0.0
	 *
	 * @param string $operation Failed operation.
	 * @param Throwable $exception Original unexpected exception.
	 */
	private function log_unexpected_failure( string $operation, Throwable $exception ): void {

		$this->logger->log_error(
			'Create-donation checkout request failed unexpectedly.',
			[
				'operation' => $operation,
				'outcome' => 'failed',
				'stage' => 'unexpected',
				'exception' => $exception,
			],
		);
	}

	/**
	 * Logs a create-donation request failure.
	 *
	 * @since 1.0.0
	 *
	 * @param int $campaign_id Campaign ID.
	 * @param int $amount Donation amount in minor units.
	 * @param Throwable $exception Original create-donation exception.
	 * @param bool $is_client_error Whether the failure is caused by the request.
	 */
	private function log_create_donation_failed(
		int $campaign_id,
		int $amount,
		Throwable $exception,
		bool $is_client_error,
	): void {

		$context = [
			'operation' => 'create_donation',
			'outcome' => 'failed',
			'campaign_id' => $campaign_id,
			'amount' => $amount,
			'exception' => $exception,
		];

		if ( $is_client_error ) {
			$this->logger->log_warning( 'Creating donation from REST request failed.', $context );
			return;
		}

		$this->logger->log_error( 'Creating donation from REST request failed.', $context );
	}
}
