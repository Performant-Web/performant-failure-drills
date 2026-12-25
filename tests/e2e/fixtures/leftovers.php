<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfdrills_like  = '%' . $wpdb->esc_like( 'perfdrills' ) . '%';
$perfdrills_found = array();
$perfdrills_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfdrills_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfdrills_found[] = $where . ':' . $name;
	}
};

$perfdrills_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfdrills_sites as $perfdrills_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfdrills_site );
	}
	$perfdrills_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfdrills_like ) );
	$perfdrills_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfdrills_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfdrills_hooks ) {
		foreach ( array_keys( (array) $perfdrills_hooks ) as $perfdrills_hook ) {
			if ( false !== strpos( (string) $perfdrills_hook, 'perfdrills' ) ) {
				$perfdrills_found[] = 'cron:' . $perfdrills_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfdrills_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfdrills' ) . '%' ) );
	$perfdrills_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfdrills_groups ) ) ) ) {
		$perfdrills_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfdrills_groups} WHERE slug LIKE %s", $perfdrills_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfdrills_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfdrills_like ) );
}
$perfdrills_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfdrills_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfdrills*' ) as $perfdrills_path ) {
	$perfdrills_found[] = 'uploads:' . basename( (string) $perfdrills_path );
}

$perfdrills_found = array_values( array_unique( $perfdrills_found ) );
sort( $perfdrills_found );
echo wp_json_encode( $perfdrills_found );
