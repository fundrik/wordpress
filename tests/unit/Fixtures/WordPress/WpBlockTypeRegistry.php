<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Fixtures\WordPress;

/**
 * Provides an in-memory WordPress block type registry for tests.
 */
final class WpBlockTypeRegistry {

	private static ?self $instance = null;

	/**
	 * Creates the registry.
	 *
	 * @param array<string, object> $registered Registered block types.
	 */
	public function __construct(
		private array $registered = [],
	) {}

	/**
	 * Returns the global registry instance.
	 */
	public static function get_instance(): self {

		return self::$instance ??= new self();
	}

	/**
	 * Replaces the global registry instance.
	 */
	public static function set_instance( self $instance ): void {

		self::$instance = $instance;
	}

	/**
	 * Clears the global registry instance.
	 */
	public static function reset_instance(): void {

		self::$instance = null;
	}

	/**
	 * Returns all registered block types.
	 *
	 * @return array<string, object> Registered block types.
	 */
	public function get_all_registered(): array {

		return $this->registered;
	}

	/**
	 * Returns a registered block type by name.
	 *
	 * @param string $name Block type name.
	 *
	 * @return object|null Registered block type, null otherwise.
	 */
	public function get_registered( string $name ): ?object {

		return $this->registered[ $name ] ?? null;
	}
}
