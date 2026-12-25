<?php
/**
 * Test-only: makes the tests site a staging site (tests/e2e/drills-main.spec.ts copies this into
 * wp-content/mu-plugins and removes it) (named to load first, before anything asks for the environment type). tests/ never ships (.distignore).
 *
 * @package Performant\FailureDrills
 */

if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', 'staging' );
}
