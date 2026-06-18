<?php
/**
 * Qualified Leads — server-side flagging, rotatable token, cycle query, CSV export,
 * and the token-authenticated standalone leads page.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.27.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Leads {

	/**
	 * WordPress option holding the rotatable leads-page bearer token.
	 */
	const TOKEN_OPTION = 'sitestaffr_leads_token';

	/**
	 * Determine whether captured contact fields qualify as a lead.
	 *
	 * Bar: name non-empty AND (phone non-empty OR valid email). Identical to the
	 * client-side `sitestaffr_qualified_lead` dataLayer event.
	 *
	 * @param array $contact_fields Function-call contact fields.
	 * @return bool
	 */
	public static function is_qualified( $contact_fields ) {
		if ( ! is_array( $contact_fields ) ) {
			return false;
		}

		$name  = isset( $contact_fields['name'] ) ? trim( (string) $contact_fields['name'] ) : '';
		$phone = isset( $contact_fields['phone'] ) ? trim( (string) $contact_fields['phone'] ) : '';
		$email = isset( $contact_fields['email'] ) ? trim( (string) $contact_fields['email'] ) : '';

		if ( '' === $name ) {
			return false;
		}

		$has_phone = ( '' !== $phone );
		$has_email = ( '' !== $email && (bool) is_email( $email ) );

		return $has_phone || $has_email;
	}

	/**
	 * Flag a completed conversation as a qualified lead when it meets the bar.
	 *
	 * Hooked to `sitestaffr_call_completed`. Excludes onboarding-persona and test
	 * conversations. Stores the authoritative function-call contact fields so the
	 * leads list and CSV never re-parse the AI narrative.
	 *
	 * @param int    $call_id        Saved call record ID.
	 * @param string $status         Final call status (unused; signature parity).
	 * @param array  $contact_fields Function-call contact fields.
	 * @return void
	 */
	public static function maybe_flag_qualified_lead( $call_id, $status = '', $contact_fields = array() ) {
		$call_id = absint( $call_id );
		if ( ! $call_id || ! self::is_qualified( $contact_fields ) ) {
			return;
		}

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';

		// Exclude onboarding (SiteStaffr's own signup flow) and test calls.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT persona, is_test_call FROM %i WHERE id = %d',
				$calls_table,
				$call_id
			)
		);
		if ( ! $row || 'onboarding' === $row->persona || (int) $row->is_test_call === 1 ) {
			return;
		}

		$email = isset( $contact_fields['email'] ) ? strtolower( trim( (string) $contact_fields['email'] ) ) : '';
		if ( '' !== $email && ! is_email( $email ) ) {
			$email = '';
		}
		$phone    = isset( $contact_fields['phone'] ) ? trim( (string) $contact_fields['phone'] ) : '';
		$name     = isset( $contact_fields['name'] ) ? trim( (string) $contact_fields['name'] ) : '';
		$interest = isset( $contact_fields['reason'] ) ? trim( (string) $contact_fields['reason'] ) : '';

		$updated = $wpdb->update(
			$calls_table,
			array(
				'is_qualified_lead' => 1,
				'lead_name'         => sanitize_text_field( $name ),
				'lead_phone'        => substr( sanitize_text_field( $phone ), 0, 64 ),
				'lead_email'        => substr( sanitize_email( $email ), 0, 191 ),
				'lead_interest'     => substr( sanitize_text_field( $interest ), 0, 255 ),
			),
			array( 'id' => $call_id ),
			array( '%d', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Failed to flag qualified lead for call ' . $call_id . ' - ' . $wpdb->last_error );
		}
	}

	/**
	 * Get the leads-page bearer token, generating one on first use.
	 *
	 * @return string 64-char hex token.
	 */
	public static function get_or_create_token() {
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( empty( $token ) ) {
			$token = bin2hex( random_bytes( 32 ) );
			update_option( self::TOKEN_OPTION, $token, false );
		}
		return $token;
	}

	/**
	 * Timing-safe verification of a supplied leads token.
	 *
	 * @param string $token Token from the request.
	 * @return bool
	 */
	public static function verify_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return false;
		}
		$stored = (string) get_option( self::TOKEN_OPTION, '' );
		if ( '' === $stored ) {
			return false;
		}
		return hash_equals( $stored, $token );
	}

	/**
	 * Rotate the leads token, invalidating all previously distributed links.
	 *
	 * @return string The new token.
	 */
	public static function reset_token() {
		$token = bin2hex( random_bytes( 32 ) );
		update_option( self::TOKEN_OPTION, $token, false );
		return $token;
	}

	/**
	 * Build the public leads-page URL.
	 *
	 * @return string
	 */
	public static function get_page_url() {
		return add_query_arg(
			array(
				'sitestaffr_leads' => 1,
				'token'            => self::get_or_create_token(),
			),
			home_url( '/' )
		);
	}

	/**
	 * Build the CSV-download URL.
	 *
	 * @return string
	 */
	public static function get_csv_url() {
		return add_query_arg( array( 'format' => 'csv' ), self::get_page_url() );
	}

	/**
	 * Resolve the current billing-cycle start as a MySQL UTC datetime.
	 *
	 * Falls back to the first day of the current month (UTC) when no Stripe-backed
	 * period start is cached (trial / unregistered sites).
	 *
	 * @return string MySQL datetime, e.g. "2026-06-01 00:00:00".
	 */
	public static function get_current_cycle_start() {
		// 1) Authoritative: Stripe-backed billing period start, when the billing
		//    cache carries it.
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$cache = SiteStaffr_Billing_State::get_cache();
			if ( is_array( $cache ) && ! empty( $cache['subscription_current_period_start'] ) ) {
				$ts = strtotime( (string) $cache['subscription_current_period_start'] );
				if ( false !== $ts ) {
					return gmdate( 'Y-m-d H:i:s', $ts );
				}
			}
		}

		// 2) Derive from the customer's real billing renewal that the Blog Agent
		//    already syncs from middleware (`budget_reset_date` = next renewal).
		//    Current cycle start = renewal minus one month. This is why a site
		//    whose cycle starts on the 26th no longer reads as the 1st.
		if ( class_exists( 'SiteStaffr_Blog_Manager' ) ) {
			$blog = SiteStaffr_Blog_Manager::get_settings();
			if ( is_array( $blog ) && ! empty( $blog['budget_reset_date'] ) ) {
				$reset_ts = strtotime( (string) $blog['budget_reset_date'] );
				if ( false !== $reset_ts ) {
					$start_ts = strtotime( '-1 month', $reset_ts );
					if ( false !== $start_ts ) {
						return gmdate( 'Y-m-d H:i:s', $start_ts );
					}
				}
			}
		}

		// 3) Cold-start fallback: first of the current month (UTC).
		return gmdate( 'Y-m-01 00:00:00' );
	}

	/**
	 * Fetch this billing cycle's qualified leads, newest first.
	 *
	 * @return array Row objects.
	 */
	public static function get_cycle_leads() {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$cycle_start = self::get_current_cycle_start();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, started_at, lead_name, lead_phone, lead_email, lead_interest
				 FROM %i
				 WHERE is_qualified_lead = 1
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				   AND persona != 'onboarding'
				   AND created_at >= %s
				 ORDER BY created_at DESC",
				$calls_table,
				$cycle_start
			)
		);
	}

	/**
	 * Guard a CSV cell against spreadsheet formula injection.
	 *
	 * @param string $value Raw cell value.
	 * @return string
	 */
	public static function csv_safe_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Format a call's date in Eastern Time for display/CSV.
	 *
	 * @param object $lead Lead row with started_at / created_at.
	 * @return string
	 */
	public static function format_lead_date( $lead ) {
		$timestamp = 0;
		if ( ! empty( $lead->started_at ) && (int) $lead->started_at > 0 ) {
			$timestamp = (int) $lead->started_at;
			if ( $timestamp > 9999999999 ) {
				$timestamp = (int) floor( $timestamp / 1000 );
			}
		}
		try {
			if ( $timestamp > 0 ) {
				$date = new DateTime( '@' . $timestamp );
			} elseif ( ! empty( $lead->created_at ) ) {
				$date = new DateTime( $lead->created_at, new DateTimeZone( 'UTC' ) );
			} else {
				return '';
			}
			$date->setTimezone( new DateTimeZone( 'America/New_York' ) );
			return $date->format( 'F j, Y g:i A T' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Build CSV rows (header + one row per lead).
	 *
	 * @param array $leads Lead row objects.
	 * @return array Array of string arrays.
	 */
	public static function build_csv_rows( $leads ) {
		$rows   = array();
		$rows[] = array( 'Date', 'Name', 'Phone', 'Email', 'Interest', 'Transcript URL' );
		foreach ( (array) $leads as $lead ) {
			$transcript_url = class_exists( 'SiteStaffr_Magic_Link' )
				? SiteStaffr_Magic_Link::generate_url( (int) $lead->id )
				: '';
			$rows[] = array(
				self::csv_safe_cell( self::format_lead_date( $lead ) ),
				self::csv_safe_cell( (string) $lead->lead_name ),
				self::csv_safe_cell( (string) $lead->lead_phone ),
				self::csv_safe_cell( (string) $lead->lead_email ),
				self::csv_safe_cell( (string) $lead->lead_interest ),
				self::csv_safe_cell( $transcript_url ),
			);
		}
		return $rows;
	}

	/**
	 * Intercept the public leads-page route, verify the token, and render
	 * either the HTML page or a CSV download. No WordPress login required —
	 * the bearer token serves the anti-tampering role (same model as the
	 * transcript viewer's HMAC link).
	 *
	 * @return void
	 */
	public static function maybe_render_leads_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sitestaffr_leads'] ) || ! isset( $_GET['token'] ) ) {
			return;
		}
		$token  = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! self::verify_token( $token ) ) {
			status_header( 403 );
			wp_die(
				esc_html__( 'This leads link is invalid or has been reset.', 'sitestaffr' ),
				esc_html__( 'Invalid Link', 'sitestaffr' ),
				array( 'response' => 403 )
			);
		}

		$leads = self::get_cycle_leads();

		if ( 'csv' === $format ) {
			self::stream_csv( $leads );
			exit;
		}

		// Standalone HTML page.
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		$settings      = get_option( 'sitestaffr_settings', array() );
		$business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : '';
		$logo_url      = SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png';
		$cycle_start   = self::get_current_cycle_start();
		$csv_url       = self::get_csv_url();

		wp_enqueue_style(
			'sitestaffr-transcript-viewer',
			SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-transcript-viewer.css',
			array(),
			SITESTAFFR_VERSION
		);
		wp_enqueue_style(
			'sitestaffr-leads-viewer',
			SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-leads-viewer.css',
			array( 'sitestaffr-transcript-viewer' ),
			SITESTAFFR_VERSION
		);

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-viewer.php';
		exit;
	}

	/**
	 * Stream the leads CSV as a file download and exit.
	 *
	 * @param array $leads Lead row objects.
	 * @return void
	 */
	public static function stream_csv( $leads ) {
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$host     = $host ? preg_replace( '/[^a-z0-9.-]/i', '', $host ) : 'site';
		$filename = 'sitestaffr-leads-' . $host . '-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// UTF-8 BOM so Excel detects encoding.
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$output = fopen( 'php://output', 'w' );
		foreach ( self::build_csv_rows( $leads ) as $row ) {
			fputcsv( $output, $row );
		}
		fclose( $output );
	}

	/**
	 * WordPress option storing the completed backfill version. Bumping
	 * BACKFILL_VERSION re-runs the backfill once on the next load (e.g. after
	 * fixing the cycle window or the recap parser).
	 */
	const BACKFILL_OPTION = 'sitestaffr_leads_backfill_done';

	/**
	 * Current backfill version. v2 fixes the cycle-start derivation and makes
	 * recap parsing tag-aware (v1 missed both).
	 */
	const BACKFILL_VERSION = 2;

	/**
	 * Best-effort extraction of name/phone/email/reason from a stored AI recap.
	 *
	 * Mirrors the label parsing in the transcript viewer. Only used by the
	 * one-time backfill — forward-looking flagging uses authoritative
	 * function-call fields.
	 *
	 * @param string $summary_html Stored ai_summary HTML.
	 * @return array { name, phone, email, reason }
	 */
	public static function parse_contact_from_summary( $summary_html ) {
		$data = array( 'name' => '', 'phone' => '', 'email' => '', 'reason' => '' );
		if ( empty( $summary_html ) ) {
			return $data;
		}

		// Recaps are stored as HTML — either plain "Label: value" lines or list/
		// table markup, and labels are sometimes wrapped in <strong>. Convert
		// block separators to newlines FIRST (so adjacent <li> items don't run
		// together), then strip tags, so "<li><strong>Name:</strong> Jane</li>"
		// becomes the plain line "Name: Jane" the regexes below can read.
		$text = stripslashes( (string) $summary_html );
		$text = preg_replace( '/<\s*(br|\/li|\/p|\/tr|\/h[1-6])\s*\/?>/i', "\n", $text );
		$text = wp_strip_all_tags( $text );

		if ( preg_match( '/Name:\s*([^\n]+)/i', $text, $m ) ) {
			$data['name'] = trim( $m[1] );
		}
		if ( preg_match( '/Phone:\s*([^\n]+)/i', $text, $m ) ) {
			$data['phone'] = trim( $m[1] );
		}
		if ( preg_match( '/Email:\s*([^\n]+)/i', $text, $m ) ) {
			$data['email'] = trim( $m[1] );
		}
		if ( preg_match( '/Reason(?:\s+for\s+call)?:\s*([^\n]+)/i', $text, $m ) ) {
			$data['reason'] = trim( $m[1] );
		}
		return $data;
	}

	/**
	 * One-time backfill: flag qualified leads among current-cycle conversations
	 * that predate the flag, parsing their stored recaps. Runs at most once.
	 *
	 * @return int Number of conversations newly flagged.
	 */
	public static function backfill_current_cycle() {
		if ( (int) get_option( self::BACKFILL_OPTION, 0 ) >= self::BACKFILL_VERSION ) {
			return 0;
		}
		update_option( self::BACKFILL_OPTION, self::BACKFILL_VERSION, false );

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$cycle_start = self::get_current_cycle_start();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, ai_summary FROM %i
				 WHERE is_qualified_lead = 0
				   AND is_test_call = 0
				   AND deleted_at IS NULL
				   AND persona != 'onboarding'
				   AND created_at >= %s
				   AND ai_summary IS NOT NULL AND ai_summary != ''",
				$calls_table,
				$cycle_start
			)
		);

		$flagged = 0;
		foreach ( (array) $rows as $row ) {
			$fields = self::parse_contact_from_summary( $row->ai_summary );
			if ( ! self::is_qualified( $fields ) ) {
				continue;
			}
			$email = is_email( $fields['email'] ) ? strtolower( $fields['email'] ) : '';
			$wpdb->update(
				$calls_table,
				array(
					'is_qualified_lead' => 1,
					'lead_name'         => substr( sanitize_text_field( $fields['name'] ), 0, 191 ),
					'lead_phone'        => substr( sanitize_text_field( $fields['phone'] ), 0, 64 ),
					'lead_email'        => substr( sanitize_email( $email ), 0, 191 ),
					'lead_interest'     => substr( sanitize_text_field( $fields['reason'] ), 0, 255 ),
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			++$flagged;
		}

		if ( $flagged > 0 ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Leads: Backfilled ' . $flagged . ' qualified lead(s) for the current cycle.' );
		}
		return $flagged;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
