<?php
/**
 * The Failure Drills screen (SPEC §8 F1, F6, F8).
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride -- Tests set request globals on purpose.

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Admin\Screen;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;
use WP_UnitTestCase;

/**
 * Renders the screen's output buffer.
 */
class ScreenTest extends WP_UnitTestCase {

	/**
	 * Saved globals.
	 *
	 * @var array<string, mixed>
	 */
	private $saved = array();

	public function set_up() {
		parent::set_up();
		$this->saved = array( $_GET, $_POST, $_REQUEST, $GLOBALS['submenu'] ?? null, $GLOBALS['wpdb']->num_queries );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( ReportBuilder::OPTION );
		delete_option( DrillState::OPTION );
	}

	public function tear_down() {
		list( $_GET, $_POST, $_REQUEST, $GLOBALS['submenu'] ) = array_slice( $this->saved, 0, 4 );
		wp_dequeue_script( 'perfdrills-screen' );
		parent::tear_down();
	}

	private function screen( string $env = 'staging', bool $kill = false ): Screen {
		$guard = new EnvironmentGuard( $env, $kill );
		return new Screen( $guard, new DrillState( $guard ), new ReportBuilder() );
	}

	private function output( Screen $screen ): string {
		ob_start();
		$screen->render();
		return (string) ob_get_clean();
	}

	private function slug_in_menu(): bool {
		foreach ( $GLOBALS['submenu']['tools.php'] ?? array() as $item ) {
			if ( Scope::SCREEN_SLUG === $item[2] ) {
				return true;
			}
		}
		return false;
	}

	public function test_production_shows_the_refusal_and_no_form(): void {
		$html = $this->output( $this->screen( 'production' ) );
		$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $html );
		$this->assertStringNotContainsString( 'perfdrills-start', $html );
	}

	public function test_staging_shows_the_form_with_only_me_checked(): void {
		$html = $this->output( $this->screen() );
		$this->assertStringContainsString( 'Drills are available on this', $html );
		$this->assertMatchesRegularExpression( '/value="starter" checked/', $html );
		$this->assertStringContainsString( 'max="15"', $html );
		$this->assertStringContainsString( 'id="perfdrills-minutes" min="1" max="15" value="5"', $html );
		$this->assertStringContainsString( 'WP-Cron drills affect every visitor and every background job on this site', $html );
	}

	public function test_staging_form_offers_the_object_cache_with_the_not_covered_sentence(): void {
		$html = $this->output( $this->screen() );
		$this->assertStringContainsString( 'name="kind" value="cache"', $html );
		$this->assertStringContainsString( 'Object cache', $html );
		$this->assertStringContainsString( 'data-drill="cache"', $html );
		$this->assertStringContainsString( 'Cache unavailable: every read misses and writes are dropped', $html );
		$this->assertStringContainsString(
			'This drill makes the cache return nothing. It does not test a real Redis or Memcached outage (a connection timeout or an error from the cache client), which needs the server or the drop-in.',
			$html
		);
	}

	public function test_production_form_has_no_cache_choice(): void {
		$this->assertStringNotContainsString( 'value="cache"', $this->output( $this->screen( 'production' ) ) );
	}

	public function test_an_active_drill_replaces_the_form_with_stop(): void {
		$guard = new EnvironmentGuard( 'staging', false );
		( new DrillState( $guard ) )->start( 'mail', array( 'mode' => 'fail' ), 'starter', 5, get_current_user_id() );
		$html = $this->output( $this->screen() );
		$this->assertStringNotContainsString( 'perfdrills-start', $html );
		$this->assertStringContainsString( 'Ends at', $html );
		$this->assertStringContainsString( 'value="perfdrills_stop"', $html );
		$this->assertMatchesRegularExpression( '/name="_wpnonce" value="[a-f0-9]+"/', $html );
	}

	public function test_no_reports_and_an_empty_report(): void {
		$this->assertStringContainsString( 'No drills yet', $this->output( $this->screen() ) );

		update_option(
			ReportBuilder::OPTION,
			array(
				array(
					'id'         => 'abc123',
					'kind'       => 'mail',
					'options'    => array( 'mode' => 'fail' ),
					'scope'      => 'starter',
					'starter'    => 0,
					'started_at' => time() - 60,
					'ends_at'    => time(),
					'ended_at'   => time(),
					'reason'     => 'stop',
					'baseline'   => null,
					'summary'    => array( 'requests' => 0 ),
				),
			),
			false
		);
		$_GET['report'] = 'abc123';
		$html           = $this->output( $this->screen() );
		$this->assertStringContainsString( ReportBuilder::NO_REQUESTS, $html );
		$this->assertStringContainsString( ReportBuilder::DISCLAIMER, $html );
		foreach ( ReportBuilder::NOT_COVERED as $item ) {
			$this->assertStringContainsString( esc_html( $item ), $html );
		}
	}

	public function test_the_screen_has_the_diagnostics_textarea_and_button(): void {
		$html = $this->output( $this->screen() );
		$this->assertStringContainsString( '<textarea id="perfdrills-diagnostics"', $html );
		$this->assertStringContainsString( 'rows="12"', $html );
		$this->assertStringContainsString( 'Copy diagnostics', $html );
	}

	public function test_an_unknown_report_id(): void {
		$_GET['report'] = 'nope';
		$this->assertStringContainsString( 'This report is no longer kept.', $this->output( $this->screen() ) );
	}

	public function test_the_script_loads_on_our_screen_only(): void {
		$screen = $this->screen();
		$screen->add_menu();
		$screen->enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfdrills-screen', 'enqueued' ) );
		$screen->enqueue( get_plugin_page_hookname( Scope::SCREEN_SLUG, 'tools.php' ) );
		$this->assertTrue( wp_script_is( 'perfdrills-screen', 'enqueued' ) );
	}

	public function test_a_subscriber_gets_no_menu_entry_and_no_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$GLOBALS['submenu'] = array();
		$this->screen()->add_menu();
		$this->assertFalse( $this->slug_in_menu() );
		$this->assertFalse( user_can( get_current_user_id(), 'manage_options' ) );
	}

	public function test_keep_handler_checks_the_nonce(): void {
		$_POST = array( '_wpnonce' => 'bad' );
		try {
			$this->screen()->handle_keep();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertFalse( (bool) get_option( Screen::KEEP_OPTION ) );
	}

	public function test_keep_handler_saves_with_a_good_nonce(): void {
		$_POST = array(
			'_wpnonce' => wp_create_nonce( Screen::KEEP_ACTION ),
			'keep'     => '1',
		);
		add_filter( 'wp_redirect', '__return_false' );
		$this->screen()->handle_keep();
		$this->assertSame( 1, (int) get_option( Screen::KEEP_OPTION ) );
	}

	public function test_ten_reports_render_within_the_query_budget(): void {
		global $wpdb;
		$entries = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$entries[] = array(
				'id'         => 'id' . $i,
				'kind'       => 'http',
				'started_at' => time() - $i,
				'ended_at'   => time(),
				'reason'     => 'stop',
				'starter'    => 1,
				'summary'    => array( 'requests' => $i ),
			);
		}
		update_option( ReportBuilder::OPTION, $entries, false );
		$before = $wpdb->num_queries;
		$this->output( $this->screen() );
		$this->assertLessThanOrEqual( 12, $wpdb->num_queries - $before );
	}
}
