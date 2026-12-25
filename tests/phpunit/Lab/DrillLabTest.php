<?php
/**
 * The drill lab: the shared helpers the drill tests use (SPEC §12).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests\Lab;

use WP_UnitTestCase;

/**
 * Covers the helpers themselves, so the drill tests can trust them.
 */
class DrillLabTest extends WP_UnitTestCase {

	use DrillLab;

	public function tear_down() {
		// Clear the probe event while the fake request is still in place (core reads REQUEST_URI).
		wp_clear_scheduled_hook( 'perfdrills_lab_probe' );
		$this->lab_restore();
		parent::tear_down();
	}

	public function test_http_spy_records_the_request_and_answers_200_without_a_network_call() {
		$this->http_spy();

		$response = wp_remote_get( 'https://example.com' );

		$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		$requests = $this->http_requests();
		$this->assertCount( 1, $requests );
		$this->assertSame( 'https://example.com', $requests[0]['url'] );
		$this->assertArrayHasKey( 'args', $requests[0] );
		$this->assertIsFloat( $requests[0]['time'] );
	}

	public function test_mail_spy_counts_one_wp_mail() {
		$this->mail_spy();

		wp_mail( 'reader@example.org', 'Lab probe', 'Body' );

		$this->assertSame( 1, $this->mail_sent_count() );
	}

	public function test_as_request_sets_the_request_and_lab_restore_puts_the_globals_back() {
		$_SERVER['REQUEST_URI'] = '/before/'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in lab_restore().
		$_COOKIE                = array( 'before' => 'x' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in lab_restore().
		$GLOBALS['pagenow']     = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in lab_restore().

		$this->as_request( '/wp-login.php', array( 'perfdrills_scope' => 'abc' ), 'wp-login.php' );

		$this->assertSame( '/wp-login.php', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Test reads back the value it set.
		$this->assertSame( array( 'perfdrills_scope' => 'abc' ), $_COOKIE );
		$this->assertSame( 'wp-login.php', $GLOBALS['pagenow'] );

		$this->lab_restore();

		$this->assertSame( '/before/', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Test reads back the value it set.
		$this->assertSame( array( 'before' => 'x' ), $_COOKIE );
		$this->assertSame( 'edit.php', $GLOBALS['pagenow'] );
	}

	/**
	 * Only pagenow is removed here. Leaving REQUEST_URI unset after a test breaks core cron code in the
	 * tests that follow, because CLI has no request URI.
	 */
	public function test_as_request_removes_pagenow_when_it_was_not_set_before() {
		$_SERVER['REQUEST_URI'] = '/before/'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in lab_restore().
		unset( $GLOBALS['pagenow'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in lab_restore().

		$this->as_request( '/' );
		$this->lab_restore();

		$this->assertSame( '/before/', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Test reads back the value it set.
		$this->assertArrayNotHasKey( 'pagenow', $GLOBALS );
	}

	public function test_count_queries_returns_one_for_one_query() {
		global $wpdb;

		$count = $this->count_queries(
			static function () use ( $wpdb ) {
				$wpdb->get_var( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The test needs one real query.
			}
		);

		$this->assertSame( 1, $count );
	}

	public function test_elapsed_ms_measures_at_least_the_sleep() {
		$ms = $this->elapsed_ms(
			static function () {
				usleep( 5000 );
			}
		);

		$this->assertGreaterThanOrEqual( 4.0, $ms );
	}

	public function test_due_cron_event_schedules_a_past_single_event() {
		$this->assertTrue( $this->due_cron_event( 'perfdrills_lab_probe' ) );

		$next = wp_next_scheduled( 'perfdrills_lab_probe' );
		$this->assertIsInt( $next );
		$this->assertLessThan( time(), $next );
	}
}
