<?php
/**
 * Baseline: three loopbacks, median server time or no baseline.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Report\Baseline;
use Performant\FailureDrills\Tests\Lab\DrillLab;

/**
 * Plays the receiving side with a pre_http_request callback.
 */
class BaselineTest extends ScopeTestCase {

	use DrillLab;

	/**
	 * Times the fake receiving side records, one per request; null records nothing.
	 *
	 * @var array<int, int|null>
	 */
	private $times = array();

	/**
	 * Status or error to answer with.
	 *
	 * @var int|\WP_Error
	 */
	private $answer = 200;

	public function set_up() {
		parent::set_up();
		$this->http_spy();
		$this->times  = array();
		$this->answer = 200;
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
				$_GET = $query;
				if ( Baseline::receive() ) {
					$time = array_shift( $this->times );
					if ( null !== $time ) {
						Baseline::record( $time );
					}
				}
				if ( is_wp_error( $this->answer ) ) {
					return $this->answer;
				}
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => $this->answer,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			PHP_INT_MAX,
			3
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		$this->lab_restore();
		parent::tear_down();
	}

	public function test_three_times_give_the_median() {
		$this->times = array( 100, 300, 200 );
		$result      = Baseline::measure();
		$this->assertSame( 'ok', $result['reason'] );
		$this->assertSame( 200, $result['median_ms'] );
	}

	public function test_answers_without_times_mean_a_page_cache() {
		$result = Baseline::measure();
		$this->assertSame( 'page_cache', $result['reason'] );
		$this->assertNull( $result['median_ms'] );
	}

	public function test_a_redirect_is_unreachable() {
		$this->answer = 302;
		$result       = Baseline::measure();
		$this->assertSame( 'unreachable', $result['reason'] );
		$this->assertNull( $result['median_ms'] );
	}

	public function test_a_wp_error_is_unreachable() {
		$this->answer = new \WP_Error( 'http_request_failed', 'no' );
		$result       = Baseline::measure();
		$this->assertSame( 'unreachable', $result['reason'] );
	}

	public function test_exactly_three_requests_to_the_home_host_with_timeout_10() {
		$this->times = array( 1, 2, 3 );
		Baseline::measure();
		$requests = $this->http_requests();
		$this->assertCount( 3, $requests );
		foreach ( $requests as $request ) {
			$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $request['url'], PHP_URL_HOST ) );
			$this->assertSame( 10, $request['args']['timeout'] );
		}
	}

	public function test_the_transient_is_gone_afterwards() {
		$this->times = array( 1, 2, 3 );
		Baseline::measure();
		$this->assertFalse( get_transient( Baseline::TRANSIENT ) );
	}

	public function test_every_reason_has_a_sentence() {
		$this->assertStringContainsString( 'page times alone', Baseline::message( 'page_cache' ) );
		$this->assertStringContainsString( 'page times alone', Baseline::message( 'unreachable' ) );
	}

	public function test_a_request_without_the_argument_runs_no_queries() {
		$_GET = array();
		$this->assertSame( 0, $this->count_queries( array( Baseline::class, 'receive' ) ) );
	}

	public function test_a_wrong_token_records_nothing() {
		set_transient(
			Baseline::TRANSIENT,
			array(
				'token' => 'right',
				'times' => array(),
			),
			60
		);
		$_GET = array( Baseline::ARGUMENT => 'wrong' );
		$this->assertFalse( Baseline::receive() );
		$this->assertSame( array(), get_transient( Baseline::TRANSIENT )['times'] );
	}
}
