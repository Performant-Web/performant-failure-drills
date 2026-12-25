<?php
/**
 * The diagnostics block (CORE C8).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Admin\Diagnostics;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\State\DrillState;

/**
 * Builds the text and checks what it holds and leaves out.
 */
class DiagnosticsTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( ReportBuilder::OPTION );
		delete_option( DrillState::OPTION );
		Lifecycle::migrate();
	}

	private function diagnostics( string $env = 'staging' ): Diagnostics {
		$guard = new EnvironmentGuard( $env, false );
		return new Diagnostics( $guard, new DrillState( $guard ), new ReportBuilder() );
	}

	private function report( string $id, int $started, array $errors = array(), $baseline = null ): array {
		return array(
			'id'         => $id,
			'kind'       => 'http',
			'options'    => array( 'mode' => 'fail' ),
			'scope'      => 'starter',
			'starter'    => 1,
			'started_at' => $started,
			'ended_at'   => $started + 60,
			'reason'     => 'stop',
			'baseline'   => $baseline,
			'summary'    => array(
				'requests' => 3,
				'errors'   => $errors,
				'calls'    => array( array( 'host' => 'api.secret-host.test' ) ),
				'injected' => array( array( 'target' => 'https://api.secret-host.test/checkout/' ) ),
			),
		);
	}

	private function error( string $file, int $count, string $message = '' ): array {
		return array(
			'type'    => 'E_NOTICE',
			'message' => $message,
			'file'    => $file,
			'line'    => 4,
			'count'   => $count,
		);
	}

	private function pos( string $text, string $needle ): int {
		$p = strpos( $text, $needle );
		$this->assertNotFalse( $p, $needle );
		return (int) $p;
	}

	public function test_six_sections_in_order_and_last_report_is_the_newest(): void {
		$guard = new EnvironmentGuard( 'staging', false );
		$opts  = array(
			'mode'  => 'fail',
			'hosts' => array( 'a.test', 'b.test' ),
		);
		( new DrillState( $guard ) )->start( 'http', $opts, 'starter', 5, 1 );
		$base = array(
			'median_ms' => 120,
			'reason'    => 'ok',
		);
		update_option( ReportBuilder::OPTION, array( $this->report( 'old', 1000 ), $this->report( 'new', 2000, array(), $base ) ), false );
		$text = $this->diagnostics()->text();

		$order = array( 'Plugin version:', 'Drill: http', 'Drill hosts: 2', 'Events table: ok', 'Active plugins:', 'Last report: http', 'Problems:' );
		$last  = -1;
		foreach ( $order as $needle ) {
			$p = $this->pos( $text, $needle );
			$this->assertGreaterThan( $last, $p, $needle );
			$last = $p;
		}
		$this->assertStringContainsString( 'Reports kept: 2', $text );
		$this->assertStringContainsString( 'Last report baseline: 120 ms', $text );
		$this->assertStringNotContainsString( 'a.test', $text );
	}

	public function test_nothing_personal(): void {
		$report                      = $this->report( 'r', 1000, array( $this->error( 'wp-content/themes/x/a.php', 2, 'secret@example.com' ) ) );
		$report['summary']['events'] = array( array( 'path' => '/checkout/' ) );
		update_option( ReportBuilder::OPTION, array( $report ), false );
		$text = $this->diagnostics()->text();
		$this->assertStringContainsString( 'Error: E_NOTICE | wp-content/themes/x/a.php | 4 | 2', $text );
		$this->assertStringNotContainsString( 'secret@example.com', $text );
		$this->assertStringNotContainsString( '/checkout/', $text );
		$this->assertStringNotContainsString( 'secret-host', $text );
		preg_match_all( '#https?://[^\s,]+#', $text, $m );
		$this->assertSame( array( 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) ), array_unique( $m[0] ) );
	}

	public function test_errors_ordered_and_capped_at_20(): void {
		$errors = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$errors[] = $this->error( sprintf( 'f%02d.php', 25 - $i ), 1 );
		}
		$errors[] = $this->error( 'zzz.php', 9 );
		update_option( ReportBuilder::OPTION, array( $this->report( 'r', 1000, $errors ) ), false );
		$text = $this->diagnostics()->text();
		$this->assertSame( 20, substr_count( $text, 'Error: ' ) );
		$this->assertLessThan( $this->pos( $text, 'f01.php' ), $this->pos( $text, 'zzz.php' ) );
		$this->assertLessThan( $this->pos( $text, 'f02.php' ), $this->pos( $text, 'f01.php' ) );
	}

	public function test_empty_states_and_missing_table(): void {
		$text = $this->diagnostics()->text();
		$this->assertStringContainsString( 'Drill: none active', $text );
		$this->assertStringContainsString( 'Last report: none', $text );
		$this->assertStringContainsString( 'Problems: none', $text );

		$this->clean_site();
		$text = $this->diagnostics()->text();
		$this->assertStringContainsString( 'Events table: missing', $text );
		$this->assertStringContainsString( 'the events table is missing', $text );
	}

	public function test_production_has_the_refusal_and_reads_no_option(): void {
		global $wpdb;
		$diagnostics = $this->diagnostics( 'production' );
		$diagnostics->text(); // Warms core's own caches (plugins, theme).
		$before = $wpdb->num_queries;
		$text   = $diagnostics->text();
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'Drills: environment', $text );
		$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $text );
		$this->assertStringNotContainsString( 'Last report', $text );
		$this->assertStringNotContainsString( 'Events table', $text );
	}

	public function test_site_health_section(): void {
		$info = $this->diagnostics()->debug_information( array() );
		$sec  = $info['performant-failure-drills'];
		$this->assertSame( 'Performant Failure Drills', $sec['label'] );
		$this->assertSame( 'Diagnostics', $sec['fields']['diagnostics']['label'] );
		foreach ( $sec['fields'] as $field ) {
			$this->assertFalse( $field['private'] );
		}
	}
}
