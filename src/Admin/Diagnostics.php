<?php
/**
 * The plain-text diagnostics block (CORE C8, SPEC §7).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Admin;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\State\DrillState;

/**
 * Built only when the screen or Site Health asks. Nothing personal: no error messages, no request paths,
 * no host names, no URL but the home scheme and host. A refused site reads no perfdrills_ option.
 */
final class Diagnostics {

	const MAX_ERRORS = 20;

	/**
	 * Store the parts.
	 *
	 * @param EnvironmentGuard $guard   The guard.
	 * @param DrillState       $state   The state.
	 * @param ReportBuilder    $reports The reports.
	 */
	public function __construct( private EnvironmentGuard $guard, private DrillState $state, private ReportBuilder $reports ) {}

	/**
	 * The whole block.
	 *
	 * @return string
	 */
	public function text(): string {
		return implode( "\n", array_merge( $this->environment(), $this->rest() ) );
	}

	/**
	 * Site Health sections: our section added to the Info tab.
	 *
	 * @param mixed $info Core's sections.
	 * @return mixed
	 */
	public function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( $this->environment() as $line ) {
			$this->add_field( $fields, $line );
		}
		$drill = $this->guard->allows() ? $this->drill() : array();
		foreach ( $drill as $line ) {
			$this->add_field( $fields, $line );
		}
		foreach ( $this->problems() as $line ) {
			$this->add_field( $fields, $line );
		}
		$fields['diagnostics'] = array(
			'label'   => __( 'Diagnostics', 'performant-failure-drills' ),
			'value'   => $this->text(),
			'private' => false,
		);

		$info['performant-failure-drills'] = array(
			'label'  => __( 'Performant Failure Drills', 'performant-failure-drills' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Add one "Label: value" line as a field.
	 *
	 * @param array<string, mixed> $fields Fields so far.
	 * @param string               $line   The line.
	 */
	private function add_field( array &$fields, string $line ): void {
		$parts = explode( ': ', $line, 2 );
		$fields[ 'f' . count( $fields ) . '_' . sanitize_key( $parts[0] ) ] = array(
			'label'   => $parts[0],
			'value'   => $parts[1] ?? '',
			'private' => false,
		);
	}

	/**
	 * Sections 2 to 6 where drills may run; Software and Problems only where they may not.
	 *
	 * @return string[]
	 */
	private function rest(): array {
		if ( ! $this->guard->allows() ) {
			return array_merge( $this->software(), $this->problems() );
		}
		return array_merge( $this->drill(), $this->storage(), $this->software(), $this->last_report(), $this->problems() );
	}

	/**
	 * Section 1.
	 *
	 * @return string[]
	 */
	private function environment(): array {
		global $wpdb;
		$home   = (array) wp_parse_url( home_url() );
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$server = '' === $server ? 'unknown' : $server;
		$reason = $this->guard->reason();
		return array(
			'Plugin version: ' . PERFDRILLS_VERSION,
			'WordPress: ' . get_bloginfo( 'version' ) . ( is_multisite() ? ' (multisite)' : '' ),
			'PHP: ' . PHP_VERSION,
			'Database: ' . sanitize_text_field( (string) $wpdb->db_server_info() ),
			'Web server: ' . $server,
			'Home URL: ' . ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'Environment type: ' . wp_get_environment_type(),
			'PERFDRILLS_DISABLE: ' . ( defined( 'PERFDRILLS_DISABLE' ) && PERFDRILLS_DISABLE ? 'on' : 'off' ),
			'Drills: ' . ( EnvironmentGuard::REASON_OK === $reason ? 'allowed' : $reason ),
		);
	}

	/**
	 * Section 2.
	 *
	 * @return string[]
	 */
	private function drill(): array {
		$active = $this->state->current();
		if ( null === $active ) {
			return array( 'Drill: none active' );
		}
		$mode  = is_array( $active['options'] ?? null ) ? (string) ( $active['options']['mode'] ?? '' ) : '';
		$lines = array(
			'Drill: ' . $active['kind'],
			'Drill mode: ' . ( '' === $mode ? 'none' : $mode ),
			'Drill scope: ' . $active['scope'],
			'Drill minutes left: ' . (int) ceil( max( 0, $active['ends_at'] - time() ) / 60 ),
		);
		if ( 'http' === $active['kind'] ) {
			$hosts   = is_array( $active['options'] ?? null ) ? ( $active['options']['hosts'] ?? array() ) : array();
			$lines[] = 'Drill hosts: ' . ( is_array( $hosts ) ? count( $hosts ) : 0 );
		}
		return $lines;
	}

	/**
	 * Section 3.
	 *
	 * @return string[]
	 */
	private function storage(): array {
		return array(
			'Events table: ' . ( Lifecycle::table_exists() ? 'ok' : 'missing' ),
			'Database version: ' . (int) get_option( Lifecycle::VERSION_OPTION, 0 ),
			'Reports kept: ' . count( $this->reports->all() ),
			'Keep my reports: ' . ( get_option( Lifecycle::KEEP_OPTION ) ? 'on' : 'off' ),
		);
	}

	/**
	 * Section 4: names and versions only.
	 *
	 * @return string[]
	 */
	private function software(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$names[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		sort( $names, SORT_STRING | SORT_FLAG_CASE );
		$theme = wp_get_theme();
		return array(
			'Active plugins: ' . ( array() === $names ? 'none' : implode( ', ', $names ) ),
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
		);
	}

	/**
	 * Section 5.
	 *
	 * @return string[]
	 */
	private function last_report(): array {
		$entries = $this->reports->all();
		if ( array() === $entries ) {
			return array( 'Last report: none' );
		}
		usort( $entries, static fn( $a, $b ) => (int) ( $b['started_at'] ?? 0 ) <=> (int) ( $a['started_at'] ?? 0 ) );
		$e       = $entries[0];
		$summary = is_array( $e['summary'] ?? null ) ? $e['summary'] : array();
		$base    = is_array( $e['baseline'] ?? null ) ? $e['baseline'] : array();
		$options = is_array( $e['options'] ?? null ) ? $e['options'] : array();
		$lines   = array(
			'Last report: ' . ( $e['kind'] ?? '' ),
			'Last report mode: ' . ( $options['mode'] ?? 'none' ),
			'Last report scope: ' . ( $e['scope'] ?? '' ),
			'Last report reason: ' . ( $e['reason'] ?? 'still running' ),
			'Last report requests: ' . (int) ( $summary['requests'] ?? 0 ),
			'Last report over cap: ' . (int) ( $summary['over_cap'] ?? 0 ),
			'Last report baseline: ' . ( isset( $base['median_ms'] ) ? (int) $base['median_ms'] . ' ms' : (string) ( $base['reason'] ?? 'none' ) ),
		);
		$errors  = array_values( array_filter( (array) ( $summary['errors'] ?? array() ), 'is_array' ) );
		usort(
			$errors,
			static function ( $a, $b ) {
				$by_count = (int) ( $b['count'] ?? 1 ) <=> (int) ( $a['count'] ?? 1 );
				return 0 !== $by_count ? $by_count : strcmp( (string) ( $a['file'] ?? '' ), (string) ( $b['file'] ?? '' ) );
			}
		);
		foreach ( array_slice( $errors, 0, self::MAX_ERRORS ) as $err ) {
			$lines[] = sprintf( 'Error: %s | %s | %d | %d', $err['type'] ?? '', $err['file'] ?? '', $err['line'] ?? 0, $err['count'] ?? 1 );
		}
		return $lines;
	}

	/**
	 * Section 6: each problem with its cause and fix.
	 *
	 * @return string[]
	 */
	private function problems(): array {
		$lines  = array();
		$reason = $this->guard->reason();
		if ( EnvironmentGuard::REASON_KILL_SWITCH === $reason ) {
			$lines[] = 'Problems: the kill switch is on. PERFDRILLS_DISABLE is set in wp-config.php; remove it to allow drills.';
		} elseif ( EnvironmentGuard::REASON_ENVIRONMENT === $reason ) {
			$lines[] = "Problems: the environment type refuses drills. Set define( 'WP_ENVIRONMENT_TYPE', 'staging' ); in wp-config.php on a staging copy.";
		}
		if ( ! $this->guard->allows() ) {
			return $lines;
		}
		if ( ! Lifecycle::table_exists() ) {
			$lines[] = 'Problems: the events table is missing. Open any admin page to create it, or deactivate and activate the plugin.';
		}
		$entries = $this->reports->all();
		if ( array() !== $entries ) {
			usort( $entries, static fn( $a, $b ) => (int) ( $b['started_at'] ?? 0 ) <=> (int) ( $a['started_at'] ?? 0 ) );
			$base = $entries[0]['baseline'] ?? null;
			if ( is_array( $base ) && 'page_cache' === ( $base['reason'] ?? '' ) ) {
				$lines[] = 'Problems: the last report has no baseline because a page cache answered. Turn the page cache off while you run a drill.';
			}
		}
		return array() === $lines ? array( 'Problems: none' ) : $lines;
	}
}
