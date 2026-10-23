<?php
/**
 * Three common questions for the chat panel's first screen, from the pages the
 * agent already knows (#395 spec decision 4.2). Plugin-side and deterministic: the
 * owner edits them; nothing here calls the middleware.
 *
 * @package SiteStaffr
 * @since   1.60.0
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'SITESTAFFR_PANEL_TEST' ) ) {
	exit;
}

class SiteStaffr_Panel_Questions {

	const TRANSIENT = 'sitestaffr_panel_questions';

	/** Pages that are never a visitor question. */
	const SKIP = '/^(home|homepage|about|about us|about\b.*faq|faq|faqs|blog|news|privacy|privacy policy|terms|terms of (use|service)|cookie.*|sitemap|cart|checkout|my account|account|log ?in|thank.*|contact|contact us|careers|jobs)$/i';

	/** Title pattern => the question it becomes. First match wins; order is priority. */
	const RULES = array(
		'/\b(book|appointment|schedul|reserv)/i'   => 'How do I book an appointment?',
		'/\b(pric|cost|rates?\b|fees?\b|quote)/i'  => 'How much does it cost?',
		'/\binsurance/i'                           => 'Which insurance do you take?',
		'/\bwarrant/i'                             => 'What does the warranty cover?',
		'/\bnew (patient|client|customer)/i'       => 'How do I get started as a new client?',
		'/\b(location|directions|find us|visit)/i' => 'Where are you located?',
	);

	/**
	 * Turn page titles into at most three visitor questions. Pure: no WordPress calls.
	 *
	 * @param string[] $titles    Page titles, most useful first.
	 * @param bool     $has_hours Whether the Business Profile has hours (adds "What are your hours?").
	 * @return string[]
	 */
	public static function from_pages( array $titles, $has_hours ) {
		$out = array();
		foreach ( $titles as $title ) {
			$title = trim( self::strip_tags( (string) $title ) );
			if ( '' === $title || preg_match( self::SKIP, $title ) ) {
				continue;
			}
			$question = null;
			foreach ( self::RULES as $pattern => $text ) {
				if ( preg_match( $pattern, $title ) ) {
					$question = $text;
					break;
				}
			}
			if ( null === $question ) {
				// The title's own case (proper nouns survive) and a cut on a character, not a byte.
				$question = 'Tell me about ' . $title;
				$question = function_exists( 'mb_substr' ) ? mb_substr( $question, 0, 80 ) : substr( $question, 0, 80 );
			}
			if ( ! in_array( $question, $out, true ) ) {
				$out[] = $question;
			}
			if ( count( $out ) >= ( $has_hours ? 2 : 3 ) ) {
				break;
			}
		}
		if ( $has_hours ) {
			$out[] = 'What are your hours?';
		}
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Questions for this site: page-card titles, most-asked first. Cached 12 hours; the page
	 * card builder clears the cache whenever a card is written or removed.
	 *
	 * @return string[]
	 */
	public static function suggest() {
		// "Hours exist" is baked into the list, so the cache is keyed by it: an owner who adds or
		// removes hours gets the other list immediately instead of after the 12 hours.
		$has_hours = class_exists( 'SiteStaffr_Business_Hours' ) && 'configured' === SiteStaffr_Business_Hours::get_state();
		$cached    = get_transient( self::cache_key( $has_hours ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$table  = SiteStaffr_Database::get_knowledge_table();
		$titles = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT post_title FROM %i WHERE source = %s GROUP BY post_title ORDER BY MAX(hit_count) DESC, post_title ASC LIMIT %d',
				$table,
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				30
			)
		);
		$questions = self::from_pages( is_array( $titles ) ? $titles : array(), $has_hours );
		set_transient( self::cache_key( $has_hours ), $questions, 12 * HOUR_IN_SECONDS );
		return $questions;
	}

	/** Transient name for the list with or without the hours question. */
	public static function cache_key( $has_hours ) {
		return self::TRANSIENT . ( $has_hours ? '_hours' : '_nohours' );
	}

	/** Drop both cached lists (a page card changed). */
	public static function forget() {
		delete_transient( self::cache_key( true ) );
		delete_transient( self::cache_key( false ) );
	}

	/** strip_tags() outside WordPress, wp_strip_all_tags() inside it. */
	private static function strip_tags( $s ) {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $s ) : strip_tags( $s );
	}
}
