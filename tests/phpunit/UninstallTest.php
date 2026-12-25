<?php
/**
 * Uninstall removes everything, or keeps the reports when asked (SPEC §9 Data, §14).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Lifecycle;

/**
 * Runs the uninstall routine uninstall.php calls.
 */
class UninstallTest extends LifecycleTestCase {

	public function test_uninstall_leaves_no_option_transient_or_table() {
		$this->fill( false );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( get_transient( 'perfdrills_baseline' ) );
		$this->assertFalse( Lifecycle::table_exists() );
	}

	public function test_keep_my_reports_keeps_only_the_four_items() {
		$this->fill( true );

		Lifecycle::uninstall();

		$this->assertSame( array( 'perfdrills_db_version', 'perfdrills_keep', 'perfdrills_reports' ), $this->our_options() );
		$this->assertTrue( Lifecycle::table_exists() );
		$this->assertFalse( get_transient( 'perfdrills_baseline' ) );
	}

	public function test_uninstall_cleans_every_site_of_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite PHPUnit run).' );
		}
		$site = (int) self::factory()->blog->create();
		Lifecycle::activate( true );
		switch_to_blog( $site );
		$this->fill( false );
		restore_current_blog();
		set_site_transient( 'perfdrills_network', 1, 60 );

		Lifecycle::uninstall();

		switch_to_blog( $site );
		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( Lifecycle::table_exists() );
		restore_current_blog();
		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( get_site_transient( 'perfdrills_network' ) );
		wp_delete_site( $site );
	}

	/**
	 * Everything the plugin stores, on the current site.
	 *
	 * @param bool $keep Whether "Keep my reports" is ticked.
	 */
	private function fill( bool $keep ): void {
		Lifecycle::activate( false );
		update_option( 'perfdrills_secret', 'secret', false );
		update_option( 'perfdrills_reports', array( array( 'id' => 'abc' ) ), false );
		update_option( 'perfdrills_keep', $keep, false );
		update_option( 'perfdrills_state', array( 'id' => 'x' ) );
		set_transient( 'perfdrills_baseline', 'token', 60 );
	}
}
