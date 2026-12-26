<?php
/**
 * What every drill implements (SPEC §9 component 4).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * One kind of failure: http, mail, cron, queries or cache.
 */
interface Drill {

	/**
	 * The drill's kind: http, mail, cron, queries or cache.
	 */
	public function kind(): string;

	/**
	 * The modes this drill offers.
	 *
	 * @return string[]
	 */
	public function modes(): array;

	/**
	 * Normalise options and fill defaults.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 * @return array<string, mixed>|WP_Error Clean options, or an error with code perfdrills_bad_option and the field.
	 */
	public function validate( array $options );

	/**
	 * Add the drill's hooks. Called only for a request the drill affects.
	 *
	 * @param array<string, mixed> $options The stored, validated options.
	 */
	public function register( array $options ): void;

	/**
	 * What was injected on this request, for the Recorder.
	 *
	 * @return array<int, array{kind: string, mode: string, target: string, ms: int, capped: bool, count?: int}>
	 */
	public function injections(): array;
}
