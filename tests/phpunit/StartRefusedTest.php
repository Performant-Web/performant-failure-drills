<?php
/**
 * A start on a refused site is answered with the guard's message and stores nothing (SPEC §12, REST half).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Cli\Cli;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\State\DrillState;

/**
 * Production type and the kill switch.
 */
class StartRefusedTest extends ActionsTestCase {

	/**
	 * A refused start is a 403 with the guard's message.
	 *
	 * @dataProvider refusals
	 *
	 * @param string $env  Environment type.
	 * @param bool   $kill Kill switch.
	 */
	public function test_start_is_403_with_the_guards_message( string $env, bool $kill ) {
		$this->use_environment( $env, $kill );
		$this->login( 'administrator' );

		$response = $this->call( 'POST', '/start', array( 'kind' => 'queries' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( ( new EnvironmentGuard( $env, $kill ) )->message(), $response->get_data()['message'] );
		$this->assertSame( array(), get_option( 'perfdrills_state', array() ) );
		$this->assertSame( array(), $this->http_requests() );
	}

	/**
	 * The CLI half: exit 2 with the guard's message.
	 *
	 * @dataProvider refusals
	 *
	 * @param string $env  Environment type.
	 * @param bool   $kill Kill switch.
	 */
	public function test_cli_start_is_exit_2_with_the_guards_message( string $env, bool $kill ) {
		$this->use_environment( $env, $kill );
		$guard = new EnvironmentGuard( $env, $kill );
		$cli   = new Cli( $guard, new DrillState( $guard ), $this->reports, $this->actions );

		$result = $cli->run_start( 'queries', array() );

		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( $guard->message() ), $result['lines'] );
		$this->assertFalse( get_option( 'perfdrills_state' ) );
		$this->assertSame( array(), $this->http_requests() );
	}

	/**
	 * Cases.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function refusals(): array {
		return array(
			'production'  => array( 'production', false ),
			'kill switch' => array( 'local', true ),
		);
	}
}
