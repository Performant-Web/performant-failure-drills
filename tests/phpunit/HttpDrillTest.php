<?php
/**
 * HttpDrill: fails at once, timeout, 503 and slow, with a host list.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\HttpDrill;
use Performant\FailureDrills\Tests\Lab\DrillLab;

/**
 * Drives the drill through the real WordPress HTTP API.
 */
class HttpDrillTest extends ScopeTestCase {

	use DrillLab;

	/**
	 * The drill under test.
	 *
	 * @var HttpDrill
	 */
	private $drill;

	/**
	 * Requests that reached the end of the chain unanswered.
	 *
	 * @var string[]
	 */
	private $unanswered = array();

	/**
	 * The spy filter.
	 *
	 * @var callable
	 */
	private $tail;

	public function set_up() {
		parent::set_up();
		$this->unanswered = array();
		$this->tail       = function ( $pre, $args, $url ) {
			if ( false === $pre ) {
				$this->unanswered[] = $url;
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
			return $pre;
		};
		add_filter( 'pre_http_request', $this->tail, 2000, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', $this->tail, 2000 );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	private function start( array $options ): void {
		$this->drill = new HttpDrill();
		$valid       = $this->drill->validate( $options );
		$this->assertIsArray( $valid );
		$this->drill->register( $valid );
	}

	public function test_fail_returns_a_wp_error_at_once() {
		$this->start( array( 'mode' => 'fail' ) );
		$response = wp_remote_get( 'https://example.com' );
		$this->assertWPError( $response );
		$this->assertSame( 'http_request_failed', $response->get_error_code() );
		$this->assertSame( array(), $this->unanswered );
		$this->assertSame( 'example.com', $this->drill->injections()[0]['target'] );
		$this->assertSame( 'fail', $this->drill->injections()[0]['mode'] );
	}

	public function test_server_error_answers_503_and_requests_nothing() {
		$this->start( array( 'mode' => 'server_error' ) );
		$response = wp_remote_get( 'https://example.com' );
		$this->assertSame( 503, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( array(), $this->unanswered );
	}

	public function test_slow_waits_then_lets_the_real_call_go_ahead() {
		$this->start(
			array(
				'mode'    => 'slow',
				'seconds' => 4,
			)
		);
		$response = null;
		$ms       = $this->elapsed_ms(
			function () use ( &$response ) {
				$response = wp_remote_get( 'https://example.com' );
			}
		);
		$this->assertGreaterThanOrEqual( 4000, $ms );
		$this->assertSame( array( 'https://example.com' ), $this->unanswered );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
	}

	public function test_timeout_sleeps_the_requests_own_timeout_then_errors() {
		$this->start( array( 'mode' => 'timeout' ) );
		$response = null;
		$ms       = $this->elapsed_ms(
			function () use ( &$response ) {
				$response = wp_remote_get( 'https://example.com', array( 'timeout' => 2 ) );
			}
		);
		$this->assertGreaterThanOrEqual( 2000, $ms );
		$this->assertWPError( $response );
		$this->assertFalse( $this->drill->injections()[0]['capped'] );
	}

	public function test_host_list_leaves_other_hosts_alone() {
		$this->start(
			array(
				'mode'  => 'fail',
				'hosts' => array( 'api.example.com' ),
			)
		);
		// example.org is the test suite's home host, which the drill always spares; use a host it would not.
		$this->assertNotSame( 'example.net', wp_parse_url( home_url(), PHP_URL_HOST ) );
		$this->assertNotWPError( wp_remote_get( 'https://example.net/x' ) );
		$this->assertNotWPError( wp_remote_get( 'https://sub.api.example.com/x' ) );
		$this->assertWPError( wp_remote_get( 'https://api.example.com/x' ) );
	}

	/**
	 * The own host stays untouched in every mode.
	 *
	 * @dataProvider modes
	 * @param string $mode The mode.
	 */
	public function test_the_sites_own_host_is_never_touched( string $mode ) {
		$this->start(
			array(
				'mode'    => $mode,
				'seconds' => 1,
				'hosts'   => array( wp_parse_url( home_url(), PHP_URL_HOST ), 'localhost' ),
			)
		);
		$response = null;
		$ms       = $this->elapsed_ms(
			function () use ( &$response ) {
				$response = wp_remote_post( home_url( '/wp-cron.php' ) );
			}
		);
		$this->assertNotWPError( $response );
		$this->assertLessThan( 1000, $ms, 'A loopback call was delayed by the drill.' );
		$this->assertNotWPError( wp_remote_get( 'http://localhost:8080/' ) );
		$this->assertSame( array(), $this->drill->injections() );
	}

	/**
	 * Mode names.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function modes(): array {
		return array(
			'fail'         => array( 'fail' ),
			'timeout'      => array( 'timeout' ),
			'server_error' => array( 'server_error' ),
			'slow'         => array( 'slow' ),
		);
	}

	public function test_a_value_already_short_circuited_is_left_alone() {
		$this->start( array( 'mode' => 'fail' ) );
		$mine = static function () {
			return new \WP_Error( 'other', 'other' );
		};
		add_filter( 'pre_http_request', $mine, 10 );
		$this->assertSame( 'other', wp_remote_get( 'https://example.com' )->get_error_code() );
	}

	public function test_no_message_contains_the_url() {
		$url = 'https://example.com/secret-path?token=abc123';
		foreach ( array( 'fail', 'timeout', 'server_error' ) as $mode ) {
			$this->start(
				array(
					'mode'  => $mode,
					'hosts' => array(),
				)
			);
			$response = wp_remote_get( $url, array( 'timeout' => 0 ) );
			$text     = is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_body( $response );
			$this->assertStringNotContainsString( 'secret-path', $text );
			$this->assertStringNotContainsString( 'abc123', $text );
			$this->assertStringNotContainsString( 'example.com', $text );
			remove_all_filters( 'pre_http_request' );
			add_filter( 'pre_http_request', $this->tail, 2000, 3 );
		}
	}

	public function test_validate_normalises_and_refuses() {
		$drill = new HttpDrill();
		$this->assertSame(
			array(
				'mode'    => 'fail',
				'seconds' => 3,
				'hosts'   => array( 'api.example.com' ),
			),
			$drill->validate( array( 'hosts' => array( 'HTTPS://API.Example.com:8443/path?x=1' ) ) )
		);
		foreach ( array( 'bad host', '*.example.com', 'a_b.com' ) as $bad ) {
			$error = $drill->validate( array( 'hosts' => array( $bad ) ) );
			$this->assertWPError( $error );
			$this->assertSame( 'perfdrills_bad_option', $error->get_error_code() );
			$this->assertSame( 'hosts', $error->get_error_data()['field'] );
		}
		$this->assertWPError( $drill->validate( array( 'hosts' => array_map( static fn( $i ) => "h$i.com", range( 1, 21 ) ) ) ) );
		$this->assertWPError( $drill->validate( array( 'mode' => 'nope' ) ) );
		$this->assertWPError( $drill->validate( array( 'seconds' => 21 ) ) );
		$this->assertWPError( $drill->validate( array( 'seconds' => 0 ) ) );
	}
}
