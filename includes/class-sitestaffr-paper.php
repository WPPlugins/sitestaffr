<?php
/**
 * The one paper template every owner PDF shares (plugin #643; mockups 4 and 5 of
 * "Conversation actions and PDFs", round 1, approved 2026-10-28): the Dashboard report,
 * the Usage report, the conversation and the leads list.
 *
 * The look is assets/css/sitestaffr-paper.css: the reports' letterhead (logo top left, a
 * teal rule, boxed sections, teal numbers) and the page box. Each page sets its own size
 * and margins, so the browser's date line and the private link never print, and every
 * page ends with the business's name on the left and "Page N of M" on the right. That
 * line differs per document, so it comes from here as a small @page rule.
 *
 * The page line and its escaping are WordPress-independent, so plain-PHP tests can pin them.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Paper {

	/** The shared stylesheet, relative to the plugin directory. */
	const STYLE = 'assets/css/sitestaffr-paper.css';

	/** Style handle, for pages that print their styles the WordPress way. */
	const HANDLE = 'sitestaffr-paper';

	/**
	 * The business's logo for the letterhead: the Brand logo, then the site logo, then the
	 * site icon. '' when there is none; the letterhead then sets the name in serif.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$logo_id = class_exists( 'SiteStaffr_Brand' ) ? SiteStaffr_Brand::logo_id() : 0;
		return $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium_large' ) : '';
	}

	/**
	 * The letterhead's values for the screens that are also paper (the conversation and the
	 * leads list): the business's logo, the site's address, a moment in full ("Thursday,
	 * October 22, 2026, 7:00 PM ET") and the printed line. Eastern time, the same clock as
	 * the conversation's message times.
	 *
	 * @param int $now        Now.
	 * @param int $started_ts When the conversation started; 0 for none.
	 * @return array{logo: string, address: string, when: string, printed: string}
	 */
	public static function letterhead( $now, $started_ts = 0 ) {
		$tz   = new DateTimeZone( 'America/New_York' );
		$then = ( new DateTimeImmutable( '@' . (int) $started_ts ) )->setTimezone( $tz );
		$at   = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz );

		return array(
			'logo'    => self::logo_url(),
			'address' => class_exists( 'SiteStaffr_Dashboard_Print' ) ? SiteStaffr_Dashboard_Print::site_address( home_url( '/' ) ) : '',
			'when'    => $started_ts > 0 ? $then->format( 'l, F j, Y, g:i A' ) . ' ET' : '',
			'printed' => sprintf(
				/* translators: 1: today, like "Wednesday, October 28, 2026". 2: the time, like "10:30 AM". */
				__( 'Printed %1$s at %2$s ET.', 'sitestaffr' ),
				$at->format( 'l, F j, Y' ),
				$at->format( 'g:i A' )
			),
		);
	}

	/**
	 * The line at the bottom left of every page: "Kestrel Auto Works · Usage report, October 2026".
	 *
	 * @param string $business Business name.
	 * @param string $document What this paper is.
	 * @return string
	 */
	public static function foot_line( $business, $document ) {
		$business = trim( (string) $business );
		return '' !== $business ? $business . ' · ' . $document : (string) $document;
	}

	/**
	 * The @page rule that writes $foot at the bottom left of every page and "Page N of M" at
	 * the bottom right. The fonts and colors of both are in the shared stylesheet.
	 *
	 * @param string $foot From foot_line().
	 * @return string CSS, safe to print inside a <style> element.
	 */
	public static function page_css( $foot ) {
		/* translators: 1: this page's number, 2: how many pages there are. Printed at the foot of every page. */
		$count = __( 'Page %1$s of %2$s', 'sitestaffr' );
		$parts = preg_split( '/(%1\$s|%2\$s)/', $count, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$right = array();
		foreach ( $parts as $part ) {
			if ( '%1$s' === $part ) {
				$right[] = 'counter(page)';
			} elseif ( '%2$s' === $part ) {
				$right[] = 'counter(pages)';
			} else {
				$right[] = self::css_string( $part );
			}
		}

		return '@page { @bottom-left { content: ' . self::css_string( $foot ) . '; } @bottom-right { content: ' . implode( ' ', $right ) . '; } }';
	}

	/**
	 * A CSS string literal. Anything outside plain letters, digits and common punctuation is
	 * written as a hex escape, so a business name can never close the string or the <style>.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function css_string( $text ) {
		$text = preg_replace( '/\s+/u', ' ', (string) $text );
		$safe = preg_replace_callback(
			'/[^\p{L}\p{N} .,:;!?·()&+\'\-]/u',
			static function ( $m ) {
				$code = function_exists( 'mb_ord' ) ? mb_ord( $m[0], 'UTF-8' ) : ord( $m[0] );
				return '\\' . dechex( (int) $code ) . ' ';
			},
			(string) $text
		);
		return '"' . ( null === $safe ? '' : $safe ) . '"';
	}
}
