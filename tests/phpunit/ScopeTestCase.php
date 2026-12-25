<?php
/**
 * Shared setup for the Scope tests.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Scope\Scope;
use WP_UnitTestCase;

/**
 * Saves and restores the request globals Scope reads.
 */
abstract class ScopeTestCase extends WP_UnitTestCase {

	/**
	 * Saved globals.
	 *
	 * @var array<string, mixed>
	 */
	private $saved = array();

	public function set_up() {
		parent::set_up();
		$this->saved = array( $_GET, $_REQUEST, $_COOKIE, $_SERVER['REQUEST_URI'] ?? null, $GLOBALS['pagenow'] ?? null, $GLOBALS['argv'] ?? null );
	}

	public function tear_down() {
		list( $_GET, $_REQUEST, $_COOKIE, $uri, $GLOBALS['pagenow'], $GLOBALS['argv'] ) = $this->saved;
		if ( null === $uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $uri;
		}
		parent::tear_down();
	}

	protected function state( string $scope, int $ends_in = 300, string $id = 'abc123' ): array {
		return array(
			'id'         => $id,
			'kind'       => 'http',
			'scope'      => $scope,
			'started_at' => time(),
			'ends_at'    => time() + $ends_in,
		);
	}

	protected function scope( bool $cli = false ): Scope {
		return $cli ? new class() extends Scope {
			protected function is_cli(): bool {
				return true;
			}
		} : new Scope();
	}

	/**
	 * Pretend to be a request.
	 *
	 * @param string               $page  pagenow.
	 * @param array<string, mixed> $query Query arguments.
	 * @param string               $uri   REQUEST_URI.
	 */
	protected function request( string $page, array $query = array(), string $uri = '/' ): void {
		$GLOBALS['pagenow']     = $page;
		$_GET                   = $query;
		$_REQUEST               = $query;
		$_SERVER['REQUEST_URI'] = $uri;
	}
}
