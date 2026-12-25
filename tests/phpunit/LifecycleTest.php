<?php
/**
 * Lifecycle: activation, the events table and migrations (SPEC §9 Data, §11, §14).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Lifecycle;

/**
 * Activation creates and verifies the table, once.
 */
class LifecycleTest extends LifecycleTestCase {

	public function test_activation_creates_the_table_with_its_index() {
		global $wpdb;
		Lifecycle::activate( false );

		$this->assertTrue( Lifecycle::table_exists() );
		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'id', 'drill_id', 'recorded_at', 'path', 'kind', 'duration_ms', 'details' ), $columns );

		$index = $wpdb->get_results( 'SHOW INDEX FROM `' . Lifecycle::table() . "` WHERE Key_name = 'drill_time'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'drill_id', 'recorded_at' ), array_column( $index, 'Column_name' ) );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_activating_twice_changes_nothing() {
		global $wpdb;
		Lifecycle::activate( false );
		$create  = $wpdb->get_row( 'SHOW CREATE TABLE `' . Lifecycle::table() . '`', ARRAY_N ); // phpcs:ignore WordPress.DB
		$options = $this->our_values();

		Lifecycle::activate( false );

		$this->assertSame( $create, $wpdb->get_row( 'SHOW CREATE TABLE `' . Lifecycle::table() . '`', ARRAY_N ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $options, $this->our_values() );
	}

	public function test_state_option_is_an_autoloaded_empty_array() {
		global $wpdb;
		Lifecycle::activate( false );

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfdrills_state' ) ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'on', 'yes' ) );
		$this->assertSame( array(), get_option( 'perfdrills_state' ) );
	}

	public function test_a_missing_table_leaves_the_version_for_the_next_try() {
		add_filter( 'query', array( $this, 'block_create_table' ) );
		Lifecycle::migrate();
		$this->assertFalse( Lifecycle::table_exists() );
		$this->assertFalse( get_option( Lifecycle::VERSION_OPTION ) );

		remove_filter( 'query', array( $this, 'block_create_table' ) );
		Lifecycle::migrate();
		$this->assertTrue( Lifecycle::table_exists() );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_network_activation_creates_a_table_on_each_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite PHPUnit run).' );
		}
		$site = $this->new_site();

		Lifecycle::activate( true );

		$this->assertTrue( Lifecycle::table_exists() );
		switch_to_blog( $site );
		$this->assertTrue( Lifecycle::table_exists() );
		restore_current_blog();
		$this->delete_site( $site );
	}

	public function test_a_new_site_on_a_network_gets_its_table_and_loses_it_when_deleted() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite PHPUnit run).' );
		}
		$network = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFDRILLS_FILE ) => time() ) + (array) $network );

		$site = $this->new_site();
		switch_to_blog( $site );
		$this->assertTrue( Lifecycle::table_exists() );
		$table = Lifecycle::table();
		restore_current_blog();

		update_site_option( 'active_sitewide_plugins', $network );
		$this->delete_site( $site );
		global $wpdb;
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Fail our CREATE TABLE, as a database without the privilege would.
	 *
	 * @param string $query The query.
	 * @return string
	 */
	public function block_create_table( $query ) {
		return false !== stripos( $query, 'CREATE TABLE ' . Lifecycle::table() ) ? 'SELECT 1' : $query;
	}

	private function new_site(): int {
		return (int) self::factory()->blog->create();
	}

	/**
	 * Delete a site: core drops its tables, and ours through wpmu_drop_tables.
	 *
	 * @param int $site Site ID.
	 */
	private function delete_site( int $site ): void {
		wp_delete_site( $site );
	}

	/**
	 * Our options with their values and autoload flags.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function our_values(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		return $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", 'perfdrills%' ), ARRAY_A );
	}
}
