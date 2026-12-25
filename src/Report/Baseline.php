<?php
/**
 * Baseline page time: three loopback requests to the home page, just before a drill starts.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Report;

/**
 * Sends the loopbacks with a one-time token and, on the receiving side, records the request's own server time.
 */
final class Baseline {

	public const TRANSIENT = 'perfdrills_baseline';
	public const ARGUMENT  = 'perfdrills_baseline';
	private const REQUESTS = 3;

	/**
	 * Make the three loopback requests and return the median server time, or the reason there is none.
	 *
	 * @return array{median_ms: int|null, samples: int[], reason: string}
	 */
	public static function measure(): array {
		$token = wp_generate_password( 32, false );
		set_transient(
			self::TRANSIENT,
			array(
				'token' => $token,
				'times' => array(),
			),
			MINUTE_IN_SECONDS
		);

		$url      = add_query_arg( self::ARGUMENT, $token, home_url( '/' ) );
		$answered = 0;
		$failed   = false;
		for ( $i = 0; $i < self::REQUESTS; $i++ ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'cookies'     => array(),
					// Core's own loopbacks do the same: a local site often has a self-signed certificate.
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core's filter.
				)
			);
			if ( is_wp_error( $response ) ) {
				$failed = true;
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 300 ) {
				++$answered;
			} else {
				$failed = true;
			}
		}

		$stored = get_transient( self::TRANSIENT );
		delete_transient( self::TRANSIENT );
		$times = is_array( $stored ) && is_array( $stored['times'] ?? null ) ? array_map( 'intval', $stored['times'] ) : array();

		if ( $failed ) {
			return self::result( null, $times, 'unreachable' );
		}
		if ( count( $times ) < self::REQUESTS || $answered < self::REQUESTS ) {
			return self::result( null, $times, 'page_cache' );
		}

		sort( $times );
		return self::result( $times[ intdiv( count( $times ), 2 ) ], $times, 'ok' );
	}

	/**
	 * One plain sentence for a reason with no baseline.
	 *
	 * @param string $reason 'page_cache' or 'unreachable'.
	 * @return string
	 */
	public static function message( string $reason ): string {
		if ( 'page_cache' === $reason ) {
			return __( 'No baseline: a page cache answered the test requests, so the report gives page times alone.', 'performant-failure-drills' );
		}
		return __( 'No baseline: the site could not reach its own home page (it may need a login), so the report gives page times alone.', 'performant-failure-drills' );
	}

	/**
	 * The receiving side: when the request carries the right token, record its server time at shutdown.
	 *
	 * A request without the argument reads nothing.
	 *
	 * @return bool Whether a time will be recorded.
	 */
	public static function receive(): bool {
		if ( ! isset( $_GET[ self::ARGUMENT ] ) || ! is_string( $_GET[ self::ARGUMENT ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- A one-time token, compared below.
			return false;
		}
		$given  = sanitize_text_field( wp_unslash( $_GET[ self::ARGUMENT ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$stored = get_transient( self::TRANSIENT );
		if ( ! is_array( $stored ) || ! is_string( $stored['token'] ?? null ) || ! hash_equals( $stored['token'], $given ) ) {
			return false;
		}
		add_action(
			'shutdown',
			static function (): void {
				self::record( (int) round( timer_float() * 1000 ) );
			},
			PHP_INT_MAX
		);
		return true;
	}

	/**
	 * Append one server time to the stored list.
	 *
	 * @param int $milliseconds The request's own server time.
	 */
	public static function record( int $milliseconds ): void {
		$stored = get_transient( self::TRANSIENT );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$stored['times'][] = $milliseconds;
		set_transient( self::TRANSIENT, $stored, MINUTE_IN_SECONDS );
	}

	/**
	 * Shape a result.
	 *
	 * @param int|null $median  The median, or null.
	 * @param int[]    $samples Recorded times.
	 * @param string   $reason  ok, page_cache or unreachable.
	 * @return array{median_ms: int|null, samples: int[], reason: string}
	 */
	private static function result( ?int $median, array $samples, string $reason ): array {
		return array(
			'median_ms' => $median,
			'samples'   => $samples,
			'reason'    => $reason,
		);
	}
}
