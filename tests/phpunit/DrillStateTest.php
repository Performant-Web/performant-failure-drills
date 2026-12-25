<?php
/**
 * DrillState: guard, cron scope, corrupt data, ending.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * Remaining DrillState rules.
 */
class DrillStateTest extends DrillStateTestCase {

	public function test_production_guard_refuses_start() {
		$result = $this->state( 'production' )->start( 'http', array(), 'starter', 5 );
		$this->assertWPError( $result );
		$this->assertSame( 'perfdrills_not_allowed', $result->get_error_code() );
		$this->assertSame( array(), get_option( 'perfdrills_state', array() ) );
	}

	public function test_cron_is_stored_with_scope_everyone() {
		$started = $this->state()->start( 'cron', array(), 'starter', 5 );
		$this->assertSame( 'everyone', $started['scope'] );
	}

	public function test_bad_kind_or_scope_is_refused() {
		$this->assertSame( 'perfdrills_bad_input', $this->state()->start( 'nope', array(), 'starter', 5 )->get_error_code() );
		$this->assertSame( 'perfdrills_bad_input', $this->state()->start( 'http', array(), 'nobody', 5 )->get_error_code() );
	}

	public function test_corrupt_option_reads_as_no_drill() {
		foreach ( array( 'junk', 42, array( 'id' => 'x' ) ) as $value ) {
			update_option( 'perfdrills_state', $value );
			$this->assertNull( $this->state()->current() );
		}
	}

	public function test_end_with_nothing_active_fires_nothing() {
		$this->state()->end( 'stop' );
		$this->assertSame( 0, did_action( 'perfdrills_drill_ended' ) );
	}

	public function test_stop_ends_the_drill_and_start_fires_hook() {
		$state = $this->state();
		$state->start( 'queries', array(), 'everyone', 5 );
		$this->assertSame( 1, did_action( 'perfdrills_drill_started' ) );
		$state->end( 'stop' );
		$this->assertNull( $state->current() );
		$this->assertSame( 1, did_action( 'perfdrills_drill_ended' ) );
	}
}
