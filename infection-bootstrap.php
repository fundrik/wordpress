<?php

declare(strict_types=1);

use Fundrik\WordPress\Tests\Fixtures\WordPress\WpListTable;

require_once __DIR__ . '/tests/unit/bootstrap.php';

if ( ! class_exists( 'WP_List_Table', false ) ) {
	class_alias( WpListTable::class, 'WP_List_Table' );
}
