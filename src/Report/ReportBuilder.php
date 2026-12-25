<?php
/**
 * Reports: one per drill, the last 10 kept (SPEC §9 component 11, F6).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Report;

use Performant\FailureDrills\Lifecycle;

/**
 * Opens an entry when a drill starts, fills its summary when the drill ends, and drops the oldest entry
 * (with its event rows) past 10. The entry holds facts only: no mark of any kind (SPEC §6 Must never 9).
 */
final class ReportBuilder {

	const OPTION       = 'perfdrills_reports';
	const KEEP         = 10;
	const OVER_CAP_KEY = 'perfdrills_over_cap_';

	const DISCLAIMER  = 'This report describes what happened during the drill. It does not say your site passed or failed.';
	const NO_REQUESTS = 'No requests were affected';

	/** Always listed, whatever the drill did (SPEC F6, §7, §9 "Early calls"). */
	const NOT_COVERED = array(
		'Database down or full',
		'Disk full',
		'DNS and TLS failures',
		'PHP-FPM worker exhaustion',
		'CDN or proxy down',
		'A real object cache outage',
		"Calls that don't use the WordPress HTTP API",
		'Calls made before this plugin loads',
		"Calls from a visitor's browser",
	);

	/**
	 * Hook the builder to the drill's start and end.
	 */
	public function boot(): void {
		add_action( 'perfdrills_drill_started', array( $this, 'open' ) );
		add_action( 'perfdrills_drill_ended', array( $this, 'close' ), 10, 2 );
	}

	/**
	 * Text for the over-cap count.
	 *
	 * @param int $count Requests seen and not recorded.
	 */
	public static function over_cap_text( int $count ): string {
		/* translators: %d: number of requests. */
		return sprintf( __( '%d more requests were seen and not recorded', 'performant-failure-drills' ), $count );
	}

	/**
	 * Open an entry for a drill that has just started; drop what ages out.
	 *
	 * @param array<string, mixed> $state The drill's state.
	 */
	public function open( array $state ): void {
		$entry = array(
			'id'         => (string) ( $state['id'] ?? '' ),
			'kind'       => $state['kind'] ?? null,
			'options'    => $state['options'] ?? null,
			'scope'      => $state['scope'] ?? null,
			'starter'    => (int) ( $state['starter'] ?? 0 ),
			'started_at' => (int) ( $state['started_at'] ?? time() ),
			'ends_at'    => (int) ( $state['ends_at'] ?? 0 ),
			'ended_at'   => null,
			'reason'     => null,
			'baseline'   => null,
			'summary'    => null,
		);

		$entries = $this->all();
		array_unshift( $entries, $entry );
		$entries = $this->sorted( $entries );
		foreach ( array_slice( $entries, self::KEEP ) as $old ) {
			$this->remove_events( (string) $old['id'] );
		}
		$this->save( array_slice( $entries, 0, self::KEEP ) );
	}

	/**
	 * Store Baseline's result on the drill's entry.
	 *
	 * @param string               $id     Drill ID.
	 * @param array<string, mixed> $result Baseline::measure()'s result.
	 */
	public function set_baseline( string $id, array $result ): void {
		$entries = $this->all();
		foreach ( $entries as $i => $entry ) {
			if ( $entry['id'] === $id ) {
				$entries[ $i ]['baseline'] = $result;
				$this->save( $entries );
				return;
			}
		}
	}

	/**
	 * Summarise the drill's events into its entry. Makes an entry when none was opened (SPEC §12).
	 *
	 * @param string $id     Drill ID.
	 * @param string $reason timeout, stop, deactivation or kill_switch.
	 */
	public function close( $id, $reason = 'stop' ): void {
		$id      = (string) $id;
		$entries = $this->all();
		$found   = null;
		foreach ( $entries as $i => $entry ) {
			if ( $entry['id'] === $id ) {
				$found = $i;
				break;
			}
		}
		if ( null === $found ) {
			array_unshift( $entries, $this->unknown_entry( $id ) );
			$found = 0;
		}

		$entries[ $found ]['ended_at'] = time();
		$entries[ $found ]['reason']   = (string) $reason;
		$entries[ $found ]['summary']  = $this->summarise( $id );
		$this->save( $this->sorted( $entries ) );
	}

	/**
	 * All entries, newest first by started_at.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$entries = array();
		foreach ( $stored as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) && is_string( $entry['id'] ) ) {
				$entries[] = $entry;
			}
		}
		return $this->sorted( $entries );
	}

	/**
	 * One entry, or null.
	 *
	 * @param string $id Drill ID.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		foreach ( $this->all() as $entry ) {
			if ( $entry['id'] === $id ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * What is known of a drill that started before this code was installed.
	 *
	 * @param string $id Drill ID.
	 * @return array<string, mixed>
	 */
	private function unknown_entry( string $id ): array {
		return array(
			'id'         => $id,
			'kind'       => null,
			'options'    => null,
			'scope'      => null,
			'starter'    => 0,
			'started_at' => time(),
			'ends_at'    => 0,
			'ended_at'   => null,
			'reason'     => null,
			'baseline'   => null,
			'summary'    => null,
		);
	}

	/**
	 * Read the drill's rows once and merge them.
	 *
	 * @param string $id Drill ID.
	 * @return array<string, mixed>
	 */
	private function summarise( string $id ): array {
		global $wpdb;

		$over_cap = (int) get_transient( self::OVER_CAP_KEY . $id );
		delete_transient( self::OVER_CAP_KEY . $id );

		// A missing table shows as a failed query. SHOW TABLES would not see the temporary tables of the test suite.
		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table, read once at the end of a drill.
		$result = $wpdb->get_results( $wpdb->prepare( 'SELECT duration_ms, details FROM %i WHERE drill_id = %s ORDER BY recorded_at, id', Lifecycle::table(), $id ), ARRAY_A );
		$wpdb->suppress_errors( false );
		$missing = ! is_array( $result ) || '' !== $wpdb->last_error;
		$rows    = is_array( $result ) ? $result : array();

		$errors    = array();
		$calls     = array();
		$injected  = array();
		$durations = array();
		foreach ( $rows as $row ) {
			$durations[] = (int) $row['duration_ms'];
			$details     = json_decode( (string) $row['details'], true );
			if ( ! is_array( $details ) ) {
				continue;
			}
			$this->merge_errors( $errors, (array) ( $details['errors'] ?? array() ) );
			$this->merge_calls( $calls, (array) ( $details['calls'] ?? array() ) );
			$this->merge_injections( $injected, (array) ( $details['injections'] ?? array() ) );
		}
		usort(
			$errors,
			static function ( $a, $b ) {
				return $b['count'] <=> $a['count'];
			}
		);

		return array(
			'requests'       => count( $rows ),
			'errors'         => $errors,
			'calls'          => array_values( $calls ),
			'injected'       => array_values( $injected ),
			'page_ms'        => $this->page_ms( $durations ),
			'over_cap'       => $over_cap,
			'events_missing' => $missing,
		);
	}

	/**
	 * Merge errors by type, message, file and line.
	 *
	 * @param array<string, array<mixed>> $into Merged so far.
	 * @param array<int, mixed>           $errors One request's errors.
	 */
	private function merge_errors( array &$into, array $errors ): void {
		foreach ( $errors as $error ) {
			if ( ! is_array( $error ) ) {
				continue;
			}
			$key   = (string) wp_json_encode( array( $error['type'] ?? null, $error['message'] ?? '', $error['file'] ?? '', $error['line'] ?? 0 ) );
			$count = (int) ( $error['count'] ?? 1 );

			if ( isset( $into[ $key ] ) ) {
				$into[ $key ]['count'] += $count;
				continue;
			}
			$error['count'] = $count;
			$into[ $key ]   = $error;
		}
	}

	/**
	 * Merge real calls by host.
	 *
	 * @param array<string, array<mixed>> $into Merged so far.
	 * @param array<int, mixed>           $calls One request's calls.
	 */
	private function merge_calls( array &$into, array $calls ): void {
		foreach ( $calls as $call ) {
			if ( ! is_array( $call ) ) {
				continue;
			}
			$host = (string) ( $call['host'] ?? '' );
			$code = (string) ( $call['code'] ?? '' );
			$ms   = (int) ( $call['ms'] ?? 0 );

			$into[ $host ] = $into[ $host ] ?? array(
				'host'       => $host,
				'count'      => 0,
				'errored'    => 0,
				'slowest_ms' => 0,
			);
			++$into[ $host ]['count'];
			// A WP_Error code is not numeric; a response counts when its status is not 2xx.
			if ( ! ctype_digit( $code ) || (int) $code < 200 || (int) $code > 299 ) {
				++$into[ $host ]['errored'];
			}
			$into[ $host ]['slowest_ms'] = max( $into[ $host ]['slowest_ms'], $ms );
		}
	}

	/**
	 * Merge injections by kind, mode and target.
	 *
	 * @param array<string, array<mixed>> $into Merged so far.
	 * @param array<int, mixed>           $injections One request's injections.
	 */
	private function merge_injections( array &$into, array $injections ): void {
		foreach ( $injections as $injection ) {
			if ( ! is_array( $injection ) ) {
				continue;
			}
			$kind   = (string) ( $injection['kind'] ?? '' );
			$mode   = (string) ( $injection['mode'] ?? '' );
			$target = (string) ( $injection['target'] ?? '' );
			$key    = (string) wp_json_encode( array( $kind, $mode, $target ) );

			$into[ $key ] = $into[ $key ] ?? array(
				'kind'     => $kind,
				'mode'     => $mode,
				'target'   => $target,
				'count'    => 0,
				'total_ms' => 0,
				'capped'   => 0,
			);
			++$into[ $key ]['count'];
			$into[ $key ]['total_ms'] += (int) ( $injection['ms'] ?? 0 );
			$into[ $key ]['capped']   += ! empty( $injection['capped'] ) ? 1 : 0;
		}
	}

	/**
	 * Median and slowest page time.
	 *
	 * @param int[] $durations Milliseconds.
	 * @return array{median: int|null, slowest: int|null}
	 */
	private function page_ms( array $durations ): array {
		if ( array() === $durations ) {
			return array(
				'median'  => null,
				'slowest' => null,
			);
		}
		sort( $durations );
		$n   = count( $durations );
		$mid = intdiv( $n, 2 );
		return array(
			'median'  => 1 === $n % 2 ? $durations[ $mid ] : (int) round( ( $durations[ $mid - 1 ] + $durations[ $mid ] ) / 2 ),
			'slowest' => $durations[ $n - 1 ],
		);
	}

	/**
	 * Remove an aged-out drill's event rows and over-cap count (SPEC §9 Data).
	 *
	 * @param string $id Drill ID.
	 */
	private function remove_events( string $id ): void {
		global $wpdb;
		delete_transient( self::OVER_CAP_KEY . $id );
		$wpdb->suppress_errors( true ); // The table may not exist.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE drill_id = %s', Lifecycle::table(), $id ) );
		$wpdb->suppress_errors( false );
	}

	/**
	 * Newest first by started_at; equal times keep their order.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array<int, array<string, mixed>>
	 */
	private function sorted( array $entries ): array {
		usort(
			$entries,
			static function ( $a, $b ) {
				return (int) ( $b['started_at'] ?? 0 ) <=> (int) ( $a['started_at'] ?? 0 );
			}
		);
		return $entries;
	}

	/**
	 * Store the entries, not autoloaded.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 */
	private function save( array $entries ): void {
		update_option( self::OPTION, array_values( $entries ), false );
	}
}
