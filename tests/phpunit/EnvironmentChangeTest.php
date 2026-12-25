<?php
/**
 * A site that becomes production mid-drill stops injecting (SPEC §7, Must never 7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

/**
 * The guard is asked first.
 */
class EnvironmentChangeTest extends DrillRegistryTestCase {

	public function test_active_drill_is_not_registered_on_production() {
		$state = $this->store( 'everyone' );
		$this->registry( 'production' )->boot();
		$this->assertSame( 0, $this->drill->registered );
		// No early end is invented: the drill stays stored until its end time.
		$this->assertSame( $state['id'], get_option( 'perfdrills_state' )['id'] );
	}
}
