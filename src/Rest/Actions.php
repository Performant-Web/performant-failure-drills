<?php
/**
 * REST routes and the admin-post Stop handler (SPEC §9 component 12, F1, F8).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Rest;

use Performant\FailureDrills\Drills\Drill;
use Performant\FailureDrills\Drills\DrillRegistry;
use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\Baseline;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Start, stop, status and reports. Registered even where drills are refused, so a start there is
 * answered with the guard's message; hooks() reads no option.
 */
final class Actions {

	const ACTION = 'perfdrills_stop';

	/**
	 * Kind => Drill instance or class name.
	 *
	 * @var array<string, Drill|string>
	 */
	private $drills;

	/**
	 * Store the parts.
	 *
	 * @param EnvironmentGuard                 $guard   The guard.
	 * @param DrillState                       $state   The state.
	 * @param Scope                            $scope   The scope.
	 * @param ReportBuilder                    $reports The reports.
	 * @param array<string, Drill|string>|null $drills  Kind map; null uses the shipped drills.
	 */
	public function __construct(
		private EnvironmentGuard $guard,
		private DrillState $state,
		private Scope $scope,
		private ReportBuilder $reports,
		?array $drills = null
	) {
		$this->drills = $drills ?? DrillRegistry::CLASSES;
	}

	/**
	 * Add the callbacks. Nothing is read here.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_stop_form' ) );
	}

	/**
	 * Register the five routes.
	 */
	public function register_routes(): void {
		$can = array( $this, 'can_manage' );
		$ns  = Scope::REST_NAME;

		register_rest_route(
			$ns,
			'/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/stop',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'stop' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status_response' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/reports',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'reports' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/reports/(?P<id>[A-Za-z0-9]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'report' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * Every route needs manage_options; cookie authentication adds the REST nonce.
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /start.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( WP_REST_Request $request ) {
		$kind    = $request['kind'];
		$scope   = $request['scope'] ?? 'starter';
		$minutes = $request['minutes'] ?? DrillState::DEFAULT_MINUTES;
		$options = $request['options'] ?? array();

		if ( ! is_int( $minutes ) && ! ( is_string( $minutes ) && ctype_digit( $minutes ) ) ) {
			$minutes = 0;
		}
		// Wrong types become an empty kind, which begin() answers as bad input.
		if ( ! is_string( $kind ) || ! is_string( $scope ) || ! is_array( $options ) ) {
			$kind    = '';
			$scope   = '';
			$options = array();
		}

		$state = $this->begin( $kind, $options, $scope, (int) $minutes, get_current_user_id() );
		if ( is_wp_error( $state ) ) {
			return $this->error( $state );
		}
		if ( 'starter' === $state['scope'] ) {
			$this->scope->issue_cookie( $state );
		}

		return new WP_REST_Response( $this->status(), 201 );
	}

	/**
	 * The start steps shared by REST and WP-CLI: guard, active drill, validation, baseline, state.
	 * Issues no cookie; the caller decides.
	 *
	 * @param string               $kind    Drill kind.
	 * @param array<string, mixed> $options Options as submitted.
	 * @param string               $scope   starter or everyone.
	 * @param int                  $minutes Minutes, 1 to 15.
	 * @param int                  $user_id Who started it; 0 for WP-CLI.
	 * @return array<string, mixed>|WP_Error The stored state, or why not.
	 */
	public function begin( string $kind, array $options, string $scope, int $minutes, int $user_id ) {
		// Cheapest checks first, so a refused start never waits for the baseline.
		if ( ! $this->guard->allows() ) {
			return new WP_Error( 'perfdrills_not_allowed', $this->guard->message() );
		}
		if ( null !== $this->state->current() ) {
			return $this->start_error( 'perfdrills_active' );
		}
		if ( $minutes < 1 || $minutes > DrillState::MAX_MINUTES ) {
			return new WP_Error( 'perfdrills_duration', __( 'A drill runs for 1 to 15 minutes.', 'performant-failure-drills' ) );
		}
		$drill = in_array( $kind, DrillState::KINDS, true ) && in_array( $scope, DrillState::SCOPES, true ) ? $this->drill( $kind ) : null;
		if ( null === $drill ) {
			return new WP_Error( 'perfdrills_bad_input', __( 'Unknown drill kind or scope.', 'performant-failure-drills' ) );
		}
		$clean = $drill->validate( $options );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$baseline = Baseline::measure();
		$state    = $this->state->start( $kind, $clean, $scope, $minutes, $user_id );
		if ( is_wp_error( $state ) ) {
			return $state; // A race with another start.
		}
		$this->reports->set_baseline( $state['id'], $baseline );
		return $state;
	}

	/**
	 * POST /stop. Always 200: Stop is safe to press.
	 */
	public function stop(): WP_REST_Response {
		$this->end_drill();
		return new WP_REST_Response( $this->status(), 200 );
	}

	/**
	 * GET /status.
	 */
	public function status_response(): WP_REST_Response {
		return new WP_REST_Response( $this->status(), 200 );
	}

	/**
	 * GET /reports.
	 */
	public function reports(): WP_REST_Response {
		$list = array();
		foreach ( $this->reports->all() as $entry ) {
			$list[] = array(
				'id'         => $entry['id'],
				'kind'       => $entry['kind'] ?? null,
				'scope'      => $entry['scope'] ?? null,
				'started_at' => $entry['started_at'] ?? null,
				'ended_at'   => $entry['ended_at'] ?? null,
				'reason'     => $entry['reason'] ?? null,
				'requests'   => $entry['summary']['requests'] ?? null,
			);
		}
		return new WP_REST_Response( $list, 200 );
	}

	/**
	 * GET /reports/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function report( WP_REST_Request $request ) {
		$entry = $this->reports->get( (string) $request['id'] );
		if ( null === $entry ) {
			return new WP_Error( 'perfdrills_no_report', __( 'There is no report with that ID.', 'performant-failure-drills' ), array( 'status' => 404 ) );
		}
		$entry['not_covered'] = ReportBuilder::NOT_COVERED;
		$entry['disclaimer']  = ReportBuilder::DISCLAIMER;
		return new WP_REST_Response( $entry, 200 );
	}

	/**
	 * The admin-post Stop form: works without JavaScript.
	 */
	public function handle_stop_form(): void {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to stop a drill.', 'performant-failure-drills' ), '', array( 'response' => 403 ) );
		}
		$this->end_drill();
		// Exits only once the redirect was sent, as core's own handlers do.
		if ( wp_safe_redirect( admin_url( 'tools.php?page=' . Scope::SCREEN_SLUG ) ) ) {
			exit;
		}
	}

	/**
	 * End the drill and clear the starter's cookie.
	 */
	private function end_drill(): void {
		$this->state->end( 'stop' );
		$this->scope->clear_cookie();
	}

	/**
	 * The status body.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$active = $this->guard->allows() ? $this->state->current() : null;
		if ( null !== $active ) {
			$active = array(
				'id'           => $active['id'],
				'kind'         => $active['kind'],
				'options'      => $active['options'] ?? array(),
				'scope'        => $active['scope'],
				'starter'      => (int) ( $active['starter'] ?? 0 ),
				'started_at'   => $active['started_at'],
				'ends_at'      => $active['ends_at'],
				'seconds_left' => max( 0, $active['ends_at'] - time() ),
			);
		}
		return array(
			'allowed' => $this->guard->allows(),
			'reason'  => $this->guard->reason(),
			'message' => $this->guard->message(),
			'active'  => $active,
		);
	}

	/**
	 * The error DrillState gives for a refused start, for the active-drill case.
	 *
	 * @param string $code Error code.
	 */
	private function start_error( string $code ): WP_Error {
		$active = $this->state->current();
		if ( null === $active ) {
			return new WP_Error( $code, __( 'A drill is already running.', 'performant-failure-drills' ) );
		}
		return new WP_Error(
			$code,
			sprintf(
				/* translators: 1: drill kind, 2: end time. */
				__( 'A %1$s drill is already running until %2$s. Stop it first.', 'performant-failure-drills' ),
				$active['kind'],
				wp_date( 'H:i:s', $active['ends_at'] )
			)
		);
	}

	/**
	 * Give an error its HTTP status.
	 *
	 * @param WP_Error $error The error.
	 */
	private function error( WP_Error $error ): WP_Error {
		$statuses = array(
			'perfdrills_not_allowed' => 403,
			'perfdrills_active'      => 409,
		);
		$data     = $error->get_error_data();
		$data     = is_array( $data ) ? $data : array();
		$error->add_data( $data + array( 'status' => $statuses[ $error->get_error_code() ] ?? 400 ) );
		return $error;
	}

	/**
	 * The drill for a kind, or null.
	 *
	 * @param string $kind The kind.
	 */
	private function drill( string $kind ): ?Drill {
		$entry = $this->drills[ $kind ] ?? null;
		if ( is_string( $entry ) && class_exists( $entry ) ) {
			$entry = new $entry();
		}
		return $entry instanceof Drill ? $entry : null;
	}
}
