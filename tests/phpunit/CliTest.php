<?php
/**
 * The WP-CLI command bodies and their exit codes (SPEC §8 F7, §12).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Cli\Cli;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;

/**
 * Command bodies, without WP-CLI.
 */
class CliTest extends ActionsTestCase {

	/**
	 * The commands under test.
	 *
	 * @var Cli
	 */
	private $cli;

	/**
	 * Build the commands for an environment.
	 *
	 * @param string $env  Environment type.
	 * @param bool   $kill Kill switch.
	 */
	protected function use_environment( string $env, bool $kill ): void {
		parent::use_environment( $env, $kill );
		$guard     = new EnvironmentGuard( $env, $kill );
		$this->cli = new Cli( $guard, new DrillState( $guard ), $this->reports, $this->actions );
	}

	public function test_start_says_site_wide_first_and_stores_an_everyone_drill() {
		$result = $this->cli->run_start( 'mail', array( 'minutes' => '5' ) );

		$this->assertSame( 0, $result['code'] );
		$this->assertStringContainsString( 'every request on this site', $result['lines'][0] );
		$this->assertStringContainsString( 'mail drill started, id ', $result['lines'][1] );
		$state = get_option( 'perfdrills_state' );
		$this->assertSame( 'everyone', $state['scope'] );
		$this->assertSame( 0, $state['starter'] );
		$this->assertArrayNotHasKey( Scope::COOKIE, $_COOKIE );
	}

	/**
	 * Bad input is exit 1.
	 *
	 * @dataProvider bad_input
	 *
	 * @param string               $kind  Kind.
	 * @param array<string, mixed> $flags Flags.
	 */
	public function test_bad_input_is_exit_1( string $kind, array $flags ) {
		$this->assertSame( 1, $this->cli->run_start( $kind, $flags )['code'] );
		$this->assertFalse( get_option( 'perfdrills_state' ) );
	}

	/**
	 * Cases.
	 *
	 * @return array<string, array{string, array<string, mixed>}>
	 */
	public function bad_input(): array {
		return array(
			'minutes over 15' => array( 'mail', array( 'minutes' => '16' ) ),
			'unknown kind'    => array( 'nonsense', array() ),
			'flag not used'   => array( 'http', array( 'ms' => '5' ) ),
			'bad mode'        => array( 'mail', array( 'mode' => 'nope' ) ),
		);
	}

	public function test_a_flag_not_used_is_named() {
		$this->assertStringContainsString( '--ms', $this->cli->run_start( 'http', array( 'ms' => '5' ) )['lines'][0] );
	}

	public function test_a_second_start_is_exit_3_naming_the_active_kind() {
		$this->cli->run_start( 'queries', array() );
		$result = $this->cli->run_start( 'mail', array() );

		$this->assertSame( 3, $result['code'] );
		$this->assertStringContainsString( 'queries', $result['lines'][0] );
	}

	public function test_the_ci_sequence() {
		$this->assertSame( 0, $this->cli->run_start( 'http', array( 'mode' => 'fail' ) )['code'] );

		$status = $this->cli->run_status( 'json' );
		$this->assertSame( 0, $status['code'] );
		$this->assertSame( 'http', json_decode( $status['lines'][0], true )['active']['kind'] );

		$this->assertSame( 0, $this->cli->run_stop()['code'] );

		$report = $this->cli->run_report( null, 'json', false );
		$this->assertSame( 0, $report['code'] );
		$data = json_decode( $report['lines'][0], true );
		$this->assertSame( 'stop', $data['reason'] );
		$this->assertNotEmpty( $data['not_covered'] );
		$this->assertNotEmpty( $data['disclaimer'] );
	}

	public function test_start_cache_says_the_not_covered_sentence_between_the_site_wide_and_success_lines() {
		$result = $this->cli->run_start( 'cache', array( 'mode' => 'unavailable' ) );

		$this->assertSame( 0, $result['code'] );
		$this->assertStringContainsString( 'every request on this site', $result['lines'][0] );
		$this->assertSame(
			'This drill makes the cache return nothing. It does not test a real Redis or Memcached outage (a connection timeout or an error from the cache client), which needs the server or the drop-in.',
			$result['lines'][1]
		);
		$this->assertStringContainsString( 'cache drill started, id ', $result['lines'][2] );
		$state = get_option( 'perfdrills_state' );
		$this->assertSame( 'cache', $state['kind'] );
		$this->assertSame( 'everyone', $state['scope'] );
	}

	public function test_start_cache_on_a_refused_site_is_exit_2() {
		$this->use_environment( 'production', false );

		$this->assertSame( 2, $this->cli->run_start( 'cache', array( 'mode' => 'unavailable' ) )['code'] );
		$this->assertFalse( get_option( 'perfdrills_state' ) );
	}

	public function test_start_cache_while_http_is_active_is_exit_3_naming_http() {
		$this->cli->run_start( 'http', array( 'mode' => 'fail' ) );
		$result = $this->cli->run_start( 'cache', array( 'mode' => 'unavailable' ) );

		$this->assertSame( 3, $result['code'] );
		$this->assertStringContainsString( 'http', $result['lines'][0] );
	}

	public function test_start_cache_with_a_bad_mode_is_exit_1() {
		$this->assertSame( 1, $this->cli->run_start( 'cache', array( 'mode' => 'other' ) )['code'] );
		$this->assertFalse( get_option( 'perfdrills_state' ) );
	}

	public function test_start_cache_with_ms_is_exit_1_naming_ms() {
		$result = $this->cli->run_start( 'cache', array( 'ms' => '5' ) );

		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( '--ms', $result['lines'][0] );
	}

	public function test_the_ci_sequence_for_the_cache_drill() {
		$this->assertSame( 0, $this->cli->run_start( 'cache', array( 'mode' => 'unavailable' ) )['code'] );

		$status = $this->cli->run_status( 'json' );
		$this->assertSame( 0, $status['code'] );
		$this->assertSame( 'cache', json_decode( $status['lines'][0], true )['active']['kind'] );

		$this->assertSame( 0, $this->cli->run_stop()['code'] );

		$report = $this->cli->run_report( null, 'json', false );
		$this->assertSame( 0, $report['code'] );
		$this->assertSame( 'stop', json_decode( $report['lines'][0], true )['reason'] );
	}

	public function test_report_with_nothing_kept_or_an_unknown_id_is_exit_4() {
		$this->assertSame( 4, $this->cli->run_report( null, 'table', false )['code'] );
		$this->cli->run_start( 'queries', array() );
		$this->cli->run_stop();
		$result = $this->cli->run_report( 'unknown', 'table', false );
		$this->assertSame( 4, $result['code'] );
		$this->assertSame( 'No report with id unknown is kept.', $result['lines'][0] );
	}

	public function test_errors_give_exit_5_only_with_the_flag() {
		$this->cli->run_start( 'queries', array() );
		$this->cli->run_stop();
		$entries                         = $this->reports->all();
		$entries[0]['summary']['errors'] = array(
			array(
				'type'    => 'warning',
				'message' => 'Oops',
				'file'    => 'a.php',
				'line'    => 3,
				'count'   => 1,
			),
		);
		update_option( 'perfdrills_reports', $entries );

		$this->assertSame( 0, $this->cli->run_report( null, 'table', false )['code'] );
		$flagged = $this->cli->run_report( null, 'table', true );
		$this->assertSame( 5, $flagged['code'] );
		$this->assertContains( 'New PHP errors were recorded during the drill.', $flagged['lines'] );
	}

	public function test_stop_with_no_drill_is_exit_0() {
		$result = $this->cli->run_stop();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 'Success: No drill was active.', $result['lines'][0] );
	}

	public function test_stop_works_on_a_refused_site() {
		$this->cli->run_start( 'queries', array() );
		$this->use_environment( 'production', false );

		$this->assertSame( 0, $this->cli->run_stop()['code'] );
		$this->assertFalse( ( new DrillState( new EnvironmentGuard( 'local', false ) ) )->current() instanceof \stdClass );
		$this->assertNull( ( new DrillState( new EnvironmentGuard( 'local', false ) ) )->current() );
		$this->assertSame( 0, $this->cli->run_status( 'table' )['code'] );
	}

	public function test_table_report_with_no_requests_describes_and_never_marks() {
		$this->cli->run_start( 'queries', array() );
		$this->cli->run_stop();
		$lines = $this->cli->run_report( null, 'table', false )['lines'];
		$text  = implode( "\n", $lines );

		$this->assertContains( \Performant\FailureDrills\Report\ReportBuilder::NO_REQUESTS, $lines );
		foreach ( \Performant\FailureDrills\Report\ReportBuilder::NOT_COVERED as $item ) {
			$this->assertContains( '  ' . $item, $lines );
		}
		$this->assertSame( \Performant\FailureDrills\Report\ReportBuilder::DISCLAIMER, end( $lines ) );
		$body = str_replace( \Performant\FailureDrills\Report\ReportBuilder::DISCLAIMER, '', $text );
		$this->assertDoesNotMatchRegularExpression( '/\b(pass|fail|score|grade)\b/i', $body );
	}
}
