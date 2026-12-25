<?php
/**
 * Writes one event row for an affected request (SPEC §9 component 9, §13).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Report;

use Performant\FailureDrills\Drills\Drill;
use Performant\FailureDrills\Lifecycle;
use WP_Error;

/**
 * Collects PHP errors, fatals, slow or failed real outside calls and page time. Never an IP, cookie,
 * query string, email address or user ID.
 */
class Recorder {

	const ROW_CAP         = 5000;
	const SLOW_CALL_MS    = 1000;
	const FATAL_TYPES     = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;
	const OVER_CAP_PREFIX = 'perfdrills_over_cap_';

	/**
	 * The stored drill state.
	 *
	 * @var array<string, mixed>
	 */
	private $state = array();

	/**
	 * The drill, asked for its injections at shutdown.
	 *
	 * @var Drill|null
	 */
	private $drill;

	/**
	 * Errors by dedupe key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $errors = array();

	/**
	 * Recorded outside calls.
	 *
	 * @var array<int, array{host: string, ms: int, code: string}>
	 */
	private $calls = array();

	/**
	 * Start times by URL.
	 *
	 * @var array<string, float>
	 */
	private $timers = array();

	/**
	 * The error handler that was set before ours.
	 *
	 * @var callable|null
	 */
	private $previous_handler;

	/**
	 * Add the hooks. Called only for an affected request, so any other request adds nothing.
	 *
	 * @param array<string, mixed> $state The stored drill state.
	 * @param Drill                $drill The drill that just registered.
	 */
	public function register( array $state, Drill $drill ): void {
		$this->state = $state;
		$this->drill = $drill;

		$this->previous_handler = set_error_handler( array( $this, 'handle_error' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Chained to the previous handler.
		add_filter( 'http_request_args', array( $this, 'start_timer' ), PHP_INT_MAX, 2 );
		add_action( 'http_api_debug', array( $this, 'end_timer' ), 10, 5 );
		add_action( 'shutdown', array( $this, 'shutdown' ), PHP_INT_MAX );
	}

	/**
	 * Record a PHP error unless it is silenced, then hand it on.
	 *
	 * @param int    $errno   Level.
	 * @param string $message Message.
	 * @param string $file    File.
	 * @param int    $line    Line.
	 * @return bool What the previous handler returned; false means PHP handles it too.
	 */
	public function handle_error( $errno, $message = '', $file = '', $line = 0 ): bool {
		if ( error_reporting() & $errno ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.DevelopmentFunctions, PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Reading, not changing: an @-silenced error is not recorded.
			$this->add_error( (int) $errno, (string) $message, (string) $file, (int) $line, false );
		}
		if ( null === $this->previous_handler ) {
			return false;
		}
		return false !== call_user_func( $this->previous_handler, $errno, $message, $file, $line );
	}

	/**
	 * Start timing a call.
	 *
	 * @param array<string, mixed> $args Request arguments, returned unchanged.
	 * @param string               $url  The URL.
	 * @return array<string, mixed>
	 */
	public function start_timer( $args, $url = '' ) {
		$this->timers[ (string) $url ] = microtime( true );
		return $args;
	}

	/**
	 * Record a call that errored or was slow. Host only.
	 *
	 * @param array<string, mixed>|WP_Error $response The response.
	 * @param string                        $context    Unused.
	 * @param string                        $http_class Unused.
	 * @param array<string, mixed>          $args       Unused.
	 * @param string                        $url        The URL.
	 */
	public function end_timer( $response, $context = '', $http_class = '', $args = array(), $url = '' ): void {
		$start = $this->timers[ (string) $url ] ?? microtime( true );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( ! is_wp_error( $response ) && $ms <= self::SLOW_CALL_MS ) {
			return;
		}
		$this->calls[] = array(
			'host' => (string) wp_parse_url( (string) $url, PHP_URL_HOST ),
			'ms'   => $ms,
			'code' => is_wp_error( $response ) ? (string) $response->get_error_code() : (string) wp_remote_retrieve_response_code( $response ),
		);
	}

	/**
	 * Write the row.
	 *
	 * @param array<string, mixed>|null $last The last PHP error; null reads error_get_last().
	 */
	public function shutdown( $last = null ): void {
		global $wpdb;

		$last = is_array( $last ) ? $last : error_get_last();
		if ( is_array( $last ) && isset( $last['type'] ) && ( (int) $last['type'] & self::FATAL_TYPES ) ) {
			$this->add_error( (int) $last['type'], (string) $last['message'], (string) $last['file'], (int) $last['line'], true );
		}

		$id = (string) ( $this->state['id'] ?? '' );
		$wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our own table; a cache would hide the cap.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE drill_id = %s', Lifecycle::table(), $id ) );
		if ( $count >= self::ROW_CAP ) {
			set_transient( self::OVER_CAP_PREFIX . $id, (int) get_transient( self::OVER_CAP_PREFIX . $id ) + 1, HOUR_IN_SECONDS );
		} else {
			$wpdb->insert(
				Lifecycle::table(),
				array(
					'drill_id'    => $id,
					'recorded_at' => gmdate( 'Y-m-d H:i:s' ),
					'path'        => $this->path(),
					'kind'        => (string) ( $this->drill ? $this->drill->kind() : ( $this->state['kind'] ?? '' ) ),
					'duration_ms' => $this->duration_ms(),
					'details'     => wp_json_encode(
						array(
							'errors'     => array_values( $this->errors ),
							'calls'      => $this->calls,
							'injections' => $this->drill ? $this->drill->injections() : array(),
						)
					),
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s' )
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( false );
	}

	/**
	 * Add an error, or raise the count of an identical one.
	 *
	 * @param int    $type    PHP level.
	 * @param string $message Message.
	 * @param string $file    Absolute file.
	 * @param int    $line    Line.
	 * @param bool   $fatal   Whether it ended the request.
	 */
	private function add_error( int $type, string $message, string $file, int $line, bool $fatal ): void {
		$message = substr( str_replace( ABSPATH, '', $message ), 0, 500 );
		$file    = 0 === strpos( $file, ABSPATH ) ? substr( $file, strlen( ABSPATH ) ) : basename( $file );
		$key     = md5( $type . "\0" . $message . "\0" . $file . "\0" . $line );
		if ( isset( $this->errors[ $key ] ) ) {
			++$this->errors[ $key ]['count'];
			$this->errors[ $key ]['fatal'] = $this->errors[ $key ]['fatal'] || $fatal;
			return;
		}
		$this->errors[ $key ] = compact( 'type', 'message', 'file', 'line' ) + array(
			'count' => 1,
			'fatal' => $fatal,
		);
	}

	/**
	 * The request path without its query string; under WP-CLI, "wp " plus the first argument.
	 */
	private function path(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$argv = isset( $_SERVER['argv'] ) && is_array( $_SERVER['argv'] ) ? $_SERVER['argv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return substr( 'wp ' . ( isset( $argv[1] ) ? preg_replace( '/[^\w:\-]/', '', (string) $argv[1] ) : '' ), 0, 255 );
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return substr( (string) wp_parse_url( $uri, PHP_URL_PATH ), 0, 255 );
	}

	/**
	 * Page time so far.
	 */
	private function duration_ms(): int {
		$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return max( 0, (int) round( ( microtime( true ) - $start ) * 1000 ) );
	}
}
