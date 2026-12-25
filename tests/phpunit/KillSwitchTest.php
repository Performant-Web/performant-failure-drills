<?php
/**
 * The kill switch clears a stored drill on the next admin request (SPEC §6.6).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * PERFDRILLS_DISABLE.
 */
class KillSwitchTest extends DrillRegistryTestCase {

	public function test_admin_init_ends_the_drill_with_kill_switch() {
		$state = $this->store( 'everyone' );
		$ended = array();
		add_action(
			'perfdrills_drill_ended',
			function ( $id, $reason ) use ( &$ended ) {
				$ended[] = array( $id, $reason );
			},
			10,
			2
		);

		// Only our callback: core's admin_init hooks call out to WordPress.org.
		remove_all_actions( 'admin_init' );
		$this->registry( 'local', true )->boot();
		$this->assertSame( 0, $this->drill->registered );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.

		$this->assertSame( array( array( $state['id'], 'kill_switch' ) ), $ended );
		$this->assertSame( array(), get_option( 'perfdrills_state' ) );
		$this->assertSame( 0, $this->drill->registered );
	}

	public function test_front_end_request_reads_no_option() {
		$this->store( 'everyone' );
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		$this->registry( 'local', true )->boot();
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}
}
