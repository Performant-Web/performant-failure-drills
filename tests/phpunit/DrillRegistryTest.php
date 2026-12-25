<?php
/**
 * DrillRegistry: hooks are added only when guard, end time and scope say yes.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * The boot sequence and its cost.
 */
class DrillRegistryTest extends DrillRegistryTestCase {

	public function test_no_drill_registers_nothing_and_runs_no_queries() {
		update_option( 'perfdrills_state', array(), true );
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_starter_drill_without_cookie_registers_nothing_and_runs_no_queries() {
		$this->store( 'starter' );
		unset( $_COOKIE['perfdrills_drill'] );
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_starter_drill_with_valid_cookie_registers_once() {
		$state = $this->store( 'starter' );
		( new \Performant\FailureDrills\Scope\Scope() )->issue_cookie( $state );
		$this->registry()->boot();
		$this->assertSame( 1, $this->drill->registered );
	}

	public function test_http_drill_stored_as_starter_without_cookie_registers_nothing() {
		$this->store( 'starter' );
		unset( $_COOKIE['perfdrills_drill'] );
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
	}

	public function test_cron_drill_stored_as_starter_registers_without_cookie() {
		// Cron and loopback requests carry no cookie, so a cron drill must be site-wide whatever its stored scope (SPEC F4).
		$this->store( 'starter', 300, 'cron' );
		unset( $_COOKIE['perfdrills_drill'] );
		$this->registry()->boot();
		$this->assertSame( 1, $this->drill->registered );
	}

	public function test_cron_drill_stored_as_starter_stays_out_of_always_open_lane() {
		$this->store( 'starter', 300, 'cron' );
		unset( $_COOKIE['perfdrills_drill'] );
		$this->request( 'wp-login.php' );
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
	}

	public function test_everyone_drill_registers_once() {
		$this->store( 'everyone' );
		$this->registry()->boot();
		$this->assertSame( 1, $this->drill->registered );
	}

	public function test_always_open_lane_registers_nothing() {
		$this->store( 'everyone' );
		$this->request( 'wp-login.php' );
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
	}

	public function test_expired_drill_is_not_registered_and_ends_with_timeout() {
		$state = $this->store( 'everyone', -1 );
		$ended = array();
		add_action(
			'perfdrills_drill_ended',
			function ( $id, $reason ) use ( &$ended ) {
				$ended[] = array( $id, $reason );
			},
			10,
			2
		);
		$this->registry()->boot();
		$this->assertSame( 0, $this->drill->registered );
		$this->assertSame( array( array( $state['id'], 'timeout' ) ), $ended );
	}
}
