<?php
/**
 * Plugin entry point.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills;

use Performant\FailureDrills\Guard\EnvironmentGuard;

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
	 * @param string|null $environment_type Environment type to decide with. Null (the hook's call) reads the site's; tests pass one.
	 */
	public static function boot( ?string $environment_type = null ): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// A refused site does nothing else: no hooks, no options read (SPEC §10, Production-type site).
		$guard = new EnvironmentGuard(
			$environment_type ?? wp_get_environment_type(),
			defined( 'PERFDRILLS_DISABLE' ) && PERFDRILLS_DISABLE
		);
		if ( ! $guard->allows() ) {
			return;
		}

		// Schema migrations, in the admin only; the version option is autoloaded, so a current schema costs no query.
		add_action( 'admin_init', array( Lifecycle::class, 'migrate' ) );

		/**
		 * Fires once the plugin has booted on a site where drills may run.
		 */
		do_action( 'perfdrills_loaded' );
	}
}
