<?php
/**
 * EnvironmentGuard: which environment types and the kill switch allow a drill (SPEC §6.1, §6.6).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Plugin;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Covers the guard's answers and the boot-time wiring.
 */
class EnvironmentGuardTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->reset_boot();
	}

	public function tear_down() {
		$this->reset_boot();
		parent::tear_down();
	}

	/**
	 * Let boot() run again in this process. The load-time boot and earlier tests have already set the flag
	 * and fired the action; the action count is global, so it is cleared too.
	 */
	private function reset_boot() {
		$booted = new ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		$booted->setValue( null, false );
		unset( $GLOBALS['wp_actions']['perfdrills_loaded'] );
	}

	public function test_local_development_and_staging_allow() {
		foreach ( array( 'local', 'development', 'staging' ) as $type ) {
			$guard = new EnvironmentGuard( $type, false );
			$this->assertTrue( $guard->allows(), $type );
			$this->assertSame( EnvironmentGuard::REASON_OK, $guard->reason(), $type );
			$this->assertSame( '', $guard->message(), $type );
		}
	}

	public function test_production_empty_and_unknown_types_refuse_with_environment_reason() {
		foreach ( array( 'production', '', 'prod', 'Staging ', 'LOCAL' ) as $type ) {
			$guard = new EnvironmentGuard( $type, false );
			$this->assertFalse( $guard->allows(), "'$type'" );
			$this->assertSame( EnvironmentGuard::REASON_ENVIRONMENT, $guard->reason(), "'$type'" );
			$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $guard->message(), "'$type'" );
		}
	}

	public function test_kill_switch_refuses_on_every_type_with_its_own_reason() {
		foreach ( array( 'local', 'development', 'staging', 'production', '' ) as $type ) {
			$guard = new EnvironmentGuard( $type, true );
			$this->assertFalse( $guard->allows(), "'$type'" );
			$this->assertSame( EnvironmentGuard::REASON_KILL_SWITCH, $guard->reason(), "'$type'" );
			$this->assertStringContainsString( 'PERFDRILLS_DISABLE', $guard->message(), "'$type'" );
		}
	}

	public function test_kill_switch_wins_over_environment() {
		$guard = new EnvironmentGuard( 'production', true );
		$this->assertSame( EnvironmentGuard::REASON_KILL_SWITCH, $guard->reason() );
	}

	public function test_guard_adds_no_filter_that_can_widen_or_narrow_the_answer() {
		$source = (string) file_get_contents( PERFDRILLS_DIR . '/src/Guard/EnvironmentGuard.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertStringNotContainsString( 'apply_filters', $source );
		$this->assertStringNotContainsString( 'get_option', $source );
	}

	public function test_production_boot_runs_no_queries() {
		$fired = false;
		add_action(
			'perfdrills_loaded',
			static function () use ( &$fired ) {
				$fired = true;
			}
		);
		global $wpdb;
		$before = $wpdb->num_queries;

		Plugin::boot( 'production' );

		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertFalse( $fired );
	}

	public function test_staging_boot_still_runs() {
		$fired = false;
		add_action(
			'perfdrills_loaded',
			static function () use ( &$fired ) {
				$fired = true;
			}
		);

		Plugin::boot( 'staging' );

		$this->assertTrue( $fired );
		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'migrate' ) ), 'migrations run on admin_init' );
	}

	public function test_production_boot_adds_no_migration() {
		remove_action( 'admin_init', array( Lifecycle::class, 'migrate' ) );

		Plugin::boot( 'production' );

		$this->assertFalse( has_action( 'admin_init', array( Lifecycle::class, 'migrate' ) ) );
	}
}
