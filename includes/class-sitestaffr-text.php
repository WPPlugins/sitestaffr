<?php
/**
 * Small text helpers shared by visitor-facing copy.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Text {

	/**
	 * End a sentence with a period, unless it already ends in . ! or ? (or the full-width and Arabic marks, #766).
	 *
	 * A business name often ends in one ("De La Vorna, P.A."), and putting a period after it gave
	 * "Thanks for reaching out to De La Vorna, P.A..". The JS twin is endSentence() in
	 * public/js/sitestaffr-panel.js.
	 *
	 * @param string $text A sentence without its final punctuation (or with it).
	 * @return string
	 */
	public static function end_sentence( $text ) {
		$text = rtrim( (string) $text );
		if ( '' === $text || preg_match( '/[.!?。！？؟]$/u', $text ) ) {
			return $text;
		}
		return $text . '.';
	}

	/**
	 * Two sentences side by side: a full-width stop carries its own space, so Japanese and Chinese
	 * take none after it (#806). The JS twin is then() in public/js/sitestaffr-panel.js.
	 */
	public static function then( $first, $second ) {
		$first  = trim( (string) $first );
		$second = trim( (string) $second );
		if ( '' === $first || '' === $second ) {
			return $first . $second;
		}
		return $first . ( preg_match( '/[。！？]$/u', $first ) ? '' : ' ' ) . $second;
	}
}
