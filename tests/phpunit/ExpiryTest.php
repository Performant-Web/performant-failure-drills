<?php
/**
 * DrillState: expiry without cron (SPEC §7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * A drill past its end time ends on the next read.
 */
class ExpiryTest extends DrillStateTestCase {

	public function test_expired_drill_ends_once_with_timeout() {
		$state            = $this->state();
		$drill            = $state->start( 'http', array(), 'starter', 5 );
		$drill['ends_at'] = time() - 1;
		update_option( 'perfdrills_state', $drill );

		$ended = array();
		add_action(
			'perfdrills_drill_ended',
			function ( $id, $reason ) use ( &$ended ) {
				$ended[] = array( $id, $reason );
			},
			10,
			2
		);

		$this->assertNull( $state->current() );
		$this->assertNull( $state->current() );
		$this->assertSame( array(), get_option( 'perfdrills_state' ) );
		$this->assertSame( array( array( $drill['id'], 'timeout' ) ), $ended );
	}
}
