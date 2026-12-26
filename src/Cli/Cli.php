<?php
/**
 * WP-CLI commands: start, stop, status and report (SPEC §8 F7, §9 component 14).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Cli;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\Baseline;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Rest\Actions;
use Performant\FailureDrills\State\DrillState as State;
use WP_Error;

/**
 * Manage failure drills from the command line. The `run_` methods are the plain bodies PHPUnit calls; only the four
 * commands are registered with WP-CLI (see register()). Each body returns array{code: int, lines: string[]}. For codes 1 to 4 the last line is the error.
 *
 * Exit codes: 0 done; 1 bad input or another error; 2 not allowed here; 3 a drill is already active;
 * 4 no report to show; 5 with --exit-code-on-errors, when the report holds PHP errors.
 */
final class Cli {

	/**
	 * Flags each kind accepts.
	 */
	const FLAGS = array(
		'http'    => array( 'mode', 'seconds', 'hosts' ),
		'mail'    => array( 'mode', 'seconds' ),
		'cron'    => array( 'mode' ),
		'queries' => array( 'ms' ),
		'cache'   => array( 'mode' ),
	);

	/**
	 * Store the parts.
	 *
	 * @param EnvironmentGuard $guard   The guard.
	 * @param State            $state   The state.
	 * @param ReportBuilder    $reports The reports.
	 * @param Actions          $actions The actions, for the shared start path.
	 */
	public function __construct(
		private EnvironmentGuard $guard,
		private State $state,
		private ReportBuilder $reports,
		private Actions $actions
	) {
	}

	/**
	 * Register the four commands, each with its own docblock.
	 */
	public function register(): void {
		foreach ( array( 'start', 'stop', 'status', 'report' ) as $command ) {
			\WP_CLI::add_command( 'performant-drills ' . $command, array( $this, $command ) );
		}
	}

	/**
	 * Start a drill. From WP-CLI it affects every request on this site.
	 *
	 * ## OPTIONS
	 *
	 * <kind>
	 * : http, mail, cron, queries or cache.
	 *
	 * [--mode=<mode>]
	 * : The drill's mode, such as fail or slow. Cache has one mode: unavailable.
	 *
	 * [--minutes=<n>]
	 * : How long it runs, 1 to 15. Default 5.
	 *
	 * [--seconds=<n>]
	 * : Seconds of delay, for http and mail.
	 *
	 * [--ms=<n>]
	 * : Milliseconds added to each query, for queries.
	 *
	 * [--hosts=<list>]
	 * : Comma-separated hosts, for http. Default: every host.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function start( $args, $assoc ): void {
		$this->finish( $this->run_start( (string) ( $args[0] ?? '' ), $assoc ) );
	}

	/**
	 * Stop the active drill.
	 */
	public function stop(): void {
		$this->finish( $this->run_stop() );
	}

	/**
	 * Show whether drills may run here and which one is active.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function status( $args, $assoc ): void {
		unset( $args );
		$this->finish( $this->run_status( (string) ( $assoc['format'] ?? 'table' ) ) );
	}

	/**
	 * Show a drill's report; the newest one unless --drill is given.
	 *
	 * ## OPTIONS
	 *
	 * [--drill=<id>]
	 * : A drill ID.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * [--exit-code-on-errors]
	 * : Exit with 5 when the report holds new PHP errors.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Flags.
	 */
	public function report( $args, $assoc ): void {
		unset( $args );
		$this->finish(
			$this->run_report(
				isset( $assoc['drill'] ) ? (string) $assoc['drill'] : null,
				(string) ( $assoc['format'] ?? 'table' ),
				! empty( $assoc['exit-code-on-errors'] )
			)
		);
	}

	/**
	 * Body of `start`.
	 *
	 * @param string               $kind  Drill kind.
	 * @param array<string, mixed> $flags Flags as WP-CLI gives them.
	 * @return array{code: int, lines: string[]}
	 */
	public function run_start( string $kind, array $flags ): array {
		if ( ! $this->guard->allows() ) {
			return $this->result( 2, $this->guard->message() );
		}
		$minutes = $flags['minutes'] ?? State::DEFAULT_MINUTES;
		unset( $flags['minutes'] );
		foreach ( array_keys( $flags ) as $flag ) {
			if ( ! in_array( $flag, self::FLAGS[ $kind ] ?? array(), true ) ) {
				/* translators: %s: flag name. */
				return $this->result( 1, sprintf( __( 'The --%s flag does not apply to this drill.', 'performant-failure-drills' ), $flag ) );
			}
		}
		if ( isset( $flags['hosts'] ) ) {
			$flags['hosts'] = array_values( array_filter( array_map( 'trim', explode( ',', (string) $flags['hosts'] ) ) ) );
		}
		$minutes = ( is_int( $minutes ) || ( is_string( $minutes ) && ctype_digit( $minutes ) ) ) ? (int) $minutes : 0;

		$state = $this->actions->begin( $kind, $flags, 'everyone', $minutes, get_current_user_id() );
		if ( $state instanceof WP_Error ) {
			$codes = array(
				'perfdrills_not_allowed' => 2,
				'perfdrills_active'      => 3,
			);
			return $this->result( $codes[ $state->get_error_code() ] ?? 1, $state->get_error_message() );
		}

		$baseline = $this->reports->get( $state['id'] )['baseline'] ?? null;
		$median   = is_array( $baseline ) ? ( $baseline['median_ms'] ?? null ) : null;
		$lines    = array(
			__( 'From WP-CLI a drill affects every request on this site, except sign-in, the Failure Drills screen and these commands.', 'performant-failure-drills' ),
			'cache' === $kind ? __( 'This drill makes the cache return nothing. It does not test a real Redis or Memcached outage (a connection timeout or an error from the cache client), which needs the server or the drop-in.', 'performant-failure-drills' ) : null,
			/* translators: 1: drill kind, 2: drill ID, 3: end time in UTC. */
			sprintf( __( 'Success: %1$s drill started, id %2$s, ends at %3$s.', 'performant-failure-drills' ), $kind, $state['id'], gmdate( 'Y-m-d H:i:s', $state['ends_at'] ) ),
			null === $median
				? Baseline::message( is_array( $baseline ) ? (string) ( $baseline['reason'] ?? 'unreachable' ) : 'unreachable' )
				/* translators: %d: milliseconds. */
				: sprintf( __( 'Baseline page time: median_ms %d.', 'performant-failure-drills' ), $median ),
		);
		// Null entries (the cache sentence for other kinds) are dropped before printing.
		return array(
			'code'  => 0,
			'lines' => array_values( array_filter( $lines ) ),
		);
	}

	/**
	 * Body of `stop`. Not gated by the guard: the owner can always stop.
	 *
	 * @return array{code: int, lines: string[]}
	 */
	public function run_stop(): array {
		$active = $this->state->current();
		$this->state->end( 'stop' );
		if ( null === $active ) {
			return array(
				'code'  => 0,
				'lines' => array( __( 'Success: No drill was active.', 'performant-failure-drills' ) ),
			);
		}
		return array(
			'code'  => 0,
			/* translators: %s: drill ID. */
			'lines' => array( sprintf( __( 'Success: Drill %s stopped.', 'performant-failure-drills' ), $active['id'] ) ),
		);
	}

	/**
	 * Body of `status`.
	 *
	 * @param string $format table or json.
	 * @return array{code: int, lines: string[]}
	 */
	public function run_status( string $format ): array {
		$status = $this->actions->status();
		if ( 'json' === $format ) {
			return array(
				'code'  => 0,
				'lines' => array( (string) wp_json_encode( $status ) ),
			);
		}
		$lines = array();
		foreach ( $status as $field => $value ) {
			$lines[] = $field . ': ' . ( (string) wp_json_encode( $value ) );
		}
		return array(
			'code'  => 0,
			'lines' => $lines,
		);
	}

	/**
	 * Body of `report`.
	 *
	 * @param string|null $id       A drill ID, or null for the newest report.
	 * @param string      $format   table or json.
	 * @param bool        $strict   Whether new PHP errors give exit code 5.
	 * @return array{code: int, lines: string[]}
	 */
	public function run_report( ?string $id, string $format, bool $strict ): array {
		$entry = null === $id ? ( $this->reports->all()[0] ?? null ) : $this->reports->get( $id );
		if ( null === $entry ) {
			/* translators: %s: drill ID. */
			return $this->result( 4, null === $id ? __( 'No report is kept yet.', 'performant-failure-drills' ) : sprintf( __( 'No report with id %s is kept.', 'performant-failure-drills' ), $id ) );
		}
		$entry['not_covered'] = ReportBuilder::NOT_COVERED;
		$entry['disclaimer']  = ReportBuilder::DISCLAIMER;

		$lines = 'json' === $format ? array( (string) wp_json_encode( $entry ) ) : ( new ReportText() )->lines( $entry );
		$code  = 0;
		if ( $strict && ! empty( $entry['summary']['errors'] ) ) {
			$code    = 5;
			$lines[] = __( 'New PHP errors were recorded during the drill.', 'performant-failure-drills' );
		}
		return array(
			'code'  => $code,
			'lines' => $lines,
		);
	}

	/**
	 * Print a result and exit with its code.
	 *
	 * @param array{code: int, lines: string[]} $result The body's result.
	 */
	private function finish( array $result ): void {
		$last = array_pop( $result['lines'] );
		foreach ( $result['lines'] as $line ) {
			\WP_CLI::log( $line );
		}
		if ( $result['code'] >= 1 && $result['code'] <= 4 ) {
			\WP_CLI::error( (string) $last, false );
		} else {
			\WP_CLI::log( (string) $last );
		}
		\WP_CLI::halt( $result['code'] );
	}

	/**
	 * A one-line result.
	 *
	 * @param int    $code    Exit code.
	 * @param string $message The message.
	 * @return array{code: int, lines: string[]}
	 */
	private function result( int $code, string $message ): array {
		return array(
			'code'  => $code,
			'lines' => array( $message ),
		);
	}
}
