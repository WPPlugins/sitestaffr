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

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Turns billing, connection and placement signals into the header's status line.
 */
class SiteStaffr_Header_Status {

	/**
	 * Transient caching whether any published content holds the [sitestaffr_button] shortcode.
	 */
	const PLACED_TRANSIENT = 'sitestaffr_button_placed';

	/**
	 * The signals resolve() reads, with values that mean "nothing is wrong".
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'reachable'        => true,  // The last request to SiteStaffr got an answer.
			'status'           => '',    // subscription_status from the billing cache.
			'inactive'         => false, // SiteStaffr_Billing_State::is_subscription_inactive().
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
	 * The status for a set of signals.
	 *
	 * @param array $s Signals; see defaults().
	 * @return array{key:string,tone:string,label:string,detail:string,title:string,target:string}
	 *               target is dashboard, usage, buy (Usage & Billing at buying minutes) or widget.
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

		if ( 'trial_active' === $s['status'] && null !== $s['trial_expires_ts'] ) {
			// Rounded up, so 8 days and 11 hours reads "9 days left" and the last hours read "1 day left".
			$days = max( 1, (int) ceil( ( (int) $s['trial_expires_ts'] - (int) $s['now'] ) / DAY_IN_SECONDS ) );
			/* translators: %d: days left in the free trial. */
			$left = sprintf( _n( 'Trial, %d day left', 'Trial, %d days left', $days, 'sitestaffr' ), $days );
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
	 * Read the signals from WordPress.
	 *
	 * Reachability is the option the billing refresh records, on every page alike. The Dashboard's
	 * forced refresh runs before its header, so it reads the result of that very request.
	 *
	 * @return array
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
	 * Is the chat placed anywhere by shortcode? Only asked while the fixed widget is off, and
	 * cached for an hour so it is not a query on every admin page.
	 *
	 * Looks for [sitestaffr_button] and [sitestaffr_widget] in published content, in post meta
	 * (page builders such as Elementor keep their content there) and in widget areas. When in
	 * doubt it answers yes: a false "Not on your site" alarms an owner whose agent is working.
	 *
	 * @return bool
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

	/**
	 * Drop the cached button_placed() answer when content changes.
	 *
	 * @return void
	 */
	public static function forget_button_placed() {
		delete_transient( self::PLACED_TRANSIENT );
	}

	/**
	 * Build a state array.
	 *
	 * @param string $key    Machine key.
	 * @param string $tone   ok or warn.
	 * @param string $label  Bold words.
	 * @param string $detail Muted words beside them.
	 * @param string $title  Hover explanation.
	 * @param string $target Where the pill links.
	 * @return array
	 */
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
