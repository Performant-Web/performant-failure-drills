<?php
/**
 * QueryDrill: each database query of an affected request waits a chosen time, capped per request.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\QueryDrill;
use WP_UnitTestCase;

/**
 * Times real queries through $wpdb with the drill's query filter added.
 */
class QueryDrillTest extends WP_UnitTestCase {

	/**
	 * The drill under test.
	 *
	 * @var QueryDrill|null
	 */
	private $drill;

	public function tear_down() {
		remove_all_filters( 'query' );
		parent::tear_down();
	}

	/**
	 * Validate and register the drill, as the registry does for an affected request.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 */
	private function start( array $options ): void {
		$this->drill = new QueryDrill();
		$valid       = $this->drill->validate( $options );
		$this->assertIsArray( $valid );
		$this->drill->register( $valid );
	}

	/**
	 * Run $count trivial queries and return the seconds they took.
	 *
	 * @param int $count Number of queries.
	 */
	private function time_queries( int $count ): float {
		global $wpdb;

		$start = microtime( true );
		for ( $i = 0; $i < $count; $i++ ) {
			$wpdb->query( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Timing the query itself; no cache is wanted.
		}
		return microtime( true ) - $start;
	}

	public function test_each_query_waits_the_chosen_delay() {
		$without = $this->time_queries( 20 );

		$this->start( array( 'ms' => 100 ) );
		$with = $this->time_queries( 20 );

		$this->assertGreaterThanOrEqual( 2.0, $with - $without );
		$injections = $this->drill->injections();
		$this->assertCount( 1, $injections );
		$this->assertSame( 'queries', $injections[0]['kind'] );
		$this->assertSame( 'delay', $injections[0]['mode'] );
		$this->assertGreaterThanOrEqual( 2000, $injections[0]['ms'] );
		$this->assertFalse( $injections[0]['capped'] );
	}

	public function test_total_added_per_request_is_capped_at_ten_seconds() {
		$this->start( array( 'ms' => 1000 ) );

		$elapsed = $this->time_queries( 12 );

		$this->assertLessThan( 10.5, $elapsed );
		$injections = $this->drill->injections();
		$this->assertCount( 1, $injections );
		$this->assertSame( 10000, $injections[0]['ms'] );
		$this->assertTrue( $injections[0]['capped'] );
	}

	public function test_our_own_queries_are_not_delayed() {
		// Load alloptions before the drill starts, so its autoload query is not the one being timed.
		get_option( 'blogname' );
		$this->start( array( 'ms' => 1000 ) );

		// Clear only this option's cache, so the one query left is the option's own read.
		wp_cache_delete( 'perfdrills_state', 'options' );
		get_option( 'perfdrills_state' );

		// The table is not created in unit tests, so its error is expected; only the delay matters here.
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( "SELECT COUNT(*) FROM {$wpdb->prefix}perfdrills_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The query under test: our own table must not be delayed.
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( array(), $this->drill->injections() );
	}

	public function test_default_delay_is_100_ms_and_bad_values_are_refused() {
		$drill = new QueryDrill();

		$valid = $drill->validate( array() );
		$this->assertSame( 100, $valid['ms'] );

		$this->assertWPError( $drill->validate( array( 'ms' => 0 ) ) );
		$this->assertWPError( $drill->validate( array( 'ms' => 1001 ) ) );
		$this->assertWPError( $drill->validate( array( 'ms' => 'fast' ) ) );
	}
}
