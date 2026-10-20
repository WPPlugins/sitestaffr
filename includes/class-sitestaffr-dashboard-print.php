<?php
/**
 * Dashboard printable report (plugin #446).
 *
 * A one-page US Letter report of the Dashboard report card, in the business's
 * name, for the owner to print or save as a PDF and forward. Behind the
 * WordPress login on purpose: it prints visitors' own questions, so unlike the
 * Usage & Billing report there is no public share link.
 *
 * The route renders admin-dashboard.php in print mode, so every number is the
 * one the Dashboard shows. The helpers below are WordPress-independent so
 * plain-PHP tests can pin them.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Dashboard_Print {

	const ACTION = 'sitestaffr_dashboard_print';

	/** More bars than this and the day totals above them print smaller. */
	const DENSE_BARS = 12;

	/**
	 * The printable report for a period. admin-post.php sits under admin_url(),
	 * so the print frame is same-origin with the Dashboard on every site.
	 *
	 * @param string $period week|month|all.
	 * @return string
	 */
	public static function page_url( $period ) {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				'period' => SiteStaffr_Dashboard_Report::normalize_period( $period ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * admin_post_{action}: logged-in only (there is no nopriv hook), and only for
	 * the people who can open the Dashboard.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to view this report.', 'sitestaffr' ),
				esc_html__( 'Not allowed', 'sitestaffr' ),
				array( 'response' => 403 )
			);
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		// admin-dashboard.php computes the report and, in print mode, includes
		// admin/views/dashboard-print.php instead of the wp-admin screen.
		$sitestaffr_dashboard_print = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- local to this method, read by the included view.
		include SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-dashboard.php';
		exit;
	}

	/**
	 * Date formats for the period line, so it states real dates ("to today"
	 * means nothing once the sheet is a week old). The year appears once, at
	 * the end, unless the period started in an earlier year. A period that
	 * began today is one date.
	 *
	 * @param string            $period    week|month|all.
	 * @param DateTimeImmutable $start     Period start, local.
	 * @param DateTimeImmutable $now       Now, local.
	 * @return array{start: string|null, end: string}
	 */
	public static function range_formats( $period, DateTimeImmutable $start, DateTimeImmutable $now ) {
		$base = 'week' === SiteStaffr_Dashboard_Report::normalize_period( $period ) ? 'l, F j' : 'F j';
		$end  = $base . ', Y';
		if ( $start->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
			return array( 'start' => null, 'end' => $end );
		}
		return array(
			'start' => $start->format( 'Y' ) === $now->format( 'Y' ) ? $base : $end,
			'end'   => $end,
		);
	}

	/**
	 * Whether the chart has too many bars for full-size day totals above them.
	 *
	 * @param int $bars Bar count.
	 * @return bool
	 */
	public static function dense_chart( $bars ) {
		return (int) $bars > self::DENSE_BARS;
	}

	/**
	 * The site address under the period: host (and port), plus the path of a
	 * subsite, without the scheme, "www." or a trailing slash.
	 *
	 * @param string $url Home URL.
	 * @return string
	 */
	public static function site_address( $url ) {
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- plain-PHP testable; same result for a full URL.
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./i', '', $parts['host'] );
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		return $host . $port . $path;
	}

	/**
	 * Icon for an Attendance warning on paper: the book for knowledge, else an alert.
	 *
	 * @param string $dashicon The Dashboard row's dashicon class.
	 * @return string book|alert
	 */
	public static function warning_icon( $dashicon ) {
		return 'dashicons-book' === $dashicon ? 'book' : 'alert';
	}
}
