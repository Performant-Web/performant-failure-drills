<?php
/**
 * CacheDrill: every read misses, every write is dropped, and the real cache is never called.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride -- Tests swap the object cache on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\CacheDrill;
use Performant\FailureDrills\Tests\Lab\DrillLab;
use Performant\FailureDrills\Tests\Lab\FakeDropInCache;
use WP_Error;
use WP_UnitTestCase;

/**
 * Drives the drill through core's wp_cache_* functions.
 *
 * Answer to SPEC open question 5: with a stand-in for a persistent drop-in installed, a drill request
 * (reads, writes, shutdown, close) makes no call on it and leaves its data as it was.
 */
class CacheDrillTest extends WP_UnitTestCase {

	use DrillLab;

	/**
	 * The drill under test.
	 *
	 * @var CacheDrill
	 */
	private $drill;

	/**
	 * The object cache before the test.
	 *
	 * @var mixed
	 */
	private $original;

	/**
	 * Whether core thought an external cache was in use.
	 *
	 * @var bool
	 */
	private $ext;

	public function set_up() {
		parent::set_up();
		$this->original = $GLOBALS['wp_object_cache'];
		$this->ext      = wp_using_ext_object_cache();
		$this->http_spy();
	}

	public function tear_down() {
		$GLOBALS['wp_object_cache'] = $this->original;
		wp_using_ext_object_cache( (bool) $this->ext ); // A bool: null would leave the flag as it is.
		$this->lab_restore();
		parent::tear_down();
	}

	private function start(): void {
		$this->drill = new CacheDrill();
		$valid       = $this->drill->validate( array() );
		$this->assertIsArray( $valid );
		$this->drill->register( $valid );
	}

	/**
	 * Count for one target.
	 *
	 * @param string $target reads, writes or replaced.
	 */
	private function count_for( string $target ): ?int {
		foreach ( $this->drill->injections() as $entry ) {
			if ( $target === $entry['target'] ) {
				return $entry['count'];
			}
		}
		return null;
	}

	public function test_set_succeeds_get_misses_and_both_are_counted() {
		$this->start();

		$this->assertTrue( wp_cache_set( 'k', 'v' ) );
		$this->assertFalse( wp_cache_get( 'k' ) );
		$this->assertSame( 1, $this->count_for( 'reads' ) );
		$this->assertSame( 1, $this->count_for( 'writes' ) );
		$this->assertNull( $this->count_for( 'replaced' ) );
		$this->assertSame( 'cache', $this->drill->injections()[0]['kind'] );
	}

	public function test_get_sets_found_to_false() {
		$this->start();
		wp_cache_get( 'k', 'default', false, $found );
		$this->assertFalse( $found );
	}

	public function test_add_succeeds_and_the_rest_report_nothing_there() {
		$this->start();

		$this->assertTrue( wp_cache_add( 'k', 'v' ) );
		$this->assertFalse( wp_cache_replace( 'k', 'v' ) );
		$this->assertFalse( wp_cache_delete( 'k' ) );
		$this->assertFalse( wp_cache_incr( 'k' ) );
		$this->assertFalse( wp_cache_decr( 'k' ) );
		$this->assertTrue( wp_cache_flush() );
	}

	public function test_multiple_forms_count_one_per_key() {
		$this->start();

		$this->assertSame(
			array(
				'a' => false,
				'b' => false,
			),
			wp_cache_get_multiple( array( 'a', 'b' ) )
		);
		wp_cache_set_multiple(
			array(
				'a' => 1,
				'b' => 2,
			)
		);
		$this->assertSame( 2, $this->count_for( 'reads' ) );
		$this->assertSame( 2, $this->count_for( 'writes' ) );
	}

	public function test_transient_is_gone_with_an_external_cache() {
		wp_using_ext_object_cache( true );
		$this->start();

		set_transient( 'perfdrills_test', 'value', 60 );

		$this->assertFalse( get_transient( 'perfdrills_test' ) );
	}

	public function test_a_drop_in_is_not_called_and_keeps_its_data() {
		remove_all_actions( 'shutdown' ); // Core's own shutdown hooks close output buffers PHPUnit owns.
		$fake                       = new FakeDropInCache();
		$fake->data['default']['a'] = 'seeded';
		$before                     = $fake->data;
		$GLOBALS['wp_object_cache'] = $fake;

		$this->start();
		wp_cache_get( 'a' );
		wp_cache_set( 'b', 'v' );
		wp_cache_delete( 'a' );
		do_action( 'shutdown' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core's hook.
		wp_cache_close();

		$this->assertSame( array(), $fake->calls );
		$this->assertSame( $before, $fake->data );
	}

	public function test_a_replaced_cache_is_reported() {
		$this->start();
		$GLOBALS['wp_object_cache'] = new FakeDropInCache();

		$this->assertSame( 1, $this->count_for( 'replaced' ) );
	}

	public function test_validate_refuses_another_mode() {
		$result = ( new CacheDrill() )->validate( array( 'mode' => 'other' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfdrills_bad_option', $result->get_error_code() );
		$this->assertSame( 'mode', $result->get_error_data()['field'] );
	}

	public function test_no_outside_request_is_made() {
		$this->start();
		wp_cache_set( 'k', 'v' );
		wp_cache_get( 'k' );
		get_option( 'siteurl' );

		$this->assertSame( array(), $this->http_requests() );
	}
}
