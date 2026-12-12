<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures\WordPress;

/**
 * Provides a minimal WordPress block type for tests.
 */
final class WpBlockType {

	/**
	 * Creates a block type with registered front-end assets.
	 *
	 * @param array<string> $style_handles Front-end style handles.
	 * @param array<string> $view_script_handles Front-end script handles.
	 */
	public function __construct(
		public array $style_handles = [],
		public array $view_script_handles = [],
	) {}
}
