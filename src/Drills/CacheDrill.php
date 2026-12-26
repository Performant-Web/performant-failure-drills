<?php
/**
 * The cache drill: the object cache is gone for this request (SPEC §9 component 15, F9).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

use WP_Error;

/**
 * Swaps $wp_object_cache for a NullCache. The real cache object is never called, so a persistent drop-in
 * is neither read nor written by this request. Nothing is stored by the drill.
 */
class CacheDrill implements Drill {

	const UNAVAILABLE = 'unavailable';

	/**
	 * The stand-in, set by register().
	 *
	 * @var NullCache|null
	 */
	private $cache = null;

	/**
	 * The drill kind.
	 */
	public function kind(): string {
		return 'cache';
	}

	/**
	 * The modes offered.
	 */
	public function modes(): array {
		return array( self::UNAVAILABLE );
	}

	/**
	 * Default and check the options.
	 *
	 * @param array<string, mixed> $options Options as submitted.
	 * @return array<string, mixed>|WP_Error
	 */
	public function validate( array $options ) {
		$mode = $options['mode'] ?? self::UNAVAILABLE;
		if ( ! is_string( $mode ) || ! in_array( $mode, $this->modes(), true ) ) {
			return new WP_Error(
				'perfdrills_bad_option',
				__( 'Choose one of the listed cache modes.', 'performant-failure-drills' ),
				array( 'field' => 'mode' )
			);
		}
		return array( 'mode' => $mode );
	}

	/**
	 * Replace the object cache. Nothing else is done.
	 *
	 * @param array<string, mixed> $options The stored options.
	 */
	public function register( array $options ): void {
		unset( $options );
		$this->cache                = new NullCache();
		$GLOBALS['wp_object_cache'] = $this->cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The point of the drill.
	}

	/**
	 * What was injected on this request. A third entry says something put another cache in place.
	 *
	 * @return array<int, array{kind: string, mode: string, target: string, ms: int, capped: bool, count?: int}>
	 */
	public function injections(): array {
		if ( null === $this->cache ) {
			return array();
		}

		$out = array(
			$this->entry( 'reads', $this->cache->reads() ),
			$this->entry( 'writes', $this->cache->writes() ),
		);
		if ( ( $GLOBALS['wp_object_cache'] ?? null ) !== $this->cache ) {
			$out[] = $this->entry( 'replaced', 1 );
		}
		return $out;
	}

	/**
	 * One injection entry.
	 *
	 * @param string $target The target.
	 * @param int    $count  The count.
	 * @return array{kind: string, mode: string, target: string, ms: int, capped: bool, count: int}
	 */
	private function entry( string $target, int $count ): array {
		return array(
			'kind'   => 'cache',
			'mode'   => self::UNAVAILABLE,
			'target' => $target,
			'ms'     => 0,
			'capped' => false,
			'count'  => $count,
		);
	}
}
