<?php
/**
 * Answers "may a drill run now?" from the environment type and the kill switch (SPEC §6.1, §6.6, §9).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Guard;

/**
 * Pure decision: no options, no queries, no filters, so a refused site pays nothing (SPEC §10).
 */
final class EnvironmentGuard {

	const REASON_OK          = 'ok';
	const REASON_ENVIRONMENT = 'environment';
	const REASON_KILL_SWITCH = 'kill_switch';

	/**
	 * Environment types a drill may run on. Exact match: there is no filter to widen this list.
	 *
	 * @var string[]
	 */
	const ALLOWED_TYPES = array( 'local', 'development', 'staging' );

	/**
	 * Environment type, as wp_get_environment_type() reports it.
	 *
	 * @var string
	 */
	private $environment_type;

	/**
	 * Whether PERFDRILLS_DISABLE is set.
	 *
	 * @var bool
	 */
	private $kill_switch;

	/**
	 * Store the two inputs; the decision is made when asked.
	 *
	 * @param string $environment_type Environment type, as wp_get_environment_type() reports it.
	 * @param bool   $kill_switch      Whether PERFDRILLS_DISABLE is set in wp-config.php.
	 */
	public function __construct( string $environment_type, bool $kill_switch ) {
		$this->environment_type = $environment_type;
		$this->kill_switch      = $kill_switch;
	}

	/**
	 * Whether a drill may run.
	 *
	 * @return bool
	 */
	public function allows(): bool {
		return self::REASON_OK === $this->reason();
	}

	/**
	 * Why a drill may not run, or REASON_OK. The kill switch wins: it is the owner's explicit choice.
	 *
	 * @return string One of the REASON_* constants.
	 */
	public function reason(): string {
		if ( $this->kill_switch ) {
			return self::REASON_KILL_SWITCH;
		}
		if ( ! in_array( $this->environment_type, self::ALLOWED_TYPES, true ) ) {
			return self::REASON_ENVIRONMENT;
		}
		return self::REASON_OK;
	}

	/**
	 * Translated text for the screen, REST and CLI. Empty when a drill may run.
	 *
	 * @return string
	 */
	public function message(): string {
		switch ( $this->reason() ) {
			case self::REASON_KILL_SWITCH:
				return __( 'Failure drills are turned off by PERFDRILLS_DISABLE in wp-config.php.', 'performant-failure-drills' );
			case self::REASON_ENVIRONMENT:
				return __( 'Failure drills only run on local, development and staging sites.', 'performant-failure-drills' ) . "\n"
					. __( "Set `define( 'WP_ENVIRONMENT_TYPE', 'staging' );` in wp-config.php on a staging copy.", 'performant-failure-drills' );
			default:
				return '';
		}
	}
}
