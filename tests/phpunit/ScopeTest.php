<?php
/**
 * Scope: the drill cookie decides who a starter-scope drill affects (SPEC §6 Must never 5).
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

/**
 * Cookie checks and the cookie's attributes.
 */
class ScopeTest extends ScopeTestCase {

	public function test_no_cookie_is_not_affected_and_costs_no_query() {
		$this->request( 'index.php' );
		$scope = $this->scope();
		$state = $this->state( 'starter' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertFalse( $scope->affects( $state ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_valid_cookie_is_affected() {
		$this->request( 'index.php' );
		$state = $this->state( 'starter' );
		$this->scope()->issue_cookie( $state );
		$this->assertTrue( $this->scope()->affects( $state ) );
	}

	public function test_no_state_is_not_affected() {
		$this->assertFalse( $this->scope()->affects( null ) );
	}

	public function test_forged_hmac_is_not_affected() {
		$this->request( 'index.php' );
		$state = $this->state( 'starter' );
		$this->scope()->issue_cookie( $state );
		$_COOKIE['perfdrills_drill'] = $state['id'] . '.' . $state['ends_at'] . '.' . str_repeat( 'a', 64 );
		$this->assertFalse( $this->scope()->affects( $state ) );
	}

	public function test_changed_end_time_is_not_affected() {
		$this->request( 'index.php' );
		$state = $this->state( 'starter' );
		$this->scope()->issue_cookie( $state );
		$parts                       = explode( '.', $_COOKIE['perfdrills_drill'] );
		$_COOKIE['perfdrills_drill'] = $parts[0] . '.' . ( (int) $parts[1] + 600 ) . '.' . $parts[2];
		$this->assertFalse( $this->scope()->affects( $state ) );
	}

	public function test_expired_cookie_is_not_affected() {
		$this->request( 'index.php' );
		$state = $this->state( 'starter', -5 );
		$this->scope()->issue_cookie( $state );
		$this->assertFalse( $this->scope()->affects( $state ) );
	}

	public function test_cookie_from_an_earlier_drill_is_not_affected() {
		$this->request( 'index.php' );
		$this->scope()->issue_cookie( $this->state( 'starter', 300, 'old' ) );
		$this->assertFalse( $this->scope()->affects( $this->state( 'starter', 300, 'new' ) ) );
	}

	public function test_everyone_needs_no_cookie() {
		$this->request( 'index.php' );
		$this->assertTrue( $this->scope()->affects( $this->state( 'everyone' ) ) );
	}

	public function test_cookie_is_http_only_lax_and_holds_no_user_id() {
		$user  = self::factory()->user->create();
		$state = $this->state( 'starter' ) + array( 'starter' => $user );
		$line  = $this->scope()->issue_cookie( $state );
		$this->assertStringContainsString( 'HttpOnly', $line );
		$this->assertStringContainsString( 'SameSite=Lax', $line );
		$parts = explode( '.', $_COOKIE['perfdrills_drill'] );
		$this->assertCount( 3, $parts );
		$this->assertSame( $state['id'], $parts[0] );
		$this->assertSame( (string) $state['ends_at'], $parts[1] );
		$this->assertSame( 64, strlen( get_option( 'perfdrills_secret' ) ) );
	}

	public function test_clear_cookie_removes_it() {
		$this->scope()->issue_cookie( $this->state( 'starter' ) );
		$this->scope()->clear_cookie();
		$this->assertArrayNotHasKey( 'perfdrills_drill', $_COOKIE );
	}
}
