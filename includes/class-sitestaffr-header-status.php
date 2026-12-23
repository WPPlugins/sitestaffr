<?php
/**
 * Global header status (plugin #448): one line that answers "is my agent working?".
 *
 * The old header badge mapped `subscription_status` alone, so it read "Active" while voice
 * minutes were spent, the chat button was off, or SiteStaffr could not be reached. This combines
 * billing, minutes, connection and whether the chat is on the site, in the order of the approved
 * status sheet (design round 2026-10-17, `mockups/states.html`).
 *
 * resolve() is pure so it is testable under plain PHP; signals() reads the inputs from WordPress.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.61.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Header_Status {

	/** Whether any published content holds the [sitestaffr_button] shortcode. */
	const PLACED_TRANSIENT = 'sitestaffr_button_placed';

	/** The trial's length in days: middleware config/billing.js trial.duration_days. */
	const TRIAL_DAYS = 30;

	/** The signals resolve() reads, with values that mean "nothing is wrong". */
	public static function defaults() {
		return array(
			'reachable'        => true,  // The last request to SiteStaffr got an answer.
			'status'           => '',    // subscription_status from the billing cache.
			'inactive'         => false, // SiteStaffr_Billing_State::is_subscription_inactive().
			'grace'            => false, // Past due, still answering in the service's grace (#387).
			'payment_free_text' => false, // Past due beyond grace, answering by Free text (#714).
			'trial_expires_ts' => null,
			'free'             => false,
			'free_used_up'     => false, // This Free month's conversations are spent.
			'voice_exhausted'  => false,
			'mode'             => 'both', // Widget mode: both, text or voice.
			'on_site'          => true,  // The fixed widget shows, or a button is placed.
			'now'              => 0,
		);
	}

	/**
	 * @param array $s Signals; see defaults().
	 * @return array{key:string,tone:string,label:string,detail:string,title:string,target:string}
	 *               target is dashboard, usage, buy (Usage & Billing at buying minutes) or widget.
	 *               The header links only a warn state to it; an ok state is plain status (#605).
	 */
	public static function resolve( array $s ) {
		$s = array_merge( self::defaults(), $s );

		// Unreachable first: every other answer would come from a cache that may be stale.
		if ( ! $s['reachable'] ) {
			return self::state( 'unreachable', 'warn', __( 'Can\'t reach SiteStaffr', 'sitestaffr' ), __( 'Checking again shortly', 'sitestaffr' ), __( 'The SiteStaffr service did not answer just now', 'sitestaffr' ), 'dashboard' );
		}

		if ( $s['inactive'] ) {
			if ( in_array( $s['status'], array( 'past_due', 'unpaid' ), true ) ) {
				return self::state( 'paused_payment', 'warn', __( 'Paused', 'sitestaffr' ), __( 'Payment needs attention', 'sitestaffr' ), __( 'Visitors see a contact form until the payment goes through', 'sitestaffr' ), 'usage' );
			}
			if ( in_array( $s['status'], array( 'trial_expired', 'trial_active' ), true ) ) {
				return self::state( 'paused_trial', 'warn', __( 'Paused', 'sitestaffr' ), __( 'Your trial ended', 'sitestaffr' ), __( 'Visitors see a contact form until you choose a plan', 'sitestaffr' ), 'usage' );
			}
			return self::state( 'paused_ended', 'warn', __( 'Paused', 'sitestaffr' ), __( 'Your subscription ended', 'sitestaffr' ), __( 'Visitors see a contact form until you choose a plan', 'sitestaffr' ), 'usage' );
		}

		// Still answering, but only until the grace runs out: never "everything is fine" (#387).
		if ( $s['grace'] ) {
			return self::state( 'answering_payment_due', 'warn', __( 'Answering visitors', 'sitestaffr' ), __( 'Payment needs attention', 'sitestaffr' ), __( 'Your last payment didn\'t go through. Update your card so your agent keeps answering', 'sitestaffr' ), 'usage' );
		}

		// Beyond grace with the Free plan on: voice is off and text runs on Free until the card works (#714).
		if ( $s['payment_free_text'] ) {
			return self::state( 'text_only_payment', 'warn', __( 'Text only', 'sitestaffr' ), __( 'Payment needs attention', 'sitestaffr' ), __( 'Your last payment didn\'t go through. Voice is off and text chat runs on the Free plan until you update your card', 'sitestaffr' ), 'usage' );
		}

		if ( ! $s['on_site'] ) {
			return self::state( 'not_on_site', 'warn', __( 'Not on your site', 'sitestaffr' ), __( 'The chat button is turned off', 'sitestaffr' ), __( 'Visitors can\'t see your agent. Turn it on in Widget & Button', 'sitestaffr' ), 'widget' );
		}

		if ( $s['free'] && $s['free_used_up'] ) {
			return self::state( 'free_used_up', 'warn', __( 'Paused', 'sitestaffr' ), __( 'This month\'s free conversations are used up', 'sitestaffr' ), __( 'Your agent answers again when the month resets', 'sitestaffr' ), 'usage' );
		}

		// Spent minutes only stop voice, and only matter when the widget offers voice.
		if ( ! $s['free'] && $s['voice_exhausted'] && 'text' !== $s['mode'] ) {
			return self::state( 'text_only', 'warn', __( 'Text only', 'sitestaffr' ), __( 'Voice minutes are used up', 'sitestaffr' ), __( 'Text chat is still answering. Add minutes to bring voice back', 'sitestaffr' ), 'buy' );
		}

		if ( $s['free'] ) {
			return self::state( 'answering_free', 'ok', __( 'Answering by text', 'sitestaffr' ), __( 'Free plan', 'sitestaffr' ), __( 'Your agent is answering visitors by text', 'sitestaffr' ), 'usage' );
		}

		$fine = __( 'Everything that keeps your agent working is fine', 'sitestaffr' );

		// Past its end only a comped site still answers here; it gets the mode, not "ends today" daily.
		if ( 'trial_active' === $s['status'] && null !== $s['trial_expires_ts'] && (int) $s['trial_expires_ts'] > (int) $s['now'] ) {
			$days = self::trial_days_left( $s['trial_expires_ts'], $s['now'] );
			if ( $days > 0 ) {
				/* translators: %d: days left in the free trial. */
				$left = sprintf( _n( 'Trial, %d day left', 'Trial, %d days left', $days, 'sitestaffr' ), $days );
			} else {
				$left = __( 'Trial ends today', 'sitestaffr' );
			}
			return self::state( 'answering_trial', 'ok', __( 'Answering visitors', 'sitestaffr' ), $left, $fine, 'usage' );
		}

		if ( 'text' === $s['mode'] ) {
			$detail = __( 'Text chat', 'sitestaffr' );
		} elseif ( 'voice' === $s['mode'] ) {
			$detail = __( 'Voice chat', 'sitestaffr' );
		} else {
			$detail = __( 'Text and voice', 'sitestaffr' );
		}
		return self::state( 'answering', 'ok', __( 'Answering visitors', 'sitestaffr' ), $detail, $fine, 'dashboard' );
	}

	/**
	 * Whole trial days left, by the middleware's rule (`trialDaysLeft`, middleware #459): New York
	 * calendar days from today to the day the trial ends, so 1 on the day before and 0 on the last
	 * day. The Usage & Billing plan bar shows the middleware's count; rounding hours up here read
	 * one day more than it before the trial's time of day, and "1 day left" on the last day (#677).
	 * Not wp_date(): a calendar or digit filter on it would change the dates compared.
	 * Capped at the trial's length like the middleware's, which also keeps an absurd cached date
	 * (year 10,000,000 does not parse back) from throwing on every SiteStaffr page.
	 *
	 * @param int $expires_ts When the trial ends.
	 * @param int $now_ts     Now.
	 * @return int 0 on the last day and after it.
	 */
	public static function trial_days_left( $expires_ts, $now_ts ) {
		if ( (int) $expires_ts <= (int) $now_ts ) {
			return 0;
		}
		if ( (int) $expires_ts - (int) $now_ts > ( self::TRIAL_DAYS + 1 ) * DAY_IN_SECONDS ) {
			return self::TRIAL_DAYS;
		}
		return min( self::TRIAL_DAYS, max( 0, self::new_york_day( $expires_ts ) - self::new_york_day( $now_ts ) ) );
	}

	/** Days since the epoch of the New York calendar date of a moment. */
	private static function new_york_day( $ts ) {
		$date = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d' );
		return intdiv( ( new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) ) )->getTimestamp(), DAY_IN_SECONDS );
	}

	/**
	 * Reachability is the option the billing refresh records, on every page alike. The Dashboard's
	 * forced refresh runs before its header, so it reads the result of that very request.
	 */
	public static function signals() {
		$s        = self::defaults();
		$s['now'] = time();
		if ( ! class_exists( 'SiteStaffr_Billing_State' ) ) {
			return $s;
		}

		// First: the balance read may refresh a stale cache, and everything below reads its result.
		$voice_out = SiteStaffr_Billing_State::voice_exhausted();
		$cache     = SiteStaffr_Billing_State::get_cache();
		$cache     = is_array( $cache ) ? $cache : array();

		$s['reachable'] = false === get_option( SiteStaffr_Billing_State::UNREACHABLE_OPTION, false );
		$s['status']    = isset( $cache['subscription_status'] ) ? sanitize_key( $cache['subscription_status'] ) : '';
		if ( ! empty( $cache['trial_expires_at'] ) ) {
			$expires               = strtotime( $cache['trial_expires_at'] );
			$s['trial_expires_ts'] = false !== $expires ? (int) $expires : null;
		}

		$s['inactive']        = SiteStaffr_Billing_State::is_subscription_inactive();
		$s['payment_free_text'] = SiteStaffr_Billing_State::past_due_on_free_text( $cache );
		// In grace or on add-on minutes: answering, but the card still fails (#387, #714).
		$s['grace']             = SiteStaffr_Billing_State::past_due_answering( $cache ) && ! $s['payment_free_text'];
		$s['free']            = SiteStaffr_Billing_State::is_free_plan( $cache );
		$s['voice_exhausted'] = ! $s['free'] && $voice_out;
		if ( $s['free'] ) {
			$usage             = SiteStaffr_Billing_State::free_usage( $cache );
			$s['free_used_up'] = null !== $usage && $usage['limit'] > 0 && $usage['used'] >= $usage['limit'];
		}

		$widget    = get_option( 'sitestaffr_widget_settings', array() );
		$widget    = is_array( $widget ) ? $widget : array();
		$s['mode'] = isset( $widget['mode'] ) ? sanitize_key( $widget['mode'] ) : 'both';
		// Same default as SiteStaffr_Widget_Auto_Display_Handler: on unless turned off.
		$fixed_on     = ! isset( $widget['fixed_auto_display'] ) || $widget['fixed_auto_display'];
		$s['on_site'] = $fixed_on || self::button_placed();

		return $s;
	}

	/**
	 * Only asked while the fixed widget is off. Searches post meta too (page builders such as
	 * Elementor keep their content there) and widget areas. When in doubt it answers yes: a false
	 * "Not on your site" alarms an owner whose agent is working.
	 */
	public static function button_placed() {
		$cached = get_transient( self::PLACED_TRANSIENT );
		if ( false !== $cached ) {
			return 'yes' === $cached;
		}
		global $wpdb;
		$found = false;
		foreach ( array( '[sitestaffr_button', '[sitestaffr_widget' ) as $needle ) {
			$like = '%' . $wpdb->esc_like( $needle ) . '%';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient just above.
			$found = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s LIMIT 1", $like ) )
				|| (bool) $wpdb->get_var( $wpdb->prepare( "SELECT pm.meta_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND pm.meta_value LIKE %s LIMIT 1", $like ) )
				|| (bool) $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s LIMIT 1", $wpdb->esc_like( 'widget_' ) . '%', $like ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $found ) {
				break;
			}
		}
		set_transient( self::PLACED_TRANSIENT, $found ? 'yes' : 'no', HOUR_IN_SECONDS );
		return $found;
	}

	public static function forget_button_placed() {
		delete_transient( self::PLACED_TRANSIENT );
	}

	/** $tone is ok or warn; $label is bold, $detail muted beside it, $title the hover text. */
	private static function state( $key, $tone, $label, $detail, $title, $target ) {
		return array(
			'key'    => $key,
			'tone'   => $tone,
			'label'  => $label,
			'detail' => $detail,
			'title'  => $title,
			'target' => $target,
		);
	}
}
