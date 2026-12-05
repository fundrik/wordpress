<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;

return RectorConfig::configure()
	->withPaths(
		[
			__DIR__ . '/src/php',
		],
	)
	->withPhpSets()
	->withSkip(
		[
			// WordPress callback arrays keep a stable identity for hook registration and removal.
			ArrayToFirstClassCallableRector::class => [
				__DIR__ . '/src/php/Integration/HookDispatchers/Dispatchers',
				__DIR__ . '/src/php/Integration/AdminSettings/AdminSettingsGroupRegistrar.php',
				__DIR__ . '/src/php/Integration/Gateways/GatewaySettingsRegistrar.php',
			],
		],
	);
