<?php
/**
 * A report as plain text lines for the terminal (SPEC §8 F6, F7). Part of the Cli component.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Cli;

use Performant\FailureDrills\Report\ReportBuilder;

/**
 * Describes; never marks. The only judgement words are in the disclaimer.
 */
final class ReportText {

	/**
	 * The lines, in the order of the screen's report.
	 *
	 * @param array<string, mixed> $entry A report entry with not_covered and disclaimer.
	 * @return string[]
	 */
	public function lines( array $entry ): array {
		$summary = is_array( $entry['summary'] ?? null ) ? $entry['summary'] : null;
		$lines   = array(
			'Drill: ' . ( $entry['kind'] ?? '' ) . ' ' . wp_json_encode( $entry['options'] ?? array() ),
			'ID: ' . ( $entry['id'] ?? '' ),
			'Started by: ' . ( empty( $entry['starter'] ) ? 'WP-CLI' : 'user ' . (int) $entry['starter'] ),
			'Started: ' . $this->time( $entry['started_at'] ?? null ),
			'Ended: ' . $this->time( $entry['ended_at'] ?? null ),
			'Reason: ' . ( $entry['reason'] ?? 'still running' ),
		);
		if ( null === $summary ) {
			return array_merge( $lines, $this->tail( $entry ) );
		}

		if ( 0 === (int) ( $summary['requests'] ?? 0 ) ) {
			$lines[] = ReportBuilder::NO_REQUESTS;
		}
		if ( ! empty( $summary['over_cap'] ) ) {
			$lines[] = ReportBuilder::over_cap_text( (int) $summary['over_cap'] );
		}
		$lines[] = 'Requests: ' . (int) ( $summary['requests'] ?? 0 );

		$lines[] = 'PHP errors:';
		foreach ( (array) ( $summary['errors'] ?? array() ) as $e ) {
			$lines[] = sprintf( '  %dx %s: %s (%s:%d)', $e['count'] ?? 1, $e['type'] ?? '', $e['message'] ?? '', $e['file'] ?? '', $e['line'] ?? 0 );
		}
		$lines[] = 'Calls:';
		foreach ( (array) ( $summary['calls'] ?? array() ) as $c ) {
			$lines[] = sprintf( '  %s: %d calls, %d with an error, slowest %d ms', $c['host'], $c['count'], $c['errored'], $c['slowest_ms'] );
		}
		$lines[] = 'Injected:';
		foreach ( (array) ( $summary['injected'] ?? array() ) as $i ) {
			$lines[] = sprintf( '  %s %s %s: %d times, %d ms in total', $i['kind'], $i['mode'], $i['target'], $i['count'], $i['total_ms'] );
		}
		$page    = (array) ( $summary['page_ms'] ?? array() );
		$base    = is_array( $entry['baseline'] ?? null ) ? ( $entry['baseline']['median_ms'] ?? null ) : null;
		$lines[] = sprintf(
			'Page time: median %s ms, slowest %s ms, %s',
			$page['median'] ?? '-',
			$page['slowest'] ?? '-',
			null === $base ? 'No baseline' : 'baseline ' . (int) $base . ' ms'
		);
		return array_merge( $lines, $this->tail( $entry ) );
	}

	/**
	 * Not covered, then the disclaimer.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @return string[]
	 */
	private function tail( array $entry ): array {
		$lines = array( 'Not covered:' );
		foreach ( (array) ( $entry['not_covered'] ?? ReportBuilder::NOT_COVERED ) as $item ) {
			$lines[] = '  ' . $item;
		}
		$lines[] = (string) ( $entry['disclaimer'] ?? ReportBuilder::DISCLAIMER );
		return $lines;
	}

	/**
	 * A timestamp in UTC, or a dash.
	 *
	 * @param mixed $timestamp Unix time or null.
	 */
	private function time( $timestamp ): string {
		return is_numeric( $timestamp ) ? gmdate( 'Y-m-d H:i:s', (int) $timestamp ) . ' UTC' : '-';
	}
}
