<?php
/**
 * Adds a drill's hooks only when guard, end time and scope say yes (SPEC §9, "How a request is decided").
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;

/**
 * The boot sequence of every request: guard, then state, then scope, then the drill's hooks.
 */
class DrillRegistry {

	// Strings, not ::class: each drill's file arrives with its own issue.
	const CLASSES = array(
		'http'    => __NAMESPACE__ . '\\HttpDrill',
		'mail'    => __NAMESPACE__ . '\\MailDrill',
		'cron'    => __NAMESPACE__ . '\\CronDrill',
		'queries' => __NAMESPACE__ . '\\QueryDrill',
		'cache'   => __NAMESPACE__ . '\\CacheDrill',
	);

	/**
	 * The guard.
	 *
	 * @var EnvironmentGuard
	 */
	private $guard;

	/**
	 * The state.
	 *
	 * @var DrillState
	 */
	private $state;

	/**
	 * The scope.
	 *
	 * @var Scope
	 */
	private $scope;

	/**
	 * Kind => Drill instance or class name. Tests pass doubles.
	 *
	 * @var array<string, Drill|string>
	 */
	private $drills;

	/**
	 * Store the parts.
	 *
	 * @param EnvironmentGuard                 $guard  The guard.
	 * @param DrillState                       $state  The state.
	 * @param Scope                            $scope  The scope.
	 * @param array<string, Drill|string>|null $drills Kind map; null uses the shipped drills.
	 */
	public function __construct( EnvironmentGuard $guard, DrillState $state, Scope $scope, ?array $drills = null ) {
		$this->guard  = $guard;
		$this->state  = $state;
		$this->scope  = $scope;
		$this->drills = $drills ?? self::CLASSES;
	}

	/**
	 * Run the boot sequence. Nothing else is added on any request.
	 */
	public function boot(): void {
		if ( ! $this->guard->allows() ) {
			// Only admin requests read the option, so front-end requests add no query.
			if ( EnvironmentGuard::REASON_KILL_SWITCH === $this->guard->reason() ) {
				add_action( 'admin_init', array( $this, 'end_for_kill_switch' ) );
			}
			return;
		}

		$state = $this->state->current();
		if ( null === $state || ! $this->affects( $state ) ) {
			return;
		}

		$drill = $this->drill( $state['kind'] );
		if ( null !== $drill ) {
			$drill->register( is_array( $state['options'] ?? null ) ? $state['options'] : array() );
		}
	}

	/**
	 * Whether the drill affects this request. Cron is site-wide whatever its stored scope: cron and loopback
	 * requests carry no cookie (SPEC F4). Scope still skips the always-open lane.
	 *
	 * @param array<string, mixed> $state The active drill.
	 */
	private function affects( array $state ): bool {
		if ( 'cron' === $state['kind'] ) {
			$state['scope'] = 'everyone';
		}
		return $this->scope->affects( $state );
	}

	/**
	 * With the kill switch set, a stored drill is ended so it can't resume when the switch is removed.
	 */
	public function end_for_kill_switch(): void {
		$this->state->end( 'kill_switch' );
	}

	/**
	 * The drill for a kind, or null when its class isn't there yet.
	 *
	 * @param string $kind The kind.
	 */
	private function drill( string $kind ): ?Drill {
		$entry = $this->drills[ $kind ] ?? null;
		if ( $entry instanceof Drill ) {
			return $entry;
		}
		if ( is_string( $entry ) && class_exists( $entry ) ) {
			$drill = new $entry();
			return $drill instanceof Drill ? $drill : null;
		}
		return null;
	}
}
