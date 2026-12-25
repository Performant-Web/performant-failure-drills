<?php
/**
 * A report holds no mark (SPEC §6 Must never 9, §12).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests;

use Performant\FailureDrills\Lifecycle;
use Performant\FailureDrills\Report\ReportBuilder;
use WP_UnitTestCase;

/**
 * No pass, fail, grade or score anywhere in an entry.
 */
class ReportTest extends WP_UnitTestCase {

	public function test_an_entry_has_no_mark() {
		Lifecycle::migrate();
		global $wpdb;
		$builder = new ReportBuilder();
		$builder->open(
			array(
				'id'         => 'aaaabbbbccccdddd',
				'kind'       => 'http',
				'options'    => array( 'mode' => 'slow' ),
				'scope'      => 'everyone',
				'starter'    => 1,
				'started_at' => time(),
				'ends_at'    => time() + 60,
			)
		);
		$builder->set_baseline(
			'aaaabbbbccccdddd',
			array(
				'median_ms' => null,
				'samples'   => array(),
				'reason'    => 'page_cache',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test rows.
		$wpdb->insert(
			Lifecycle::table(),
			array(
				'drill_id'    => 'aaaabbbbccccdddd',
				'recorded_at' => gmdate( 'Y-m-d H:i:s' ),
				'kind'        => 'http',
				'duration_ms' => 5,
				'details'     => wp_json_encode(
					array(
						'errors'     => array(
							array(
								'type'    => E_WARNING,
								'message' => 'm',
								'file'    => 'a.php',
								'line'    => 1,
								'count'   => 1,
							),
						),
						'calls'      => array(
							array(
								'host' => 'x.com',
								'ms'   => 2000,
								'code' => 'http_request_failed',
							),
						),
						'injections' => array(
							array(
								'kind'   => 'http',
								'mode'   => 'slow',
								'target' => 'x.com',
								'ms'     => 0,
								'capped' => false,
							),
						),
					)
				),
			)
		);
		$builder->close( 'aaaabbbbccccdddd', 'stop' );

		$json = (string) wp_json_encode( $builder->get( 'aaaabbbbccccdddd' ) );
		$this->assertNotSame( '', $json );
		$this->assertSame( 0, preg_match( '/\b(pass|passed|fail|failed|score|grade)\b/i', $json ) );
	}

	public function test_not_covered_lists_all_nine() {
		$this->assertCount( 9, ReportBuilder::NOT_COVERED );
		$this->assertStringContainsString( 'passed or failed', ReportBuilder::DISCLAIMER );
		$this->assertSame( 'No requests were affected', ReportBuilder::NO_REQUESTS );
	}
}
