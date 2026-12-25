<?php
/**
 * The cron drill: events never run, or the spawn fails (SPEC §9 component 7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * Always site-wide. Nothing is unscheduled, deleted or changed: due events stay in the cron array.
 */
class CronDrill implements Drill {

	const WARNING = 'WP-Cron drills affect every visitor and every background job on this site';

	const NEVER_RUN   = 'never_run';
	const SPAWN_FAILS = 'spawn_fails';

	/**
	 * Injections recorded on this request.
	 *
	 * @var array<int, array{kind: string, mode: string, target: string, ms: int, capped: bool}>
	 */
	private $injections = array();

	/**
	 * The drill kind.
	 */
	public function kind(): string {
		return 'cron';
	}

	/**
	 * The modes offered.
	 */
	public function modes(): array {
		return array( self::NEVER_RUN, self::SPAWN_FAILS );
	}

	/**
	 * Default the mode and reject an unknown one.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 * @return array<string, mixed>|WP_Error
	 */
	public function validate( array $options ) {
		$mode = $options['mode'] ?? self::NEVER_RUN;
		if ( ! is_string( $mode ) || ! in_array( $mode, $this->modes(), true ) ) {
			return new WP_Error(
				'perfdrills_bad_option',
				__( 'Choose "Events never run" or "The spawn fails".', 'performant-failure-drills' ),
				array( 'field' => 'mode' )
			);
		}
		return array( 'mode' => $mode );
	}

	/**
	 * Add the hook for the stored mode.
	 *
	 * @param array<string, mixed> $options The stored options.
	 */
	public function register( array $options ): void {
		if ( self::SPAWN_FAILS === ( $options['mode'] ?? self::NEVER_RUN ) ) {
			add_filter( 'cron_request', array( $this, 'break_spawn' ) );
			return;
		}
		add_filter( 'pre_get_ready_cron_jobs', array( $this, 'no_ready_jobs' ) );
	}

	/**
	 * What was prevented on this request.
	 */
	public function injections(): array {
		return $this->injections;
	}

	/**
	 * Report no due events. Reads the array directly, so it only notes a run it really prevented.
	 *
	 * @param mixed $pre Value from earlier callbacks.
	 * @return array<empty, empty>
	 */
	public function no_ready_jobs( $pre ) {
		if ( null !== $pre ) {
			return $pre;
		}
		$due = false;
		foreach ( array_keys( (array) _get_cron_array() ) as $timestamp ) {
			if ( $timestamp <= microtime( true ) ) {
				$due = true;
				break;
			}
		}
		if ( $due ) {
			$this->note( self::NEVER_RUN, 'wp-cron' );
		}
		return array();
	}

	/**
	 * An empty URL makes WP_Http return a WP_Error before any connection is made.
	 *
	 * @param mixed $request The spawn request.
	 * @return mixed
	 */
	public function break_spawn( $request ) {
		if ( is_array( $request ) ) {
			$request['url'] = '';
			$this->note( self::SPAWN_FAILS, 'wp-cron spawn' );
		}
		return $request;
	}

	/**
	 * Record one injection per request.
	 *
	 * @param string $mode   The mode.
	 * @param string $target What was prevented.
	 */
	private function note( string $mode, string $target ): void {
		if ( array() === $this->injections ) {
			$this->injections[] = array(
				'kind'   => 'cron',
				'mode'   => $mode,
				'target' => $target,
				'ms'     => 0,
				'capped' => false,
			);
		}
	}
}
