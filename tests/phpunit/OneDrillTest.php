<?php
/**
 * DrillState: only one drill at a time (SPEC §7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * A second start is refused.
 */
class OneDrillTest extends DrillStateTestCase {

	public function test_second_start_is_refused_and_names_the_first() {
		$state = $this->state();
		$this->assertIsArray( $state->start( 'http', array(), 'starter', 5 ) );

		$second = $state->start( 'mail', array(), 'starter', 5 );
		$this->assertWPError( $second );
		$this->assertSame( 'perfdrills_active', $second->get_error_code() );
		$this->assertStringContainsString( 'http', $second->get_error_message() );
	}
}
