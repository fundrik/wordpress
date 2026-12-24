<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Components\Campaigns\Domain;

use Fundrik\Core\Components\Shared\Domain\EntityId;
use Fundrik\Core\Components\Shared\Domain\Exceptions\InvalidEntityIdException;
use Fundrik\WordPress\Components\Campaigns\Domain\Exceptions\InvalidCampaignIdException;

/**
 * Represents a campaign ID.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class CampaignId {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $entity_id Wrapped campaign EntityId.
	 */
	private function __construct(
		private EntityId $entity_id,
	) {}

	/**
	 * Creates a campaign ID from EntityId.
	 *
	 * @since 1.0.0
	 *
	 * @param EntityId $id Campaign EntityId.
	 *
	 * @return self Campaign ID.
	 *
	 * @throws InvalidCampaignIdException When the EntityId cannot be represented as a positive integer.
	 */
	public static function from_entity_id( EntityId $id ): self {

		try {
			$id->get_as_int();

			return new self( $id );
		} catch ( InvalidEntityIdException $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new InvalidCampaignIdException(
				sprintf(
					'Campaign ID must be a positive integer. Given: %s.',
					(string) $id->get_value(),
				),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Creates a campaign ID from raw value.
	 *
	 * @since 1.0.0
	 *
	 * @param int $value Raw campaign ID value.
	 *
	 * @return self Campaign ID.
	 *
	 * @throws InvalidCampaignIdException When the value cannot be represented as a positive integer.
	 */
	public static function from_value( int $value ): self {

		try {
			return self::from_entity_id( EntityId::create( $value ) );
		} catch ( InvalidEntityIdException $e ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new InvalidCampaignIdException(
				sprintf(
					'Campaign ID must be a positive integer. Given: %s.',
					(string) $value,
				),
				previous: $e,
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Creates a campaign ID from an EntityId value.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $value EntityId value.
	 *
	 * @return self Campaign ID.
	 *
	 * @throws InvalidCampaignIdException When the value cannot be represented as a positive integer.
	 */
	public static function from_entity_id_value( int|string $value ): self {

		if ( ! is_int( $value ) ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Diagnostic; output handled at plugin boundary.
			throw new InvalidCampaignIdException(
				sprintf(
					'Campaign ID must be a positive integer. Given: %s.',
					$value,
				),
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return self::from_value( $value );
	}

	/**
	 * Returns the campaign ID value.
	 *
	 * @since 1.0.0
	 *
	 * @return int Campaign ID.
	 *
	 * @phpstan-return positive-int
	 */
	public function get_value(): int {

		// TODO: Remove this ignore when fundrik/core declares a positive-int return from EntityId::get_as_int().

		// @phpstan-ignore return.type (fundrik/core v1.0.0 declares EntityId::get_as_int() as int.)
		return $this->entity_id->get_as_int();
	}

	/**
	 * Returns the campaign ID as EntityId.
	 *
	 * @since 1.0.0
	 *
	 * @return EntityId Campaign EntityId.
	 */
	public function to_entity_id(): EntityId {

		return $this->entity_id;
	}
}
