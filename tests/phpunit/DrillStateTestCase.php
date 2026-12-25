<?php
/**
 * Shared setup for the DrillState tests.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\State\DrillState;
use WP_UnitTestCase;

/**
 * Builds a DrillState behind an open guard.
 */
abstract class DrillStateTestCase extends WP_UnitTestCase {

	protected function state( string $env = 'local', bool $kill = false ): DrillState {
		return new DrillState( new EnvironmentGuard( $env, $kill ) );
	}
}
