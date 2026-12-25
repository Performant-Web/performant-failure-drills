<?php
/**
 * Personal data exporter and eraser for the starter in reports, and the policy text (CORE C13, SPEC §13).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Admin;

use Performant\FailureDrills\Report\ReportBuilder;

/**
 * The only personal data is the user ID of the person who started a drill. The events table holds no
 * person, so only the reports option is read. The eraser keeps the report and sets its starter to 0.
 */
final class Privacy {

	const ID = 'performant-failure-drills';

	/**
	 * Store the reports.
	 *
	 * @param ReportBuilder $reports The reports.
	 */
	public function __construct( private ReportBuilder $reports ) {}

	/**
	 * Register the exporter, the eraser and the policy text. Adds filters only: no query.
	 */
	public function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/**
	 * The suggested privacy policy paragraph.
	 */
	public static function policy_text(): string {
		return __( 'This site uses Performant Failure Drills on its test copies to make one failure happen on purpose and report what followed. A report keeps the user account that started the drill and the web addresses (without query strings) of the pages affected, and never visitors\' IP addresses, cookies or email addresses. The last 10 reports are kept and older ones are removed. Nothing is sent off this site.', 'performant-failure-drills' );
	}

	/**
	 * Suggest the policy text (admin_init).
	 */
	public function add_policy_text(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Performant Failure Drills', '<p>' . wp_kses_post( self::policy_text() ) . '</p>' );
		}
	}

	/**
	 * Add our exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return mixed
	 */
	public function register_exporter( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters[ self::ID ] = array(
				'exporter_friendly_name' => __( 'Performant Failure Drills', 'performant-failure-drills' ),
				'callback'               => array( $this, 'export' ),
			);
		}
		return $exporters;
	}

	/**
	 * Add our eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return mixed
	 */
	public function register_eraser( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers[ self::ID ] = array(
				'eraser_friendly_name' => __( 'Performant Failure Drills', 'performant-failure-drills' ),
				'callback'             => array( $this, 'erase' ),
			);
		}
		return $erasers;
	}

	/**
	 * The reports a person started, newest first. One page: at most 10 reports are kept.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		unset( $page );
		$user_id = $this->user_id( (string) $email );
		$view    = new ReportView();
		$items   = array();
		foreach ( $this->reports->all() as $entry ) {
			if ( 0 === $user_id || (int) ( $entry['starter'] ?? 0 ) !== $user_id ) {
				continue;
			}
			$items[] = array(
				'group_id'    => 'perfdrills-reports',
				'group_label' => __( 'Failure drill reports', 'performant-failure-drills' ),
				'item_id'     => 'perfdrills-report-' . $entry['id'],
				'data'        => array(
					$this->field( __( 'Drill', 'performant-failure-drills' ), $view->kind( $entry ) ),
					$this->field( __( 'Who was affected', 'performant-failure-drills' ), $view->scope( $entry['scope'] ?? null ) ),
					$this->field( __( 'Started', 'performant-failure-drills' ), $view->when( $entry['started_at'] ?? 0 ) ),
					$this->field( __( 'Ended', 'performant-failure-drills' ), ! empty( $entry['ended_at'] ) ? $view->when( $entry['ended_at'] ) : __( 'Still running', 'performant-failure-drills' ) ),
					$this->field( __( 'How it ended', 'performant-failure-drills' ), $view->reason( $entry['reason'] ?? null ) ),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Set the starter to 0 in every report the person started; the reports are kept (SPEC §13).
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused).
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public function erase( $email, $page = 1 ): array {
		unset( $page );
		$user_id = $this->user_id( (string) $email );
		$changed = false;
		$stored  = get_option( ReportBuilder::OPTION, array() );
		if ( 0 !== $user_id && is_array( $stored ) ) {
			foreach ( $stored as $i => $entry ) {
				if ( is_array( $entry ) && (int) ( $entry['starter'] ?? 0 ) === $user_id ) {
					$stored[ $i ]['starter'] = 0;
					$changed                 = true;
				}
			}
			if ( $changed ) {
				update_option( ReportBuilder::OPTION, $stored, false );
			}
		}
		return array(
			'items_removed'  => $changed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The user ID for an email address, or 0.
	 *
	 * @param string $email Email address.
	 */
	private function user_id( string $email ): int {
		$user = get_user_by( 'email', $email );
		return $user ? (int) $user->ID : 0;
	}

	/**
	 * One exported field.
	 *
	 * @param string $name  Label.
	 * @param string $value Value.
	 * @return array{name: string, value: string}
	 */
	private function field( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}
}
