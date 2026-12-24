<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Infrastructure\Repositories\DonationRepository;

use Fundrik\Core\Components\Donations\Application\Ports\DonationRepository\DonationRepositoryPort;
use Fundrik\Core\Components\Donations\Domain\Donation;
use Fundrik\Core\Components\Donations\Domain\DonationFactory;
use Fundrik\Core\Components\Donations\Domain\Exceptions\DonationFactoryException;
use Fundrik\Core\Components\Donations\Domain\PaymentId;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\EntityVersion;
use Fundrik\Toolbox\ArrayExtractionException;
use Fundrik\Toolbox\ArrayExtractor;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Components\Campaigns\Domain\Exceptions\InvalidCampaignIdException;
use Fundrik\WordPress\Components\Donations\Domain\DonationId;
use Fundrik\WordPress\Components\Donations\Domain\Exceptions\InvalidDonationIdException;
use Fundrik\WordPress\Infrastructure\Clock\ClockInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabaseDuplicateKeyExceptionInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabaseExceptionInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabasePort;
use Override;

/**
 * Persists and retrieves donations in storage.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class DonationRepository implements DonationRepositoryPort {

	private const string TABLE_NAME = 'fundrik_donations';
	private const string DATETIME_DB_FORMAT = 'Y-m-d H:i:s.u';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param DatabasePort $db Executes database queries.
	 * @param DonationFactory $donation_factory Builds Donation entities from persistence values.
	 * @param ClockInterface $clock Provides current UTC time.
	 */
	public function __construct(
		private DatabasePort $db,
		private DonationFactory $donation_factory,
		private ClockInterface $clock,
	) {}

	/**
	 * Retrieves a donation by its ID.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Donation ID.
	 *
	 * @return Donation|null Donation if found, null otherwise.
	 *
	 * @throws DonationRepositoryException Donation lookup failure.
	 */
	#[Override]
	public function find_by_id( EntityId $id ): ?Donation {

		$id_value = $this->require_donation_id( $id );

		try {
			$row = $this->db->get_by_id( self::TABLE_NAME, $id_value );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to fetch donation "%s".', $id_value ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $row === null ) {
			return null;
		}

		return $this->map_row_to_donation( $row );
	}

	/**
	 * Retrieves a donation by its provider payment ID.
	 *
	 * @since 1.0.0
	 *
	 * @param PaymentId $payment_id Provider payment ID.
	 *
	 * @return Donation|null Donation if found, null otherwise.
	 *
	 * @throws DonationRepositoryException Donation lookup failure.
	 */
	#[Override]
	public function find_by_payment_id( PaymentId $payment_id ): ?Donation {

		$payment_id_value = $payment_id->get_value();

		try {
			$row = $this->db->get_by_column( self::TABLE_NAME, 'payment_id', $payment_id_value );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to fetch donation for payment "%s".', $payment_id_value ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $row === null ) {
			return null;
		}

		return $this->map_row_to_donation( $row );
	}

	/**
	 * Returns whether any donations exist for the specified campaign.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $campaign_id Campaign ID.
	 *
	 * @return bool True when at least one donation exists for the campaign.
	 *
	 * @throws DonationRepositoryException Donation existence check failure.
	 */
	#[Override]
	public function exists_by_campaign_id( EntityId $campaign_id ): bool {

		$campaign_id_value = $this->require_campaign_id( $campaign_id );

		try {
			return $this->db->exists_by_column( self::TABLE_NAME, 'campaign_id', $campaign_id_value );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to check donations for campaign "%s".', $campaign_id_value ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Returns whether a donation exists in storage by its ID.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Donation ID.
	 *
	 * @return bool True if the donation exists.
	 *
	 * @throws DonationRepositoryException Donation existence check failure.
	 */
	#[Override]
	public function exists_by_id( EntityId $id ): bool {

		$id_value = $this->require_donation_id( $id );

		try {
			return $this->db->exists_by_id( self::TABLE_NAME, $id_value );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to check donation "%s" existence.', $id_value ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Inserts a new donation into storage.
	 *
	 * @since 1.0.0
	 *
	 * @param Donation $donation Donation entity.
	 *
	 * @return Donation Persisted donation snapshot.
	 *
	 * @throws DonationAlreadyExistsException Duplicate donation or payment ID.
	 * @throws DonationRepositoryException Donation insert failure.
	 */
	#[Override]
	public function insert( Donation $donation ): Donation {

		$donation_id = $this->require_donation_id( $donation->get_id() );
		$campaign_id = $this->require_campaign_id( $donation->get_campaign_id() );
		$version = $donation->get_version();

		if ( ! $version->equals( EntityVersion::initial() ) ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf(
					'Cannot insert donation "%s": version must be initial. Given: %d.',
					$donation_id,
					$version->get_value(),
				),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		try {
			$this->db->insert(
				self::TABLE_NAME,
				$this->map_donation_to_insert_row( $donation, $donation_id, $campaign_id ),
			);
		} catch ( DatabaseDuplicateKeyExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationAlreadyExistsException( $donation_id, $e );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to insert donation "%s".', $donation_id ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$persisted = $this->find_by_id( $donation->get_id() );

		if ( $persisted !== null ) {
			return $persisted;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
		throw new DonationRepositoryException(
			sprintf( 'Donation "%s" was inserted, but fetching persisted snapshot failed.', $donation_id ),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	// phpcs:enable

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Updates an existing donation in storage.
	 *
	 * @since 1.0.0
	 *
	 * @param Donation $donation Donation entity.
	 *
	 * @return Donation Persisted donation snapshot.
	 *
	 * @throws DonationNotFoundException Donation not found.
	 * @throws DonationRepositoryException Donation update failure.
	 */
	#[Override]
	public function update( Donation $donation ): Donation {

		$donation_id = $this->require_donation_id( $donation->get_id() );

		$expected_version = $donation->get_version();
		$new_version = $expected_version->next();

		$data = $this->map_donation_to_update_row( $donation );
		$data['version'] = $new_version->get_value();

		try {
			$affected = $this->db->update(
				self::TABLE_NAME,
				$data,
				[
					'id' => $donation_id,
					'version' => $expected_version->get_value(),
				],
			);
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to update donation "%s".', $donation_id ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $affected === 0 ) {

			if ( ! $this->exists_by_id( $donation->get_id() ) ) {
				// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
				throw new DonationNotFoundException( $donation_id );
				// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Cannot update donation "%s": version mismatch.', $donation_id ),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$persisted = $this->find_by_id( $donation->get_id() );

		if ( $persisted !== null ) {
			return $persisted;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
		throw new DonationRepositoryException(
			sprintf( 'Donation "%s" was updated, but fetching persisted snapshot failed.', $donation_id ),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	// phpcs:enable

	/**
	 * Builds a Donation entity from a persistence row.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $row Persistence row.
	 *
	 * @return Donation Mapped donation entity.
	 *
	 * @throws DonationRepositoryException Donation row mapping failure.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	private function map_row_to_donation( array $row ): Donation {

		try {
			return $this->donation_factory->create_from_primitives(
				id: ArrayExtractor::extract_string_required( $row, 'id' ),
				version: ArrayExtractor::extract_int_required( $row, 'version' ),
				campaign_id: ArrayExtractor::extract_int_required( $row, 'campaign_id' ),
				amount: ArrayExtractor::extract_int_required( $row, 'amount' ),
				currency_code: ArrayExtractor::extract_string_required( $row, 'currency_code' ),
				status: ArrayExtractor::extract_string_required( $row, 'status' ),
				payment_id: ArrayExtractor::extract_string_nullable_required( $row, 'payment_id' ),
			);
		} catch ( DonationFactoryException | ArrayExtractionException $e ) {

			$id = $row['id'] ?? null;
			$id_for_error = is_string( $id ) ? $id : '<unavailable>';

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException(
				sprintf( 'Failed to map donation row "%s".', $id_for_error ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Converts a new Donation entity into a persistence row.
	 *
	 * @since 1.0.0
	 *
	 * @param Donation $donation Donation entity.
	 * @param string $donation_id Donation ID.
	 * @param int $campaign_id Campaign ID.
	 *
	 * @return array<string, int|string|bool|null> Persistence row data.
	 */
	private function map_donation_to_insert_row( Donation $donation, string $donation_id, int $campaign_id ): array {

		$created_at = $this->current_utc_timestamp();

		return [
			'id' => $donation_id,
			'version' => $donation->get_version()->get_value(),
			'campaign_id' => $campaign_id,
			'amount' => $donation->get_money()->get_amount()->get_value(),
			'currency_code' => $donation->get_money()->get_currency()->get_code(),
			'status' => $donation->get_status()->value,
			'payment_id' => $donation->get_payment_id()?->get_value(),
			'created_at' => $created_at,
			'updated_at' => null,
		];
	}

	/**
	 * Returns persistence fields for a donation update.
	 *
	 * @since 1.0.0
	 *
	 * @param Donation $donation Donation entity.
	 *
	 * @return array<string, int|string|bool|null> Persistence row data.
	 */
	private function map_donation_to_update_row( Donation $donation ): array {

		return [
			'status' => $donation->get_status()->value,
			'payment_id' => $donation->get_payment_id()?->get_value(),
			'updated_at' => $this->current_utc_timestamp(),
		];
	}

	/**
	 * Returns current UTC timestamp formatted for storage.
	 *
	 * @since 1.0.0
	 *
	 * @return string Current UTC timestamp.
	 */
	private function current_utc_timestamp(): string {

		return $this->clock->now()->format( self::DATETIME_DB_FORMAT );
	}

	/**
	 * Returns donation ID as a UUID string.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Donation ID.
	 *
	 * @return string Donation ID.
	 *
	 * @throws DonationRepositoryException Invalid donation ID.
	 */
	private function require_donation_id( EntityId $id ): string {

		try {
			return DonationId::from_entity_id( $id )->get_value();
		} catch ( InvalidDonationIdException $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException( $e->getMessage(), previous: $e );
		}
	}

	/**
	 * Returns campaign ID as an integer.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Campaign ID.
	 *
	 * @return int Campaign ID.
	 *
	 * @throws DonationRepositoryException Invalid campaign ID.
	 */
	private function require_campaign_id( EntityId $id ): int {

		try {
			return CampaignId::from_entity_id( $id )->get_value();
		} catch ( InvalidCampaignIdException $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new DonationRepositoryException( $e->getMessage(), previous: $e );
		}
	}
}
