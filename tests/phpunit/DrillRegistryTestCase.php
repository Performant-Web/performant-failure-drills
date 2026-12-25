<?php
/**
 * Shared setup for the DrillRegistry tests.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\Drill;
use Performant\FailureDrills\Drills\DrillRegistry;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;

/**
 * Builds a registry around a counting Drill double.
 */
abstract class DrillRegistryTestCase extends ScopeTestCase {

	/**
	 * The double.
	 *
	 * @var Drill
	 */
	protected $drill;

	public function set_up() {
		parent::set_up();
		$this->request( 'index.php' );
		$this->drill = new class() implements Drill {
			/**
			 * Calls to register().
			 *
			 * @var int
			 */
			public $registered = 0;

			public function kind(): string {
				return 'http';
			}

			public function modes(): array {
				return array();
			}

			public function validate( array $options ) {
				return $options;
			}

			public function register( array $options ): void {
				++$this->registered;
			}

			public function injections(): array {
				return array();
			}
		};
	}

	protected function registry( string $env = 'local', bool $kill = false ): DrillRegistry {
		$guard = new EnvironmentGuard( $env, $kill );
		return new DrillRegistry(
			$guard,
			new DrillState( $guard ),
			new Scope(),
			array(
				'http' => $this->drill,
				'cron' => $this->drill,
			)
		);
	}

	/**
	 * Store a drill.
	 *
	 * @param string $scope   starter or everyone.
	 * @param int    $ends_in Seconds until it ends; negative for expired.
	 * @param string $kind    http, cron and so on.
	 * @return array<string, mixed>
	 */
	protected function store( string $scope, int $ends_in = 300, string $kind = 'http' ): array {
		$state            = $this->state( $scope, $ends_in );
		$state['kind']    = $kind;
		$state['options'] = array();
		update_option( 'perfdrills_state', $state, true );
		return $state;
	}
}
