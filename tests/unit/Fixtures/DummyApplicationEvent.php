<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures;

use Fundrik\Core\Components\Shared\Application\Events\ApplicationEventInterface;

/**
 * Provides an unsupported application event for tests.
 */
// phpcs:ignore SlevomatCodingStandard.Classes.EmptyLinesAroundClassBraces.MultipleEmptyLinesAfterOpeningBrace, SlevomatCodingStandard.Classes.EmptyLinesAroundClassBraces.IncorrectEmptyLinesBeforeClosingBrace
final class DummyApplicationEvent implements ApplicationEventInterface {}
