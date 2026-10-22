<?php
/**
 * Notification Scope
 *
 * Decides which completed conversations produce an email notification. Some owners
 * want every conversation, others only callback-worthy ones, so it is a setting. The
 * class takes plain values and returns a bool, so the decision is testable without
 * WordPress.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.40.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Notification_Scope {

	/** The default, and what every install did before this setting existed. */
	const SCOPE_ALL = 'all';

	/** Email only for conversations that captured a qualified lead. */
	const SCOPE_QUALIFIED = 'qualified';

	const SETTING_KEY = 'notification_scope';

	/**
	 * Fails OPEN in every ambiguous case: an unwanted email is an annoyance, a
	 * suppressed one is a lost lead.
	 *
	 * @param  mixed $scope             Configured scope value.
	 * @param  bool  $is_qualified_lead Whether the conversation captured a qualified lead.
	 * @param  bool  $is_manual         Whether this is an explicit "Email Conversation" action.
	 * @return bool
	 */
	public static function should_notify( $scope, $is_qualified_lead, $is_manual = false ) {
		// If someone clicks send, it sends (same carve-out as the test-conversation skip).
		if ( $is_manual ) {
			return true;
		}

		if ( self::SCOPE_QUALIFIED !== self::sanitize( $scope ) ) {
			return true;
		}

		return (bool) $is_qualified_lead;
	}

	/** SCOPE_ALL for anything unrecognized. */
	public static function sanitize( $scope ) {
		return ( is_string( $scope ) && self::SCOPE_QUALIFIED === $scope )
			? self::SCOPE_QUALIFIED
			: self::SCOPE_ALL;
	}

	public static function from_settings( $settings ) {
		return self::sanitize(
			( is_array( $settings ) && isset( $settings[ self::SETTING_KEY ] ) )
				? $settings[ self::SETTING_KEY ]
				: null
		);
	}
}
