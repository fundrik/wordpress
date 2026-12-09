<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration;

/**
 * Defines the WordPress schema types supported by Fundrik.
 *
 * @since 1.0.0
 *
 * @internal
 */
enum WpSchemaType: string {

	case String = 'string';
	case Boolean = 'boolean';
	case Integer = 'integer';
}
