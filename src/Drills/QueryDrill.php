<?php
/**
 * The queries drill: each database query of an affected request waits a chosen time, capped per request (SPEC §9 component 8).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * Hooks the query filter. It waits in PHP and returns the SQL unchanged, so the database never sees the delay (SPEC F5).
 */
class QueryDrill implements Drill {

	const DELAY = 'delay';

	const DEFAULT_MS = 100;
	const MAX_MS     = 1000;

	// The most one request may gain. Past it, queries run at full speed and the injection says so.
	const CAP_MS = 10000;

	/**
	 * Milliseconds added to this request so far.
	 *
	 * @var int
	 */
	private $added_ms = 0;

	/**
	 * Whether any query on this request was delayed.
	 *
	 * @var bool
	 */
	private $delayed = false;

	/**
	 * Whether the cap stopped a delay on this request.
	 *
	 * @var bool
	 */
	private $capped = false;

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
		return 'queries';
	}

	/**
	 * The modes offered.
	 */
	public function modes(): array {
		return array( self::DELAY );
	}

	/**
	 * Default and check the options.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 * @return array<string, mixed>|WP_Error
	 */
	public function validate( array $options ) {
		$ms = $options['ms'] ?? self::DEFAULT_MS;
		if ( is_string( $ms ) && ctype_digit( $ms ) ) {
			$ms = (int) $ms;
		}
		if ( ! is_int( $ms ) || $ms < 1 || $ms > self::MAX_MS ) {
			return new WP_Error(
				'perfdrills_bad_option',
				__( 'Milliseconds per query must be a whole number from 1 to 1000.', 'performant-failure-drills' ),
				array( 'field' => 'ms' )
			);
		}

		return array(
			'mode' => self::DELAY,
			'ms'   => $ms,
		);
	}

	/**
	 * Add the hook. Only the query filter is touched; the SQL itself is never changed.
	 *
	 * @param array<string, mixed> $options The stored options.
	 */
	public function register( array $options ): void {
		$this->options = $options;
		add_filter( 'query', array( $this, 'intercept' ) );
	}

	/**
	 * What was injected on this request: one entry in total, not one per query.
	 */
	public function injections(): array {
		if ( ! $this->delayed ) {
			return array();
		}

		return array(
			array(
				'kind'   => 'queries',
				'mode'   => self::DELAY,
				'target' => '',
				'ms'     => $this->added_ms,
				'capped' => $this->capped,
			),
		);
	}

	/**
	 * Wait before one query runs, within the per-request cap.
	 *
	 * @param mixed $query The SQL about to run.
	 * @return mixed The same SQL, unchanged.
	 */
	public function intercept( $query ) {
		if ( ! is_string( $query ) || $this->is_own_query( $query ) ) {
			return $query;
		}

		$remaining = self::CAP_MS - $this->added_ms;
		if ( $remaining <= 0 ) {
			$this->capped = true;
			return $query;
		}

		$wait = min( (int) ( $this->options['ms'] ?? self::DEFAULT_MS ), $remaining );
		if ( $wait < (int) ( $this->options['ms'] ?? self::DEFAULT_MS ) ) {
			$this->capped = true;
		}

		usleep( $wait * 1000 );
		$this->added_ms += $wait;
		$this->delayed   = true;

		return $query;
	}

	/**
	 * Queries that touch our own options, table or transients are never delayed, so the drill can be managed while it runs.
	 *
	 * @param string $query The SQL.
	 */
	private function is_own_query( string $query ): bool {
		return false !== strpos( $query, 'perfdrills_' );
	}
}
