<?php
/**
 * Dashboard coaching: which unanswered questions the owner has already answered (plugin #438).
 *
 * Stored as question_key => time of resolving. A question comes back when it is asked again
 * after that time (see SiteStaffr_Dashboard_Report::tally_questions()).
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.61.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Coaching {

	const OPTION = 'sitestaffr_coaching_resolved';

	/** Most resolved questions kept; the oldest are dropped first. */
	const MAX_RESOLVED = 200;

	/**
	 * Resolved questions.
	 *
	 * @return array<string,int> question_key => unix time resolved.
	 */
	public static function resolved() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$out = array();
		foreach ( $stored as $key => $time ) {
			$key = (string) $key;
			if ( '' !== $key && is_numeric( $time ) ) {
				$out[ $key ] = (int) $time;
			}
		}
		return $out;
	}

	/**
	 * Mark a question as answered, now.
	 *
	 * @param string $question Question text as shown on the Dashboard.
	 * @return bool False when the question has no usable key.
	 */
	public static function resolve( $question ) {
		$key = SiteStaffr_Dashboard_Report::question_key( $question );
		if ( '' === $key ) {
			return false;
		}
		$resolved         = self::resolved();
		$resolved[ $key ] = time();
		if ( count( $resolved ) > self::MAX_RESOLVED ) {
			// Oldest first. asort() is only stable from PHP 8.0, so on 7.4 the order among questions
			// resolved in the same second is not guaranteed; which of those is dropped does not matter.
			asort( $resolved );
			$resolved = array_slice( $resolved, -self::MAX_RESOLVED, null, true );
		}
		update_option( self::OPTION, $resolved, false );
		return true;
	}
}
