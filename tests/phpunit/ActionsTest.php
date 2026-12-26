<?php
/**
 * Actions: the REST routes and the admin-post Stop form (SPEC F1, F8, §13).
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use WPDieException;

/**
 * Through the REST server.
 */
class ActionsTest extends ActionsTestCase {

	public function test_subscriber_gets_403_on_every_route() {
		$this->login( 'subscriber' );
		$calls = array(
			array( 'POST', '/start' ),
			array( 'POST', '/stop' ),
			array( 'GET', '/status' ),
			array( 'GET', '/reports' ),
			array( 'GET', '/reports/abc' ),
		);
		foreach ( $calls as $call ) {
			$this->assertSame( 403, $this->call( $call[0], $call[1], array( 'kind' => 'queries' ) )->get_status(), implode( ' ', $call ) );
		}
		$this->assertSame( array(), $this->http_requests() );
		$this->assertSame( array(), get_option( 'perfdrills_state', array() ) );
	}

	public function test_start_returns_201_fires_hook_and_stores_the_baseline() {
		$this->login( 'administrator' );
		$fired = 0;
		add_action(
			'perfdrills_drill_started',
			function () use ( &$fired ) {
				++$fired;
			}
		);

		$response = $this->call( 'POST', '/start', array( 'kind' => 'queries' ) );
		$data     = $response->get_data();

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 1, $fired );
		$this->assertSame( 'queries', $data['active']['kind'] );
		$this->assertSame( 'starter', $data['active']['scope'] );
		$this->assertTrue( $data['allowed'] );
		$entry = $this->reports->get( $data['active']['id'] );
		$this->assertIsArray( $entry['baseline'] );
		$this->assertArrayHasKey( 'reason', $entry['baseline'] );
		$this->assertCount( 3, $this->http_requests() );
	}

	public function test_second_start_is_409_and_names_the_kind_without_loopbacks() {
		$this->login( 'administrator' );
		$this->call( 'POST', '/start', array( 'kind' => 'queries' ) );
		$before = count( $this->http_requests() );

		$response = $this->call( 'POST', '/start', array( 'kind' => 'http' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertStringContainsString( 'queries', $response->get_data()['message'] );
		$this->assertCount( $before, $this->http_requests() );
	}

	public function test_minutes_16_is_400_and_15_is_accepted() {
		$this->login( 'administrator' );
		$bad = $this->call(
			'POST',
			'/start',
			array(
				'kind'    => 'queries',
				'minutes' => 16,
			)
		);
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( array(), $this->http_requests() );

		$good = $this->call(
			'POST',
			'/start',
			array(
				'kind'    => 'queries',
				'minutes' => 15,
			)
		);
		$this->assertSame( 201, $good->get_status() );
	}

	public function test_unknown_kind_and_bad_options_are_400() {
		$this->login( 'administrator' );
		$this->assertSame( 400, $this->call( 'POST', '/start', array( 'kind' => 'nope' ) )->get_status() );
		$bad = $this->call(
			'POST',
			'/start',
			array(
				'kind'    => 'queries',
				'options' => array( 'ms' => 5000 ),
			)
		);
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfdrills_bad_option', $bad->get_data()['code'] );
		$this->assertSame( array(), $this->http_requests() );
	}

	public function test_stop_ends_the_drill_and_a_second_stop_is_also_200() {
		$this->login( 'administrator' );
		$id = $this->call( 'POST', '/start', array( 'kind' => 'queries' ) )->get_data()['active']['id'];

		$stop = $this->call( 'POST', '/stop' );
		$this->assertSame( 200, $stop->get_status() );
		$this->assertNull( $stop->get_data()['active'] );
		$this->assertSame( 'stop', $this->reports->get( $id )['reason'] );

		$again = $this->call( 'POST', '/stop' );
		$this->assertSame( 200, $again->get_status() );
		$this->assertNull( $again->get_data()['active'] );
	}

	public function test_reports_list_and_single_report() {
		$this->login( 'administrator' );
		$this->assertSame( array(), $this->call( 'GET', '/reports' )->get_data() );

		$id = $this->call( 'POST', '/start', array( 'kind' => 'queries' ) )->get_data()['active']['id'];
		$this->call( 'POST', '/stop' );

		$list = $this->call( 'GET', '/reports' )->get_data();
		$this->assertSame( $id, $list[0]['id'] );
		$this->assertSame( 'stop', $list[0]['reason'] );

		$one = $this->call( 'GET', '/reports/' . $id );
		$this->assertSame( 200, $one->get_status() );
		$this->assertArrayHasKey( 'not_covered', $one->get_data() );
		$this->assertArrayHasKey( 'disclaimer', $one->get_data() );
	}

	public function test_unknown_report_is_404() {
		$this->login( 'administrator' );
		$response = $this->call( 'GET', '/reports/nothing' );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfdrills_no_report', $response->get_data()['code'] );
	}

	public function test_admin_post_stop_with_a_bad_nonce_dies_with_403() {
		$this->login( 'administrator' );
		$this->call( 'POST', '/start', array( 'kind' => 'queries' ) );
		$_POST['_wpnonce'] = 'bad';
		add_filter( 'wp_die_handler', fn() => fn( $m, $t, $args ) => throw new WPDieException( (string) ( $args['response'] ?? 0 ) ) );

		try {
			$this->actions->handle_stop_form();
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( '403', $e->getMessage() );
		}
		$this->assertNotNull( $this->call( 'GET', '/status' )->get_data()['active'] );
	}

	public function test_admin_post_stop_with_a_good_nonce_ends_the_drill() {
		$this->login( 'administrator' );
		$id                = $this->call( 'POST', '/start', array( 'kind' => 'queries' ) )->get_data()['active']['id'];
		$_POST['_wpnonce'] = wp_create_nonce( 'perfdrills_stop' );
		add_filter( 'wp_redirect', fn() => false );

		$this->actions->handle_stop_form(); // The filter above stops the redirect, so it does not exit.
		$this->assertSame( 'stop', $this->reports->get( $id )['reason'] );
	}

	public function test_cache_start_returns_201_for_an_administrator() {
		$this->login( 'administrator' );

		$response = $this->call( 'POST', '/start', array( 'kind' => 'cache' ) );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'cache', $response->get_data()['active']['kind'] );
		$this->assertSame( 'starter', $response->get_data()['active']['scope'] );
	}

	public function test_cache_start_is_403_for_a_subscriber() {
		$this->login( 'subscriber' );

		$this->assertSame( 403, $this->call( 'POST', '/start', array( 'kind' => 'cache' ) )->get_status() );
		$this->assertSame( array(), get_option( 'perfdrills_state', array() ) );
	}

	public function test_cache_mode_other_is_400_and_stores_nothing() {
		$this->login( 'administrator' );

		$response = $this->call(
			'POST',
			'/start',
			array(
				'kind'    => 'cache',
				'options' => array( 'mode' => 'other' ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfdrills_bad_option', $response->get_data()['code'] );
		$this->assertSame( array(), get_option( 'perfdrills_state', array() ) );
	}

	public function test_cache_start_while_an_http_drill_is_active_is_409() {
		$this->login( 'administrator' );
		$this->call( 'POST', '/start', array( 'kind' => 'http' ) );

		$response = $this->call( 'POST', '/start', array( 'kind' => 'cache' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertStringContainsString( 'http', $response->get_data()['message'] );
	}
}
