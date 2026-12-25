<?php
/**
 * Recorder: one event row per affected request.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.PHP.DevelopmentFunctions, WordPress.PHP.NoSilencedErrors, WordPress.DB.DirectDatabaseQuery, WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- Tests raise errors and read the table on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\Drill;
use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Report\Recorder;
use Performant\FailureDrills\Tests\Lab\DrillLab;
use WP_Error;
use WP_UnitTestCase;

/**
 * Drives the Recorder directly, as the registry does for an affected request.
 */
class RecorderTest extends WP_UnitTestCase {

	use DrillLab;

	/**
	 * Previous-handler calls.
	 *
	 * @var int
	 */
	private $previous_calls = 0;

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate();
		$this->previous_calls = 0;
	}

	public function tear_down() {
		restore_error_handler();
		restore_error_handler();
		remove_all_filters( 'http_request_args' );
		remove_all_actions( 'http_api_debug' );
		$this->lab_restore();
		parent::tear_down();
	}

	private function drill(): Drill {
		return new class() implements Drill {
			public function kind(): string {
				return 'http';
			}

			public function modes(): array {
				return array();
			}

			public function validate( array $options ) {
				return $options;
			}

			public function register( array $options ): void {}

			public function injections(): array {
				return array(
					array(
						'kind'   => 'http',
						'mode'   => 'timeout',
						'target' => 'example.com',
						'ms'     => 5,
						'capped' => false,
					),
				);
			}
		};
	}

	/**
	 * Register a Recorder behind a test handler that counts calls.
	 *
	 * @param string $id Drill ID.
	 */
	private function recorder( string $id = 'rec1' ): Recorder {
		set_error_handler(
			function () {
				++$this->previous_calls;
				return true;
			}
		);
		$recorder = new Recorder();
		$recorder->register( array( 'id' => $id ), $this->drill() );
		return $recorder;
	}

	/**
	 * Rows for a drill.
	 *
	 * @param string $id Drill ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function rows( string $id = 'rec1' ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE drill_id = %s', Lifecycle::table(), $id ), ARRAY_A );
	}

	public function test_repeated_warning_is_one_entry_with_count_and_relative_path() {
		$recorder = $this->recorder();
		for ( $i = 0; $i < 2; $i++ ) {
			trigger_error( 'same ' . ABSPATH . 'x', E_USER_WARNING );
		}
		$this->assertSame( 2, $this->previous_calls );
		$recorder->shutdown( null );

		$details = json_decode( $this->rows()[0]['details'], true );
		$this->assertCount( 1, $details['errors'] );
		$this->assertSame( 2, $details['errors'][0]['count'] );
		$this->assertSame( 'same x', $details['errors'][0]['message'] );
		$this->assertStringStartsNotWith( '/', $details['errors'][0]['file'] );
		$this->assertStringNotContainsString( ABSPATH, $this->rows()[0]['details'] );
	}

	public function test_silenced_warning_is_not_recorded() {
		$recorder = $this->recorder();
		@trigger_error( 'quiet', E_USER_WARNING );
		$recorder->shutdown( null );

		$this->assertSame( array(), json_decode( $this->rows()[0]['details'], true )['errors'] );
	}

	public function test_fatal_is_recorded() {
		$recorder = $this->recorder();
		$recorder->shutdown(
			array(
				'type'    => E_ERROR,
				'message' => 'boom',
				'file'    => ABSPATH . 'wp-content/x.php',
				'line'    => 3,
			)
		);

		$error = json_decode( $this->rows()[0]['details'], true )['errors'][0];
		$this->assertTrue( $error['fatal'] );
		$this->assertSame( 'wp-content/x.php', $error['file'] );
	}

	public function test_failed_call_is_recorded_and_fast_ok_call_is_not() {
		$recorder = $this->recorder();
		$url      = 'https://api.example.com/path?token=secret';
		apply_filters( 'http_request_args', array(), $url );
		do_action( 'http_api_debug', new WP_Error( 'http_request_failed', 'x' ), 'response', 'Requests', array(), $url );
		$ok = 'https://ok.example.com/';
		apply_filters( 'http_request_args', array(), $ok );
		do_action( 'http_api_debug', array( 'response' => array( 'code' => 200 ) ), 'response', 'Requests', array(), $ok );
		$recorder->shutdown( null );

		$details = json_decode( $this->rows()[0]['details'], true );
		$this->assertCount( 1, $details['calls'] );
		$this->assertSame( 'api.example.com', $details['calls'][0]['host'] );
		$this->assertSame( 'http_request_failed', $details['calls'][0]['code'] );
		$this->assertStringNotContainsString( 'secret', $this->rows()[0]['details'] );
		$this->assertSame( 'example.com', $details['injections'][0]['target'] );
	}

	public function test_one_row_without_query_string_or_cookie() {
		$this->as_request( '/page/?a=1&b=2', array( 'perfdrills_x' => 'cookievalue' ) );
		$recorder = $this->recorder();
		$recorder->shutdown( null );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( '/page/', $rows[0]['path'] );
		$this->assertSame( 'http', $rows[0]['kind'] );
		$this->assertStringNotContainsString( 'cookievalue', $rows[0]['details'] );
	}

	public function test_nothing_is_inserted_at_the_cap() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (drill_id, recorded_at, kind) SELECT %s, NOW(), %s FROM ( SELECT 1 FROM information_schema.columns a, information_schema.columns b LIMIT 5000 ) t', Lifecycle::table(), 'cap1', 'http' ) );
		$this->assertCount( 5000, $this->rows( 'cap1' ) );

		$this->recorder( 'cap1' )->shutdown( null );

		$this->assertCount( 5000, $this->rows( 'cap1' ) );
		$this->assertSame( 1, (int) get_transient( 'perfdrills_over_cap_cap1' ) );
	}

	public function test_unaffected_request_adds_nothing() {
		$before = has_action( 'shutdown' );
		$this->assertFalse( has_action( 'shutdown', array( new Recorder(), 'shutdown' ) ) );
		$this->assertSame( $before, has_action( 'shutdown' ) );
		$this->assertSame( 0, $this->count_queries( function () {} ) );
	}
}
