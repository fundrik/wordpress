<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures;

use Fundrik\Core\Components\Shared\Application\Events\ApplicationEventInterface;

/**
 * Provides an unsupported application event for tests.
 */
final class DummyApplicationEvent implements ApplicationEventInterface {}
