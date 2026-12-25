<?php
/**
 * Activation, migrations, deactivation, multisite and uninstall (SPEC §9 Data, §11, §14; CORE C12).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\State\DrillState;
use WP_Site;

/**
 * Owns everything the plugin stores outside DrillState's logic: the events table, the schema version,
 * and the list of what uninstall removes or keeps.
 */
final class Lifecycle {

	/** Schema version this code expects. Raise it with each change to the table, and add the step to migrate(). */
	const DB_VERSION     = 1;
	const VERSION_OPTION = 'perfdrills_db_version';
	const KEEP_OPTION    = 'perfdrills_keep';
	const TABLE          = 'perfdrills_events';

	/** Removed on uninstall even when "Keep my reports" is ticked. */
	const ALWAYS_REMOVED = array( DrillState::OPTION, 'perfdrills_secret' );

	/** Kept on uninstall when "Keep my reports" is ticked, so a reinstall still knows to keep and can migrate. */
	const KEPT_OPTIONS = array( 'perfdrills_reports', self::KEEP_OPTION, self::VERSION_OPTION );

	/**
	 * The events table's name on the current site.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Activation hook: this site, or each site of the network on network activation.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ): void {
		self::each_site( (bool) $network_wide, array( self::class, 'install' ) );
	}

	/**
	 * Set up the current site: the table, its version, and the empty drill state. Shows no notice (SPEC §14).
	 */
	public static function install(): void {
		self::migrate();
		// An empty array, not a missing option: a missing autoloaded option costs a query (SPEC §10).
		add_option( DrillState::OPTION, array(), '', true );
	}

	/**
	 * Bring the table up to DB_VERSION. Idempotent; the version only moves once the table is verified,
	 * so a failed attempt is tried again on the next admin_init (STANDARDS §5.1).
	 */
	public static function migrate(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}
		self::create_table();
		if ( self::table_exists() ) {
			update_option( self::VERSION_OPTION, self::DB_VERSION, true );
		}
	}

	/**
	 * Whether the events table exists on the current site.
	 *
	 * @return bool
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check, never cached.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Deactivation hook: end the drill on this site, or on each site of the network (Must never 6).
	 * Reports and the events table are kept (SPEC §14).
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( $network_wide = false ): void {
		self::each_site( (bool) $network_wide, array( self::class, 'end_drill' ) );
	}

	/**
	 * End the current site's drill, if one is active. The guard doesn't matter here: ending is always allowed.
	 */
	public static function end_drill(): void {
		$state = new DrillState( new EnvironmentGuard( wp_get_environment_type(), false ) );
		$state->end( 'deactivation' );
	}

	/**
	 * Multisite: a new site on a network where the plugin is network-active gets its table (SPEC §11).
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function initialize_site( WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFDRILLS_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Multisite: drop a deleted site's events table along with core's (wpmu_drop_tables).
	 *
	 * @param string[] $tables  Tables WordPress will drop.
	 * @param int      $site_id The site being deleted.
	 * @return string[]
	 */
	public static function drop_site_table( $tables, $site_id = 0 ): array {
		global $wpdb;
		$tables   = (array) $tables;
		$tables[] = $wpdb->get_blog_prefix( (int) $site_id ) . self::TABLE;
		return $tables;
	}

	/**
	 * Uninstall: each site of a network, or this site.
	 */
	public static function uninstall(): void {
		self::each_site( is_multisite(), array( self::class, 'uninstall_site' ) );
		if ( is_multisite() ) {
			global $wpdb;
			foreach ( self::names_like( $wpdb->sitemeta, 'meta_key', '_site_transient_' ) as $name ) {
				delete_site_option( $name );
			}
		}
	}

	/**
	 * Remove the current site's data; with "Keep my reports" ticked, keep the reports, the table, the keep
	 * flag and the schema version (SPEC §9 Data, §14).
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		$keep = (bool) get_option( self::KEEP_OPTION, false );

		foreach ( self::ALWAYS_REMOVED as $option ) {
			delete_option( $option );
		}
		foreach ( self::names_like( $wpdb->options, 'option_name', '_transient_' ) as $name ) {
			delete_option( $name );
		}

		if ( $keep ) {
			return;
		}
		foreach ( self::KEPT_OPTIONS as $option ) {
			delete_option( $option );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Our own table, removed on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
	}

	/**
	 * Create or update the events table with dbDelta. Writing rows is the Recorder's job.
	 */
	private static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				drill_id char(16) NOT NULL,
				recorded_at datetime NOT NULL,
				path varchar(255) NOT NULL DEFAULT '',
				kind varchar(20) NOT NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				details longtext NULL,
				PRIMARY KEY  (id),
				KEY drill_time (drill_id,recorded_at)
			) {$collate};"
		);
	}

	/**
	 * Our transients' rows, with and without "timeout_", found by name prefix: transients have no registry.
	 * Deleted through the options API afterwards, so the object cache forgets them too.
	 *
	 * @param string $table  Core table: options or sitemeta.
	 * @param string $column Its name column.
	 * @param string $prefix `_transient_` or `_site_transient_`.
	 * @return string[]
	 */
	private static function names_like( string $table, string $column, string $prefix ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transients have no API to list them.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT %i FROM %i WHERE %i LIKE %s OR %i LIKE %s',
				$column,
				$table,
				$column,
				$wpdb->esc_like( $prefix . 'perfdrills_' ) . '%',
				$column,
				$wpdb->esc_like( $prefix . 'timeout_perfdrills_' ) . '%'
			)
		);
		return array_map( 'strval', (array) $names );
	}

	/**
	 * Run a callback on each site of the network, or on the current site only.
	 *
	 * @param bool     $all_sites Whether to run on every site (multisite only).
	 * @param callable $callback  What to run.
	 */
	private static function each_site( bool $all_sites, callable $callback ): void {
		if ( ! $all_sites || ! is_multisite() ) {
			$callback();
			return;
		}
		$ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			$callback();
			restore_current_blog();
		}
	}
}
