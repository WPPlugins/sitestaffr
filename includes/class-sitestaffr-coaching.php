<?php
/**
 * Dashboard coaching: which unanswered questions the owner has already answered (plugin #438),
 * and which ones the owner marked "Not needed" (plugin #473).
 *
 * Both are stored as question_key => time. An answered question comes back when it is asked again
 * after that time (see SiteStaffr_Dashboard_Report::tally_questions()). A dismissed one never comes
 * back: the owner said the agent does not need an answer for it, and asking again changes nothing.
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

	const DISMISSED_OPTION = 'sitestaffr_coaching_dismissed';

	/** Most resolved questions kept; the oldest are dropped first. The same cap holds for dismissed ones. */
	const MAX_RESOLVED = 200;

	public static function resolved() {
		return self::read( self::OPTION );
	}

	public static function dismissed() {
		return self::read( self::DISMISSED_OPTION );
	}

	/** False when the question has no usable key. */
	public static function resolve( $question ) {
		return self::stamp( self::OPTION, $question );
	}

	/** It leaves the coaching list for good. False when the question has no usable key. */
	public static function dismiss( $question ) {
		return self::stamp( self::DISMISSED_OPTION, $question );
	}

	private static function read( $option ) {
		$stored = get_option( $option, array() );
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

	private static function stamp( $option, $question ) {
		$key = SiteStaffr_Dashboard_Report::question_key( $question );
		if ( '' === $key ) {
			return false;
		}
		$stored         = self::read( $option );
		$stored[ $key ] = time();
		if ( count( $stored ) > self::MAX_RESOLVED ) {
			// Oldest first. asort() is only stable from PHP 8.0, so on 7.4 the order among questions
			// stored in the same second is not guaranteed; which of those is dropped does not matter.
			asort( $stored );
			$stored = array_slice( $stored, -self::MAX_RESOLVED, null, true );
		}
		update_option( $option, $stored, false );
		return true;
	}
}
