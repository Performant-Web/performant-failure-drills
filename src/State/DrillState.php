<?php
/**
 * The one active drill: start, stop and expiry (SPEC §6, §9 component 2).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\State;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use WP_Error;

/**
 * Stores at most one drill in the option perfdrills_state. No drill is an empty array, never a deleted
 * option: a missing autoloaded option costs a query on every request (SPEC §10).
 */
final class DrillState {

	const OPTION          = 'perfdrills_state';
	const KINDS           = array( 'http', 'mail', 'cron', 'queries', 'cache' );
	const SCOPES          = array( 'starter', 'everyone' );
	const REASONS         = array( 'timeout', 'stop', 'deactivation', 'kill_switch' );
	const DEFAULT_MINUTES = 5;
	const MAX_MINUTES     = 15;

	/**
	 * Decides whether a drill may start.
	 *
	 * @var EnvironmentGuard
	 */
	private $guard;

	/**
	 * Store the guard.
	 *
	 * @param EnvironmentGuard $guard The guard a start must pass.
	 */
	public function __construct( EnvironmentGuard $guard ) {
		$this->guard = $guard;
	}

	/**
	 * Start a drill.
	 *
	 * @param string               $kind    http, mail, cron or queries.
	 * @param array<string, mixed> $options Drill options, validated by the drill class.
	 * @param string               $scope   starter or everyone.
	 * @param mixed                $minutes 1 to 15; null means 5.
	 * @param int                  $user_id Starter's user ID (0 from WP-CLI).
	 * @return array<string, mixed>|WP_Error The state, or why not.
	 */
	public function start( string $kind, array $options, string $scope, $minutes = null, int $user_id = 0 ) {
		if ( ! $this->guard->allows() ) {
			return new WP_Error( 'perfdrills_not_allowed', $this->guard->message() );
		}

		$active = $this->current();
		if ( null !== $active ) {
			return new WP_Error(
				'perfdrills_active',
				sprintf(
					/* translators: 1: drill kind, 2: end time. */
					__( 'A %1$s drill is already running until %2$s. Stop it first.', 'performant-failure-drills' ),
					$active['kind'],
					wp_date( 'H:i:s', $active['ends_at'] )
				)
			);
		}

		$minutes = $this->minutes( $minutes );
		if ( null === $minutes ) {
			return new WP_Error( 'perfdrills_duration', __( 'A drill runs for 1 to 15 minutes.', 'performant-failure-drills' ) );
		}

		if ( ! in_array( $kind, self::KINDS, true ) || ! in_array( $scope, self::SCOPES, true ) ) {
			return new WP_Error( 'perfdrills_bad_input', __( 'Unknown drill kind or scope.', 'performant-failure-drills' ) );
		}

		$now   = time();
		$state = array(
			'id'         => bin2hex( random_bytes( 8 ) ),
			'kind'       => $kind,
			'options'    => $options,
			'scope'      => 'cron' === $kind ? 'everyone' : $scope, // Cron is site-wide only (SPEC F4).
			'starter'    => $user_id,
			'started_at' => $now,
			'ends_at'    => $now + $minutes * MINUTE_IN_SECONDS,
		);
		update_option( self::OPTION, $state, true );

		/**
		 * Fires when a drill has started.
		 *
		 * @param array $state The stored state.
		 */
		do_action( 'perfdrills_drill_started', $state );
		return $state;
	}

	/**
	 * The active drill, or null. A drill past its end time is ended here, so no cron is involved.
	 *
	 * @return array<string, mixed>|null
	 */
	public function current(): ?array {
		$state = $this->read();
		if ( null === $state ) {
			return null;
		}
		if ( time() >= $state['ends_at'] ) {
			$this->end( 'timeout' );
			return null;
		}
		return $state;
	}

	/**
	 * End the active drill. Does nothing when none is active.
	 *
	 * @param string $reason timeout, stop, deactivation or kill_switch.
	 */
	public function end( string $reason ): void {
		$state = $this->read();
		if ( null === $state || ! in_array( $reason, self::REASONS, true ) ) {
			return;
		}
		update_option( self::OPTION, array(), true );

		/**
		 * Fires when a drill has ended.
		 *
		 * @param string $id     The drill's ID.
		 * @param string $reason Why it ended.
		 */
		do_action( 'perfdrills_drill_ended', $state['id'], $reason );
	}

	/**
	 * The stored drill if it is a valid state array, else null (empty, unreadable or corrupt data).
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(): ?array {
		$state = get_option( self::OPTION, array() );
		if ( ! is_array( $state ) ) {
			return null;
		}
		foreach ( array( 'id', 'kind', 'scope' ) as $key ) {
			if ( ! isset( $state[ $key ] ) || ! is_string( $state[ $key ] ) ) {
				return null;
			}
		}
		foreach ( array( 'started_at', 'ends_at' ) as $key ) {
			if ( ! isset( $state[ $key ] ) || ! is_int( $state[ $key ] ) ) {
				return null;
			}
		}
		return $state;
	}

	/**
	 * Validate the duration.
	 *
	 * @param mixed $minutes Caller's value.
	 * @return int|null Whole minutes 1 to 15, or null when invalid.
	 */
	private function minutes( $minutes ): ?int {
		if ( null === $minutes ) {
			return self::DEFAULT_MINUTES;
		}
		if ( is_string( $minutes ) && ctype_digit( $minutes ) ) {
			$minutes = (int) $minutes;
		}
		if ( ! is_int( $minutes ) || $minutes < 1 || $minutes > self::MAX_MINUTES ) {
			return null;
		}
		return $minutes;
	}
}
