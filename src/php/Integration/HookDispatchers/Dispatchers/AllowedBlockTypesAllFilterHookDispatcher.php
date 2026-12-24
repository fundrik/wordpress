<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\HookDispatchers\Dispatchers;

use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherInterface;
use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherLogger;
use Fundrik\WordPress\Integration\HookDispatchers\InvalidHookDispatcherArgumentException;
use Override;
use Throwable;
use WP_Block_Editor_Context;

/**
 * Dispatches the WordPress 'allowed_block_types_all' filter to attached listeners.
 *
 * Validates the filter input before dispatching it to listeners.
 *
 * @since 1.0.0
 *
 * @internal
 */
final class AllowedBlockTypesAllFilterHookDispatcher implements HookDispatcherInterface {

	private const string HOOK_NAME = 'allowed_block_types_all';

	/**
	 * The list of attached hook listeners.
	 *
	 * @var list<callable>
	 */
	private array $listeners = [];

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param HookDispatcherLogger $logger Writes structured log entries for this hook.
	 */
	public function __construct(
		private readonly HookDispatcherLogger $logger,
	) {

		$this->logger->set_hook_name( self::HOOK_NAME );
		$this->logger->set_hook_dispatcher_class( self::class );
	}

	/**
	 * Attaches the given listener to the hook.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $listener Handles the hook dispatch.
	 */
	#[Override]
	public function attach( callable $listener ): void {

		$this->listeners[] = $listener;
	}

	/**
	 * Registers the WordPress filter callback.
	 *
	 * @since 1.0.0
	 */
	#[Override]
	public function register(): void {

		add_filter( self::HOOK_NAME, [ $this, 'dispatch' ], 10, 2 );
	}

	/**
	 * Dispatches the WordPress filter to attached listeners.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $allowed The list of allowed block type slugs, or a boolean to allow or disallow all.
	 * @param mixed $editor_context The current block editor context.
	 *
	 * @return mixed The modified list of allowed blocks or the original value if validation fails.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	public function dispatch( mixed $allowed, mixed $editor_context ): mixed {

		try {

			$valid_allowed = $this->validate_allowed( $allowed );
			$valid_context = $this->validate_editor_context( $editor_context );

			$result = $this->dispatch_to_listeners( $valid_allowed, $valid_context );

		} catch ( InvalidHookDispatcherArgumentException $e ) {

			$this->logger->log_invalid_input( $e );
			fundrik_set_failure_message( $e->getMessage() );
			return $allowed;

		} catch ( Throwable $e ) {

			// Listener exceptions must be logged in listener/BootUnit to avoid duplicate logs here.
			fundrik_set_failure_message( $e->getMessage() );
			return $allowed;
		}

		return $result;
	}

	/**
	 * Dispatches the validated hook arguments to attached listeners.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string>|bool $allowed The validated and normalized allowed block types.
	 * @param WP_Block_Editor_Context $editor_context The validated editor context.
	 *
	 * @return array<string>|bool The value returned after listeners.
	 */
	private function dispatch_to_listeners( array|bool $allowed, WP_Block_Editor_Context $editor_context ): array|bool {

		$result = $allowed;

		foreach ( $this->listeners as $listener ) {

			$result = $listener( $result, $editor_context );

			$result = $this->validate_allowed( $result );
		}

		return $result;
	}

	/**
	 * Validates and normalizes the 'allowed' argument.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $allowed The original value passed by WordPress.
	 *
	 * @return array<string>|bool The validated and normalized allowed block types.
	 *
	 * @throws InvalidHookDispatcherArgumentException When the value is not an array of strings or a boolean.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	private function validate_allowed( mixed $allowed ): array|bool {

		if ( is_array( $allowed ) ) {
			return $this->validate_allowed_types( $allowed );
		}

		if ( $allowed !== true && $allowed !== false ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Dispatcher catches and logs.
			throw InvalidHookDispatcherArgumentException::create( argument: 'allowed', hook: self::HOOK_NAME );
		}

		return $allowed;
	}

	/**
	 * Validates the allowed block type slugs.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $allowed The allowed block types.
	 *
	 * @return array<string> The validated allowed block types.
	 *
	 * @throws InvalidHookDispatcherArgumentException When a value is not a string.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	private function validate_allowed_types( array $allowed ): array {

		foreach ( $allowed as $allowed_type ) {

			if ( ! is_string( $allowed_type ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Dispatcher catches and logs.
				throw InvalidHookDispatcherArgumentException::create( argument: 'allowed', hook: self::HOOK_NAME );
			}
		}

		return $allowed;
	}

	/**
	 * Validates the 'editor_context' argument.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $editor_context The context passed by WordPress.
	 *
	 * @return WP_Block_Editor_Context The validated context.
	 *
	 * @throws InvalidHookDispatcherArgumentException When the value is not a WP_Block_Editor_Context instance.
	 *
	 * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
	 */
	private function validate_editor_context( mixed $editor_context ): WP_Block_Editor_Context {

		if ( ! $editor_context instanceof WP_Block_Editor_Context ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Dispatcher catches and logs.
			throw InvalidHookDispatcherArgumentException::create( argument: 'editor_context', hook: self::HOOK_NAME );
		}

		return $editor_context;
	}
}
