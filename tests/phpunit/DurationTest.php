<?php
/**
 * DrillState: the duration (SPEC §7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * Minutes run from 1 to 15; 5 by default.
 */
class DurationTest extends DrillStateTestCase {

	public function test_accepted_and_refused_minutes() {
		foreach ( array( 1, 15 ) as $ok ) {
			$state = $this->state();
			$this->assertIsArray( $state->start( 'http', array(), 'starter', $ok ), "$ok accepted" );
			$state->end( 'stop' );
		}
		foreach ( array( 16, 0, '5x' ) as $bad ) {
			$result = $this->state()->start( 'http', array(), 'starter', $bad );
			$this->assertWPError( $result );
			$this->assertSame( 'perfdrills_duration', $result->get_error_code() );
		}
	}

	public function test_no_minutes_means_five() {
		$started = $this->state()->start( 'http', array(), 'starter' );
		$this->assertSame( 300, $started['ends_at'] - $started['started_at'] );
	}
}
