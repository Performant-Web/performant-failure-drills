<?php
/**
 * The cache drill goes through the same guard, end time and scope as every drill.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride -- Tests read the object cache global on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\CacheDrill;
use Performant\FailureDrills\Drills\DrillRegistry;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;
use Performant\FailureDrills\Tests\Lab\DrillLab;

/**
 * Boots the real registry with a stored cache drill.
 */
class CacheDrillGuardTest extends ScopeTestCase {

	use DrillLab;

	/**
	 * The object cache before the test.
	 *
	 * @var mixed
	 */
	private $original;

	public function set_up() {
		parent::set_up();
		$this->original = $GLOBALS['wp_object_cache'];
		$this->as_request( '/' );
	}

	public function tear_down() {
		$GLOBALS['wp_object_cache'] = $this->original;
		$this->lab_restore();
		parent::tear_down();
	}

	/**
	 * Store a drill and boot.
	 *
	 * @param string $env     Environment type.
	 * @param string $scope   Scope.
	 * @param bool   $expired Whether the end time has passed.
	 */
	private function boot( string $env = 'local', string $scope = 'everyone', bool $expired = false ): void {
		$guard = new EnvironmentGuard( 'production' === $env ? 'local' : $env, false );
		$state = new DrillState( $guard );
		$drill = $state->start( 'cache', array( 'mode' => 'unavailable' ), $scope, 5 );
		if ( $expired ) {
			$drill['ends_at'] = time() - 1;
			update_option( 'perfdrills_state', $drill );
		}
		if ( 'production' === $env ) {
			$guard = new EnvironmentGuard( 'production', false );
			$state = new DrillState( $guard );
		}
		( new DrillRegistry( $guard, $state, new Scope(), array( 'cache' => new CacheDrill() ) ) )->boot();
	}

	public function test_replaced_when_everything_allows() {
		$this->boot();
		$this->assertNotSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_not_replaced_in_production() {
		$this->boot( 'production' );
		$this->assertSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_not_replaced_after_the_end_time() {
		$this->boot( 'local', 'everyone', true );
		$this->assertSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_not_replaced_for_starter_scope_without_the_cookie() {
		$this->boot( 'local', 'starter' );
		$this->assertSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_not_replaced_on_the_login_page() {
		$this->as_request( '/wp-login.php', array(), 'wp-login.php' );
		$this->boot();
		$this->assertSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_not_replaced_on_the_failure_drills_screen() {
		$this->as_request( '/wp-admin/tools.php?page=performant-failure-drills', array(), 'tools.php' );
		$_GET['page'] = 'performant-failure-drills';
		$this->boot();
		$this->assertSame( $this->original, $GLOBALS['wp_object_cache'] );
	}

	public function test_an_unaffected_request_adds_no_query() {
		$this->boot( 'local', 'starter' );

		$queries = $this->count_queries(
			function () {
				wp_cache_get( 'k' );
				wp_cache_set( 'k', 'v' );
			}
		);

		$this->assertSame( 0, $queries );
	}
}
