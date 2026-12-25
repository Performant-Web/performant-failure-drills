<?php
/**
 * Shared setup for the Actions tests.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Rest\Actions;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;
use Performant\FailureDrills\Tests\Lab\DrillLab;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Routes registered on a private REST server; the HTTP spy answers the baseline loopbacks.
 */
abstract class ActionsTestCase extends ScopeTestCase {

	use DrillLab;

	/**
	 * The server.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * The report builder (booted, so the drill hooks open and close entries).
	 *
	 * @var ReportBuilder
	 */
	protected $reports;

	/**
	 * The actions under test.
	 *
	 * @var Actions
	 */
	protected $actions;

	public function set_up() {
		parent::set_up();
		$this->request( 'index.php' );
		$this->http_spy();
		$this->use_environment( 'local', false );
	}

	public function tear_down() {
		$this->lab_restore();
		unset( $GLOBALS['wp_rest_server'] );
		parent::tear_down();
	}

	/**
	 * Build the actions for an environment and register their routes.
	 *
	 * @param string $env  Environment type.
	 * @param bool   $kill Kill switch.
	 */
	protected function use_environment( string $env, bool $kill ): void {
		$guard         = new EnvironmentGuard( $env, $kill );
		$this->reports = new ReportBuilder();
		$this->reports->boot();
		$this->actions = new Actions( $guard, new DrillState( $guard ), new Scope(), $this->reports );

		$GLOBALS['wp_rest_server'] = new WP_REST_Server();
		$this->server              = $GLOBALS['wp_rest_server'];
		// The plugin booted with the test site's own guard; only these routes should answer.
		remove_all_actions( 'rest_api_init' );
		remove_all_actions( 'admin_post_' . Actions::ACTION );
		$this->actions->hooks();
		do_action( 'rest_api_init', $this->server );
	}

	/**
	 * Dispatch a request.
	 *
	 * @param string               $method GET or POST.
	 * @param string               $route  Route under the namespace.
	 * @param array<string, mixed> $params Body or query parameters.
	 */
	protected function call( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/performant-drills/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	protected function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}
}
