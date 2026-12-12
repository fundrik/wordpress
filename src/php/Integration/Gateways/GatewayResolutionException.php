<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways;

use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayExceptionInterface;
use RuntimeException;

/**
 * Thrown when the selected gateway cannot be resolved.
 *
 * @since 1.0.0
 *
 * @internal
 */
final class GatewayResolutionException extends RuntimeException implements DonationGatewayExceptionInterface {}
