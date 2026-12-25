<?php
/**
 * Plugin entry point.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills;

use Performant\FailureDrills\Admin\Diagnostics;
use Performant\FailureDrills\Admin\Privacy;
use Performant\FailureDrills\Admin\Screen;
use Performant\FailureDrills\Cli\Cli;
use Performant\FailureDrills\Drills\DrillRegistry;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\Baseline;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Rest\Actions;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 *
	 * @param string|null $environment_type Environment type to decide with. Null or empty (the hook passes an empty string) reads the site's; tests pass one.
	 */
	public static function boot( ?string $environment_type = null ): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// A refused site does nothing else: no hooks, no options read (SPEC §10, Production-type site).
		$guard = new EnvironmentGuard(
			( is_string( $environment_type ) && '' !== $environment_type ) ? $environment_type : wp_get_environment_type(),
			defined( 'PERFDRILLS_DISABLE' ) && PERFDRILLS_DISABLE
		);
		// Before the registry boots: ending a drill that ran out of time fires the hook too. A kill-switch ending gets its report as well.
		if ( $guard->allows() || EnvironmentGuard::REASON_KILL_SWITCH === $guard->reason() ) {
			( new ReportBuilder() )->boot();
		}
		$state = new DrillState( $guard );
		$scope = new Scope();
		// Added even where drills are refused, so a start there is answered with the guard's message. Reads no option.
		$actions = new Actions( $guard, $state, $scope, new ReportBuilder() );
		$actions->hooks();
		// Before the guard's early return, so a production site answers with exit 2 rather than "not a registered command".
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			( new Cli( $guard, $state, new ReportBuilder(), $actions ) )->register();
		}
		( new Screen( $guard, $state, new ReportBuilder() ) )->hooks();
		if ( is_admin() ) {
			add_filter( 'debug_information', array( new Diagnostics( $guard, $state, new ReportBuilder() ), 'debug_information' ) );
		}
		$registry = new DrillRegistry( $guard, $state, $scope );
		$registry->boot();
		if ( ! $guard->allows() ) {
			return;
		}

		// Exporter, eraser and policy text, in the admin only (SPEC §13); filters only, no query.
		if ( is_admin() ) {
			( new Privacy( new ReportBuilder() ) )->hooks();
		}

		// Schema migrations, in the admin only; the version option is autoloaded, so a current schema costs no query.
		add_action( 'admin_init', array( Lifecycle::class, 'migrate' ) );

		// Receiving side of the baseline loopbacks; a request without the argument reads nothing.
		if ( isset( $_GET[ Baseline::ARGUMENT ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Token checked in Baseline.
			Baseline::receive();
		}

		/**
		 * Fires once the plugin has booted on a site where drills may run.
		 */
		do_action( 'perfdrills_loaded' );
	}
}
