<?php
/**
 * Test helpers for drills: fake a request, spy on HTTP and mail, count queries, schedule a due cron event.
 *
 * Nothing here leaves the test machine. The HTTP spy answers every request itself, so a drill that lets one
 * through is still recorded and never reaches the network (SPEC §12, "Must never 8").
 *
 * Test classes call lab_restore() from tear_down() to put back the globals and remove the HTTP spy.
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Tests\Lab;

trait DrillLab {

	/**
	 * Globals as they were before the first as_request() of this test; null when nothing is saved.
	 *
	 * @var array<string, array<int, mixed>>|null
	 */
	private $lab_saved = null;

	/**
	 * Requests the HTTP spy has seen, in order.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>, time: float}>
	 */
	private $lab_http = array();

	/**
	 * The callback the HTTP spy added, kept so lab_restore() can remove that same callback.
	 *
	 * @var callable|null
	 */
	private $lab_http_filter = null;

	/**
	 * Fake the request the next code will see.
	 *
	 * @param string               $path    The request URI, e.g. '/wp-login.php'.
	 * @param array<string,string> $cookies Cookies the request carries; replaces $_COOKIE.
	 * @param string               $pagenow The admin page name WordPress would set.
	 */
	public function as_request( string $path, array $cookies = array(), string $pagenow = 'index.php' ): void {
		if ( null === $this->lab_saved ) {
			$this->lab_saved = array(
				'uri'     => array_key_exists( 'REQUEST_URI', $_SERVER ) ? array( $_SERVER['REQUEST_URI'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Saved and put back unchanged.
				'cookie'  => $_COOKIE,
				'pagenow' => array_key_exists( 'pagenow', $GLOBALS ) ? array( $GLOBALS['pagenow'] ) : array(),
			);
		}

		$_SERVER['REQUEST_URI'] = $path; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by lab_restore().
		$_COOKIE                = $cookies; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by lab_restore().
		$GLOBALS['pagenow']     = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by lab_restore().
	}

	/**
	 * Answer every HTTP request with a canned 200 and record it. Nothing is sent.
	 *
	 * The filter runs at PHP_INT_MAX so it wins over a drill's own filter for the same request.
	 */
	public function http_spy(): void {
		if ( null !== $this->lab_http_filter ) {
			remove_filter( 'pre_http_request', $this->lab_http_filter, PHP_INT_MAX );
		}

		$this->lab_http        = array();
		$this->lab_http_filter = function ( $preempt, $args, $url ) {
			$this->lab_http[] = array(
				'url'  => (string) $url,
				'args' => (array) $args,
				'time' => microtime( true ),
			);

			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $this->lab_http_filter, PHP_INT_MAX, 3 );
	}

	/**
	 * The requests the HTTP spy has recorded since http_spy() was called.
	 *
	 * @return array<int, array{url: string, args: array<string, mixed>, time: float}>
	 */
	public function http_requests(): array {
		return $this->lab_http;
	}

	/**
	 * Empty core's mail capture, so mail_sent_count() counts from here.
	 */
	public function mail_spy(): void {
		reset_phpmailer_instance();
	}

	/**
	 * How many messages were sent since mail_spy(). The transport is core's mock; nothing is delivered.
	 *
	 * @return int
	 */
	public function mail_sent_count(): int {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * Count the database queries a callback runs.
	 *
	 * @param callable $callback The code to measure.
	 * @return int
	 */
	public function count_queries( callable $callback ): int {
		global $wpdb;

		$before = (int) $wpdb->num_queries;
		$callback();

		return (int) $wpdb->num_queries - $before;
	}

	/**
	 * Time a callback in milliseconds.
	 *
	 * @param callable $callback The code to measure.
	 * @return float
	 */
	public function elapsed_ms( callable $callback ): float {
		$start = microtime( true );
		$callback();

		return ( microtime( true ) - $start ) * 1000;
	}

	/**
	 * Schedule a single event that is already due, so the next cron run would fire it.
	 *
	 * @param string $hook The hook name.
	 * @return bool Whether WordPress stored the event.
	 */
	public function due_cron_event( string $hook ): bool {
		return (bool) wp_schedule_single_event( time() - 60, $hook );
	}

	/**
	 * Put back what as_request() changed and remove the HTTP spy. Safe to call more than once.
	 */
	public function lab_restore(): void {
		if ( null !== $this->lab_saved ) {
			$saved = $this->lab_saved;

			if ( array() === $saved['uri'] ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $saved['uri'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back a value this helper saved.
			}

			$_COOKIE = $saved['cookie']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back a value this helper saved.

			if ( array() === $saved['pagenow'] ) {
				unset( $GLOBALS['pagenow'] );
			} else {
				$GLOBALS['pagenow'] = $saved['pagenow'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back a value this helper saved.
			}

			$this->lab_saved = null;
		}

		if ( null !== $this->lab_http_filter ) {
			remove_filter( 'pre_http_request', $this->lab_http_filter, PHP_INT_MAX );
			$this->lab_http_filter = null;
		}
	}
}
