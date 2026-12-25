<?php
/**
 * The personal data exporter and eraser, and the policy text (SPEC §13, CORE C13).
 *
 * @package Performant\FailureDrills
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Tests fire core hooks on purpose.
namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Admin\Privacy;
use Performant\FailureDrills\Plugin;
use Performant\FailureDrills\Report\ReportBuilder;
use ReflectionProperty;
use WP_Privacy_Policy_Content;
use WP_UnitTestCase;

/**
 * Three stored reports: two started by user A, one by user B.
 */
class PrivacyTest extends WP_UnitTestCase {

	/**
	 * User A: started two reports.
	 *
	 * @var int
	 */
	private int $user_a;

	/**
	 * User B: started one report.
	 *
	 * @var int
	 */
	private int $user_b;

	public function set_up() {
		parent::set_up();
		$this->user_a = self::factory()->user->create( array( 'user_email' => 'a@example.test' ) );
		$this->user_b = self::factory()->user->create( array( 'user_email' => 'b@example.test' ) );
		update_option(
			ReportBuilder::OPTION,
			array(
				$this->report( 'r-old', $this->user_a, 1000 ),
				$this->report( 'r-b', $this->user_b, 2000 ),
				$this->report( 'r-new', $this->user_a, 3000 ),
			),
			false
		);
	}

	public function tear_down() {
		delete_option( ReportBuilder::OPTION );
		$this->reset_boot();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function report( string $id, int $starter, int $started ): array {
		return array(
			'id'         => $id,
			'kind'       => 'http',
			'options'    => array( 'mode' => 'fail' ),
			'scope'      => 'starter',
			'starter'    => $starter,
			'started_at' => $started,
			'ended_at'   => $started + 60,
			'reason'     => 'stop',
			'baseline'   => null,
			'summary'    => null,
		);
	}

	private function reset_boot(): void {
		$booted = new ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		$booted->setValue( null, false );
		unset( $GLOBALS['wp_actions']['perfdrills_loaded'] );
	}

	private function starters(): array {
		$starters = array();
		foreach ( get_option( ReportBuilder::OPTION ) as $entry ) {
			$starters[ $entry['id'] ] = $entry['starter'];
		}
		return $starters;
	}

	public function test_export_gives_the_users_reports_newest_first() {
		$result = ( new Privacy( new ReportBuilder() ) )->export( 'a@example.test' );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 2, $result['data'] );
		$this->assertSame( array( 'perfdrills-report-r-new', 'perfdrills-report-r-old' ), array_column( $result['data'], 'item_id' ) );
		$item = $result['data'][0];
		$this->assertSame( 'perfdrills-reports', $item['group_id'] );
		$this->assertSame( 'Failure drill reports', $item['group_label'] );
		$this->assertSame(
			array( 'Drill', 'Who was affected', 'Started', 'Ended', 'How it ended' ),
			array_column( $item['data'], 'name' )
		);
		$this->assertSame( array( 'Outside API calls', 'Only the person who started it', wp_date( 'Y-m-d H:i:s', 3000 ), wp_date( 'Y-m-d H:i:s', 3060 ), 'Stopped' ), array_column( $item['data'], 'value' ) );
	}

	public function test_export_of_an_unknown_email_gives_nothing() {
		$result = ( new Privacy( new ReportBuilder() ) )->export( 'nobody@example.test' );

		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			$result
		);
	}

	public function test_erase_sets_the_starter_to_zero_and_keeps_every_report() {
		$privacy = new Privacy( new ReportBuilder() );

		$result = $privacy->erase( 'a@example.test' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame(
			array(
				'r-old' => 0,
				'r-b'   => $this->user_b,
				'r-new' => 0,
			),
			$this->starters()
		);

		$again = $privacy->erase( 'a@example.test' );
		$this->assertFalse( $again['items_removed'] );
		$this->assertCount( 3, get_option( ReportBuilder::OPTION ) );
	}

	public function test_erase_of_an_unknown_email_changes_nothing() {
		$result = ( new Privacy( new ReportBuilder() ) )->erase( 'nobody@example.test' );

		$this->assertSame(
			array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			),
			$result
		);
	}

	public function test_policy_text_is_suggested_on_admin_init() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		$this->reset_boot();
		remove_all_actions( 'admin_init' );

		Plugin::boot( 'staging' );
		do_action( 'admin_init' );

		$ours = array_values(
			array_filter(
				WP_Privacy_Policy_Content::get_suggested_policy_text(),
				static function ( $entry ) {
					return 'Performant Failure Drills' === $entry['plugin_name'];
				}
			)
		);
		$this->assertCount( 1, $ours );
		$this->assertSame( '<p>' . Privacy::policy_text() . '</p>', $ours[0]['policy_text'] );
		$this->assertStringStartsWith( 'This site uses Performant Failure Drills on its test copies', Privacy::policy_text() );
		$this->assertStringEndsWith( 'Nothing is sent off this site.', Privacy::policy_text() );
	}

	public function test_registered_in_the_admin_where_drills_may_run() {
		set_current_screen( 'dashboard' );
		$this->reset_boot();
		remove_all_filters( 'wp_privacy_personal_data_exporters' );
		remove_all_filters( 'wp_privacy_personal_data_erasers' );

		Plugin::boot( 'staging' );

		$this->assertArrayHasKey( Privacy::ID, apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( Privacy::ID, apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_not_registered_on_a_production_site() {
		set_current_screen( 'dashboard' );
		$this->reset_boot();
		remove_all_filters( 'wp_privacy_personal_data_exporters' );
		remove_all_filters( 'wp_privacy_personal_data_erasers' );

		Plugin::boot( 'production' );

		$this->assertArrayNotHasKey( Privacy::ID, apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayNotHasKey( Privacy::ID, apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}
}
