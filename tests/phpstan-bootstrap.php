<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\FailureDrills
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-failure-drills/performant-failure-drills.php' );

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Stub of the WP-CLI methods we call; WP-CLI is not a dependency.
	 */
	class WP_CLI { // phpcs:ignore
		/** @param mixed $callable Callable. */
		public static function add_command( string $name, $callable ): void {} // phpcs:ignore
		public static function log( string $message ): void {} // phpcs:ignore
		public static function error( string $message, bool $exit = true ): void {} // phpcs:ignore
		public static function halt( int $code ): void {} // phpcs:ignore
	}
}
