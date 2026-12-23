<?php
/**
 * Shareable, token-authenticated, read-only usage report page (same trust model as the public
 * leads page). No WordPress login needed. Since plugin #284 it is the executive monthly report
 * (approved report-rev1): cards, highlights and charts, two US Letter sheets on paper.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Usage_Report {

	const TOKEN_OPTION = 'sitestaffr_usage_report_token';

	/**
	 * @return string
	 */
	public static function get_or_create_token() {
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( ! is_string( $token ) || strlen( $token ) < 32 ) {
			$token = wp_generate_password( 40, false, false );
			update_option( self::TOKEN_OPTION, $token, false );
		}
		return $token;
	}

	/** Constant-time token check. */
	private static function verify_token( $token ) {
		$stored = get_option( self::TOKEN_OPTION, '' );
		return is_string( $stored ) && strlen( $stored ) >= 32 && hash_equals( $stored, (string) $token );
	}

	/**
	 * @return string
	 */
	public static function get_page_url() {
		return add_query_arg(
			array(
				'sitestaffr_usage_report' => 1,
				'token'                   => self::get_or_create_token(),
			),
			home_url( '/' )
		);
	}

	/**
	 * The report's date line: "October 1 to 26, 2026" for this month so far, "September 1 to 30,
	 * 2026" for a past one, "October 20 to November 19, 2026" across months. Plain-PHP testable.
	 */
	public static function period_line( $start_ts, $end_ts, $is_current, $now_ts, DateTimeZone $tz ) {
		// The cycle's last day is the day before the end moment (Nov 1 ends October; Nov 20 at noon ends Nov 19).
		$last = $is_current ? min( (int) $now_ts, (int) $end_ts - 1 ) : (int) $end_ts - 86400;
		$last = max( (int) $start_ts, $last );
		if ( wp_date( 'Y-m', $start_ts, $tz ) === wp_date( 'Y-m', $last, $tz ) ) {
			$from = wp_date( 'F j', $start_ts, $tz );
			$to   = wp_date( 'j, Y', $last, $tz );
		} elseif ( wp_date( 'Y', $start_ts, $tz ) === wp_date( 'Y', $last, $tz ) ) {
			$from = wp_date( 'F j', $start_ts, $tz );
			$to   = wp_date( 'F j, Y', $last, $tz );
		} else {
			$from = wp_date( 'F j, Y', $start_ts, $tz );
			$to   = wp_date( 'F j, Y', $last, $tz );
		}
		/* translators: 1: first day, like "October 1". 2: last day, like "26, 2026" or "November 19, 2026". */
		return sprintf( __( '%1$s to %2$s', 'sitestaffr' ), $from, $to );
	}

	/** Intercept the public report route, verify the token, render standalone HTML. */
	public static function maybe_render_report_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- bearer token is the credential (same model as the leads page).
		if ( ! isset( $_GET['sitestaffr_usage_report'] ) || ! isset( $_GET['token'] ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'sitestaffr usage report' );

		$token        = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		$cycle_offset = isset( $_GET['cycle'] ) ? max( 0, (int) wp_unslash( $_GET['cycle'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! self::verify_token( $token ) ) {
			status_header( 403 );
			wp_die(
				esc_html__( 'This report link is invalid or has been reset.', 'sitestaffr' ),
				esc_html__( 'Invalid Link', 'sitestaffr' ),
				array( 'response' => 403 )
			);
		}

		nocache_headers();
		// The report prints no wp_head() or wp_footer(), so no theme or widget reaches it; this stays as a second guard.
		if ( class_exists( 'SiteStaffr_Widget_Auto_Display_Handler' ) ) {
			SiteStaffr_Widget_Auto_Display_Handler::suppress();
		}
		header( 'X-Robots-Tag: noindex, nofollow', true );

		// Shared with the Usage screen: the same cycle, the same numbers and the same charts.
		require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-cycle.php';
		require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-charts.php';
		$tz      = new DateTimeZone( 'America/New_York' );
		$now     = time();
		$stats   = SiteStaffr_Usage_Cycle::get_stats( $cycle_offset );
		$summary = SiteStaffr_Usage_Summary::build( $stats, SiteStaffr_Usage_Cycle::get_stats( $cycle_offset + 1, false ), $tz );
		$window  = $stats['window'];

		$settings = get_option( 'sitestaffr_settings', array() );
		$business = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		$page_url = self::get_page_url();

		$rp = array(
			'business'   => $business,
			// The business's own logo (Brand logo, then site logo, then site icon); none: a serif wordmark.
			'logo_url'   => SiteStaffr_Paper::logo_url(),
			'address'    => SiteStaffr_Dashboard_Print::site_address( home_url( '/' ) ),
			'cycle_name' => $summary['name'],
			/* translators: 1: the month or the cycle, like "October" or "Oct 20 to Nov 19". 2: business name. */
			'heading'    => sprintf( __( '%1$s at %2$s', 'sitestaffr' ), $summary['is_month'] ? wp_date( 'F', $window['start_ts'], $tz ) : $summary['name'], $business ),
			/* translators: 1: business name, 2: the month, like "October 2026". Also the saved PDF's file name. */
			'doc_title'  => sprintf( __( '%1$s, %2$s report', 'sitestaffr' ), $business, $summary['name'] ),
			'period'     => self::period_line( (int) $window['start_ts'], (int) $window['end_ts'], $summary['is_current'], $now, $tz ),
			'prev_url'   => add_query_arg( 'cycle', $cycle_offset + 1, $page_url ),
			'next_url'   => $cycle_offset > 0 ? add_query_arg( 'cycle', $cycle_offset - 1, $page_url ) : '',
			/* translators: 1: today, like "Monday, October 26, 2026". 2: the time, like "9:14 AM". */
			'created'    => sprintf( __( 'Created %1$s at %2$s ET. Days are in Eastern time.', 'sitestaffr' ), wp_date( 'l, F j, Y', $now, $tz ), wp_date( 'g:i A', $now, $tz ) ),
			'summary'    => $summary,
			'stats'      => $stats,
			'sources'    => SiteStaffr_Usage_Cycle::sources( $window['start_dt'], $window['query_end_dt'] ),
			'styles'     => self::register_styles(),
		);
		/* translators: %s: the month, like "October 2026". Printed at the foot of every page. */
		wp_add_inline_style( SiteStaffr_Paper::HANDLE, SiteStaffr_Paper::page_css( SiteStaffr_Paper::foot_line( $business, sprintf( __( 'Usage report, %s', 'sitestaffr' ), $summary['name'] ) ) ) );

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/usage-report-viewer.php';
		exit;
	}

	/** The report's own stylesheets, printed by the template; no theme styles reach it. */
	private static function register_styles() {
		$files = array(
			'sitestaffr-rp-fonts'    => 'admin/css/sitestaffr-fonts.css',
			'sitestaffr-rp-global'   => 'admin/css/sitestaffr-global.css',
			'sitestaffr-rp-charts'   => 'admin/css/sitestaffr-usage-charts.css',
			SiteStaffr_Paper::HANDLE => SiteStaffr_Paper::STYLE,
			'sitestaffr-rp-report'   => 'admin/css/sitestaffr-usage-report.css',
		);
		$deps  = array();
		foreach ( $files as $handle => $path ) {
			$mtime = file_exists( SITESTAFFR_PLUGIN_DIR . $path ) ? filemtime( SITESTAFFR_PLUGIN_DIR . $path ) : 0;
			wp_register_style( $handle, SITESTAFFR_PLUGIN_URL . $path, $deps, SITESTAFFR_VERSION . ( $mtime ? '.' . $mtime : '' ) );
			$deps = array( $handle );
		}
		return array_keys( $files );
	}
}
