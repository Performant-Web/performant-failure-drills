<?php
/**
 * Plugin Name:       Performant Failure Drills
 * Description:       On a staging site, switch on one failure at a time (slow or failing outside API, failing mail, stopped WP-Cron, slow queries) and see what broke.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-failure-drills
 *
 * @package Performant\FailureDrills
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFDRILLS_VERSION', '0.1.0' );
define( 'PERFDRILLS_FILE', __FILE__ );
define( 'PERFDRILLS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\FailureDrills\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\FailureDrills\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\FailureDrills\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\FailureDrills\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\FailureDrills\Lifecycle::class, 'deactivate' ) );

// Site creation and deletion on a network: registered on any environment type, so a deleted site's
// table never stays behind. Adding the hooks reads no option and runs no query (SPEC §10).
if ( is_multisite() ) {
	add_action( 'wp_initialize_site', array( Performant\FailureDrills\Lifecycle::class, 'initialize_site' ), 20 );
	add_filter( 'wpmu_drop_tables', array( Performant\FailureDrills\Lifecycle::class, 'drop_site_table' ), 10, 2 );
}

add_action( 'plugins_loaded', array( Performant\FailureDrills\Plugin::class, 'boot' ) );
