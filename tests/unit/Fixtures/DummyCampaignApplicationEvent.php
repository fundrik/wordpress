<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures;

use Fundrik\Core\Components\Campaigns\Application\Events\CampaignApplicationEventInterface;
use Fundrik\Core\Components\Shared\Domain\EntityId;
use Override;

/**
 * Provides an unsupported campaign application event for tests.
 */
final readonly class DummyCampaignApplicationEvent implements CampaignApplicationEventInterface {

	/**
	 * Creates the event.
	 *
	 * @param EntityId $campaign_id Campaign ID.
	 */
	public function __construct(
		private EntityId $campaign_id,
	) {}

	/**
	 * Returns the campaign ID.
	 */
	#[Override]
	public function get_campaign_id(): EntityId {

		return $this->campaign_id;
	}
}
