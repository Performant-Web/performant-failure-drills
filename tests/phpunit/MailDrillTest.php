<?php
/**
 * MailDrill: wp_mail fails at once or after N seconds, and the email is never sent.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Drills\MailDrill;
use Performant\FailureDrills\Tests\Lab\DrillLab;
use WP_Error;
use WP_UnitTestCase;

/**
 * Drives the drill through the real wp_mail() and checks that the transport is never called.
 */
class MailDrillTest extends WP_UnitTestCase {

	use DrillLab;

	/**
	 * The drill under test.
	 *
	 * @var MailDrill
	 */
	private $drill;

	/**
	 * Errors passed to wp_mail_failed, in order.
	 *
	 * @var WP_Error[]
	 */
	private $failures = array();

	public function set_up() {
		parent::set_up();
		$this->failures = array();
		$this->mail_spy();
		add_action(
			'wp_mail_failed',
			function ( $error ) {
				$this->failures[] = $error;
			}
		);
	}

	public function tear_down() {
		remove_all_actions( 'wp_mail_failed' );
		remove_all_filters( 'pre_wp_mail' );
		$this->lab_restore();
		parent::tear_down();
	}

	private function start( array $options ): void {
		$this->drill = new MailDrill();
		$valid       = $this->drill->validate( $options );
		$this->assertIsArray( $valid );
		$this->drill->register( $valid );
	}

	public function test_fail_makes_wp_mail_return_false_and_fires_wp_mail_failed_once() {
		$this->start( array( 'mode' => 'fail' ) );

		$sent = wp_mail( 'reader@example.org', 'Hello', 'Body' );

		$this->assertFalse( $sent );
		$this->assertCount( 1, $this->failures );
		$this->assertInstanceOf( WP_Error::class, $this->failures[0] );
		$this->assertSame( 'wp_mail_failed', $this->failures[0]->get_error_code() );
	}

	public function test_failure_carries_the_mail_keys_core_passes() {
		$this->start( array( 'mode' => 'fail' ) );

		wp_mail( 'reader@example.org', 'Hello', 'Body' );

		$data = $this->failures[0]->get_error_data();
		$this->assertSame( 'reader@example.org', $data['to'] );
		$this->assertSame( 'Hello', $data['subject'] );
		$this->assertSame( 'Body', $data['message'] );
		$this->assertArrayHasKey( 'headers', $data );
		$this->assertArrayHasKey( 'attachments', $data );
	}

	public function test_the_transport_is_never_called() {
		$this->start( array( 'mode' => 'fail' ) );

		wp_mail( 'reader@example.org', 'Hello', 'Body' );

		$this->assertSame( 0, $this->mail_sent_count() );
	}

	public function test_fail_after_waits_then_fails_and_sends_nothing() {
		$this->start(
			array(
				'mode'    => 'fail_after',
				'seconds' => 1,
			)
		);

		$sent = null;
		$ms   = $this->elapsed_ms(
			function () use ( &$sent ) {
				$sent = wp_mail( 'reader@example.org', 'Hello', 'Body' );
			}
		);

		$this->assertGreaterThanOrEqual( 1000, $ms );
		$this->assertFalse( $sent );
		$this->assertCount( 1, $this->failures );
		$this->assertSame( 0, $this->mail_sent_count() );
		$this->assertSame( 1000, $this->drill->injections()[0]['ms'] );
	}

	public function test_a_value_an_earlier_filter_returned_is_left_alone() {
		add_filter( 'pre_wp_mail', '__return_true', 10 );
		$this->start( array( 'mode' => 'fail' ) );

		$this->assertTrue( wp_mail( 'reader@example.org', 'Hello', 'Body' ) );
		$this->assertCount( 0, $this->failures );
		$this->assertSame( array(), $this->drill->injections() );
	}

	public function test_seconds_above_20_is_refused() {
		$drill  = new MailDrill();
		$result = $drill->validate(
			array(
				'mode'    => 'fail_after',
				'seconds' => 21,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'perfdrills_bad_option', $result->get_error_code() );
		$this->assertSame( 'seconds', $result->get_error_data()['field'] );
	}

	public function test_injections_hold_no_email_address_or_subject() {
		$this->start( array( 'mode' => 'fail' ) );

		wp_mail( 'reader@example.org', 'Secret subject', 'Body' );

		$injections = $this->drill->injections();
		$this->assertCount( 1, $injections );
		$this->assertSame(
			array(
				'kind'   => 'mail',
				'mode'   => 'fail',
				'target' => '',
				'ms'     => 0,
				'capped' => false,
			),
			$injections[0]
		);
		$this->assertStringNotContainsString( 'reader@example.org', wp_json_encode( $injections ) );
		$this->assertStringNotContainsString( 'Secret subject', wp_json_encode( $injections ) );
	}
}
