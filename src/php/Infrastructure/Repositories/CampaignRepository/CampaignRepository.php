<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Infrastructure\Repositories\CampaignRepository;

use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRepository\CampaignRepositoryPort;
use Fundrik\Core\Components\Campaigns\Domain\Campaign;
use Fundrik\Core\Components\Campaigns\Domain\CampaignFactory;
use Fundrik\Core\Components\Campaigns\Domain\Exceptions\CampaignFactoryException;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\EntityVersion;
use Fundrik\Toolbox\ArrayExtractionException;
use Fundrik\Toolbox\ArrayExtractor;
use Fundrik\WordPress\Components\Campaigns\Domain\CampaignId;
use Fundrik\WordPress\Components\Campaigns\Domain\Exceptions\InvalidCampaignIdException;
use Fundrik\WordPress\Infrastructure\Clock\ClockInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabaseDuplicateKeyExceptionInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabaseExceptionInterface;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabasePort;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabaseRowNotFoundExceptionInterface;
use Override;

/**
 * Persists and retrieves campaigns in the storage.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class CampaignRepository implements CampaignRepositoryPort {

	private const string TABLE_NAME = 'fundrik_campaigns';
	private const string DATETIME_DB_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param DatabasePort $db Executes database queries.
	 * @param CampaignFactory $campaign_factory Builds Campaign entities from persistence values.
	 * @param ClockInterface $clock Provides current UTC time.
	 */
	public function __construct(
		private DatabasePort $db,
		private CampaignFactory $campaign_factory,
		private ClockInterface $clock,
	) {}

	/**
	 * Retrieves a campaign by its ID.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Campaign ID.
	 *
	 * @return Campaign|null Campaign if found, null otherwise.
	 *
	 * @throws CampaignRepositoryException Campaign lookup failure.
	 */
	#[Override]
	public function find_by_id( EntityId $id ): ?Campaign {

		$id_int = $this->require_campaign_id( $id );

		try {
			$row = $this->db->get_by_id( self::TABLE_NAME, $id_int );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to fetch campaign "%d".', $id_int ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $row === null ) {
			return null;
		}

		return $this->map_row_to_campaign( $row );
	}

	/**
	 * Returns whether a campaign exists in storage by its ID.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Campaign ID.
	 *
	 * @return bool True if the campaign exists.
	 *
	 * @throws CampaignRepositoryException Campaign existence check failure.
	 */
	#[Override]
	public function exists_by_id( EntityId $id ): bool {

		$id_int = $this->require_campaign_id( $id );

		try {
			return $this->db->exists_by_id( self::TABLE_NAME, $id_int );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to check campaign "%d" existence.', $id_int ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Inserts a new campaign into storage.
	 *
	 * @since 1.0.0
	 *
	 * @param Campaign $campaign Campaign entity.
	 *
	 * @return Campaign Persisted campaign snapshot.
	 *
	 * @throws CampaignAlreadyExistsException Duplicate campaign ID.
	 * @throws CampaignRepositoryException Campaign insert failure.
	 */
	#[Override]
	public function insert( Campaign $campaign ): Campaign {

		$campaign_entity_id = $campaign->get_id();
		$campaign_id_int = $this->require_campaign_id( $campaign_entity_id );
		$version = $campaign->get_version();

		if ( ! $version->equals( EntityVersion::initial() ) ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf(
					'Cannot insert campaign "%d": version must be initial. Given: %d.',
					$campaign_id_int,
					$version->get_value(),
				),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		try {
			$this->db->insert( self::TABLE_NAME, $this->map_campaign_to_insert_row( $campaign, $campaign_id_int ) );
		} catch ( DatabaseDuplicateKeyExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignAlreadyExistsException( $campaign_id_int, $e );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to insert campaign "%d".', $campaign_id_int ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$persisted = $this->find_by_id( $campaign_entity_id );

		if ( $persisted !== null ) {
			return $persisted;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
		throw new CampaignRepositoryException(
			sprintf(
				'Campaign "%d" was inserted, but fetching persisted snapshot failed.',
				$campaign_id_int,
			),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	// phpcs:enable

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Updates an existing campaign in storage.
	 *
	 * @since 1.0.0
	 *
	 * @param Campaign $campaign Campaign entity.
	 *
	 * @return Campaign Persisted campaign snapshot.
	 *
	 * @throws CampaignNotFoundException Campaign not found.
	 * @throws CampaignRepositoryException Campaign update failure.
	 */
	#[Override]
	public function update( Campaign $campaign ): Campaign {

		$campaign_entity_id = $campaign->get_id();
		$campaign_id_int = $this->require_campaign_id( $campaign_entity_id );

		$expected_version = $campaign->get_version();
		$new_version = $expected_version->next();

		$data = $this->map_campaign_to_update_row( $campaign );
		$data['version'] = $new_version->get_value();

		try {
			$affected = $this->db->update(
				self::TABLE_NAME,
				$data,
				[
					'id' => $campaign_id_int,
					'version' => $expected_version->get_value(),
				],
			);
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to update campaign "%d".', $campaign_id_int ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $affected === 0 ) {

			if ( ! $this->exists_by_id( $campaign_entity_id ) ) {
				// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
				throw new CampaignNotFoundException( $campaign_id_int, 'update' );
				// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Cannot update campaign "%d": version mismatch.', $campaign_id_int ),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$persisted = $this->find_by_id( $campaign_entity_id );

		if ( $persisted !== null ) {
			return $persisted;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
		throw new CampaignRepositoryException(
			sprintf(
				'Campaign "%d" was updated, but fetching persisted snapshot failed.',
				$campaign_id_int,
			),
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	// phpcs:enable

	/**
	 * Removes a campaign from storage by its ID.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Campaign ID.
	 *
	 * @throws CampaignNotFoundException Campaign not found.
	 * @throws CampaignRepositoryException Campaign deletion failure.
	 */
	#[Override]
	public function delete( EntityId $id ): void {

		$id_int = $this->require_campaign_id( $id );

		try {
			$this->db->delete( self::TABLE_NAME, $id_int );
		} catch ( DatabaseRowNotFoundExceptionInterface $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignNotFoundException( $id_int, 'delete', $e );
		} catch ( DatabaseExceptionInterface $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to delete campaign "%d".', $id_int ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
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
	 * @throws CampaignRepositoryException Invalid campaign ID.
	 */
	private function require_campaign_id( EntityId $id ): int {

		try {
			return CampaignId::from_entity_id( $id )->get_value();
		} catch ( InvalidCampaignIdException $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException( $e->getMessage(), previous: $e );
		}
	}

	/**
	 * Builds a Campaign entity from a persistence row.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $row Persistence row.
	 *
	 * @return Campaign Mapped campaign entity.
	 *
	 * @throws CampaignRepositoryException Campaign row mapping failure.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	private function map_row_to_campaign( array $row ): Campaign {

		try {
			return $this->campaign_factory->create_from_primitives(
				id: ArrayExtractor::extract_int_required( $row, 'id' ),
				version: ArrayExtractor::extract_int_required( $row, 'version' ),
				title: ArrayExtractor::extract_string_required( $row, 'title' ),
				accepts_donations: ArrayExtractor::extract_bool_required( $row, 'accepts_donations' ),
				currency_code: ArrayExtractor::extract_string_required( $row, 'currency_code' ),
				target_amount: ArrayExtractor::extract_int_nullable_required( $row, 'target_amount' ),
			);
		} catch ( CampaignFactoryException | ArrayExtractionException $e ) {

			$id = $row['id'] ?? null;
			$id_for_error = is_int( $id ) || is_string( $id ) ? $id : '<unavailable>';

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new CampaignRepositoryException(
				sprintf( 'Failed to map campaign row "%s".', $id_for_error ),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Converts a new Campaign entity into a persistence row.
	 *
	 * @since 1.0.0
	 *
	 * @param Campaign $campaign Campaign entity.
	 * @param int $campaign_id Campaign ID.
	 *
	 * @return array<string, int|string|bool|null> Persistence row data.
	 */
	private function map_campaign_to_insert_row( Campaign $campaign, int $campaign_id ): array {

		$created_at = $this->current_utc_timestamp();
		$target = $campaign->get_target();
		$target_amount = $target->get_amount();

		return [
			'id' => $campaign_id,
			'version' => $campaign->get_version()->get_value(),
			'title' => $campaign->get_title(),
			'accepts_donations' => $campaign->accepts_donations(),
			'currency_code' => $target->get_currency()->get_code(),
			'target_amount' => $target_amount?->get_value(),
			'collected_amount' => 0,
			'donations_count' => 0,
			'created_at' => $created_at,
			'updated_at' => null,
		];
	}

	/**
	 * Returns persistence fields for a campaign update.
	 *
	 * @since 1.0.0
	 *
	 * @param Campaign $campaign Campaign entity.
	 *
	 * @return array<string, int|string|bool|null> Persistence row data.
	 */
	private function map_campaign_to_update_row( Campaign $campaign ): array {

		$target_amount = $campaign->get_target()->get_amount();

		return [
			'title' => $campaign->get_title(),
			'accepts_donations' => $campaign->accepts_donations(),
			'target_amount' => $target_amount?->get_value(),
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
}
