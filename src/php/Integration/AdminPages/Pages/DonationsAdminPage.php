<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\AdminPages\Pages;

use Fundrik\WordPress\Integration\AdminPages\AdminPageDefinitions;
use Fundrik\WordPress\Integration\AdminPages\AdminPageInterface;
use Fundrik\WordPress\Integration\AdminPages\Tables\DonationsListTable;
use Fundrik\WordPress\Integration\Services\DonationsAdminListService;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Represents the Fundrik donations admin page.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class DonationsAdminPage implements AdminPageInterface {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param DonationsAdminListService $donations_list_service Provides paginated donation rows.
	 * @param LoggerInterface $logger Writes donation list failures.
	 */
	public function __construct(
		private DonationsAdminListService $donations_list_service,
		private LoggerInterface $logger,
	) {}

	/**
	 * Registers the Fundrik donations submenu page.
	 *
	 * @since 1.0.0
	 */
	#[Override]
	public function register(): void {

		add_submenu_page(
			AdminPageDefinitions::ROOT_MENU_SLUG,
			__( 'Fundrik Donations', 'fundrik' ),
			__( 'Donations', 'fundrik' ),
			AdminPageDefinitions::CONTENT_CAPABILITY,
			AdminPageDefinitions::DONATIONS_PAGE_ID,
			$this->render( ... ),
		);
	}

	// phpcs:disable SlevomatCodingStandard.Functions.FunctionLength.FunctionLength
	/**
	 * Renders the donations list page.
	 *
	 * @since 1.0.0
	 */
	private function render(): void {

		$table = new DonationsListTable( $this->donations_list_service );

		try {
			$table->prepare_items();
		} catch ( Throwable $e ) {
			$this->logger->error(
				'Failed to load donations admin list.',
				[
					'service_class' => self::class,
					'operation' => 'prepare_items',
					'exception' => $e,
				],
			);

			echo '<div class="wrap"><h1>';
			esc_html_e( 'Fundrik Donations', 'fundrik' );
			echo '</h1>';
			wp_admin_notice( esc_html__( 'Failed to load donations.', 'fundrik' ), [ 'type' => 'error' ] );
			echo '</div>';
			return;
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Fundrik Donations', 'fundrik' ); ?></h1>
			<form method="get">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}
	// phpcs:enable
}
