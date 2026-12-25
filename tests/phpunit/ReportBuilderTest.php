<?php
/**
 * ReportBuilder: a report for every ended drill, the last 10 kept (SPEC F6, §9 Data).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Report\ReportBuilder;

/**
 * Rows go straight into the events table.
 */
class ReportBuilderTest extends DrillStateTestCase {

	/**
	 * The builder under test.
	 *
	 * @var ReportBuilder
	 */
	private $builder;

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate();
		delete_option( ReportBuilder::OPTION );
		// The plugin booted its own builder on a local site; only this one should answer.
		remove_all_actions( 'perfdrills_drill_started' );
		remove_all_actions( 'perfdrills_drill_ended' );
		$this->builder = new ReportBuilder();
		$this->builder->boot();
	}

	private function row( string $id, int $ms, array $details = array() ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test rows.
		$wpdb->insert(
			Lifecycle::table(),
			array(
				'drill_id'    => $id,
				'recorded_at' => gmdate( 'Y-m-d H:i:s' ),
				'path'        => '/',
				'kind'        => 'http',
				'duration_ms' => $ms,
				'details'     => wp_json_encode( $details ),
			)
		);
	}

	private function count_rows( string $id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test read.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE drill_id = %s', Lifecycle::table(), $id ) );
	}

	public function test_a_stopped_drill_gives_one_merged_entry() {
		$state = $this->state();
		$drill = $state->start( 'http', array( 'mode' => 'fail' ), 'everyone', 5, 3 );
		$id    = $drill['id'];
		$error = array(
			'type'    => E_WARNING,
			'message' => 'm',
			'file'    => 'f.php',
			'line'    => 4,
			'count'   => 2,
		);
		$other = array(
			'type'    => E_NOTICE,
			'message' => 'x',
			'file'    => 'g.php',
			'line'    => 1,
			'count'   => 5,
		);
		$inj   = array(
			'kind'   => 'http',
			'mode'   => 'fail',
			'target' => 'a.com',
			'ms'     => 10,
			'capped' => false,
		);
		$this->row(
			$id,
			100,
			array(
				'errors'     => array( $error ),
				'calls'      => array(
					array(
						'host' => 'a.com',
						'ms'   => 1500,
						'code' => '200',
					),
				),
				'injections' => array( $inj ),
			)
		);
		$this->row(
			$id,
			300,
			array(
				'errors'     => array( $error, $other ),
				'calls'      => array(
					array(
						'host' => 'a.com',
						'ms'   => 20,
						'code' => 'http_request_failed',
					),
				),
				'injections' => array( array_merge( $inj, array( 'capped' => true ) ) ),
			)
		);
		$this->row( $id, 200 );
		$state->end( 'stop' );

		$entries = $this->builder->all();
		$this->assertCount( 1, $entries );
		$e = $entries[0];
		$this->assertSame( 'stop', $e['reason'] );
		$this->assertSame( 3, $e['starter'] );
		$s = $e['summary'];
		$this->assertSame( 3, $s['requests'] );
		$this->assertSame( 5, $s['errors'][0]['count'] );
		$this->assertSame( 4, $s['errors'][1]['count'] );
		$this->assertSame(
			array(
				'host'       => 'a.com',
				'count'      => 2,
				'errored'    => 1,
				'slowest_ms' => 1500,
			),
			$s['calls'][0]
		);
		$this->assertSame( 2, $s['injected'][0]['count'] );
		$this->assertSame( 20, $s['injected'][0]['total_ms'] );
		$this->assertSame( 1, $s['injected'][0]['capped'] );
		$this->assertSame(
			array(
				'median'  => 200,
				'slowest' => 300,
			),
			$s['page_ms']
		);
		$this->assertSame( $e, $this->builder->get( $id ) );
	}

	public function test_no_rows_means_no_requests() {
		$state = $this->state();
		$state->start( 'mail', array(), 'starter', 5 );
		$state->end( 'timeout' );
		$s = $this->builder->all()[0]['summary'];
		$this->assertSame( 0, $s['requests'] );
		$this->assertNull( $s['page_ms']['median'] );
	}

	public function test_over_cap_is_read_and_cleared() {
		$state = $this->state();
		$drill = $state->start( 'mail', array(), 'starter', 5 );
		set_transient( 'perfdrills_over_cap_' . $drill['id'], 7, HOUR_IN_SECONDS );
		$state->end( 'stop' );
		$this->assertSame( 7, $this->builder->all()[0]['summary']['over_cap'] );
		$this->assertFalse( get_transient( 'perfdrills_over_cap_' . $drill['id'] ) );
	}

	public function test_only_the_last_10_are_kept_and_the_oldest_rows_go() {
		$state = $this->state();
		$ids   = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$drill = $state->start( 'mail', array(), 'starter', 5 );
			$id    = $drill['id'];
			// Distinct start times, oldest first.
			$entries                  = get_option( ReportBuilder::OPTION );
			$entries[0]['started_at'] = 1000 + $i;
			update_option( ReportBuilder::OPTION, $entries, false );
			$this->row( $id, 10 );
			$ids[] = $id;
			$state->end( 'stop' );
		}
		$this->assertCount( 10, $this->builder->all() );
		$this->assertNull( $this->builder->get( $ids[0] ) );
		$this->assertSame( 0, $this->count_rows( $ids[0] ) );
		$this->assertSame( 1, $this->count_rows( $ids[1] ) );
		$this->assertSame( 1, $this->count_rows( $ids[10] ) );
		$this->assertSame( $ids[10], $this->builder->all()[0]['id'] );
	}

	public function test_close_without_an_open_entry_still_stores_one() {
		$this->builder->close( 'abcdabcdabcdabcd', 'timeout' );
		$e = $this->builder->get( 'abcdabcdabcdabcd' );
		$this->assertSame( 'timeout', $e['reason'] );
		$this->assertNull( $e['kind'] );
		$this->assertNull( $e['options'] );
		$this->assertSame( 0, $e['summary']['requests'] );
	}

	public function test_baseline_is_stored_on_the_entry() {
		$drill = $this->state()->start( 'mail', array(), 'starter', 5 );
		$this->builder->set_baseline(
			$drill['id'],
			array(
				'median_ms' => 120,
				'samples'   => array( 1, 2, 3 ),
				'reason'    => 'ok',
			)
		);
		$this->assertSame( 120, $this->builder->get( $drill['id'] )['baseline']['median_ms'] );
	}

	public function test_deactivation_stores_a_report() {
		$drill = $this->state()->start( 'mail', array(), 'starter', 5 );
		Lifecycle::deactivate( false );
		$this->assertSame( 'deactivation', $this->builder->get( $drill['id'] )['reason'] );
	}

	public function test_kill_switch_stores_a_report() {
		$drill = $this->state()->start( 'mail', array(), 'starter', 5 );
		$this->state( 'local', true )->end( 'kill_switch' );
		$this->assertSame( 'kill_switch', $this->builder->get( $drill['id'] )['reason'] );
	}
}
