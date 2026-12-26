<?php
/**
 * Spike for SPEC §15 question 1: does lowering memory_limit behave the same? No product code is tested.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions, WordPress.PHP.DevelopmentFunctions, WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, WordPress.PHP.IniSet, WordPress.PHP.NoSilencedErrors -- A probe of raw PHP behaviour.

namespace Performant\FailureDrills\Tests;

use WP_UnitTestCase;

/**
 * Measures ini_set( 'memory_limit' ) in a CLI subprocess and in one loopback web request.
 */
class MemoryLimitProbeTest extends WP_UnitTestCase {

	/**
	 * Path of the must-use probe file.
	 *
	 * @var string
	 */
	private $mu_file = '';

	/**
	 * One-time token the probe acts on.
	 *
	 * @var string
	 */
	private $token = '';

	public function set_up() {
		parent::set_up();
		$this->token   = bin2hex( random_bytes( 8 ) );
		$dir           = WP_CONTENT_DIR . '/mu-plugins';
		$this->mu_file = $dir . '/perfdrills-memory-probe.php';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0755, true );
		}
		file_put_contents( $this->mu_file, $this->probe_source() );
		chmod( $this->mu_file, 0644 );
	}

	public function tear_down() {
		if ( file_exists( $this->mu_file ) ) {
			unlink( $this->mu_file );
		}
		parent::tear_down();
	}

	public function test_cli_subprocess_behaves_as_f10_needs() {
		$code = '$old = ini_set( "memory_limit", "64M" );'
			. 'register_shutdown_function( function () use ( $old ) { $e = error_get_last();'
			. 'echo "\nPROBE:" . json_encode( array( "old" => $old, "now" => ini_get( "memory_limit" ), "error" => $e ) ); } );'
			. '$x = str_repeat( "a", 100 * 1024 * 1024 ); echo "survived";';
		$out  = shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=0 -d memory_limit=256M -r ' . escapeshellarg( $code ) . ' 2>&1' );
		$this->assert_lowered_and_fatal( $this->probe_json( (string) $out ), (string) $out );
		$this->assertStringNotContainsString( 'survived', (string) $out );

		$next = shell_exec( escapeshellarg( PHP_BINARY ) . ' -d memory_limit=256M -r ' . escapeshellarg( 'echo ini_get( "memory_limit" );' ) );
		$this->assertSame( '256M', trim( (string) $next ), 'The next process runs at the old limit.' );
	}

	public function test_loopback_request_behaves_as_f10_needs() {
		$base = $this->site_url();
		$ping = $this->request( $base, 'read' );
		if ( null === $ping ) {
			$this->fail( 'The dev site did not answer on ' . $base . '.' );
		}
		$old = $ping['now'];

		$lower = $this->request( $base, 'lower' );
		$this->assertNotNull( $lower, 'The lowered request answered.' );
		$this->assert_lowered_and_fatal( $lower, wp_json_encode( $lower ) );

		$after = $this->request( $base, 'read' );
		$this->assertSame( $old, $after['now'], 'The next request runs at the old limit.' );

		$admin = $this->request( $base, 'admin' );
		fwrite( STDERR, "\nmemory_limit probe, PHP " . PHP_VERSION . ' ' . ( $lower['sapi'] ?? '?' ) . ', limit before ' . $old . ', admin raise: ' . wp_json_encode( $admin ) . "\n" );
	}

	/**
	 * Asserts acceptance lines a to c.
	 *
	 * @param array|null $r   The probe's JSON.
	 * @param string     $raw Raw output for the failure message.
	 */
	private function assert_lowered_and_fatal( $r, $raw ) {
		$this->assertIsArray( $r, 'No probe JSON: ' . $raw );
		$this->assertNotFalse( $r['old'], '(a) ini_set returned false.' );
		$this->assertSame( '64M', $r['now'], '(b) ini_get reads 64M.' );
		$this->assertIsArray( $r['error'], '(c) error_get_last is set.' );
		$this->assertSame( E_ERROR, $r['error']['type'] );
		$this->assertStringContainsString( 'Allowed memory size of 67108864 bytes exhausted', $r['error']['message'] );
		$this->assertNotEmpty( $r['error']['file'] );
		$this->assertGreaterThan( 0, $r['error']['line'] );
	}

	private function probe_json( $out ) {
		$pos = strrpos( $out, 'PROBE:' );
		return false === $pos ? null : json_decode( substr( $out, $pos + 6 ), true );
	}

	private function site_url() {
		$url = getenv( 'PERFDRILLS_PROBE_URL' );
		return $url ? $url : 'http://localhost/';
	}

	private function request( $base, $mode ) {
		$ctx  = stream_context_create(
			array(
				'http' => array(
					'header'        => 'X-Perfdrills-Probe: ' . $this->token . ':' . $mode . "\r\n",
					'ignore_errors' => true,
					'timeout'       => 30,
				),
			)
		);
		$body = @file_get_contents( $base, false, $ctx );
		return false === $body ? null : $this->probe_json( $body );
	}

	/**
	 * The probe: acts only on the one-time token header, never otherwise.
	 */
	private function probe_source() {
		return '<?php
$h = isset( $_SERVER["HTTP_X_PERFDRILLS_PROBE"] ) ? explode( ":", $_SERVER["HTTP_X_PERFDRILLS_PROBE"] ) : array();
if ( 2 !== count( $h ) || ! hash_equals( ' . var_export( $this->token, true ) . ', $h[0] ) ) { return; }
$old = false;
ini_set( "log_errors", "0" ); // The expected fatal must not reach debug.log.
if ( "read" !== $h[1] ) { $old = ini_set( "memory_limit", "64M" ); }
register_shutdown_function( function () use ( $old, $h ) {
	$e = error_get_last();
	echo "\nPROBE:" . json_encode( array( "old" => $old, "now" => ini_get( "memory_limit" ), "error" => $e, "sapi" => PHP_SAPI ) );
} );
if ( "lower" === $h[1] ) {
	add_action( "init", function () { $x = str_repeat( "a", 100 * 1024 * 1024 ); } );
}
if ( "admin" === $h[1] ) {
	add_action( "init", function () { $r = wp_raise_memory_limit( "admin" ); echo "\nPROBE:" . json_encode( array( "raised" => $r, "now" => ini_get( "memory_limit" ) ) ); exit; } );
}
if ( "read" === $h[1] ) {
	add_action( "init", function () { exit; } );
}
';
	}
}
