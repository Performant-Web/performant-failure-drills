<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFDRILLS_VERSION' ) );
		$this->assertTrue( defined( 'PERFDRILLS_FILE' ) );
		$this->assertTrue( defined( 'PERFDRILLS_DIR' ) );
		$this->assertFileExists( PERFDRILLS_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFDRILLS_FILE, false, false );
		$this->assertSame( $data['Version'], PERFDRILLS_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFDRILLS_VERSION . "\n", (string) file_get_contents( PERFDRILLS_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$before = did_action( 'perfdrills_loaded' );
		Plugin::boot();
		$this->assertGreaterThan( 0, $before );
		$this->assertSame( $before, did_action( 'perfdrills_loaded' ), 'Booting again adds nothing.' );
	}
}
