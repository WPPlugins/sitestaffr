<?php
/**
 * Dashboard triage: pure helpers for the admin dashboard.
 *
 * The report card (plugin #438) replaced the follow-up slips and the activity
 * feed, and moved "who is waiting" to SiteStaffr_Dashboard_Report. What is left
 * here is the one rule the Attendance card still asks. WP-independent by
 * contract so it is testable under plain PHP.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.34.1
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Pure static helpers for the dashboard. No DB access, no WP functions.
 */
class SiteStaffr_Dashboard_Triage {

	/**
	 * Buy More Minutes shows only when minutes are not healthy, and never on the
	 * Free plan.
	 *
	 * @param string $minutes_tier healthy, medium or critical.
	 * @param bool   $is_free      Whether the site is on the Free plan.
	 * @return bool
	 */
	public static function buy_minutes_visible( $minutes_tier, $is_free ) {
		return ! $is_free && 'healthy' !== (string) $minutes_tier;
	}
}
