<?php
/**
 * Uninstall: removes every option, transient and the events table on each site, unless "Keep my reports"
 * is ticked (SPEC §9 Data, §14). The list lives in Lifecycle.
 *
 * @package Performant\FailureDrills
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// On a PHP or WordPress too old to load the plugin, it never stored anything.
if ( ! Performant\FailureDrills\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\FailureDrills\Autoloader::register( __DIR__ . '/src' );
Performant\FailureDrills\Lifecycle::uninstall();
