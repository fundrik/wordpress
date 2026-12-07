<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures;

use Fundrik\WordPress\Infrastructure\Logger;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Provides a logger with custom context validation for tests.
 */
final class TestLoggerWithCustomValidation extends Logger {

	public function __construct( LoggerInterface $logger ) {

		parent::__construct( $logger, 'tests', 'infrastructure' );
	}

	#[Override]
	protected function assert_context_is_set(): void {

		$this->assert_service_class_is_set( 'Custom logger class must be set before logging. Given: unset.' );
	}
}
