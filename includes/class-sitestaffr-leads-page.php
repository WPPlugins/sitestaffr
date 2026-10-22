<?php
/**
 * The no-login leads page: the people waiting to hear back, one at a time, plus the
 * Qualified leads table (Print and CSV), and the pieces that let an owner install the
 * page as an app (manifest, icon, service worker). Plugin #445, round 5.
 *
 * Auth is the leads token in the link (SiteStaffr_Leads::verify_token), the same model
 * as before: the page is shared through the Settings email recipients list, and there
 * are no per-person accounts (Mario, 2026-10-17).
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.62.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Leads_Page {

	/**
	 * Most conversations one Undo may touch. Mark followed up works the person's ids out on
	 * the server; Undo reverses the list that redirect wrote, and the cap keeps a crafted
	 * request from turning into a bulk write.
	 */
	const MAX_IDS = 200;

	/**
	 * Route every leads-page request. Hooked to `template_redirect`.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public routes; auth is the leads token where data is involved.
		if ( isset( $_GET['sitestaffr_leads_sw'] ) ) {
			self::serve_service_worker();
		}
		if ( isset( $_GET['sitestaffr_leads_icon'] ) ) {
			self::serve_icon( absint( wp_unslash( $_GET['sitestaffr_leads_icon'] ) ) );
		}
		if ( ! isset( $_GET['token'] ) || ( ! isset( $_GET['sitestaffr_leads'] ) && ! isset( $_GET['sitestaffr_leads_manifest'] ) ) ) {
			return;
		}

		self::send_private_headers();

		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		if ( ! SiteStaffr_Leads::verify_token( $token ) ) {
			status_header( 403 );
			wp_die(
				esc_html__( 'This leads link is invalid or has been reset.', 'sitestaffr' ),
				esc_html__( 'Invalid Link', 'sitestaffr' ),
				array( 'response' => 403 )
			);
		}

		if ( isset( $_GET['sitestaffr_leads_manifest'] ) ) {
			self::serve_manifest();
		}

		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		$lead   = isset( $_GET['lead'] ) ? absint( wp_unslash( $_GET['lead'] ) ) : 0;
		$done   = isset( $_GET['done'] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_GET['done'] ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			self::handle_post();
		}

		if ( 'table' === $view || 'csv' === $format ) {
			self::render_table();
		}

		self::render_people( $lead, $done );
	}

	/**
	 * Headers every leads response carries. The token rides in the URL, so nothing may
	 * cache the page or leak its address in a Referer; nothing may frame it either.
	 *
	 * @return void
	 */
	private static function send_private_headers() {
		// The constant + action opt out of WP page-cache plugins (LiteSpeed et al.) by
		// contract, since aggressive host edges have served stale plugin pages despite headers.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'sitestaffr leads viewer' );
		nocache_headers();
		// Before WordPress 6.8, nocache_headers() leaves out no-store for logged-out
		// visitors, so a browser could keep the page or the CSV on disk.
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		header( 'X-Frame-Options: DENY', true );
	}

	/**
	 * Writes from the page, all authorized by the (already verified) token in the URL:
	 * a 64-character secret, not a cookie, so another site cannot forge the request.
	 * Every write goes through SiteStaffr_Leads::set_handled(), which is scoped to the
	 * Waiting rule.
	 *
	 * @return void
	 */
	private static function handle_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Auth is the leads token verified in maybe_render(), not a nonce (no login/session).
		$action = isset( $_POST['sitestaffr_action'] ) ? sanitize_key( wp_unslash( $_POST['sitestaffr_action'] ) ) : '';

		// The Qualified leads table's per-row toggle (JSON, sitestaffr-leads-viewer.js).
		if ( 'toggle_handled' === $action ) {
			$call_id = isset( $_POST['call_id'] ) ? absint( wp_unslash( $_POST['call_id'] ) ) : 0;
			$handled = ! empty( $_POST['handled'] );
			$ok      = $call_id ? SiteStaffr_Leads::set_handled( $call_id, $handled ) : false;
			wp_send_json(
				array(
					'success' => (bool) $ok,
					'call_id' => $call_id,
					'handled' => $handled,
				)
			);
		}

		if ( 'followed_up' !== $action && 'undo_followed_up' !== $action ) {
			return;
		}

		$handled = ( 'followed_up' === $action );
		if ( $handled ) {
			// Which conversations are the person's is worked out here, from the one on
			// screen, rather than trusted from the form: every waiting conversation of
			// theirs, however many.
			$lead   = isset( $_POST['lead'] ) ? absint( wp_unslash( $_POST['lead'] ) ) : 0;
			$people = self::waiting_people();
			$index  = $lead ? self::index_holding( $people, $lead ) : -1;
			$ids    = -1 === $index ? array() : $people[ $index ]['ids'];
		} else {
			$ids = isset( $_POST['ids'] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) : array();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		foreach ( $ids as $id ) {
			SiteStaffr_Leads::set_handled( $id, $handled );
		}

		// Post/redirect/get: a refresh never repeats the write, and the address says what
		// happened, so the banner and its Undo survive a reload.
		$target = SiteStaffr_Leads::get_page_url();
		if ( ! empty( $ids ) ) {
			$target = $handled
				? add_query_arg( 'done', implode( ',', $ids ), $target )
				: add_query_arg( 'lead', $ids[0], $target );
		}
		wp_safe_redirect( $target, 303 );
		exit;
	}

	/**
	 * Conversation ids from a comma-separated list: positive integers, unique, capped.
	 *
	 * @param string $raw Comma-separated ids.
	 * @return int[]
	 */
	public static function parse_ids( $raw ) {
		$ids = array();
		foreach ( explode( ',', (string) $raw ) as $part ) {
			$part = trim( $part );
			$id   = ctype_digit( $part ) ? (int) $part : 0;
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX_IDS ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * The people waiting, newest first, exactly as the Dashboard banner counts them,
	 * each with the newest conversation's details for the page.
	 *
	 * @return array[] group_people() entries plus 'latest' (row object).
	 */
	private static function waiting_people() {
		if ( ! class_exists( 'SiteStaffr_Admin_View_Query_Service' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		}
		$query = new SiteStaffr_Admin_View_Query_Service();
		$rows  = $query->get_waiting_rows();

		$ts = array();
		foreach ( $rows as $row ) {
			$ts[ (int) $row->id ] = (int) $row->ts;
		}

		$people = SiteStaffr_Dashboard_Report::group_people( $rows );
		$latest = array();
		foreach ( $people as $i => $person ) {
			$newest = 0;
			foreach ( $person['ids'] as $id ) {
				if ( 0 === $newest || $ts[ $id ] > $ts[ $newest ] ) {
					$newest = $id;
				}
			}
			$people[ $i ]['latest_id'] = $newest;
			$latest[]                  = $newest;
		}

		$details = self::conversation_details( $latest );
		foreach ( $people as $i => $person ) {
			$people[ $i ]['latest'] = isset( $details[ $person['latest_id'] ] ) ? $details[ $person['latest_id'] ] : null;
		}

		return $people;
	}

	/**
	 * The columns the page shows for some conversations, keyed by id.
	 *
	 * @param int[] $ids         Conversation ids.
	 * @param bool  $with_recap  Also read the recap (only for the person in focus).
	 * @return object[]
	 */
	private static function conversation_details( array $ids, $with_recap = false ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$columns = 'id, started_at, created_at, service_type, lead_name, lead_phone, lead_email, lead_interest, handled_at, salesforce_sync'
			. ( $with_recap ? ', ai_summary' : '' );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $columns is a constant list; ids are placeholder-bound.
				"SELECT {$columns} FROM %i
				 WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')
				   AND (is_test_call = 0 OR is_test_call IS NULL)
				   AND deleted_at IS NULL
				   AND ' . SiteStaffr_Call_Manager::waiting_contact_where_fragment(),
				array_merge( array( $wpdb->prefix . 'phoneease_calls' ), $ids )
			)
		);

		$by_id = array();
		foreach ( (array) $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		return $by_id;
	}

	/**
	 * People followed up in the last seven days, newest first, for the caught-up screen.
	 *
	 * @return array[] group_people() entries plus 'latest' (row object).
	 */
	private static function followed_up_this_week() {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, lead_name, lead_phone, lead_email, lead_interest, is_qualified_lead, handled_at
				 FROM %i
				 WHERE handled_at >= %s
				   AND (is_test_call = 0 OR is_test_call IS NULL)
				   AND deleted_at IS NULL
				   AND ' . SiteStaffr_Call_Manager::waiting_contact_where_fragment() . '
				 ORDER BY handled_at DESC
				 LIMIT 200',
				$wpdb->prefix . 'phoneease_calls',
				gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS )
			)
		);

		$by_id = array();
		foreach ( (array) $rows as $row ) {
			$row->ts                 = (int) strtotime( $row->handled_at . ' UTC' );
			$by_id[ (int) $row->id ] = $row;
		}

		$people = SiteStaffr_Dashboard_Report::group_people( array_values( $by_id ) );
		foreach ( $people as $i => $person ) {
			$newest = 0;
			foreach ( $person['ids'] as $id ) {
				if ( 0 === $newest || $by_id[ $id ]->ts > $by_id[ $newest ]->ts ) {
					$newest = $id;
				}
			}
			$people[ $i ]['latest'] = $by_id[ $newest ];
		}
		return $people;
	}

	/**
	 * Which waiting person to show: the one the `lead` conversation belongs to, else the
	 * newest. Returns -1 when nobody is waiting.
	 *
	 * @param array $people  waiting_people() entries.
	 * @param int   $lead_id Conversation id from the link, 0 for none.
	 * @return int Index into $people.
	 */
	public static function pick_focus( array $people, $lead_id ) {
		if ( empty( $people ) ) {
			return -1;
		}
		foreach ( $people as $i => $person ) {
			if ( $lead_id && in_array( (int) $lead_id, $person['ids'], true ) ) {
				return $i;
			}
		}
		return 0;
	}

	/**
	 * The recap's narrative and its "Suggested follow-up" line, as plain text.
	 *
	 * The detail rows (Name, Phone, a form's fields) are left out: the page already shows
	 * the person's name and contact as buttons.
	 *
	 * @param string $summary_html Stored recap HTML.
	 * @return array{narrative:string,followup:string}
	 */
	public static function recap_parts( $summary_html ) {
		$html = (string) $summary_html;
		if ( method_exists( 'SiteStaffr_AI_Summary_Generator', 'strip_disputed_contact_notice' ) ) {
			$html = SiteStaffr_AI_Summary_Generator::strip_disputed_contact_notice( $html );
		}
		$html = stripslashes( $html );

		$followup = '';
		if ( preg_match( '/<strong>\s*Suggested follow[- ]?up:\s*<\/strong>(.*)$/is', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$followup = trim( wp_strip_all_tags( $m[1][0] ) );
			$html     = substr( $html, 0, $m[0][1] );
		}

		// Drop label/value rows: lists and tables carry contact details, not the story.
		$html = preg_replace( '@<(ul|ol|table)\b[^>]*>.*?</\1>@is', ' ', $html );
		$html = preg_replace( '/<\s*(br|\/p|\/div|hr)\b[^>]*>/i', "\n", $html );

		$lines = array();
		foreach ( explode( "\n", wp_strip_all_tags( $html ) ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
			if ( '' === $line || preg_match( '/^(Name|Phone|Email|Reason(?:\s+for\s+call)?)\s*:/i', $line ) ) {
				continue;
			}
			// A plain-text recap carries the follow-up as its own labeled line.
			if ( '' === $followup && preg_match( '/^Suggested follow[- ]?up:\s*(.+)$/i', $line, $fm ) ) {
				$followup = $fm[1];
				continue;
			}
			$lines[] = $line;
		}

		return array(
			'narrative' => implode( ' ', $lines ),
			'followup'  => $followup,
		);
	}

	/**
	 * Initials for the round avatar: first letters of the first and last word.
	 *
	 * @param string $name Person's name.
	 * @return string
	 */
	public static function initials( $name ) {
		$words = preg_split( '/\s+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $words ) ) {
			return '?';
		}
		$first = function_exists( 'mb_substr' ) ? mb_substr( $words[0], 0, 1 ) : substr( $words[0], 0, 1 );
		$last  = count( $words ) > 1
			? ( function_exists( 'mb_substr' ) ? mb_substr( end( $words ), 0, 1 ) : substr( end( $words ), 0, 1 ) )
			: '';
		$text  = $first . $last;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text ) : strtoupper( $text );
	}

	/**
	 * "Today 12:40 PM", "Yesterday 7:05 PM", "Wednesday 3:20 PM" or "Oct 3, 9:15 AM", in
	 * Eastern Time like the Waiting tab.
	 *
	 * @param int $ts  UTC epoch.
	 * @param int $now UTC epoch for "now" (tests pass a fixed one).
	 * @return string
	 */
	public static function format_when( $ts, $now = 0 ) {
		$tz   = new DateTimeZone( 'America/New_York' );
		$then = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		$now  = ( new DateTimeImmutable( '@' . ( $now ? (int) $now : time() ) ) )->setTimezone( $tz );
		$day  = $then->format( 'Y-m-d' );

		if ( $now->format( 'Y-m-d' ) === $day ) {
			/* translators: %s: time of day, e.g. 2:12 PM. */
			return sprintf( __( 'Today %s', 'sitestaffr' ), $then->format( 'g:i A' ) );
		}
		if ( $now->modify( '-1 day' )->format( 'Y-m-d' ) === $day ) {
			/* translators: %s: time of day, e.g. 2:12 PM. */
			return sprintf( __( 'Yesterday %s', 'sitestaffr' ), $then->format( 'g:i A' ) );
		}
		if ( $now->getTimestamp() - $then->getTimestamp() < 6 * DAY_IN_SECONDS ) {
			return $then->format( 'l g:i A' );
		}
		return $then->format( 'M j, g:i A' );
	}

	/**
	 * The same moment inside a sentence: "today at 3:40 PM", "on Wednesday at 3:20 PM".
	 *
	 * @param int $ts  UTC epoch.
	 * @param int $now UTC epoch for "now".
	 * @return string
	 */
	public static function when_phrase( $ts, $now = 0 ) {
		$tz   = new DateTimeZone( 'America/New_York' );
		$then = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		$now  = ( new DateTimeImmutable( '@' . ( $now ? (int) $now : time() ) ) )->setTimezone( $tz );
		$day  = $then->format( 'Y-m-d' );
		$time = $then->format( 'g:i A' );

		if ( $now->format( 'Y-m-d' ) === $day ) {
			/* translators: %s: time of day. */
			return sprintf( __( 'today at %s', 'sitestaffr' ), $time );
		}
		if ( $now->modify( '-1 day' )->format( 'Y-m-d' ) === $day ) {
			/* translators: %s: time of day. */
			return sprintf( __( 'yesterday at %s', 'sitestaffr' ), $time );
		}
		$date = $now->getTimestamp() - $then->getTimestamp() < 6 * DAY_IN_SECONDS ? $then->format( 'l' ) : $then->format( 'M j' );
		/* translators: 1: weekday or date, 2: time of day. */
		return sprintf( __( 'on %1$s at %2$s', 'sitestaffr' ), $date, $time );
	}

	/**
	 * Short age for the "Also waiting" rows: "12 min", "3 h", "2 days".
	 *
	 * @param int $ts  UTC epoch.
	 * @param int $now UTC epoch for "now".
	 * @return string
	 */
	public static function format_age( $ts, $now = 0 ) {
		$age = max( 0, ( $now ? (int) $now : time() ) - (int) $ts );
		if ( $age < HOUR_IN_SECONDS ) {
			/* translators: %d: minutes. */
			return sprintf( __( '%d min', 'sitestaffr' ), max( 1, (int) floor( $age / MINUTE_IN_SECONDS ) ) );
		}
		if ( $age < DAY_IN_SECONDS ) {
			/* translators: %d: hours. */
			return sprintf( __( '%d h', 'sitestaffr' ), (int) floor( $age / HOUR_IN_SECONDS ) );
		}
		$days = (int) floor( $age / DAY_IN_SECONDS );
		/* translators: %d: days. */
		return sprintf( _n( '%d day', '%d days', $days, 'sitestaffr' ), $days );
	}

	/**
	 * Render the people page: one person at a time, or You're all caught up.
	 *
	 * @param int   $lead_id  Conversation the link was about (the lead email's person).
	 * @param int[] $done_ids Conversations just marked followed up (for the Undo banner).
	 * @return void
	 */
	private static function render_people( $lead_id, array $done_ids ) {
		$people = self::waiting_people();
		$banner = null;

		// Just marked followed up here, or opened an email about someone already handled.
		$about_ids = ! empty( $done_ids ) ? $done_ids : ( $lead_id ? array( $lead_id ) : array() );
		if ( ! empty( $about_ids ) && -1 === self::index_holding( $people, $about_ids[0] ) ) {
			$rows = self::conversation_details( array( $about_ids[0] ) );
			$row  = isset( $rows[ $about_ids[0] ] ) ? $rows[ $about_ids[0] ] : null;
			if ( $row && SiteStaffr_Leads::is_handled( $row ) ) {
				$banner = array(
					'name'    => '' !== trim( (string) $row->lead_name ) ? trim( (string) $row->lead_name ) : __( 'This visitor', 'sitestaffr' ),
					'already' => empty( $done_ids ),
					'when'    => self::when_phrase( (int) strtotime( $row->handled_at . ' UTC' ) ),
					'ids'     => ! empty( $done_ids ) ? $done_ids : array( (int) $row->id ),
				);
			}
		}

		$focus_index = self::pick_focus( $people, empty( $done_ids ) ? $lead_id : 0 );
		$focus       = -1 === $focus_index ? null : $people[ $focus_index ];
		$recap       = array(
			'narrative' => '',
			'followup'  => '',
		);
		if ( $focus ) {
			$with_recap = self::conversation_details( array( $focus['latest_id'] ), true );
			if ( isset( $with_recap[ $focus['latest_id'] ] ) ) {
				$focus['latest'] = $with_recap[ $focus['latest_id'] ];
				$recap           = self::recap_parts( (string) $focus['latest']->ai_summary );
			}
			if ( '' === $recap['narrative'] && $focus['latest'] ) {
				$recap['narrative'] = (string) $focus['latest']->lead_interest;
			}
		}

		$others = array();
		foreach ( $people as $i => $person ) {
			if ( $i !== $focus_index ) {
				$others[] = $person;
			}
		}
		$followed = $focus ? array() : self::followed_up_this_week();

		$settings      = get_option( 'sitestaffr_settings', array() );
		$business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		$page_url      = SiteStaffr_Leads::get_page_url();
		$table_url     = add_query_arg( 'view', 'table', $page_url );
		$wp_url        = admin_url( 'admin.php?page=sitestaffr&view=all' );
		$app           = self::app_urls();
		$now           = time();

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-page.php';
		exit;
	}

	/**
	 * Index of the person holding a conversation id, -1 when none.
	 *
	 * @param array $people  waiting_people() entries.
	 * @param int   $call_id Conversation id.
	 * @return int
	 */
	private static function index_holding( array $people, $call_id ) {
		foreach ( $people as $i => $person ) {
			if ( in_array( (int) $call_id, $person['ids'], true ) ) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * Render the Qualified leads table (or its CSV) for a billing cycle, as before.
	 *
	 * @return void
	 */
	private static function render_table() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$format       = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		$want_diag    = isset( $_GET['diag'] );
		$cycle_offset = isset( $_GET['cycle'] ) ? max( 0, (int) wp_unslash( $_GET['cycle'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Completed (past) cycles are cached; the current cycle is always live.
		$window = SiteStaffr_Leads::get_cycle_window( $cycle_offset );
		$leads  = SiteStaffr_Leads::get_cycle_leads_cached( $window, $cycle_offset );

		if ( 'csv' === $format ) {
			self::stream_csv( $leads, $window['label'] );
			exit;
		}

		$settings      = get_option( 'sitestaffr_settings', array() );
		$business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : '';
		$logo_url      = SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png';
		$leads_diag    = $want_diag ? SiteStaffr_Leads::scan_counts() : null;

		// Cycle navigation: older cycle exists if any lead predates this window;
		// newer cycle exists whenever we're viewing a past cycle.
		$people_url     = SiteStaffr_Leads::get_page_url();
		$page_url       = add_query_arg( 'view', 'table', $people_url );
		$earliest_ts    = SiteStaffr_Leads::get_earliest_lead_ts();
		$has_older      = ( $earliest_ts > 0 && $earliest_ts < $window['start_ts'] );
		$has_newer      = ( $cycle_offset > 0 );
		$cycle_label    = $window['label'];
		$prev_cycle_url = $has_older ? add_query_arg( 'cycle', $cycle_offset + 1, $page_url ) : '';
		$next_cycle_url = $has_newer ? add_query_arg( 'cycle', $cycle_offset - 1, $page_url ) : '';
		$csv_url        = add_query_arg(
			array(
				'cycle'  => $cycle_offset,
				'format' => 'csv',
			),
			$page_url
		);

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
		wp_enqueue_script(
			'sitestaffr-leads-viewer',
			SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-leads-viewer.js',
			array(),
			SITESTAFFR_VERSION,
			true
		);

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-viewer.php';
		exit;
	}

	/**
	 * Stream the leads CSV as a file download.
	 *
	 * @param array  $leads       Lead row objects.
	 * @param string $cycle_label Optional billing-cycle label for the filename.
	 * @return void
	 */
	public static function stream_csv( $leads, $cycle_label = '' ) {
		$host       = wp_parse_url( home_url(), PHP_URL_HOST );
		$host       = $host ? preg_replace( '/[^a-z0-9.-]/i', '', $host ) : 'site';
		$cycle_slug = '' !== $cycle_label ? '-' . sanitize_title( $cycle_label ) : '';
		$filename   = 'sitestaffr-leads-' . $host . $cycle_slug . '-' . gmdate( 'Y-m-d' ) . '.csv';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// UTF-8 BOM so Excel detects encoding.
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$output = fopen( 'php://output', 'w' );
		foreach ( SiteStaffr_Leads::build_csv_rows( $leads ) as $row ) {
			fputcsv( $output, $row );
		}
		fclose( $output );
	}

	/**
	 * Addresses of the install pieces. The service worker's scope is the leads page's own
	 * address prefix (`/?sitestaffr_leads=1`), so it controls only leads pages and never
	 * replaces a worker another plugin registered for the whole site.
	 *
	 * @return array{manifest:string,sw:string,scope:string,icon:string}
	 */
	public static function app_urls() {
		$home = home_url( '/' );
		return array(
			'manifest' => add_query_arg(
				array(
					'sitestaffr_leads_manifest' => 1,
					'token'                     => SiteStaffr_Leads::get_or_create_token(),
				),
				$home
			),
			'sw'       => add_query_arg( 'sitestaffr_leads_sw', 1, $home ),
			'scope'    => add_query_arg( 'sitestaffr_leads', 1, $home ),
			'icon'     => add_query_arg( 'sitestaffr_leads_icon', 180, $home ),
		);
	}

	/**
	 * The web app manifest (token-gated, because its start_url is the leads page).
	 *
	 * @return void
	 */
	private static function serve_manifest() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$business = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		/* translators: %s: business name. */
		$name = sprintf( __( '%s leads', 'sitestaffr' ), wp_strip_all_tags( (string) $business ) );
		$home = home_url( '/' );

		$icons = array();
		foreach ( array( 192, 512 ) as $size ) {
			$icons[] = array(
				'src'     => add_query_arg( 'sitestaffr_leads_icon', $size, $home ),
				'sizes'   => $size . 'x' . $size,
				'type'    => 'image/png',
				'purpose' => 'any',
			);
		}

		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode(
			array(
				// A stable id, so rotating the token updates the installed app rather than
				// making it a second one.
				'id'               => add_query_arg( 'sitestaffr_leads', 1, wp_make_link_relative( $home ) ),
				'name'             => $name,
				'short_name'       => $name,
				'start_url'        => SiteStaffr_Leads::get_page_url(),
				'scope'            => wp_make_link_relative( $home ),
				'display'          => 'standalone',
				// --sitestaffr-bg and --sitestaffr-teal-dark.
				'background_color' => '#FDFBF7',
				'theme_color'      => '#00838F',
				'icons'            => $icons,
			),
			JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/**
	 * The app icon: the business's square icon (Settings → Brand, else the site icon),
	 * center-cropped to size, else the bundled SiteStaffr mark. Public, like any site icon.
	 *
	 * @param int $size 180, 192 or 512.
	 * @return void
	 */
	private static function serve_icon( $size ) {
		$size = in_array( $size, array( 180, 192, 512 ), true ) ? $size : 192;

		header( 'Cache-Control: public, max-age=86400' );
		header( 'X-Robots-Tag: noindex', true );

		$path = self::brand_icon_file( $size );
		if ( '' === $path ) {
			$path = SITESTAFFR_PLUGIN_DIR . 'assets/images/leads-app-icon-' . ( 180 === $size ? 192 : $size ) . '.png';
		}

		header( 'Content-Type: image/png' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- a PNG this class wrote or bundled.
		exit;
	}

	/**
	 * The Brand icon cropped to a square PNG, written once per icon, file version and size
	 * under uploads and reused after that, so this public endpoint never resizes an image
	 * per request. '' when there is no icon or it cannot be resized.
	 *
	 * @param int $size Pixel size.
	 * @return string Absolute path, or ''.
	 */
	private static function brand_icon_file( $size ) {
		$icon_id = class_exists( 'SiteStaffr_Brand' ) ? SiteStaffr_Brand::icon_id() : 0;
		$source  = $icon_id ? get_attached_file( $icon_id ) : '';
		if ( ! $source || ! file_exists( $source ) ) {
			return '';
		}

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$dir  = trailingslashit( $uploads['basedir'] ) . 'sitestaffr';
		$path = $dir . '/leads-icon-' . (int) $icon_id . '-' . (int) filemtime( $source ) . '-' . (int) $size . '.png';
		if ( file_exists( $path ) ) {
			return $path;
		}

		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) || is_wp_error( $editor->resize( $size, $size, true ) ) || ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$saved = $editor->save( $path, 'image/png' );
		return ( ! is_wp_error( $saved ) && file_exists( $path ) ) ? $path : '';
	}

	/**
	 * The service worker script. Static and secret-free; it caches nothing.
	 *
	 * @return void
	 */
	private static function serve_service_worker() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'X-Robots-Tag: noindex', true );
		readfile( SITESTAFFR_PLUGIN_DIR . 'assets/js/sitestaffr-leads-sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- bundled static asset.
		exit;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
