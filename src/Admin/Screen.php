<?php
/**
 * Tools → Failure Drills (SPEC §9 component 13, F1, F6, F8).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Admin;

use Performant\FailureDrills\Guard\EnvironmentGuard;
use Performant\FailureDrills\Report\ReportBuilder;
use Performant\FailureDrills\Rest\Actions;
use Performant\FailureDrills\Scope\Scope;
use Performant\FailureDrills\State\DrillState;

/**
 * The menu entry, its header, the form or the active drill, and the reports. Registered even where drills
 * are refused, so a production site shows the refusal.
 */
final class Screen {

	const KEEP_ACTION = 'perfdrills_keep';
	const KEEP_OPTION = 'perfdrills_keep';

	/**
	 * Hook suffix of the page, once added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Store the parts.
	 *
	 * @param EnvironmentGuard $guard   The guard.
	 * @param DrillState       $state   The state.
	 * @param ReportBuilder    $reports The reports.
	 */
	public function __construct( private EnvironmentGuard $guard, private DrillState $state, private ReportBuilder $reports ) {}

	/**
	 * Add the callbacks. Nothing is read here.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . self::KEEP_ACTION, array( $this, 'handle_keep' ) );
	}

	/**
	 * Add the Tools submenu.
	 */
	public function add_menu(): void {
		$hook = add_management_page( __( 'Failure Drills', 'performant-failure-drills' ), __( 'Failure Drills', 'performant-failure-drills' ), 'manage_options', Scope::SCREEN_SLUG, array( $this, 'render' ) );
		if ( is_string( $hook ) ) {
			$this->hook = $hook;
		}
	}

	/**
	 * Load the script on this screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}
		wp_enqueue_script( 'perfdrills-screen', plugins_url( 'assets/screen.js', PERFDRILLS_FILE ), array( 'wp-api-fetch', 'wp-i18n', 'wp-dom-ready', 'wp-a11y' ), PERFDRILLS_VERSION, true );
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to open this page.', 'performant-failure-drills' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Failure Drills', 'performant-failure-drills' ) . '</h1>';
		$this->header();
		echo '<p>' . esc_html__( "A drill makes your site's own code meet a real failure. Use a copy of your site, not the live one.", 'performant-failure-drills' ) . '</p>';

		$view   = new ReportView();
		$report = isset( $_GET['report'] ) && is_string( $_GET['report'] ) ? sanitize_text_field( wp_unslash( $_GET['report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- A read-only view selector.
		if ( '' !== $report ) {
			$view->render_one( $this->reports->get( $report ) );
		} else {
			$this->main( $view );
		}
		$this->diagnostics();
		echo '</div>';
	}

	/**
	 * The Diagnostics block: heading, line, read-only text and the Copy button (CORE C8).
	 */
	private function diagnostics(): void {
		$text = ( new Diagnostics( $this->guard, $this->state, $this->reports ) )->text();
		echo '<h2>' . esc_html__( 'Diagnostics', 'performant-failure-drills' ) . '</h2>';
		echo '<p>' . esc_html__( "Paste this when you ask for help. It holds no personal data and no addresses but your site's own.", 'performant-failure-drills' ) . '</p>';
		echo '<p><label class="screen-reader-text" for="perfdrills-diagnostics">' . esc_html__( 'Diagnostics', 'performant-failure-drills' ) . '</label>';
		echo '<textarea id="perfdrills-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( $text ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfdrills-copy" hidden>' . esc_html__( 'Copy diagnostics', 'performant-failure-drills' ) . '</button></p>';
	}

	/**
	 * Save the "Keep my reports" box.
	 */
	public function handle_keep(): void {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::KEEP_ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'performant-failure-drills' ), '', array( 'response' => 403 ) );
		}
		update_option( self::KEEP_OPTION, empty( $_POST['keep'] ) ? 0 : 1, false );
		if ( wp_safe_redirect( admin_url( 'tools.php?page=' . Scope::SCREEN_SLUG ) ) ) {
			exit;
		}
	}

	/**
	 * The status header.
	 */
	private function header(): void {
		if ( $this->guard->allows() ) {
			/* translators: %s: environment type such as staging. */
			$text = sprintf( __( 'Drills are available on this %s site.', 'performant-failure-drills' ), wp_get_environment_type() );
			echo '<div class="notice notice-info inline"><p>' . esc_html( $text ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-error inline"><p>' . nl2br( esc_html( $this->guard->message() ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped, then line breaks added.
	}

	/**
	 * The form or the active drill, then the reports.
	 *
	 * @param ReportView $view The report view.
	 */
	private function main( ReportView $view ): void {
		if ( $this->guard->allows() ) {
			$active = $this->state->current();
			if ( null === $active ) {
				( new StartForm() )->render();
			} else {
				$this->active( $active, $view );
			}
		}
		$view->render_list( $this->reports->all() );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::KEEP_ACTION ) . '">';
		wp_nonce_field( self::KEEP_ACTION );
		printf( '<p><label><input type="checkbox" name="keep" value="1"%s> %s</label></p>', checked( (bool) get_option( self::KEEP_OPTION ), true, false ), esc_html__( 'Keep my reports when the plugin is deleted', 'performant-failure-drills' ) );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'performant-failure-drills' ) . '</button></p></form>';
	}

	/**
	 * The active drill with its countdown and Stop.
	 *
	 * @param array<string, mixed> $active The state.
	 * @param ReportView           $view   The report view.
	 */
	private function active( array $active, ReportView $view ): void {
		$names = ReportView::kind_names();
		$left  = max( 0, (int) $active['ends_at'] - time() );
		echo '<h2>' . esc_html__( 'Active drill', 'performant-failure-drills' ) . '</h2><ul>';
		echo '<li><strong>' . esc_html__( 'Drill', 'performant-failure-drills' ) . ':</strong> ' . esc_html( $names[ $active['kind'] ] ?? $active['kind'] ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Options', 'performant-failure-drills' ) . ':</strong> ' . esc_html( $view->options( $active['options'] ?? null ) ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Who is affected', 'performant-failure-drills' ) . ':</strong> ' . esc_html( 'everyone' === $active['scope'] ? __( 'Everyone on this site', 'performant-failure-drills' ) : __( 'Only me, in this browser', 'performant-failure-drills' ) ) . '</li>';
		/* translators: %s: end time. */
		echo '<li>' . esc_html( sprintf( __( 'Ends at %s', 'performant-failure-drills' ), wp_date( 'H:i:s', (int) $active['ends_at'] ) ) ) . '</li></ul>';
		printf( '<p>%s <span id="perfdrills-countdown" role="timer" data-seconds="%d">%s</span></p>', esc_html__( 'Time left:', 'performant-failure-drills' ), (int) $left, esc_html( sprintf( '%02d:%02d', intdiv( $left, 60 ), $left % 60 ) ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( Actions::ACTION ) . '">';
		wp_nonce_field( Actions::ACTION );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Stop', 'performant-failure-drills' ) . '</button></p></form>';
	}
}
