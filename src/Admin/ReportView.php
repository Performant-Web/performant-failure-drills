<?php
/**
 * The reports list and one report on the Failure Drills screen (SPEC §8 F6).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Admin;

use Performant\FailureDrills\Report\Baseline;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Scope\Scope;

/**
 * Prints reports. Every value is escaped where it is printed.
 */
final class ReportView {

	/**
	 * Drill kind => name.
	 *
	 * @return array<string, string>
	 */
	public static function kind_names(): array {
		return array(
			'http'    => __( 'Outside API calls', 'performant-failure-drills' ),
			'mail'    => __( 'Email', 'performant-failure-drills' ),
			'cron'    => __( 'WP-Cron', 'performant-failure-drills' ),
			'queries' => __( 'Database queries', 'performant-failure-drills' ),
		);
	}

	/**
	 * The list.
	 *
	 * @param array<int, array<string, mixed>> $entries Newest first.
	 */
	public function render_list( array $entries ): void {
		echo '<h2>' . esc_html__( 'Reports', 'performant-failure-drills' ) . '</h2>';
		if ( array() === $entries ) {
			echo '<p>' . esc_html__( 'No drills yet', 'performant-failure-drills' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Started', 'performant-failure-drills' ), __( 'Drill', 'performant-failure-drills' ), __( 'How it ended', 'performant-failure-drills' ), __( 'Requests affected', 'performant-failure-drills' ), __( 'Report', 'performant-failure-drills' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $entries as $entry ) {
			$requests = $entry['summary']['requests'] ?? null;
			echo '<tr><td>' . esc_html( $this->when( $entry['started_at'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( $this->kind( $entry ) ) . '</td>';
			echo '<td>' . esc_html( $this->reason( $entry['reason'] ?? null ) ) . '</td>';
			echo '<td>' . ( null === $requests ? '' : esc_html( (string) (int) $requests ) ) . '</td>';
			$url = add_query_arg( 'report', rawurlencode( (string) $entry['id'] ), admin_url( 'tools.php?page=' . Scope::SCREEN_SLUG ) );
			echo '<td><a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'performant-failure-drills' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One report, or the not-kept line.
	 *
	 * @param array<string, mixed>|null $entry The entry.
	 */
	public function render_one( ?array $entry ): void {
		if ( null === $entry ) {
			echo '<p>' . esc_html__( 'This report is no longer kept.', 'performant-failure-drills' ) . '</p>';
			$this->back_link();
			return;
		}
		echo '<h2>' . esc_html( $this->kind( $entry ) ) . '</h2><ul>';
		$this->line( __( 'Options', 'performant-failure-drills' ), $this->options( $entry['options'] ?? null ) );
		$this->line( __( 'Who was affected', 'performant-failure-drills' ), $this->scope( $entry['scope'] ?? null ) );
		$this->line( __( 'Started by', 'performant-failure-drills' ), $this->starter( (int) ( $entry['starter'] ?? 0 ) ) );
		$this->line( __( 'Started', 'performant-failure-drills' ), $this->when( $entry['started_at'] ?? 0 ) );
		$this->line( __( 'Ended', 'performant-failure-drills' ), ! empty( $entry['ended_at'] ) ? $this->when( $entry['ended_at'] ) : __( 'Still running', 'performant-failure-drills' ) );
		$this->line( __( 'How it ended', 'performant-failure-drills' ), $this->reason( $entry['reason'] ?? null ) );
		echo '</ul>';

		if ( is_array( $entry['summary'] ?? null ) ) {
			$this->summary( $entry['summary'], $entry['baseline'] ?? null );
		}
		echo '<h3>' . esc_html__( 'Not covered', 'performant-failure-drills' ) . '</h3><ul>';
		foreach ( ReportBuilder::NOT_COVERED as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul><p><em>' . esc_html( ReportBuilder::DISCLAIMER ) . '</em></p>';
		$this->back_link();
	}

	/**
	 * Options as "key: value" pairs.
	 *
	 * @param mixed $options Stored options.
	 */
	public function options( $options ): string {
		if ( ! is_array( $options ) ) {
			return '';
		}
		$parts = array();
		foreach ( $options as $key => $value ) {
			$parts[] = $key . ': ' . ( is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value );
		}
		return implode( '; ', $parts );
	}

	/**
	 * Link back to the screen.
	 */
	private function back_link(): void {
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=' . Scope::SCREEN_SLUG ) ) . '">' . esc_html__( 'Back to Failure Drills', 'performant-failure-drills' ) . '</a></p>';
	}

	/**
	 * What the drill saw.
	 *
	 * @param array<string, mixed> $summary  The entry's summary.
	 * @param mixed                $baseline The entry's baseline.
	 */
	private function summary( array $summary, $baseline ): void {
		if ( 0 === (int) ( $summary['requests'] ?? 0 ) ) {
			echo '<p>' . esc_html( ReportBuilder::NO_REQUESTS ) . '</p>';
			return;
		}
		if ( (int) ( $summary['over_cap'] ?? 0 ) > 0 ) {
			echo '<p>' . esc_html( ReportBuilder::over_cap_text( (int) $summary['over_cap'] ) ) . '</p>';
		}
		$this->table(
			__( 'New PHP errors', 'performant-failure-drills' ),
			array(
				'type'    => __( 'Type', 'performant-failure-drills' ),
				'message' => __( 'Message', 'performant-failure-drills' ),
				'file'    => __( 'File', 'performant-failure-drills' ),
				'line'    => __( 'Line', 'performant-failure-drills' ),
				'count'   => __( 'Count', 'performant-failure-drills' ),
			),
			(array) ( $summary['errors'] ?? array() ),
			__( 'None seen', 'performant-failure-drills' )
		);
		$this->table(
			__( 'Outside calls', 'performant-failure-drills' ),
			array(
				'host'       => __( 'Host', 'performant-failure-drills' ),
				'count'      => __( 'Count', 'performant-failure-drills' ),
				'errored'    => __( 'Errored', 'performant-failure-drills' ),
				'slowest_ms' => __( 'Slowest (ms)', 'performant-failure-drills' ),
			),
			(array) ( $summary['calls'] ?? array() ),
			__( 'None seen', 'performant-failure-drills' )
		);
		$this->table(
			__( 'Injected', 'performant-failure-drills' ),
			array(
				'kind'     => __( 'Kind', 'performant-failure-drills' ),
				'mode'     => __( 'Mode', 'performant-failure-drills' ),
				'target'   => __( 'Target', 'performant-failure-drills' ),
				'count'    => __( 'Count', 'performant-failure-drills' ),
				'total_ms' => __( 'Total (ms)', 'performant-failure-drills' ),
				'capped'   => __( 'Capped', 'performant-failure-drills' ),
			),
			(array) ( $summary['injected'] ?? array() ),
			__( 'None', 'performant-failure-drills' )
		);

		echo '<h3>' . esc_html__( 'Page time', 'performant-failure-drills' ) . '</h3><ul>';
		$page = (array) ( $summary['page_ms'] ?? array() );
		$this->line( __( 'Median (ms)', 'performant-failure-drills' ), (string) ( $page['median'] ?? '' ) );
		$this->line( __( 'Slowest (ms)', 'performant-failure-drills' ), (string) ( $page['slowest'] ?? '' ) );
		if ( is_array( $baseline ) && isset( $baseline['median_ms'] ) ) {
			$this->line( __( 'Baseline median (ms)', 'performant-failure-drills' ), (string) (int) $baseline['median_ms'] );
		} elseif ( is_array( $baseline ) ) {
			echo '<li>' . esc_html( Baseline::message( (string) ( $baseline['reason'] ?? '' ) ) ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'No baseline', 'performant-failure-drills' ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * A titled table, or its empty line.
	 *
	 * @param string                           $title Title.
	 * @param array<string, string>            $heads Row key => column head.
	 * @param array<int, array<string, mixed>> $rows  Rows.
	 * @param string                           $none  Line for no rows.
	 */
	private function table( string $title, array $heads, array $rows, string $none ): void {
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( array() === $rows ) {
			echo '<p>' . esc_html( $none ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( array_keys( $heads ) as $key ) {
				$cell = $row[ $key ] ?? '';
				echo '<td>' . esc_html( is_scalar( $cell ) ? (string) $cell : '' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One list line.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function line( string $label, string $value ): void {
		echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</li>';
	}

	/**
	 * Drill name of an entry.
	 *
	 * @param array<string, mixed> $entry The entry.
	 */
	public function kind( array $entry ): string {
		$names = self::kind_names();
		return $names[ $entry['kind'] ?? '' ] ?? __( 'Unknown drill', 'performant-failure-drills' );
	}

	/**
	 * Plain words for who a drill affected.
	 *
	 * @param mixed $scope Stored scope.
	 */
	public function scope( $scope ): string {
		return 'everyone' === $scope ? __( 'Everyone on this site', 'performant-failure-drills' ) : __( 'Only the person who started it', 'performant-failure-drills' );
	}

	/**
	 * Plain words for how a drill ended.
	 *
	 * @param mixed $reason Stored reason.
	 */
	public function reason( $reason ): string {
		$words = array(
			'timeout'      => __( 'Ran to its end time', 'performant-failure-drills' ),
			'stop'         => __( 'Stopped', 'performant-failure-drills' ),
			'deactivation' => __( 'Plugin deactivated', 'performant-failure-drills' ),
			'kill_switch'  => __( 'Kill switch', 'performant-failure-drills' ),
		);
		return is_string( $reason ) && isset( $words[ $reason ] ) ? $words[ $reason ] : __( 'Still running', 'performant-failure-drills' );
	}

	/**
	 * Who started a drill.
	 *
	 * @param int $user_id User ID; 0 is WP-CLI.
	 */
	private function starter( int $user_id ): string {
		if ( 0 === $user_id ) {
			return __( 'WP-CLI', 'performant-failure-drills' );
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'A deleted user', 'performant-failure-drills' );
	}

	/**
	 * A time in the site's time zone.
	 *
	 * @param mixed $timestamp Unix time.
	 */
	public function when( $timestamp ): string {
		return (string) wp_date( 'Y-m-d H:i:s', (int) $timestamp );
	}
}
