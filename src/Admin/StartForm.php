<?php
/**
 * The start form of the Failure Drills screen (SPEC §8 F1, F4).
 *
 * @package Performant\FailureDrills
 */

namespace Performant\FailureDrills\Admin;

use Performant\FailureDrills\Drills\CronDrill;
use Performant\FailureDrills\Drills\HttpDrill;
use Performant\FailureDrills\Drills\MailDrill;
use Performant\FailureDrills\Drills\QueryDrill;
use Performant\FailureDrills\State\DrillState;

/**
 * Prints the form. The script (assets/screen.js) shows the chosen drill's fields and posts it to /start.
 */
final class StartForm {

	/**
	 * The "everyone" warning (SPEC §15 question 4).
	 */
	public static function everyone_warning(): string {
		return __( 'Every visitor and every signed-in user is affected, not only you. Signing in and this screen are not.', 'performant-failure-drills' );
	}

	/**
	 * Print the form.
	 */
	public function render(): void {
		echo '<noscript><div class="notice notice-warning inline"><p>' . esc_html__( 'Starting a drill needs JavaScript. Stop works without it.', 'performant-failure-drills' ) . '</p></div></noscript>';
		echo '<form id="perfdrills-start" method="post" action="#"><div id="perfdrills-error" role="alert"></div>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Drill', 'performant-failure-drills' ) . '</legend><h2>' . esc_html__( 'Drill', 'performant-failure-drills' ) . '</h2>';
		$kinds = array(
			'http'    => __( 'Outside API calls', 'performant-failure-drills' ),
			'mail'    => __( 'Email', 'performant-failure-drills' ),
			'cron'    => __( 'WP-Cron', 'performant-failure-drills' ),
			'queries' => __( 'Database queries', 'performant-failure-drills' ),
			'cache'   => __( 'Object cache', 'performant-failure-drills' ),
		);
		foreach ( $kinds as $kind => $label ) {
			printf( '<p><label><input type="radio" name="kind" value="%1$s"%2$s> %3$s</label></p>', esc_attr( $kind ), checked( 'http' === $kind, true, false ), esc_html( $label ) );
		}
		echo '</fieldset>';

		$this->http_fields();
		$this->mail_fields();
		$this->cron_fields();
		$this->queries_fields();
		$this->cache_fields();

		echo '<h2>' . esc_html__( 'How long', 'performant-failure-drills' ) . '</h2>';
		printf(
			'<p><label>%1$s <input type="number" name="minutes" id="perfdrills-minutes" min="1" max="%2$d" value="%3$d" class="small-text"></label></p>',
			esc_html__( 'Minutes (1 to 15)', 'performant-failure-drills' ),
			(int) DrillState::MAX_MINUTES,
			(int) DrillState::DEFAULT_MINUTES
		);
		$this->scope_fields();
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Start drill', 'performant-failure-drills' ) . '</button></p></form>';
	}

	/**
	 * Fields of the outside API drill.
	 */
	private function http_fields(): void {
		echo '<div class="perfdrills-fields" data-drill="http">';
		$this->select(
			'http_mode',
			__( 'Mode', 'performant-failure-drills' ),
			array(
				HttpDrill::FAIL         => __( 'Fails at once', 'performant-failure-drills' ),
				HttpDrill::TIMEOUT      => __( 'Timeout', 'performant-failure-drills' ),
				HttpDrill::SERVER_ERROR => __( 'Server error (503)', 'performant-failure-drills' ),
				HttpDrill::SLOW         => __( 'Slow', 'performant-failure-drills' ),
			)
		);
		$this->number( 'http_seconds', __( 'Seconds (1 to 20, for Slow)', 'performant-failure-drills' ), 1, HttpDrill::MAX_SECONDS, 3 );
		echo '<p><label>' . esc_html__( 'Hosts, one per line', 'performant-failure-drills' ) . '<br><textarea name="hosts" rows="3" class="large-text"></textarea></label><br><span class="description">' . esc_html__( "Empty means every host except this site's own", 'performant-failure-drills' ) . '</span></p></div>';
	}

	/**
	 * Fields of the email drill.
	 */
	private function mail_fields(): void {
		echo '<div class="perfdrills-fields" data-drill="mail">';
		$this->select(
			'mail_mode',
			__( 'Mode', 'performant-failure-drills' ),
			array(
				MailDrill::FAIL       => __( 'Fails at once', 'performant-failure-drills' ),
				MailDrill::FAIL_AFTER => __( 'Fails after N seconds', 'performant-failure-drills' ),
			)
		);
		$this->number( 'mail_seconds', __( 'Seconds (1 to 20)', 'performant-failure-drills' ), 1, MailDrill::MAX_SECONDS, MailDrill::DEFAULT_SECONDS );
		echo '</div>';
	}

	/**
	 * Fields of the cron drill.
	 */
	private function cron_fields(): void {
		echo '<div class="perfdrills-fields" data-drill="cron">';
		$this->select(
			'cron_mode',
			__( 'Mode', 'performant-failure-drills' ),
			array(
				CronDrill::NEVER_RUN   => __( 'Events never run', 'performant-failure-drills' ),
				CronDrill::SPAWN_FAILS => __( 'The spawn fails', 'performant-failure-drills' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Fields of the database drill.
	 */
	private function queries_fields(): void {
		echo '<div class="perfdrills-fields" data-drill="queries">';
		$this->number( 'queries_ms', __( 'Delay per query, in milliseconds (1 to 1000)', 'performant-failure-drills' ), 1, QueryDrill::MAX_MS, QueryDrill::DEFAULT_MS );
		echo '</div>';
	}

	/**
	 * Fields of the object cache drill. It has one mode, so there is no choice to make; the sentence says what
	 * the drill does not cover (SPEC §8 F9, F11).
	 */
	private function cache_fields(): void {
		echo '<div class="perfdrills-fields" data-drill="cache">';
		echo '<p>' . esc_html__( 'Cache unavailable: every read misses and writes are dropped', 'performant-failure-drills' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'This drill makes the cache return nothing. It does not test a real Redis or Memcached outage (a connection timeout or an error from the cache client), which needs the server or the drop-in.', 'performant-failure-drills' ) . '</p></div>';
	}

	/**
	 * Who is affected. A cron drill is always site-wide, so it gets the sentence instead (F4).
	 */
	private function scope_fields(): void {
		echo '<div id="perfdrills-scope"><h2>' . esc_html__( 'Who is affected', 'performant-failure-drills' ) . '</h2>';
		printf( '<p><label><input type="radio" name="scope" value="starter" checked> %s</label></p>', esc_html__( 'Only me, in this browser', 'performant-failure-drills' ) );
		printf( '<p><label><input type="radio" name="scope" value="everyone"> %s</label><br><span class="description">%s</span></p></div>', esc_html__( 'Everyone on this site', 'performant-failure-drills' ), esc_html( self::everyone_warning() ) );
		echo '<p id="perfdrills-cron-warning" class="description">' . esc_html( CronDrill::WARNING ) . '</p>';
	}

	/**
	 * A select field.
	 *
	 * @param string               $name    Field name.
	 * @param string               $label   Label.
	 * @param array<string,string> $choices Value => label.
	 */
	private function select( string $name, string $label, array $choices ): void {
		echo '<p><label>' . esc_html( $label ) . ' <select name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $text ) . '</option>';
		}
		echo '</select></label></p>';
	}

	/**
	 * A number field.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param int    $value Default.
	 */
	private function number( string $name, string $label, int $min, int $max, int $value ): void {
		printf( '<p><label>%1$s <input type="number" name="%2$s" min="%3$d" max="%4$d" value="%5$d" class="small-text"></label></p>', esc_html( $label ), esc_attr( $name ), (int) $min, (int) $max, (int) $value );
	}
}
