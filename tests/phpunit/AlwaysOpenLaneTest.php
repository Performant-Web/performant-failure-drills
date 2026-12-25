<?php
/**
 * Scope: the always-open lane (SPEC §6 Must never 4).
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests set argv on purpose.

namespace Performant\FailureDrills\Tests;

/**
 * With an everyone drill, these requests are never affected.
 */
class AlwaysOpenLaneTest extends ScopeTestCase {

	/**
	 * Cases: page, query, URI, cli, argv, affected.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function requests(): array {
		return array(
			'front page'         => array( 'index.php', array(), '/', false, array(), true ),
			'dashboard'          => array( 'index.php', array(), '/wp-admin/index.php', false, array(), true ),
			'other tools page'   => array( 'tools.php', array( 'page' => 'site-health' ), '/wp-admin/tools.php', false, array(), true ),
			'other admin-post'   => array( 'admin-post.php', array( 'action' => 'other' ), '/wp-admin/admin-post.php', false, array(), true ),
			'other rest'         => array( 'index.php', array(), '/wp-json/wp/v2/posts', false, array(), true ),
			'lookalike rest'     => array( 'index.php', array(), '/wp-json/performant-drills/v10/stop', false, array(), true ),
			'other wp-cli'       => array( 'index.php', array(), '/', true, array( 'wp', 'option' ), true ),
			'login'              => array( 'wp-login.php', array(), '/wp-login.php', false, array(), false ),
			'screen'             => array( 'tools.php', array( 'page' => 'performant-failure-drills' ), '/wp-admin/tools.php?page=performant-failure-drills', false, array(), false ),
			'stop'               => array( 'admin-post.php', array( 'action' => 'perfdrills_stop' ), '/wp-admin/admin-post.php', false, array(), false ),
			'start'              => array( 'admin-post.php', array( 'action' => 'perfdrills_start' ), '/wp-admin/admin-post.php', false, array(), false ),
			'rest pretty'        => array( 'index.php', array(), '/wp-json/performant-drills/v1/stop', false, array(), false ),
			'rest route arg'     => array( 'index.php', array( 'rest_route' => '/performant-drills/v1/status' ), '/?rest_route=/performant-drills/v1/status', false, array(), false ),
			'our wp-cli command' => array( 'index.php', array(), '/', true, array( 'wp', 'performant-drills', 'status' ), false ),
		);
	}

	/**
	 * Each request is affected or not.
	 *
	 * @dataProvider requests
	 *
	 * @param string               $page     pagenow.
	 * @param array<string, mixed> $query    Query.
	 * @param string               $uri      URI.
	 * @param bool                 $cli      Simulate WP-CLI.
	 * @param array<int, string>   $argv     argv.
	 * @param bool                 $affected Expected.
	 */
	public function test_lane( string $page, array $query, string $uri, bool $cli, array $argv, bool $affected ) {
		$this->request( $page, $query, $uri );
		$GLOBALS['argv'] = $argv;
		$this->assertSame( $affected, $this->scope( $cli )->affects( $this->state( 'everyone' ) ) );
	}
}
