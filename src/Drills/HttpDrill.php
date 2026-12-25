<?php
/**
 * The HTTP drill: outside calls fail, time out, answer 503 or run slowly (SPEC §9 component 5).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * Hooks pre_http_request. The site's own host is never touched, so loopback and WP-Cron's spawn keep working.
 * Every message is a fixed string: no URL, header or argument appears in it (SPEC §13).
 */
class HttpDrill implements Drill {

	const WARNING = 'HTTP drills affect every outside request this site makes';

	const FAIL         = 'fail';
	const TIMEOUT      = 'timeout';
	const SERVER_ERROR = 'server_error';
	const SLOW         = 'slow';

	const MAX_HOSTS   = 20;
	const MAX_SECONDS = 20;
	const TIMEOUT_CAP = 30;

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
		return 'http';
	}

	/**
	 * The modes offered.
	 */
	public function modes(): array {
		return array( self::FAIL, self::TIMEOUT, self::SERVER_ERROR, self::SLOW );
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
			return $this->bad( 'mode', __( 'Choose one of the listed HTTP modes.', 'performant-failure-drills' ) );
		}

		$seconds = $options['seconds'] ?? 3;
		if ( is_string( $seconds ) && ctype_digit( $seconds ) ) {
			$seconds = (int) $seconds;
		}
		if ( ! is_int( $seconds ) || $seconds < 1 || $seconds > self::MAX_SECONDS ) {
			return $this->bad( 'seconds', __( 'Seconds must be a whole number from 1 to 20.', 'performant-failure-drills' ) );
		}

		$hosts = $this->clean_hosts( $options['hosts'] ?? array() );
		if ( null === $hosts ) {
			return $this->bad( 'hosts', __( 'Enter up to 20 host names, such as api.example.com.', 'performant-failure-drills' ) );
		}

		return array(
			'mode'    => $mode,
			'seconds' => $seconds,
			'hosts'   => $hosts,
		);
	}

	/**
	 * Add the hook.
	 *
	 * @param array<string, mixed> $options The stored options.
	 */
	public function register( array $options ): void {
		$this->options = $options;
		add_filter( 'pre_http_request', array( $this, 'intercept' ), 1000, 3 );
	}

	/**
	 * What was injected on this request.
	 */
	public function injections(): array {
		return $this->injections;
	}

	/**
	 * Answer one outside request according to the mode.
	 *
	 * @param mixed  $pre  Value from earlier callbacks; anything but false is left alone.
	 * @param mixed  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	public function intercept( $pre, $args = array(), $url = '' ) {
		if ( false !== $pre ) {
			return $pre;
		}
		$host = $this->host_of( (string) $url );
		if ( ! $this->targets( $host ) ) {
			return $pre;
		}

		$mode = $this->options['mode'] ?? self::FAIL;
		if ( self::SERVER_ERROR === $mode ) {
			$this->note( $mode, $host, 0, false );
			return array(
				'headers'  => array(),
				'body'     => 'Service Unavailable (Failure Drills)',
				'response' => array(
					'code'    => 503,
					'message' => 'Service Unavailable',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		if ( self::SLOW === $mode ) {
			$seconds = (int) ( $this->options['seconds'] ?? 3 );
			$this->note( $mode, $host, $seconds * 1000, false );
			usleep( $seconds * 1000000 );
			return false;
		}
		if ( self::TIMEOUT === $mode ) {
			$wanted = is_array( $args ) && isset( $args['timeout'] ) ? (float) $args['timeout'] : 5.0;
			$wait   = max( 0.0, min( $wanted, self::TIMEOUT_CAP ) );
			$this->note( $mode, $host, (int) round( $wait * 1000 ), $wanted > self::TIMEOUT_CAP );
			usleep( (int) round( $wait * 1000000 ) );
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out (Failure Drills)' );
		}

		$this->note( self::FAIL, $host, 0, false );
		return new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect: Connection refused (Failure Drills)' );
	}

	/**
	 * Whether a host is in play: never the site's own, and on the list when there is one.
	 *
	 * @param string $host Lowercase host of the request.
	 */
	private function targets( string $host ): bool {
		if ( '' === $host || in_array( $host, $this->protected_hosts(), true ) ) {
			return false;
		}
		$hosts = $this->options['hosts'] ?? array();
		return empty( $hosts ) || in_array( $host, (array) $hosts, true );
	}

	/**
	 * Hosts that are never touched.
	 *
	 * @return string[]
	 */
	private function protected_hosts(): array {
		return array_filter(
			array(
				$this->host_of( home_url() ),
				$this->host_of( site_url() ),
				'localhost',
				'127.0.0.1',
				'::1',
			)
		);
	}

	/**
	 * Lowercase host of a URL, without IPv6 brackets.
	 *
	 * @param string $url A URL.
	 */
	private function host_of( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? trim( strtolower( $host ), '[]' ) : '';
	}

	/**
	 * Normalise a host list: lowercase, scheme, path and port stripped.
	 *
	 * @param mixed $raw An array, or a string split on commas and whitespace.
	 * @return string[]|null Null when anything is invalid.
	 */
	private function clean_hosts( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$clean = array();
		foreach ( $raw as $entry ) {
			if ( ! is_string( $entry ) ) {
				return null;
			}
			$host = strtolower( trim( $entry ) );
			$host = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $host );
			$host = (string) preg_replace( '#[/?\#].*$#', '', $host );
			$host = (string) preg_replace( '#:\d*$#', '', $host );
			if ( '' === $host ) {
				continue;
			}
			if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
				return null;
			}
			$clean[ $host ] = $host;
		}
		return count( $clean ) > self::MAX_HOSTS ? null : array_values( $clean );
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
	 * Record one injection.
	 *
	 * @param string $mode   The mode.
	 * @param string $host   The host.
	 * @param int    $ms     Time spent waiting.
	 * @param bool   $capped Whether the wait was capped.
	 */
	private function note( string $mode, string $host, int $ms, bool $capped ): void {
		$this->injections[] = array(
			'kind'   => 'http',
			'mode'   => $mode,
			'target' => $host,
			'ms'     => $ms,
			'capped' => $capped,
		);
	}
}
