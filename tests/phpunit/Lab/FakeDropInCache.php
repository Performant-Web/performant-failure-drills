<?php
/**
 * A test double that stands for a persistent object cache drop-in.
 *
 * It holds pre-seeded data, records every call, and registers a shutdown write. That write acts only while this object is the installed cache, so the test shows only that core's cache functions no longer reach it; it cannot show a drop-in that writes unconditionally from its own object.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests\Lab;

/**
 * Records calls; never touches a real backend.
 */
class FakeDropInCache {

	/**
	 * Stored data, group => key => value.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public $data = array();

	/**
	 * Every call made: method name.
	 *
	 * @var string[]
	 */
	public $calls = array();

	/**
	 * Register a shutdown write on this object.
	 */
	public function __construct() {
		add_action( 'shutdown', array( $this, 'write_on_shutdown' ), 1000 );
	}

	/**
	 * Any other cache method.
	 *
	 * @param string $name Method.
	 * @param array  $args Arguments.
	 */
	public function __call( $name, $args ) {
		unset( $args );
		$this->calls[] = $name;
		return false;
	}

	// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Same signatures as a drop-in.

	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		$this->calls[] = 'get';
		$found         = isset( $this->data[ $group ][ $key ] );
		return $found ? $this->data[ $group ][ $key ] : false;
	}

	public function set( $key, $data, $group = 'default', $expire = 0 ) {
		$this->calls[]                = 'set';
		$this->data[ $group ][ $key ] = $data;
		return true;
	}

	public function add( $key, $data, $group = 'default', $expire = 0 ) {
		return $this->set( $key, $data, $group, $expire );
	}

	public function close() {
		$this->calls[] = 'close';
		return true;
	}

	/**
	 * Like a drop-in that flushes through the global cache object: it acts only while it is the one installed.
	 * A hook that wrote unconditionally from its own object would not be stopped by replacing the global.
	 */
	public function write_on_shutdown(): void {
		if ( ( $GLOBALS['wp_object_cache'] ?? null ) !== $this ) {
			return;
		}
		$this->calls[]                         = 'shutdown_write';
		$this->data['default']['shutdown_key'] = 'written';
	}
}
