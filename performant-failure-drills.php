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

add_action( 'plugins_loaded', array( Performant\FailureDrills\Plugin::class, 'boot' ) );
