<?php

// phpcs:disable SlevomatCodingStandard.Commenting.ForbiddenAnnotations.AnnotationForbidden, SlevomatCodingStandard.Commenting.DocCommentSpacing.IncorrectLinesCountBetweenDifferentAnnotationsTypes
/**
 * The Fundrik plugin entry point.
 *
 * @author Denis Yanchevskiy
 * @copyright 2025
 * @license GPLv3+
 *
 * @since 1.0.0
 *
 * Plugin Name: Fundrik
 * Plugin URI: https://github.com/Fundrik/wordpress
 * Description: Fundraising solution for WordPress
 * Version: 1.0.0
 * Requires at least: 6.8
 * Requires PHP: 8.3
 * Author: Denis Yanchevskiy
 * Author URI: https://denisco.pro
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: fundrik
 */
// phpcs:enable


declare(strict_types=1);

use Fundrik\WordPress\Integration\PostTypes\Configs\CampaignPostTypeConfig;
use Fundrik\WordPress\Kernel\Container\ContainerBindingsRegistrar;
use Fundrik\WordPress\Kernel\Container\ContainerBindingsRegistry;
use Fundrik\WordPress\Kernel\Container\ContainerFactory;
use Fundrik\WordPress\Kernel\Container\RuntimeContainer;
use Fundrik\WordPress\Kernel\Plugin;

defined( 'ABSPATH' ) || die;

define( 'FUNDRIK_URL', plugin_dir_url( __FILE__ ) );
define( 'FUNDRIK_PATH', plugin_dir_path( __FILE__ ) );
define( 'FUNDRIK_BASENAME', plugin_basename( __FILE__ ) );
define( 'FUNDRIK_VERSION', '1.0.0' );

require_once FUNDRIK_PATH . 'vendor/autoload.php';
require_once FUNDRIK_PATH . 'src/php/Integration/Functions/CampaignFunctions.php';
require_once FUNDRIK_PATH . 'src/php/Integration/Functions/CampaignSummaryFunctions.php';
require_once FUNDRIK_PATH . 'src/php/Integration/Functions/DonationFormFunctions.php';

// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
/**
 * Initializes the Fundrik plugin.
 *
 * @since 1.0.0
 *
 * @internal
 */
function fundrik_init(): void {

	RuntimeContainer::reset();

	try {
		$container = ( new ContainerFactory() )->create();

		$registrar = new ContainerBindingsRegistrar( new ContainerBindingsRegistry() );
		$registrar->register_bindings_into_container( $container );

		$container->make( Plugin::class )->run();
		RuntimeContainer::set( $container );
	} catch ( Throwable $e ) {

		fundrik_set_failure_message( $e->getMessage() );

		if ( fundrik_is_debug_enabled() ) {

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log(
				sprintf(
					'Fundrik initialization failed: %s in %s:%d',
					$e->getMessage(),
					$e->getFile(),
					$e->getLine(),
				),
			);
		}

		return;
	}
}
// phpcs:enable

add_action( 'plugins_loaded', fundrik_init( ... ) );

/**
 * Schedules rewrite rules to be refreshed after activation.
 *
 * @since 1.0.0
 *
 * @internal
 */
function fundrik_activate(): void {

	update_option( 'fundrik_rewrite_rules_flush_pending', '1', false );
}

register_activation_hook( __FILE__, fundrik_activate( ... ) );

/**
 * Refreshes rewrite rules once after activation.
 *
 * @since 1.0.0
 *
 * @internal
 */
function fundrik_flush_rewrite_rules(): void {

	if ( get_option( 'fundrik_rewrite_rules_flush_pending' ) !== '1' ) {
		return;
	}

	if ( ! post_type_exists( CampaignPostTypeConfig::ID ) ) {
		return;
	}

	flush_rewrite_rules();
	delete_option( 'fundrik_rewrite_rules_flush_pending' );
}

add_action( 'init', fundrik_flush_rewrite_rules( ... ), PHP_INT_MAX );

/**
 * Renders an admin notice when the plugin failed during the current request.
 *
 * @since 1.0.0
 *
 * @internal
 */
function fundrik_render_failure_notice(): void {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
	$message = $GLOBALS['fundrik_failure_message'] ?? null;

	if ( empty( $message ) ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html( 'Fundrik is disabled because it failed to run.' );

	if ( fundrik_is_debug_enabled() ) {
		echo '<br><code>';
		echo esc_html( (string) $message );
		echo '</code>';
	}

	echo '</p></div>';
}

add_action( 'admin_notices', fundrik_render_failure_notice( ... ) );

/**
 * Checks whether WordPress debug mode is enabled.
 *
 * @since 1.0.0
 *
 * @internal
 */
function fundrik_is_debug_enabled(): bool {

	return defined( 'WP_DEBUG' ) && WP_DEBUG;
}

/**
 * Stores the failure message for the current request.
 *
 * @since 1.0.0
 *
 * @param string $message The message describing the failure.
 *
 * @internal
 */
function fundrik_set_failure_message( string $message ): void {

	// phpcs:ignore SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
	$GLOBALS['fundrik_failure_message'] = $message;
}
