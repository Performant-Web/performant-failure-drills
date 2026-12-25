<?php
/**
 * Who a drill affects: the always-open lane, the signed drill cookie, site-wide (SPEC §6, §9 component 3).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Scope;

/**
 * Decides from the request alone. A request without the cookie costs no query.
 */
class Scope {

	const COOKIE      = 'perfdrills_drill';
	const SECRET      = 'perfdrills_secret';
	const REST_NAME   = 'performant-drills/v1';
	const SCREEN_SLUG = 'performant-failure-drills';

	/**
	 * Whether this request is affected by the drill.
	 *
	 * @param array<string, mixed>|null $state The active drill, or null.
	 */
	public function affects( ?array $state ): bool {
		if ( null === $state || $this->in_lane() ) {
			return false;
		}
		if ( 'everyone' === ( $state['scope'] ?? '' ) ) {
			return true;
		}
		return 'starter' === ( $state['scope'] ?? '' ) && $this->cookie_matches( $state );
	}

	/**
	 * Set the drill cookie for the starter.
	 *
	 * @param array<string, mixed> $state The drill just started.
	 * @return string The Set-Cookie header value.
	 */
	public function issue_cookie( array $state ): string {
		$value   = $state['id'] . '.' . $state['ends_at'] . '.' . $this->sign( (string) $state['id'], (int) $state['ends_at'], $this->secret( true ) );
		$options = $this->cookie_options( (int) $state['ends_at'] );
		$this->send( $value, $options );
		$_COOKIE[ self::COOKIE ] = $value;
		return $this->header_value( $value, $options );
	}

	/**
	 * Remove the drill cookie.
	 */
	public function clear_cookie(): void {
		$this->send( '', $this->cookie_options( time() - YEAR_IN_SECONDS ) );
		unset( $_COOKIE[ self::COOKIE ] );
	}

	/**
	 * Whether the host is WP-CLI. A seam for tests.
	 */
	protected function is_cli(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	/**
	 * Requests that are never affected (Must never 4).
	 */
	private function in_lane(): bool {
		$page = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read only to choose a lane; nothing is stored or output.
		$get_page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? $_GET['page'] : '';
		$action   = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
		$route    = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? $_GET['rest_route'] : '';
		$uri      = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
		// phpcs:enable

		if ( 'wp-login.php' === $page ) {
			return true;
		}
		if ( 'tools.php' === $page && self::SCREEN_SLUG === $get_page ) {
			return true;
		}
		if ( 'admin-post.php' === $page && in_array( $action, array( 'perfdrills_start', 'perfdrills_stop' ), true ) ) {
			return true;
		}
		if ( $this->is_our_route( $route ) || $this->is_our_route( '/' . ltrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' ), true ) ) {
			return true;
		}
		$argv = isset( $GLOBALS['argv'] ) && is_array( $GLOBALS['argv'] ) ? $GLOBALS['argv'] : array();
		return $this->is_cli() && isset( $argv[1] ) && 'performant-drills' === $argv[1];
	}

	/**
	 * Whether a route or URL path is one of ours.
	 *
	 * @param string $route   Route such as /performant-drills/v1/stop, or a URL path.
	 * @param bool   $is_path True when $route is a URL path that carries the REST prefix.
	 */
	private function is_our_route( string $route, bool $is_path = false ): bool {
		$base = '/' . self::REST_NAME;
		if ( $is_path ) {
			$prefix = '/' . rest_get_url_prefix();
			$pos    = strpos( $route, $prefix . $base );
			if ( false === $pos ) {
				return false;
			}
			$route = substr( $route, $pos + strlen( $prefix ) );
		}
		return 0 === strpos( $route, $base . '/' ) || $base === $route;
	}

	/**
	 * Whether the request's cookie is a valid one for this drill.
	 *
	 * @param array<string, mixed> $state The active drill.
	 */
	private function cookie_matches( array $state ): bool {
		$raw  = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? $_COOKIE[ self::COOKIE ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Verified by HMAC below.
		$part = explode( '.', $raw );
		if ( 3 !== count( $part ) || ! ctype_digit( $part[1] ) ) {
			return false;
		}
		$ends_at = (int) $part[1];
		if ( ! hash_equals( (string) ( $state['id'] ?? '' ), $part[0] ) || $ends_at <= time() ) {
			return false;
		}
		$secret = $this->secret( false );
		return '' !== $secret && hash_equals( $this->sign( $part[0], $ends_at, $secret ), $part[2] );
	}

	/**
	 * The HMAC of a drill's id and end time.
	 *
	 * @param string $id      Drill ID.
	 * @param int    $ends_at End time.
	 * @param string $secret  The site secret.
	 */
	private function sign( string $id, int $ends_at, string $secret ): string {
		return hash_hmac( 'sha256', $id . '|' . $ends_at, $secret );
	}

	/**
	 * The secret, created on first use only when asked to.
	 *
	 * @param bool $create Create it if missing.
	 */
	private function secret( bool $create ): string {
		$secret = get_option( self::SECRET, '' );
		if ( ( ! is_string( $secret ) || '' === $secret ) && $create ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::SECRET, $secret, false );
		}
		return is_string( $secret ) ? $secret : '';
	}

	/**
	 * Cookie attributes.
	 *
	 * @param int $expires Expiry timestamp.
	 * @return array<string, mixed>
	 */
	private function cookie_options( int $expires ): array {
		return array(
			'expires'  => $expires,
			'path'     => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/**
	 * Send the cookie unless output has started (CLI, tests).
	 *
	 * @param string               $value   Cookie value.
	 * @param array<string, mixed> $options Attributes.
	 */
	private function send( string $value, array $options ): void {
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, $options );
		}
	}

	/**
	 * The Set-Cookie header text.
	 *
	 * @param string               $value   Cookie value.
	 * @param array<string, mixed> $options Attributes.
	 */
	private function header_value( string $value, array $options ): string {
		$parts = array(
			self::COOKIE . '=' . rawurlencode( $value ),
			'expires=' . gmdate( 'D, d M Y H:i:s', (int) $options['expires'] ) . ' GMT',
			'path=' . $options['path'],
		);
		if ( ! empty( $options['domain'] ) ) {
			$parts[] = 'domain=' . $options['domain'];
		}
		if ( $options['secure'] ) {
			$parts[] = 'secure';
		}
		$parts[] = 'HttpOnly';
		$parts[] = 'SameSite=Lax';
		return implode( '; ', $parts );
	}
}
