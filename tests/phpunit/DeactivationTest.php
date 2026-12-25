<?php
/**
 * Deactivation ends the drill (SPEC §6 Must never 6, F8).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Lifecycle;

/**
 * A drill with time left ends with reason "deactivation".
 */
class DeactivationTest extends DrillStateTestCase {

	public function test_deactivation_ends_an_active_drill() {
		$state = $this->state();
		$drill = $state->start( 'http', array(), 'starter', 10 );
		$this->assertIsArray( $drill );

		$ended = array();
		add_action(
			'perfdrills_drill_ended',
			function ( $id, $reason ) use ( &$ended ) {
				$ended[] = array( $id, $reason );
			},
			10,
			2
		);

		Lifecycle::deactivate( false );

		$this->assertSame( array( array( $drill['id'], 'deactivation' ) ), $ended );
		$this->assertNull( $state->current() );
	}

	public function test_deactivation_without_a_drill_fires_nothing() {
		Lifecycle::deactivate( false );
		$this->assertSame( 0, did_action( 'perfdrills_drill_ended' ) );
	}

	public function test_network_deactivation_ends_the_drill_on_each_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite PHPUnit run).' );
		}
		$site = (int) self::factory()->blog->create();
		switch_to_blog( $site );
		$this->state()->start( 'mail', array(), 'starter', 10 );
		restore_current_blog();
		$this->state()->start( 'http', array(), 'starter', 10 );

		Lifecycle::deactivate( true );

		$this->assertNull( $this->state()->current() );
		switch_to_blog( $site );
		$this->assertNull( $this->state()->current() );
		restore_current_blog();
		$this->assertSame( 2, did_action( 'perfdrills_drill_ended' ) );
	}
}
