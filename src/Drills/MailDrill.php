<?php
/**
 * The mail drill: wp_mail fails at once or after N seconds, and nothing is sent (SPEC §9 component 6).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * Hooks pre_wp_mail. Core returns the filtered value without calling the transport, so no mail leaves the site.
 * Every message is a fixed string: no address, subject or body appears in it or in the injections (SPEC §13).
 */
class MailDrill implements Drill {

	const FAIL       = 'fail';
	const FAIL_AFTER = 'fail_after';

	const DEFAULT_SECONDS = 5;
	const MAX_SECONDS     = 20;

	/**
	 * Injections recorded on this request.
	 *
	 * @var array<int, array{kind: string, mode: string, target: string, ms: int, capped: bool}>
	 */
	private $injections = array();

	/**
	 * Stored options, set by register().
	 *
	 * @var array<string, mixed>
	 */
	private $options = array();

	/**
	 * The drill kind.
	 */
	public function kind(): string {
		return 'mail';
	}

	/**
	 * The modes offered.
	 */
	public function modes(): array {
		return array( self::FAIL, self::FAIL_AFTER );
	}

	/**
	 * Default and check the options.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 * @return array<string, mixed>|WP_Error
	 */
	public function validate( array $options ) {
		$mode = $options['mode'] ?? self::FAIL;
		if ( ! is_string( $mode ) || ! in_array( $mode, $this->modes(), true ) ) {
			return $this->bad( 'mode', __( 'Choose one of the listed mail modes.', 'performant-failure-drills' ) );
		}

		$seconds = $options['seconds'] ?? self::DEFAULT_SECONDS;
		if ( is_string( $seconds ) && ctype_digit( $seconds ) ) {
			$seconds = (int) $seconds;
		}
		if ( ! is_int( $seconds ) || $seconds < 1 || $seconds > self::MAX_SECONDS ) {
			return $this->bad( 'seconds', __( 'Seconds must be a whole number from 1 to 20.', 'performant-failure-drills' ) );
		}

		return array(
			'mode'    => $mode,
			'seconds' => $seconds,
		);
	}

	/**
	 * Add the hook. Priority 1000 runs after other pre_wp_mail callbacks, so a value they return wins.
	 *
	 * @param array<string, mixed> $options The stored options.
	 */
	public function register( array $options ): void {
		$this->options = $options;
		add_filter( 'pre_wp_mail', array( $this, 'intercept' ), 1000, 2 );
	}

	/**
	 * What was injected on this request.
	 */
	public function injections(): array {
		return $this->injections;
	}

	/**
	 * Fail one wp_mail() call according to the mode.
	 *
	 * @param mixed $pre  Value from earlier callbacks; anything but null is left alone.
	 * @param mixed $atts The arguments core's wp_mail() built: to, subject, message, headers, attachments.
	 * @return mixed
	 */
	public function intercept( $pre, $atts = array() ) {
		if ( null !== $pre ) {
			return $pre;
		}

		$mode = $this->options['mode'] ?? self::FAIL;
		$ms   = 0;
		if ( self::FAIL_AFTER === $mode ) {
			$seconds = (int) ( $this->options['seconds'] ?? self::DEFAULT_SECONDS );
			$ms      = $seconds * 1000;
			sleep( $seconds );
		}
		$this->note( $mode, $ms );

		$data = is_array( $atts ) ? $atts : array();
		do_action(
			'wp_mail_failed', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own hook name, fired so loggers see a real failure.
			new WP_Error(
				'wp_mail_failed',
				'Could not instantiate mail function. (Failure Drills)',
				array(
					'to'          => $data['to'] ?? array(),
					'subject'     => $data['subject'] ?? '',
					'message'     => $data['message'] ?? '',
					'headers'     => $data['headers'] ?? array(),
					'attachments' => $data['attachments'] ?? array(),
				)
			)
		);

		return false;
	}

	/**
	 * A perfdrills_bad_option error.
	 *
	 * @param string $field   The field.
	 * @param string $message The message.
	 */
	private function bad( string $field, string $message ): WP_Error {
		return new WP_Error( 'perfdrills_bad_option', $message, array( 'field' => $field ) );
	}

	/**
	 * Record one injection. The target is always empty: the drill never stores an address.
	 *
	 * @param string $mode The mode.
	 * @param int    $ms   Time spent waiting.
	 */
	private function note( string $mode, int $ms ): void {
		$this->injections[] = array(
			'kind'   => 'mail',
			'mode'   => $mode,
			'target' => '',
			'ms'     => $ms,
			'capped' => false,
		);
	}
}
