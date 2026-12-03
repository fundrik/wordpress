<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures;

use Fundrik\Core\Components\Donations\Application\Events\DonationApplicationEventInterface;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Override;

/**
 * Provides an unsupported donation application event for tests.
 */
final readonly class DummyDonationApplicationEvent implements DonationApplicationEventInterface {

	/**
	 * Creates the event.
	 *
	 * @param EntityId $donation_id Donation ID.
	 */
	public function __construct(
		private EntityId $donation_id,
	) {}

	/**
	 * Returns the donation ID.
	 */
	#[Override]
	public function get_donation_id(): EntityId {

		return $this->donation_id;
	}
}
