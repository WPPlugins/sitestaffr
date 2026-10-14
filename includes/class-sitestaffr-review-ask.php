<?php
/**
 * The WordPress.org review ask on the SiteStaffr dashboard (#352).
 *
 * One polite card, at a moment of success: the site's first captured lead, or 14 days connected
 * with 10+ real conversations, whichever comes first. Paid or trial sites only, and never while the
 * dashboard is warning the owner that the subscription is paused or voice minutes are spent. It renders inside
 * the dashboard view and nowhere else; never as an admin_notices notice (WP.org guideline 11).
 * No incentive and no gating: everyone who meets the trigger sees the same card.
 *
 * Buttons: "Leave a review" opens the WP.org form and stops asking; "Don't ask again" stops
 * asking; "Maybe later" hides it for 14 days and may do so twice. A third "Maybe later" stops it.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Review_Ask {

	const OPTION            = 'sitestaffr_review_ask';
	const REVIEW_URL        = 'https://wordpress.org/support/plugin/sitestaffr/reviews/#new-post';
	const SNOOZE_DAYS       = 14;
	const MAX_SNOOZES       = 2;
	const MIN_DAYS          = 14;
	const MIN_CONVERSATIONS = 10;

	/**
	 * Which success moment has been reached: 'lead', 'conversations', or '' for neither.
	 *
	 * @param bool $has_lead      The site has at least one real captured lead.
	 * @param int  $connected_ts  When the site first connected (0 if unknown).
	 * @param int  $conversations Real (non-test) conversations, all time.
	 * @param int  $now           Current timestamp, same clock as $connected_ts.
	 * @return string
	 */
	public static function trigger( $has_lead, $connected_ts, $conversations, $now ) {
		if ( $has_lead ) {
			return 'lead';
		}
		$connected_ts = (int) $connected_ts;
		if ( $connected_ts > 0
			&& ( (int) $now - $connected_ts ) >= self::MIN_DAYS * DAY_IN_SECONDS
			&& (int) $conversations >= self::MIN_CONVERSATIONS ) {
			return 'conversations';
		}
		return '';
	}

	/**
	 * Paid or trial, and nothing on the dashboard is warning the owner. Free and exempt sites are
	 * never asked.
	 *
	 * @param array $billing_cache SiteStaffr_Billing_State cache.
	 * @param bool  $warning       Subscription inactive or voice minutes spent.
	 * @return bool
	 */
	public static function plan_eligible( $billing_cache, $warning ) {
		if ( $warning || ! is_array( $billing_cache ) ) {
			return false;
		}
		if ( ! empty( $billing_cache['exempt_from_usage_limits'] ) ) {
			return false;
		}
		$status = isset( $billing_cache['subscription_status'] ) ? $billing_cache['subscription_status'] : '';
		return in_array( $status, array( 'active', 'trial_active' ), true );
	}

	/**
	 * Stored state: done (stop for good), snoozes used, and the snooze end.
	 *
	 * @return array{done:bool,snoozes:int,snoozed_until:int}
	 */
	public static function get_state() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'done'          => ! empty( $stored['done'] ),
			'snoozes'       => isset( $stored['snoozes'] ) ? (int) $stored['snoozes'] : 0,
			'snoozed_until' => isset( $stored['snoozed_until'] ) ? (int) $stored['snoozed_until'] : 0,
		);
	}

	/**
	 * Not stopped and not snoozed.
	 *
	 * @param array $state get_state().
	 * @param int   $now   Current timestamp.
	 * @return bool
	 */
	public static function is_due( $state, $now ) {
		return ! $state['done'] && (int) $now >= $state['snoozed_until'];
	}

	/**
	 * Record a button press: 'review', 'later' or 'never'.
	 *
	 * @param string $action Button pressed.
	 * @param int    $now    Current timestamp.
	 * @return bool False for an unknown action.
	 */
	public static function respond( $action, $now ) {
		$state = self::get_state();
		if ( 'review' === $action || 'never' === $action ) {
			$state['done'] = true;
		} elseif ( 'later' === $action ) {
			if ( $state['snoozes'] >= self::MAX_SNOOZES ) {
				$state['done'] = true;
			} else {
				$state['snoozes']++;
				$state['snoozed_until'] = (int) $now + self::SNOOZE_DAYS * DAY_IN_SECONDS;
			}
		} else {
			return false;
		}
		update_option( self::OPTION, $state, false );
		return true;
	}

	/**
	 * What the dashboard should show: '' (nothing), 'lead' or 'conversations'.
	 * Cheap checks first, so a site that is done or snoozed never runs the lead query.
	 *
	 * @param array $billing_cache SiteStaffr_Billing_State cache.
	 * @param int   $conversations Real (non-test) conversations, all time.
	 * @return string
	 */
	public static function for_dashboard( $billing_cache, $conversations ) {
		$now = (int) current_time( 'timestamp' );
		if ( ! self::is_due( self::get_state(), $now ) ) {
			return '';
		}
		$warning = SiteStaffr_Billing_State::is_subscription_inactive() || SiteStaffr_Billing_State::voice_exhausted();
		if ( ! self::plan_eligible( $billing_cache, $warning ) ) {
			return '';
		}
		// Stored with current_time( 'mysql' ), so compare on the same site-local clock.
		$connected    = get_option( 'sitestaffr_registration_date', '' );
		$connected_ts = $connected ? (int) strtotime( $connected ) : 0;
		return self::trigger( SiteStaffr_Leads::get_earliest_lead_ts() > 0, $connected_ts, $conversations, $now );
	}
}
