<?php
/**
 * CronDrill: events never run, and the spawn fails.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\CronDrill;
use Performant\FailureDrills\Drills\DrillRegistry;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;
use Performant\FailureDrills\Tests\Lab\DrillLab;

/**
 * Each test boots the real registry with the real drill.
 */
class CronDrillTest extends ScopeTestCase {

	use DrillLab;

	const HOOK = 'perfdrills_test_due';

	public function set_up() {
		parent::set_up();
		$this->as_request( '/' );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( self::HOOK );
		remove_all_filters( 'pre_get_ready_cron_jobs' );
		remove_all_filters( 'cron_request' );
		$this->lab_restore();
		parent::tear_down();
	}

	/**
	 * The drill instance the registry booted, so injections() can be read.
	 *
	 * @var CronDrill|null
	 */
	private $drill;

	private function boot( string $mode ): void {
		$guard       = new EnvironmentGuard( 'local', false );
		$state       = new DrillState( $guard );
		$this->drill = new CronDrill();
		$state->start( 'cron', array( 'mode' => $mode ), 'starter', 5 );
		( new DrillRegistry( $guard, $state, new Scope(), array( 'cron' => $this->drill ) ) )->boot();
	}

	public function test_never_run_hides_due_events_but_keeps_them_scheduled() {
		$this->assertTrue( $this->due_cron_event( self::HOOK ) );
		$this->boot( 'never_run' );

		$this->assertSame( array(), wp_get_ready_cron_jobs() );
		$this->assertNotFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertStringContainsString( self::HOOK, wp_json_encode( _get_cron_array() ) );
	}

	public function test_never_run_records_one_injection_for_a_due_event_across_two_reads() {
		$this->assertTrue( $this->due_cron_event( self::HOOK ) );
		$this->boot( 'never_run' );

		wp_get_ready_cron_jobs();
		wp_get_ready_cron_jobs();

		$injections = $this->drill->injections();
		$this->assertCount( 1, $injections );
		$this->assertSame( 'cron', $injections[0]['kind'] );
		$this->assertSame( 'never_run', $injections[0]['mode'] );
	}

	public function test_never_run_records_nothing_when_no_event_is_due() {
		// Core schedules its own events during install; some are already due, so start from an empty array.
		_set_cron_array( array() );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::HOOK );
		$this->boot( 'never_run' );

		$this->assertSame( array(), wp_get_ready_cron_jobs() );
		$this->assertSame( array(), $this->drill->injections() );
	}

	public function test_spawn_fails_makes_no_request_with_a_url() {
		$this->due_cron_event( self::HOOK );
		$this->http_spy();
		$this->boot( 'spawn_fails' );

		spawn_cron();

		foreach ( $this->http_requests() as $request ) {
			$this->assertSame( '', $request['url'] );
		}
		$this->assertCount( 1, $this->http_requests() );
		delete_transient( 'doing_cron' );
	}

	public function test_spawn_fails_records_one_injection() {
		$this->due_cron_event( self::HOOK );
		$this->http_spy();
		$this->boot( 'spawn_fails' );

		spawn_cron();

		$injections = $this->drill->injections();
		$this->assertCount( 1, $injections );
		$this->assertSame( 'spawn_fails', $injections[0]['mode'] );
		delete_transient( 'doing_cron' );
	}

	public function test_spawn_fails_url_is_a_wp_error_without_the_spy() {
		$response = wp_remote_post( '', array() );
		$this->assertWPError( $response );
		$this->assertSame( 'http_request_failed', $response->get_error_code() );
	}

	public function test_after_stop_a_fresh_boot_adds_no_callback() {
		$guard = new EnvironmentGuard( 'local', false );
		$state = new DrillState( $guard );
		$state->start( 'cron', array( 'mode' => 'never_run' ), 'starter', 5 );
		$state->end( 'stop' );
		( new DrillRegistry( $guard, $state, new Scope() ) )->boot();

		$this->assertFalse( has_filter( 'pre_get_ready_cron_jobs' ) );
		$this->assertFalse( has_filter( 'cron_request' ) );
	}

	public function test_affects_a_request_without_a_cookie() {
		$this->as_request( '/', array( 'perfdrills_drill' => '1' ) );
		unset( $_COOKIE['perfdrills_drill'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test request without the drill cookie; lab_restore() puts it back.
		$this->assertTrue( $this->due_cron_event( self::HOOK ) );
		$this->boot( 'never_run' );

		$this->assertSame( array(), wp_get_ready_cron_jobs() );
	}

	public function test_does_not_affect_the_always_open_lane() {
		$this->as_request( '/wp-login.php', array(), 'wp-login.php' );
		$this->boot( 'never_run' );
		$this->assertFalse( has_filter( 'pre_get_ready_cron_jobs' ) );
	}

	public function test_validate_defaults_and_rejects() {
		$drill = new CronDrill();
		$this->assertSame( array( 'mode' => 'never_run' ), $drill->validate( array() ) );
		$this->assertWPError( $drill->validate( array( 'mode' => 'nope' ) ) );
	}
}
