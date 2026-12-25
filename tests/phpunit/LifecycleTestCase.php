<?php
/**
 * Shared setup for tests that create the events table.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Lifecycle;
use WP_UnitTestCase;

/**
 * Lets CREATE and DROP TABLE make real tables, so `SHOW TABLES LIKE` (which lists no temporary
 * table) can see them, and removes what a test left behind: DDL commits, so the rollback can't.
 */
abstract class LifecycleTestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	public function tear_down() {
		$this->clean_site();
		parent::tear_down();
	}

	/**
	 * Delete the current site's perfdrills_ options, then drop its table. In that order: the DROP
	 * commits the deletes, where the rollback would otherwise bring back options an earlier DDL committed.
	 */
	protected function clean_site(): void {
		global $wpdb;
		foreach ( $this->our_options() as $name ) {
			delete_option( $name );
		}
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The current site's options with our prefix, sorted.
	 *
	 * @return string[]
	 */
	protected function our_options(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'perfdrills' ) . '%' ) );
		sort( $names );
		return $names;
	}
}
