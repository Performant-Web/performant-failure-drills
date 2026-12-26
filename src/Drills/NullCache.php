<?php
/**
 * The stand-in object cache of the cache drill (SPEC §9, component 15 note).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Drills;

/**
 * Answers like an empty cache: every read misses, every write is dropped. It stores nothing, writes nothing
 * and never calls the object it replaced. It counts misses and drops for the report.
 */
class NullCache {

	/**
	 * Reads that missed, one per key.
	 *
	 * @var int
	 */
	private $reads = 0;

	/**
	 * Writes that were dropped, one per key.
	 *
	 * @var int
	 */
	private $writes = 0;

	/**
	 * Reads that missed.
	 */
	public function reads(): int {
		return $this->reads;
	}

	/**
	 * Writes that were dropped.
	 */
	public function writes(): int {
		return $this->writes;
	}

	/**
	 * Always a miss.
	 *
	 * @param int|string $key    Key.
	 * @param string     $group  Group.
	 * @param bool       $force  Unused.
	 * @param bool|null  $found  Set to false.
	 * @return false
	 */
	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		unset( $key, $group, $force );
		$found = false;
		++$this->reads;
		return false;
	}

	/**
	 * Every key is a miss.
	 *
	 * @param array<int|string, mixed> $keys   Keys.
	 * @param string                   $group  Group.
	 * @param bool                     $force  Unused.
	 * @return array<int|string, false>
	 */
	public function get_multiple( $keys, $group = 'default', $force = false ) {
		unset( $group, $force );
		$out = array();
		foreach ( (array) $keys as $key ) {
			$out[ $key ] = false;
			++$this->reads;
		}
		return $out;
	}

	/**
	 * Dropped; reports success so callers carry on.
	 *
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expiry.
	 */
	public function add( $key, $data, $group = 'default', $expire = 0 ): bool {
		unset( $key, $data, $group, $expire );
		++$this->writes;
		return true;
	}

	/**
	 * Dropped; reports success.
	 *
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expiry.
	 */
	public function set( $key, $data, $group = 'default', $expire = 0 ): bool {
		return $this->add( $key, $data, $group, $expire );
	}

	/**
	 * Every key dropped.
	 *
	 * @param array<int|string, mixed> $data   Key => value.
	 * @param string                   $group  Group.
	 * @param int                      $expire Expiry.
	 * @return array<int|string, true>
	 */
	public function add_multiple( array $data, $group = 'default', $expire = 0 ) {
		unset( $group, $expire );
		$out = array();
		foreach ( array_keys( $data ) as $key ) {
			$out[ $key ] = true;
			++$this->writes;
		}
		return $out;
	}

	/**
	 * Every key dropped.
	 *
	 * @param array<int|string, mixed> $data   Key => value.
	 * @param string                   $group  Group.
	 * @param int                      $expire Expiry.
	 * @return array<int|string, true>
	 */
	public function set_multiple( array $data, $group = 'default', $expire = 0 ) {
		return $this->add_multiple( $data, $group, $expire );
	}

	/**
	 * Nothing is there to replace.
	 *
	 * @param int|string $key    Key.
	 * @param mixed      $data   Data.
	 * @param string     $group  Group.
	 * @param int        $expire Expiry.
	 */
	public function replace( $key, $data, $group = 'default', $expire = 0 ): bool {
		unset( $key, $data, $group, $expire );
		++$this->writes;
		return false;
	}

	/**
	 * Nothing is there to increase.
	 *
	 * @param int|string $key    Key.
	 * @param int        $offset Offset.
	 * @param string     $group  Group.
	 */
	public function incr( $key, $offset = 1, $group = 'default' ): bool {
		unset( $key, $offset, $group );
		++$this->writes;
		return false;
	}

	/**
	 * Nothing is there to decrease.
	 *
	 * @param int|string $key    Key.
	 * @param int        $offset Offset.
	 * @param string     $group  Group.
	 */
	public function decr( $key, $offset = 1, $group = 'default' ): bool {
		return $this->incr( $key, $offset, $group );
	}

	/**
	 * Nothing is there to delete.
	 *
	 * @param int|string $key   Key.
	 * @param string     $group Group.
	 * @param bool       $deprecated Unused.
	 */
	public function delete( $key, $group = 'default', $deprecated = false ): bool {
		unset( $key, $group, $deprecated );
		return false;
	}

	/**
	 * Nothing is there to delete.
	 *
	 * @param array<int|string, mixed> $keys  Keys.
	 * @param string                   $group Group.
	 * @return array<int|string, false>
	 */
	public function delete_multiple( array $keys, $group = 'default' ) {
		unset( $group );
		return array_fill_keys( $keys, false );
	}

	/**
	 * Already empty.
	 */
	public function flush(): bool {
		return true;
	}

	/**
	 * Already empty.
	 *
	 * @param string $group Group.
	 */
	public function flush_group( $group ): bool {
		unset( $group );
		return true;
	}

	/**
	 * Already empty.
	 */
	public function flush_runtime(): bool {
		return true;
	}

	/**
	 * Nothing to close.
	 */
	public function close(): bool {
		return true;
	}

	/**
	 * Nothing to remember.
	 *
	 * @param string|string[] $groups Groups.
	 */
	public function add_global_groups( $groups ): void {
		unset( $groups );
	}

	/**
	 * Nothing to remember.
	 *
	 * @param string|string[] $groups Groups.
	 */
	public function add_non_persistent_groups( $groups ): void {
		unset( $groups );
	}

	/**
	 * Nothing to switch.
	 *
	 * @param int $blog_id Blog ID.
	 */
	public function switch_to_blog( $blog_id ): void {
		unset( $blog_id );
	}

	/**
	 * Nothing to reset (deprecated core method).
	 */
	public function reset(): void {}

	/**
	 * Nothing to print (core's method echoes cache stats).
	 */
	public function stats(): void {}
}
