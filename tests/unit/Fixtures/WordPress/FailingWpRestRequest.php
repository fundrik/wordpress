<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures\WordPress;

use Override;
use RuntimeException;

/**
 * Provides a REST request that fails when a parameter is read.
 */
final class FailingWpRestRequest extends WpRestRequest {

	#[Override]
	public function get_param( string $key ): mixed {

		throw new RuntimeException( sprintf( 'Failed to read request parameter "%s".', $key ) );
	}
}
