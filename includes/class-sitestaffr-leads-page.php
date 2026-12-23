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
 * @package SiteStaffr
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
	 * The color a brand starts at (SiteStaffr_Brand::DEFAULT_COLOR, SiteStaffr's own teal). A
	 * site still on it has no brand of its own, so the app keeps SiteStaffr's look (#580).
	 */
	const DEFAULT_BRAND = '#1fb6cc';

	/** The SiteStaffr teal the app wears without a brand: --sitestaffr-teal-dark. */
	const SITESTAFFR_THEME = '#00838F';

	/**
	 * The SiteStaffr App's tabs, in the order the tab bar shows them (plugin #654). Leads holds
	 * Waiting, Everyone and All conversations (plugin #655); the week opens from Home. SiteStaffr_App::TABS also names `emails`, the
	 * Emails screen under the Agent tab (plugin #658), which route_tab() opens but the tab bar does not show.
	 */
	const TABS = array( 'home', 'leads', 'agent', 'account' );

	/** Every money button opens the account page on sitestaffr.com, which signs in with its own code. */
	const MANAGE_URL = 'https://sitestaffr.com/manage/';

	/** Route every leads-page request. Hooked to `template_redirect`. */
	public static function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public routes; auth is the leads token where data is involved.
		if ( isset( $_GET['sitestaffr_leads_sw'] ) ) {
			self::serve_service_worker();
		}
		if ( isset( $_GET['sitestaffr_leads_icon'] ) ) {
			self::serve_icon( absint( wp_unslash( $_GET['sitestaffr_leads_icon'] ) ) );
		}
		// `sitestaffr_app` is the SiteStaffr App's own name for the same page (plugin #653).
		$is_app = isset( $_GET['sitestaffr_app'] );
		if ( $is_app && ! isset( $_GET['token'] ) ) {
			// The tokenless address in owner email footers: one page for everyone.
			SiteStaffr_App::handle_entry();
		}
		if ( ! isset( $_GET['token'] ) || ( ! isset( $_GET['sitestaffr_leads'] ) && ! $is_app && ! isset( $_GET['sitestaffr_leads_manifest'] ) ) ) {
			return;
		}

		self::send_private_headers();

		// Before verify_token() and before any pass check on this path (plugin #723).
		SiteStaffr_App::pin_request();
		$token = is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		if ( ! SiteStaffr_Leads::verify_token( $token ) ) {
			if ( isset( $_GET['sitestaffr_leads_manifest'] ) ) {
				status_header( 403 );
				wp_die(
					esc_html__( 'This leads link is invalid or has been reset.', 'sitestaffr' ),
					esc_html__( 'Invalid Link', 'sitestaffr' ),
					array( 'response' => 403 )
				);
			}
			// An old link after Reset (plugin #588): "This link was reset", never the App.
			SiteStaffr_App::render_old_link();
		}

		if ( isset( $_GET['sitestaffr_leads_manifest'] ) ) {
			self::serve_manifest();
		}

		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		$lead   = isset( $_GET['lead'] ) ? absint( wp_unslash( $_GET['lead'] ) ) : 0;
		$done   = isset( $_GET['done'] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_GET['done'] ) ) ) : array();
		$tab    = self::route_tab( wp_unslash( $_GET ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Every POST is an App action (SiteStaffr_App_Access::ACTIONS); every GET is the locked page
		// unless its `v` proof matches this browser's pass (SiteStaffr_App::gate_get()).
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- SiteStaffr_App::decide() checks every action.
			$action = isset( $_POST['app_action'] ) && is_string( $_POST['app_action'] ) ? $_POST['app_action'] : ( isset( $_POST['sitestaffr_action'] ) && is_string( $_POST['sitestaffr_action'] ) ? $_POST['sitestaffr_action'] : '' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			SiteStaffr_App::dispatch( sanitize_key( wp_unslash( $action ) ) );
		}
		SiteStaffr_App::gate_get();

		// Everything below runs only with the pass: gate_get() rendered the locked page otherwise.
		if ( 'home' === $tab ) {
			self::render_home();
		}

		if ( 'account' === $tab ) {
			self::render_account( $view );
		}

		if ( 'agent' === $tab ) {
			SiteStaffr_App_Agent::render( $view );
		}

		if ( 'emails' === $tab ) {
			self::render_emails( $view );
		}

		// The Leads tab: Waiting, Everyone, All conversations; the week (opened from Home), and the
		// Qualified leads table that old links still open.
		if ( 'everyone' === $view ) {
			self::render_everyone();
		}

		if ( 'all' === $view ) {
			self::render_all_conversations( $lead );
		}

		if ( 'week' === $view || 'last-week' === $view ) {
			self::render_week( 'last-week' === $view ? 1 : 0 );
		}

		if ( 'table' === $view || 'csv' === $format ) {
			self::render_table();
		}

		self::render_people( $lead, $done );
	}

	/**
	 * Headers every leads response carries. The token rides in the URL, so nothing may
	 * cache the page or leak its address in a Referer; nothing may frame it either.
	 */
	public static function send_private_headers() {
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
	 * The page's own writes: Mark followed up, Undo, and the Qualified leads row toggle. Run by
	 * SiteStaffr_App::dispatch() only after it decided `ok` (a pass or an admin, with app_csrf,
	 * and the signer check). Every write goes through SiteStaffr_Leads::set_handled(), which is
	 * scoped to the Waiting rule.
	 *
	 * @param string $action followed_up, undo_followed_up or toggle_handled.
	 */
	public static function handle_read_action( $action ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- SiteStaffr_App::decide() checked app_csrf.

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
			exit;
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
		$target = add_query_arg( 'tab', 'leads', SiteStaffr_App::page_url() );
		if ( ! empty( $ids ) ) {
			$target = $handled
				? add_query_arg( 'done', implode( ',', $ids ), $target )
				: add_query_arg( 'lead', $ids[0], $target );
		}
		wp_safe_redirect( $target, 303 );
		exit;
	}

	/** Conversation ids from a comma-separated list: positive integers, unique, capped. */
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
	 * The people waiting, newest first, exactly as the Dashboard banner counts them: group_people()
	 * entries plus 'latest', the newest conversation's row.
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

	/** The columns the page shows for some conversations, keyed by id. The recap is only read for the person in focus. */
	private static function conversation_details( array $ids, $with_recap = false ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$columns = 'id, started_at, created_at, service_type, lead_name, lead_phone, lead_email, lead_interest, handled_at, salesforce_sync, form_submission, declined_fields'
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

	/** People followed up in the last seven days, newest first, for the caught-up screen (same shape as waiting_people()). */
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
	 */
	public static function recap_parts( $summary_html, $service_type = '' ) {
		$html = (string) $summary_html;
		if ( method_exists( 'SiteStaffr_AI_Summary_Generator', 'strip_disputed_contact_notice' ) ) {
			$html = SiteStaffr_AI_Summary_Generator::strip_disputed_contact_notice( $html );
		}
		$html = SiteStaffr_Call_Manager::unslash_recap( $html, $service_type );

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
	 * The answers of a form lead, for the recap on the shared conversation page and in the app
	 * (#466). recap_parts() drops the recap's list of label/value rows, which is right for a
	 * chat (the contact is shown as buttons) but would hide every answer of a form, so the
	 * answers come from the stored submission instead. Blank answers are left out.
	 *
	 * @param object|null $call A calls row with service_type and form_submission.
	 * @return array<int,array{label:string,value:string}> Raw text; escape on output.
	 */
	public static function form_answers( $call ) {
		if ( ! is_object( $call ) || ! isset( $call->service_type ) || ! SiteStaffr_Call_Manager::is_form( (string) $call->service_type ) ) {
			return array();
		}
		$out = array();
		foreach ( SiteStaffr_Form_Submissions::answers( $call ) as $answer ) {
			if ( '' === trim( $answer['value'] ) ) {
				continue;
			}
			$out[] = array(
				'label' => $answer['label'],
				'value' => $answer['value'],
			);
		}
		return $out;
	}

	/**
	 * The app's colors from the brand's primary color (plugin #580): `brand` for buttons and
	 * links, darkened until white text on it passes 4.5:1; `ink` for headings, until 7:1;
	 * `tint` for soft backgrounds. null when the site has no brand of its own, and the
	 * stylesheet's SiteStaffr teal applies.
	 *
	 * @param string $primary Brand primary color.
	 * @return array{brand:string,ink:string,tint:string}|null Six-digit lowercase hex values.
	 */
	public static function brand_palette( $primary ) {
		$hex = strtolower( trim( (string) $primary ) );
		if ( ! preg_match( '/^#[0-9a-f]{6}$/', $hex ) || self::DEFAULT_BRAND === $hex ) {
			return null;
		}

		$brand = $hex;
		for ( $i = 0; $i < 60 && self::contrast_on_white( $brand ) < 4.5; $i++ ) {
			$brand = self::darken( $brand, 0.05 );
		}
		$ink = $brand;
		for ( $i = 0; $i < 60 && self::contrast_on_white( $ink ) < 7; $i++ ) {
			$ink = self::darken( $ink, 0.05 );
		}

		return array(
			'brand' => $brand,
			'ink'   => $ink,
			'tint'  => self::mix_white( $brand, 0.08 ),
		);
	}

	/**
	 * WCAG contrast of a color against white, on the exact sRGB curve.
	 *
	 * @param string $hex Six-digit hex color.
	 * @return float
	 */
	public static function contrast_on_white( $hex ) {
		$lum = 0;
		foreach ( array( 1 => 0.2126, 3 => 0.7152, 5 => 0.0722 ) as $at => $weight ) {
			$v    = hexdec( substr( (string) $hex, $at, 2 ) ) / 255;
			$lum += $weight * ( $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
		}
		return 1.05 / ( $lum + 0.05 );
	}

	/** Each channel scaled toward black: the arithmetic of SiteStaffr_Brand::darken_hex(). */
	private static function darken( $hex, $amount ) {
		$out = '#';
		foreach ( array( 1, 3, 5 ) as $at ) {
			$out .= sprintf( '%02x', (int) round( hexdec( substr( $hex, $at, 2 ) ) * ( 1 - $amount ) ) );
		}
		return $out;
	}

	/** $weight of the color over white. */
	private static function mix_white( $hex, $weight ) {
		$out = '#';
		foreach ( array( 1, 3, 5 ) as $at ) {
			$out .= sprintf( '%02x', (int) round( 255 - ( 255 - hexdec( substr( $hex, $at, 2 ) ) ) * $weight ) );
		}
		return $out;
	}

	/** Past this many characters a business name is set a step smaller (it may wrap to two lines). */
	const HEADER_LONG_NAME = 26;

	/**
	 * What the App header shows (header round 1, 2026-11-09: numbers 1, 2 and 5). Decided from
	 * site settings only, never from the visitor, so the locked page stays the same bytes.
	 *
	 * - A wide logo (2:1 or wider) shows alone; so does any logo the owner set to "Logo".
	 * - Otherwise a 44px tile beside the name: a square or tall logo, else the icon (Settings →
	 *   Brand, else the WordPress site icon), else the business's initials in its own color.
	 *   SiteStaffr's icon never stands beside the business's name.
	 *
	 * @param string $name Business name.
	 * @return array{mode:string,logo:string,alone:bool,tile:string,src:string,full:bool,initials:string,name:string,long:bool}
	 */
	public static function header_layout( $name ) {
		$name = (string) $name;
		$head = array(
			'mode'     => 'mark',
			'logo'     => '',
			'alone'    => false,
			'tile'     => 'initials',
			'src'      => '',
			'full'     => false,
			'initials' => self::header_initials( $name ),
			'name'     => $name,
			'long'     => ( function_exists( 'mb_strlen' ) ? mb_strlen( $name ) : strlen( $name ) ) > self::HEADER_LONG_NAME,
		);
		if ( ! class_exists( 'SiteStaffr_Brand' ) ) {
			return $head;
		}

		$logo   = SiteStaffr_Brand::app_logo();
		$choice = SiteStaffr_Brand::app_header_choice();
		$wide   = null !== $logo && SiteStaffr_Brand::is_wide( $logo['width'], $logo['height'] );
		if ( null !== $logo && 'logo' === $choice ) {
			$head['mode']  = 'logo';
			$head['logo']  = $logo['url'];
			$head['alone'] = ! $wide;
			return $head;
		}

		if ( null !== $logo && ! $wide ) {
			$head['tile'] = 'image';
			$head['src']  = $logo['url'];
			return $head;
		}

		$icon_id = SiteStaffr_Brand::icon_id();
		$icon    = $icon_id ? (string) wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '';
		if ( '' !== $icon ) {
			$head['tile'] = 'image';
			$head['src']  = $icon;
			$head['full'] = self::icon_fills_tile( $icon_id );
		}
		return $head;
	}

	/** The header tile's initials: first letters of the first and last words that start with a letter or digit. */
	private static function header_initials( $name ) {
		$words = array_values(
			array_filter(
				preg_split( '/\s+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY ),
				static function ( $word ) {
					return 1 === preg_match( '/^[\p{L}\p{N}]/u', $word );
				}
			)
		);
		return empty( $words ) ? '' : self::initials( implode( ' ', $words ) );
	}

	/**
	 * Whether an icon is a filled square (an opaque top-left pixel), so it fills its tile edge to
	 * edge with no border. Read once per image with GD and remembered on the attachment.
	 *
	 * @param int $attachment_id Icon attachment.
	 * @return bool
	 */
	private static function icon_fills_tile( $attachment_id ) {
		$known = get_post_meta( $attachment_id, '_sitestaffr_fills_tile', true );
		if ( '' !== $known ) {
			return '1' === $known;
		}
		$full = false;
		$file = (string) get_attached_file( $attachment_id );
		if ( '' !== $file && function_exists( 'imagecreatefromstring' ) && is_readable( $file ) && filesize( $file ) <= 5 * MB_IN_BYTES ) {
			$img = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local upload; GD warns on formats it cannot read.
			if ( $img ) {
				$px   = imagecolorsforindex( $img, imagecolorat( $img, 0, 0 ) );
				$full = 0 === (int) $px['alpha'];
				imagedestroy( $img );
			}
		}
		update_post_meta( $attachment_id, '_sitestaffr_fills_tile', $full ? '1' : '0' );
		return $full;
	}

	/** Header keys a locked page may say: an allowlist, so a new status never shows by default. */
	const LOCKED_PAUSED = array( 'paused_payment', 'paused_trial', 'paused_ended', 'free_used_up' );

	/**
	 * What the locked page shows (second security review, finding 10): whether the agent is
	 * answering, and the last seven days' counts. Built from its own allowlist, never from the
	 * tabs' data: no name, phone, email, conversation, question or post title, and not the
	 * billing reason, which a forwarded link would otherwise reveal.
	 *
	 * @return array{label:string,tone:string,detail:string,since:int,conversations:int,leads:int,closed:int|null}
	 */
	public static function locked_data() {
		// Anyone with the link can load this page, so the seven-day scan is done once per five minutes.
		$cached = get_transient( 'sitestaffr_app_locked_data' );
		if ( is_array( $cached ) && isset( $cached['label'], $cached['since'] ) ) {
			return $cached;
		}
		require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		$signals = SiteStaffr_Header_Status::signals();
		$state   = SiteStaffr_Header_Status::resolve( $signals );
		$now     = time();
		$since   = $now - 7 * DAY_IN_SECONDS;
		$hours   = SiteStaffr_Weekly_Summary::closed_checker();
		$query   = new SiteStaffr_Admin_View_Query_Service();
		$totals  = SiteStaffr_Weekly_Summary::picture(
			function ( $visit ) use ( $query, $since, $now ) {
				$query->each_report_chunk( $since, $now, $visit );
			},
			wp_timezone(),
			$hours['fn']
		);
		$locked = self::locked_from( $state, isset( $signals['mode'] ) ? (string) $signals['mode'] : 'both', $totals, $hours['configured'], $since );
		set_transient( 'sitestaffr_app_locked_data', $locked, 5 * MINUTE_IN_SECONDS );
		return $locked;
	}

	/**
	 * locked_data() from its inputs: keeps fixed words and whole numbers only.
	 *
	 * @param array  $state      SiteStaffr_Header_Status::resolve() output.
	 * @param string $mode       Widget mode: both, text or voice.
	 * @param array  $totals     SiteStaffr_Weekly_Summary::picture() output.
	 * @param bool   $configured Opening hours are set, so "while closed" means something.
	 * @param int    $since      Start of the seven days.
	 * @return array
	 */
	public static function locked_from( array $state, $mode, array $totals, $configured, $since ) {
		$key = isset( $state['key'] ) ? (string) $state['key'] : '';
		if ( in_array( $key, self::LOCKED_PAUSED, true ) ) {
			$label = __( 'Paused', 'sitestaffr' );
			$tone  = 'warn';
		} elseif ( 'not_on_site' === $key ) {
			$label = __( 'Not on your site', 'sitestaffr' );
			$tone  = 'warn';
		} else {
			$label = __( 'Answering visitors', 'sitestaffr' );
			$tone  = 'ok';
		}
		$detail = '';
		if ( in_array( $key, array( 'answering', 'answering_trial' ), true ) ) {
			$detail = 'text' === $mode ? __( 'Text chat', 'sitestaffr' ) : ( 'voice' === $mode ? __( 'Voice chat', 'sitestaffr' ) : __( 'Text and voice', 'sitestaffr' ) );
		}
		return array(
			'label'         => $label,
			'tone'          => $tone,
			'detail'        => $detail,
			'since'         => (int) $since,
			'conversations' => isset( $totals['conversations'] ) ? max( 0, (int) $totals['conversations'] ) : 0,
			'leads'         => isset( $totals['leads'] ) ? max( 0, (int) $totals['leads'] ) : 0,
			'closed'        => $configured && isset( $totals['closed'] ) ? max( 0, (int) $totals['closed'] ) : null,
		);
	}

	/**
	 * What the App's locked, code and entry screens need for their head and header: the business,
	 * its brand, and the install pieces where the link is in the address.
	 *
	 * @return array
	 */
	public static function locked_chrome() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$business = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		$palette  = self::site_palette();
		return array(
			'business_name' => (string) $business,
			'palette'       => $palette,
			'theme'         => $palette ? $palette['brand'] : self::SITESTAFFR_THEME,
			'head'          => self::header_layout( $business ),
			// Null on an old or wrong link's page: it must never print the link (second review, high).
			'app'           => self::app_urls(),
		);
	}

	/** The brand palette for this site, null without a brand. */
	private static function site_palette() {
		return class_exists( 'SiteStaffr_Brand' ) ? self::brand_palette( SiteStaffr_Brand::primary() ) : null;
	}

	/** Initials for the round avatar: first letters of the first and last word. */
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
	 * Eastern Time like the Waiting tab. Tests pass a fixed $now.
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

	/** The same moment inside a sentence: "today at 3:40 PM", "on Wednesday at 3:20 PM". */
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

	/** Short age for the "Also waiting" rows: "12 min", "3 h", "2 days". */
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
	 * Render the people page: one person at a time, or You're all caught up. $lead_id is the
	 * conversation the link was about; $done_ids were just marked followed up (the Undo banner).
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
				$recap           = self::recap_parts( (string) $focus['latest']->ai_summary, (string) $focus['latest']->service_type );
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

		$chrome   = self::app_chrome( 'waiting', count( $people ) );
		$page_url = $chrome['page_url'];
		$now      = time();

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-page.php';
		exit;
	}

	/**
	 * Render the Everyone tab (plugin #580), or its CSV: everyone who left a phone or email,
	 * with the address's filter and search.
	 */
	private static function render_everyone() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view; auth is the leads token verified in maybe_render().
		$args = SiteStaffr_Leads_Everyone::normalize_args(
			array(
				'filter' => isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : '',
				'q'      => isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
				'page'   => isset( $_GET['more'] ) ? absint( wp_unslash( $_GET['more'] ) ) : 1,
			)
		);
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'csv' === $format ) {
			self::send_csv( SiteStaffr_Leads_Everyone::csv_rows( $args ), '' );
			exit;
		}

		$chrome  = self::app_chrome( 'everyone', count( self::waiting_people() ) );
		$counts  = SiteStaffr_Leads_Everyone::counts( $args );
		$listing = SiteStaffr_Leads_Everyone::rows( $args );
		$now     = time();
		$days    = SiteStaffr_Leads_Everyone::by_day( $listing['rows'], $now );

		// The page's own address with its filter and search, for the chips, Show older and the CSV.
		$base = add_query_arg( 'view', 'everyone', $chrome['page_url'] );
		if ( '' !== $args['q'] ) {
			$base = add_query_arg( 'q', rawurlencode( $args['q'] ), $base );
		}
		$filter_urls = array();
		foreach ( array( 'all', 'waiting', 'followed' ) as $key ) {
			$filter_urls[ $key ] = 'all' === $key ? $base : add_query_arg( 'filter', $key, $base );
		}
		$here      = $filter_urls[ $args['filter'] ];
		$older_url = $listing['has_older'] && $args['page'] < SiteStaffr_Leads_Everyone::MAX_PAGES
			? add_query_arg( 'more', $args['page'] + 1, $here ) . '#lp-step-' . ( $args['page'] + 1 )
			: '';
		$csv_url   = add_query_arg( 'format', 'csv', $here );
		// Print draws the list in the letterhead every owner PDF shares (#643).
		$paper = SiteStaffr_Paper::letterhead( $now );

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-everyone.php';
		exit;
	}

	/* ---------------------------------------------------------------------------------------------
	 * All conversations (plugin #655; Leads round 1 of 2026-11-09, numbers 2, 1 and 5): every
	 * conversation, by the site's own day, one line each, and a search by name or what was asked.
	 * Only render_all_conversations() reads them, after SiteStaffr_App::gate_get().
	 * ------------------------------------------------------------------------------------------- */

	/** Conversations per page of All conversations. */
	const CONVERSATIONS_PER_PAGE = 30;

	/** Rows one search reads per query, newest first, before it checks each against what is shown. */
	const SEARCH_SCAN = 300;

	/** Queries one search runs at most, so it reads at most SEARCH_SCAN * SEARCH_BATCHES rows. */
	const SEARCH_BATCHES = 5;

	/** Most results one search shows. */
	const SEARCH_MAX = 50;

	/** Longest line a row shows, in characters. */
	const LINE_MAX = 80;

	/**
	 * One page of All conversations, newest first, grouped by the site's own day. One query.
	 *
	 * @param int $page     1 and up; page 2 starts after the first $per_page rows.
	 * @param int $per_page Rows per page.
	 * @param int $now      Unix time (tests pass a fixed one).
	 * @return array{days:array<array{day:string,count:int,rows:array}>,has_older:bool} Each row:
	 *         id, who, named, when, line, channel (voice|text|form), status (waiting|followed|'').
	 */
	public static function conversation_days( $page, $per_page = self::CONVERSATIONS_PER_PAGE, $now = 0 ) {
		$page     = max( 1, (int) $page );
		$per_page = max( 1, (int) $per_page );
		$rows     = self::select_conversations( '', ( $page - 1 ) * $per_page, $per_page + 1 );

		return array(
			'days'      => self::conversations_by_day( array_slice( $rows, 0, $per_page ), '', $now ),
			'has_older' => count( $rows ) > $per_page,
		);
	}

	/**
	 * Conversations whose name or line (what they asked) holds $q, newest first, at most
	 * SEARCH_MAX. Each query narrows the rows with a prepared LIKE; each row is then checked
	 * against the words the list shows (accents and case aside), so a phone number or email in
	 * the recap's contact rows never matches. Reads SEARCH_SCAN rows at a time, at most
	 * SEARCH_BATCHES times, until SEARCH_MAX match or the rows run out.
	 *
	 * @param string $q   The search, already trimmed to SiteStaffr_Leads_Everyone::MAX_QUERY.
	 * @param int    $now Unix time.
	 * @return array{days:array,count:int,capped:bool,limited:bool} capped: more than SEARCH_MAX
	 *         match; limited: the search stopped after SEARCH_SCAN * SEARCH_BATCHES rows.
	 */
	public static function search_conversations( $q, $now = 0 ) {
		$q       = trim( (string) $q );
		$needle  = self::fold( $q );
		$found   = array();
		$more    = false;
		$limited = false;
		if ( '' !== $needle ) {
			for ( $batch = 0; $batch < self::SEARCH_BATCHES && ! $more; $batch++ ) {
				$rows = self::select_conversations( $q, $batch * self::SEARCH_SCAN, self::SEARCH_SCAN );
				foreach ( $rows as $row ) {
					if ( false === mb_strpos( self::fold( self::conversation_who( $row ) . "\n" . self::conversation_text( $row ) ), $needle, 0, 'UTF-8' ) ) {
						continue;
					}
					if ( count( $found ) >= self::SEARCH_MAX ) {
						$more = true;
						break;
					}
					$found[] = $row;
				}
				if ( count( $rows ) < self::SEARCH_SCAN ) {
					break;
				}
				if ( self::SEARCH_BATCHES - 1 === $batch && ! $more ) {
					$limited = true;
				}
			}
		}

		return array(
			'days'    => self::conversations_by_day( $found, $q, $now ),
			'count'   => count( $found ),
			'capped'  => $more,
			'limited' => $limited,
		);
	}

	/**
	 * A line with the search marked, every part escaped (what a visitor typed is in it).
	 *
	 * @param string $line Plain text.
	 * @param string $q    The search, '' for none.
	 * @return string HTML.
	 */
	public static function highlight( $line, $q ) {
		$line = (string) $line;
		$span = self::find_span( $line, (string) $q );
		if ( false === $span ) {
			return esc_html( $line );
		}
		list( $at, $len ) = $span;
		return esc_html( mb_substr( $line, 0, $at, 'UTF-8' ) )
			. '<span class="lp-hit">' . esc_html( mb_substr( $line, $at, $len, 'UTF-8' ) ) . '</span>'
			. self::highlight( mb_substr( $line, $at + $len, null, 'UTF-8' ), $q );
	}

	/**
	 * The rows of All conversations, newest first. Forms are leads, not conversations, so they
	 * stay in Everyone. A search travels only as LIKE-escaped %s values.
	 *
	 * @param string $q      '' for every conversation.
	 * @param int    $offset Rows to skip.
	 * @param int    $limit  Rows to read.
	 * @return object[]
	 */
	private static function select_conversations( $q, $offset, $limit ) {
		global $wpdb;

		$where  = '(is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL AND purged_at IS NULL AND ' . SiteStaffr_Call_Manager::not_form_where_sql();
		$params = array( $wpdb->prefix . 'phoneease_calls' );
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$where .= ' AND (lead_name LIKE %s OR lead_interest LIKE %s OR ai_summary LIKE %s)';
			array_push( $params, $like, $like, $like );
		}
		array_push( $params, max( 1, (int) $limit ), max( 0, (int) $offset ) );

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the clause is built from constants; its values are placeholder-bound.
				"SELECT id, started_at, created_at, service_type, lead_name, lead_phone, lead_email, lead_interest, ai_summary, ai_topic, is_qualified_lead, minute_quota_exceeded, handled_at
				 FROM %i
				 WHERE {$where}
				 ORDER BY created_at DESC, id DESC
				 LIMIT %d OFFSET %d",
				$params
			)
		);
	}

	/** Rows under the site's own day: Today, Yesterday, "Sat, Nov 7", "Sun, Mar 2, 2025". */
	private static function conversations_by_day( array $rows, $q, $now ) {
		$tz    = wp_timezone();
		$now   = ( new DateTimeImmutable( '@' . ( $now ? (int) $now : time() ) ) )->setTimezone( $tz );
		$today = $now->format( 'Y-m-d' );
		$yday  = $now->modify( '-1 day' )->format( 'Y-m-d' );
		$days  = array();
		foreach ( $rows as $row ) {
			$then = SiteStaffr_Admin_View_Query_Service::row_local_time( $row, $tz );
			$key  = $then->format( 'Y-m-d' );
			if ( ! isset( $days[ $key ] ) ) {
				if ( $today === $key ) {
					$label = __( 'Today', 'sitestaffr' );
				} elseif ( $yday === $key ) {
					$label = __( 'Yesterday', 'sitestaffr' );
				} else {
					$label = $then->format( $then->format( 'Y' ) === $now->format( 'Y' ) ? 'D, M j' : 'D, M j, Y' );
				}
				$days[ $key ] = array(
					'day'   => $label,
					'count' => 0,
					'rows'  => array(),
				);
			}
			$who = self::conversation_who( $row );
			$has = SiteStaffr_Call_Manager::row_has_contact( $row );
			++$days[ $key ]['count'];
			$days[ $key ]['rows'][] = array(
				'id'      => (int) $row->id,
				'who'     => '' !== $who ? $who : __( 'Visitor', 'sitestaffr' ),
				'named'   => '' !== $who,
				'when'    => $then->format( 'g:i A' ),
				'line'    => self::short_line( self::conversation_text( $row ), $q ),
				'channel' => SiteStaffr_Call_Manager::get_channel_mode( (string) $row->service_type ),
				'status'  => $has ? ( null === $row->handled_at ? 'waiting' : 'followed' ) : '',
			);
		}
		return array_values( $days );
	}

	/**
	 * The visitor's name, '' when there is none or it is really a phone number or email (in any
	 * of the shapes without_contact() knows, such as "２０８５５５０１４２" or "john (at) example.com").
	 */
	private static function conversation_who( $row ) {
		$who = SiteStaffr_Weekly_Summary::plain( (string) $row->lead_name );
		return '' !== $who && self::has_contact( $who ) ? '' : $who;
	}

	/**
	 * What they asked, as plain text with no phone number or email: the recap's story
	 * (recap_parts() already drops its contact rows and follow-up), else what they asked about,
	 * else the topic. A sentence that carries a phone number or email is left out; when every
	 * sentence does, only the number or address is. A full stop before a digit does not end a
	 * sentence, so "208. 555. 0142" is read as one number.
	 */
	private static function conversation_text( $row ) {
		$text = '' !== trim( (string) $row->ai_summary ) ? self::recap_parts( (string) $row->ai_summary, (string) $row->service_type )['narrative'] : '';
		foreach ( array( $row->lead_interest, $row->ai_topic ) as $more ) {
			if ( '' === $text ) {
				$text = trim( (string) $more );
			}
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		$kept = array();
		foreach ( preg_split( '/(?<=[.!?])\s+(?=\D)/u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $sentence ) {
			if ( ! self::has_contact( $sentence ) ) {
				$kept[] = $sentence;
			}
		}
		return $kept ? implode( ' ', $kept ) : self::without_contact( $text );
	}

	/** Whether $text holds an email address or a phone number, in any shape without_contact() knows. */
	private static function has_contact( $text ) {
		$plain = self::contact_plain( $text );
		return self::strip_contact( $plain ) !== $plain;
	}

	/**
	 * $text with every email address and phone number (seven digits or more) taken out, or
	 * $text unchanged when it holds neither.
	 */
	private static function without_contact( $text ) {
		$plain = self::contact_plain( $text );
		$out   = self::strip_contact( $plain );
		if ( $out === $plain ) {
			return (string) $text;
		}
		// "left a phone number: ." reads "left a phone number."
		return trim( (string) preg_replace( '/[\s:,;-]+([.!?]|$)/u', '$1', (string) preg_replace( '/\s+/u', ' ', $out ) ) );
	}

	/**
	 * $text in the one shape the contact patterns read: compatibility forms folded (full-width
	 * digits, NFKC when the intl extension is there), every dash and minus a "-", and a "/"
	 * between digits a "-" ("208/555/0142"), except in a date ("11/9/2026").
	 */
	private static function contact_plain( $text ) {
		$text = (string) $text;
		if ( class_exists( 'Normalizer' ) ) {
			$nfkc = Normalizer::normalize( $text, Normalizer::FORM_KC );
			$text = false !== $nfkc && null !== $nfkc ? $nfkc : $text;
		}
		$text = strtr(
			$text,
			array(
				'０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4', '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- one row of digits.
				'＠' => '@', '．' => '.', '－' => '-', '（' => '(', '）' => ')', '／' => '/', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- one row of marks.
			)
		);
		$text = (string) preg_replace( '/[\x{2010}-\x{2015}\x{2212}\x{FE58}\x{FE63}]/u', '-', $text );
		return (string) preg_replace_callback(
			'/\d+(?:\s*\/\s*\d+)+/u',
			static function ( $m ) {
				$bare = (string) preg_replace( '/\s+/u', '', $m[0] );
				return preg_match( '/^\d{1,2}\/\d{1,2}(?:\/(?:\d{2}|\d{4}))?$/', $bare ) ? $m[0] : str_replace( '/', '-', $bare );
			},
			$text
		);
	}

	/**
	 * contact_plain() text without its email addresses ("john@example.com", "john @ example.com",
	 * "john(at)example.com", "john at example dot com") and phone numbers: a run of digits and
	 * separators holding seven digits or more ("208. 555. 0142", "5550142"). A year, a size such
	 * as "225/65R17" or a price stays.
	 */
	private static function strip_contact( $text ) {
		$out = (string) preg_replace(
			array(
				'/[^\s@<>()]+@[^\s@<>()]+/u',
				'/[\w.+-]+\s*@\s*[\w-]+(?:\s*(?:\.|\(\s*dot\s*\)|\[\s*dot\s*\]|\s+dot\s+)\s*[\w-]+)+/iu',
				'/[\w.+-]+\s*(?:\(\s*at\s*\)|\[\s*at\s*\])\s*[\w-]+(?:\s*(?:\.|\(\s*dot\s*\)|\[\s*dot\s*\]|\s+dot\s+)\s*[\w-]+)+/iu',
				'/[\w.+-]+\s+at\s+[\w-]+(?:\s+dot\s+[\w-]+)+/iu',
			),
			'',
			(string) $text
		);
		return (string) preg_replace_callback(
			'/\+?\(?\d[\d\s().-]{5,}\d\)?/u',
			static function ( $m ) {
				return strlen( (string) preg_replace( '/\D/', '', $m[0] ) ) >= 7 ? '' : $m[0];
			},
			$out
		);
	}

	/**
	 * At most LINE_MAX characters, cut at a word with "…". With a search whose match would fall
	 * past the cut, the line starts a few words before the match instead.
	 */
	private static function short_line( $text, $q ) {
		$span = self::find_span( $text, $q );
		if ( false !== $span && $span[0] + $span[1] > self::LINE_MAX - 1 ) {
			$at   = $span[0];
			$from = max( 0, $at - 24 );
			$gap  = mb_strpos( $text, ' ', $from, 'UTF-8' );
			$from = false !== $gap && $gap < $at ? $gap + 1 : $from;
			$text = '…' . mb_substr( $text, $from, null, 'UTF-8' );
		}
		if ( mb_strlen( $text, 'UTF-8' ) <= self::LINE_MAX ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, self::LINE_MAX - 1, 'UTF-8' );
		$gap = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $gap && $gap > self::LINE_MAX / 2 ) {
			$cut = mb_substr( $cut, 0, $gap, 'UTF-8' );
		}
		return rtrim( $cut, " \t,;:-" ) . '…';
	}

	/** $text lowercased with its accents taken off, so "cardenas" finds "Cárdenas". */
	private static function fold( $text ) {
		$text = (string) $text;
		if ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		return mb_strtolower( $text, 'UTF-8' );
	}

	/**
	 * Where $q first falls in $text, accents and case aside, as array( start, length ) in
	 * $text's own characters; false when it does not, or $q is empty.
	 *
	 * @param string $text Plain text.
	 * @param string $q    The search.
	 * @return array{0:int,1:int}|false
	 */
	private static function find_span( $text, $q ) {
		$needle = self::fold( trim( (string) $q ) );
		if ( '' === $needle ) {
			return false;
		}
		// Fold one character at a time, so a position in the folded text maps back to $text.
		$folded = '';
		$map    = array();
		foreach ( preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $i => $char ) {
			$piece   = self::fold( $char );
			$folded .= $piece;
			for ( $n = mb_strlen( $piece, 'UTF-8' ); $n > 0; $n-- ) {
				$map[] = $i;
			}
		}
		$at = '' === $folded ? false : mb_strpos( $folded, $needle, 0, 'UTF-8' );
		if ( false === $at ) {
			return false;
		}
		$start = $map[ $at ];
		$end   = $map[ $at + mb_strlen( $needle, 'UTF-8' ) - 1 ] + 1;
		return array( $start, $end - $start );
	}

	/**
	 * Render All conversations, or its search, or one of its conversations. Read only.
	 *
	 * A row opens its conversation here, behind the pass (`view=all&lead=<id>`), rather than
	 * through a 30-day signed transcript link: ending the pass ends access to every row.
	 *
	 * @param int $lead Conversation to open, 0 for the list.
	 */
	private static function render_all_conversations( $lead = 0 ) {
		if ( $lead > 0 ) {
			if ( ! class_exists( 'SiteStaffr_Transcript_Viewer' ) ) {
				require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-transcript-viewer.php';
			}
			$back = add_query_arg( 'view', 'all', add_query_arg( 'tab', 'leads', SiteStaffr_App::page_url() ) );
			SiteStaffr_Transcript_Viewer::render_conversation( (int) $lead, 0, $back, true );
			exit;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view behind the pass (SiteStaffr_App::gate_get()).
		$args = SiteStaffr_Leads_Everyone::normalize_args(
			array(
				'q'    => isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
				'page' => isset( $_GET['more'] ) ? absint( wp_unslash( $_GET['more'] ) ) : 1,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! class_exists( 'SiteStaffr_Admin_View_Query_Service' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		}
		$now    = time();
		$chrome = self::app_chrome( 'all', count( self::waiting_people() ) );
		$found  = '' !== $args['q'] ? self::search_conversations( $args['q'], $now ) : null;
		$list   = null !== $found ? $found : self::conversation_days( $args['page'], self::CONVERSATIONS_PER_PAGE, $now );
		$days   = $list['days'];

		$here      = $chrome['all_url'];
		$older_url = null === $found && $list['has_older'] && $args['page'] < SiteStaffr_Leads_Everyone::MAX_PAGES ? add_query_arg( 'more', $args['page'] + 1, $here ) : '';
		$newer_url = null === $found && $args['page'] > 1 ? ( 2 === $args['page'] ? $here : add_query_arg( 'more', $args['page'] - 1, $here ) ) : '';

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-conversations.php';
		exit;
	}

	/**
	 * Render the This week tab (plugin #651, SiteStaffr App round 1, mockup 1): the Monday email's
	 * numbers for the week so far, or last week, and what people asked about. Read only.
	 *
	 * @param int $weeks_ago 0 for this week, 1 for last week.
	 */
	private static function render_week( $weeks_ago ) {
		require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		$tz     = wp_timezone();
		$now    = time();
		$window = SiteStaffr_Weekly_Summary::week_window( $now, $tz, $weeks_ago );
		$hours  = SiteStaffr_Weekly_Summary::closed_checker();
		$query  = new SiteStaffr_Admin_View_Query_Service();
		$week   = SiteStaffr_Weekly_Summary::picture(
			function ( $visit ) use ( $query, $window ) {
				$query->each_report_chunk( $window['start_ts'], $window['end_ts'], $visit );
			},
			$tz,
			$hours['fn']
		);

		// As in the Monday email: "while closed" needs opening hours, and a Free site gets the counts alone.
		$show_closed = $hours['configured'];
		$show_topics = ! SiteStaffr_Billing_State::is_free_plan() && ! empty( $week['topics'] );
		$status      = self::agent_status();
		$chrome      = self::app_chrome( 'week', count( self::waiting_people() ) );
		// The week opens from Home's seven days (Leads round 1, number 2), so the bar marks Home.
		$chrome['section'] = 'home';
		$other_url   = $window['current'] ? add_query_arg( 'view', 'last-week', $chrome['page_url'] ) : $chrome['week_url'];

		$start = wp_date( 'D, M j', $window['start_ts'], $tz );
		if ( $window['current'] ) {
			/* translators: %s: the week's Monday, e.g. "Mon, Oct 27". */
			$range = sprintf( __( '%s to today', 'sitestaffr' ), $start );
		} else {
			/* translators: 1: the week's Monday, e.g. "Mon, Oct 20"; 2: its Sunday, e.g. "Sun, Oct 26". */
			$range = sprintf( __( '%1$s to %2$s', 'sitestaffr' ), $start, wp_date( 'D, M j', $window['end_ts'], $tz ) );
		}

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-week.php';
		exit;
	}

	/** The status line above the week, from the header's own state (SiteStaffr_Header_Status). */
	private static function agent_status() {
		$signals = SiteStaffr_Header_Status::signals();
		$cache   = SiteStaffr_Billing_State::get_cache();
		$key     = is_array( $cache ) && isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
		$plans   = SiteStaffr_Usage_Keep_Voice::plans();
		$balance = SiteStaffr_Billing_State::get_minutes_balance();
		return self::status_line(
			SiteStaffr_Header_Status::resolve( $signals ),
			isset( $plans[ $key ] ) ? $plans[ $key ]['label'] : '',
			is_array( $balance ) ? (int) $balance['total'] : null,
			$signals['mode']
		);
	}

	/**
	 * The status line (mockup 1): the header's label, then its detail; while all is well on a paid
	 * plan, the plan and the voice minutes left instead ("Business plan · 214 voice minutes left").
	 * A problem always shows the header's own detail.
	 *
	 * @param array    $state      SiteStaffr_Header_Status::resolve() output.
	 * @param string   $plan_label "Business", '' when not a paid plan.
	 * @param int|null $minutes    Voice minutes left, null when unknown.
	 * @param string   $mode       Widget mode: both, text or voice.
	 * @return array{tone:string,label:string,detail:string}
	 */
	public static function status_line( array $state, $plan_label, $minutes, $mode ) {
		$detail = (string) $state['detail'];
		if ( 'answering' === $state['key'] && '' !== $plan_label ) {
			/* translators: %s: plan name, e.g. Business. */
			$detail = sprintf( __( '%s plan', 'sitestaffr' ), $plan_label );
			// None on a text-only widget, and none at 0: an answering site at 0 is exempt (comp), not out.
			if ( null !== $minutes && (int) $minutes > 0 && 'text' !== $mode ) {
				/* translators: %d: voice minutes left. */
				$detail .= ' · ' . sprintf( _n( '%d voice minute left', '%d voice minutes left', (int) $minutes, 'sitestaffr' ), (int) $minutes );
			}
		}
		return array(
			'tone'   => (string) $state['tone'],
			'label'  => (string) $state['label'],
			'detail' => $detail,
		);
	}

	/**
	 * What every tab's header, tab bar and footer need (templates/public/leads-app-top.php and
	 * leads-app-bottom.php).
	 *
	 * @param string $tab     The screen: 'home', 'agent', 'account', or one of the Leads tab's
	 *                        'waiting', 'everyone', 'all' and 'week'.
	 * @param int    $waiting People waiting, for the Leads tab's count.
	 * @return array page_url is the Leads tab (Waiting); section is the tab the bar marks.
	 */
	private static function app_chrome( $tab, $waiting ) {
		$settings = get_option( 'sitestaffr_settings', array() );
		$business = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		$palette  = self::site_palette();
		$base     = SiteStaffr_App::page_url();
		$page_url = add_query_arg( 'tab', 'leads', $base );

		return array(
			'tab'           => $tab,
			'section'       => in_array( $tab, self::TABS, true ) ? $tab : 'leads',
			'business_name' => (string) $business,
			'palette'       => $palette,
			'theme'         => $palette ? $palette['brand'] : self::SITESTAFFR_THEME,
			'head'          => self::header_layout( $business ),
			'home_url'      => add_query_arg( 'tab', 'home', $base ),
			'page_url'      => $page_url,
			'agent_url'     => add_query_arg( 'tab', 'agent', $base ),
			'account_url'   => add_query_arg( 'tab', 'account', $base ),
			'everyone_url'  => add_query_arg( 'view', 'everyone', $page_url ),
			'all_url'       => add_query_arg( 'view', 'all', $page_url ),
			'week_url'      => add_query_arg( 'view', 'week', $page_url ),
			'waiting'       => (int) $waiting,
			'app'           => self::app_urls(),
		);
	}

	/**
	 * Which tab an address opens. `tab` names it; without a known one, an address that names a
	 * Leads view, a person, an Undo or a CSV keeps opening Leads, as it did before the tabs
	 * (lead emails, Undo banners, bookmarks), and the bare link opens Home.
	 *
	 * @param array $get The request's query values.
	 * @return string One of self::TABS, or `emails` (the Emails screen, under Agent).
	 */
	public static function route_tab( array $get ) {
		$tab = isset( $get['tab'] ) && is_string( $get['tab'] ) ? $get['tab'] : '';
		if ( in_array( $tab, self::TABS, true ) || 'emails' === $tab ) {
			return $tab;
		}
		foreach ( array( 'view', 'lead', 'done', 'format' ) as $key ) {
			if ( isset( $get[ $key ] ) && is_string( $get[ $key ] ) && '' !== $get[ $key ] ) {
				return 'leads';
			}
		}
		return 'home';
	}

	/**
	 * The account-page button a header state offers on Home: 'card' (Update your card), 'plan'
	 * (Choose a plan), 'minutes' (Add voice minutes) or '' for none. Each opens MANAGE_URL.
	 *
	 * @param string $key SiteStaffr_Header_Status::resolve() key.
	 * @return string
	 */
	public static function money_action( $key ) {
		$actions = array(
			'paused_payment'        => 'card',
			'answering_payment_due' => 'card',
			'paused_trial'          => 'plan',
			'paused_ended'          => 'plan',
			'text_only'             => 'minutes',
		);
		return isset( $actions[ $key ] ) ? $actions[ $key ] : '';
	}

	/**
	 * What the Home tab shows (plugin #654; SiteStaffr App Home round 1, number 1 with 4 and 5).
	 * Only render_home() calls this, after SiteStaffr_App::gate_get(): the locked page reads
	 * locked_data() and nothing else.
	 *
	 * The seven days are read once: #651's picture() counts the week, and the same rows feed the
	 * Dashboard's own question tally, so every number matches the Dashboard and the Monday email.
	 *
	 * @return array{answering:bool,status:array,next:array|null,waiting:int,week:array,since:int,missed_questions:int,top_question:string,posts_to_review:int,post_title:string}
	 */
	public static function home_data() {
		if ( ! class_exists( 'SiteStaffr_Admin_View_Query_Service' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		}
		$state = SiteStaffr_Header_Status::resolve( SiteStaffr_Header_Status::signals() );
		$key   = isset( $state['key'] ) ? (string) $state['key'] : '';

		// Next up: the newest person waiting, as the Waiting tab shows first.
		$people = self::waiting_people();
		$focus  = self::pick_focus( $people, 0 );
		$next   = null;
		if ( -1 !== $focus ) {
			$person = $people[ $focus ];
			$row    = $person['latest'];
			$next   = array(
				'id'    => (int) $person['latest_id'],
				'name'  => (string) $person['name'],
				'phone' => (string) $person['phone'],
				'email' => (string) $person['email'],
				'how'   => $row ? (string) $row->service_type : '',
				'ts'    => (int) $person['latest_ts'],
				'line'  => $row ? trim( (string) $row->lead_interest ) : '',
			);
		}

		// The last seven days (round 1, number 4), in one pass.
		$now   = time();
		$since = $now - 7 * DAY_IN_SECONDS;
		$tz    = wp_timezone();
		$hours = SiteStaffr_Weekly_Summary::closed_checker();
		$query = new SiteStaffr_Admin_View_Query_Service();
		$asked = SiteStaffr_Dashboard_Report::tally_start( $tz, $hours['fn'] );
		$week  = SiteStaffr_Weekly_Summary::picture(
			function ( $visit ) use ( $query, $since, $now, &$asked ) {
				$query->each_report_chunk(
					$since,
					$now,
					function ( array $rows ) use ( $visit, &$asked ) {
						call_user_func( $visit, $rows );
						SiteStaffr_Dashboard_Report::tally_add( $asked, $rows );
					}
				);
			},
			$tz,
			$hours['fn']
		);
		$questions = SiteStaffr_Dashboard_Report::tally_questions( $asked, SiteStaffr_Coaching::resolved(), PHP_INT_MAX, SiteStaffr_Coaching::dismissed() );

		// Drafts the Blog Agent finished; a plan without the Blog Agent has none to read.
		$posts = 0;
		$title = '';
		if ( ! SiteStaffr_Billing_State::is_free_plan() ) {
			$month = ( new DateTimeImmutable( 'now', $tz ) )->modify( 'first day of this month' )->setTime( 0, 0, 0 )->format( 'Y-m-d H:i:s' );
			$blog  = $query->get_blog_dashboard_counts( $month );
			$posts = isset( $blog['waiting'] ) ? max( 0, (int) $blog['waiting'] ) : 0;
			$title = $posts > 0 && isset( $blog['latest_title'] ) ? trim( (string) $blog['latest_title'] ) : '';
		}

		return array(
			'answering'        => 0 === strpos( $key, 'answering' ) || 'text_only' === $key,
			'status'           => array(
				'key'    => $key,
				'tone'   => isset( $state['tone'] ) ? (string) $state['tone'] : 'ok',
				'label'  => isset( $state['label'] ) ? (string) $state['label'] : '',
				'detail' => isset( $state['detail'] ) ? (string) $state['detail'] : '',
				'title'  => isset( $state['title'] ) ? (string) $state['title'] : '',
				'money'  => self::money_action( $key ),
			),
			'next'             => $next,
			'waiting'          => count( $people ),
			'week'             => array(
				'conversations' => (int) $week['conversations'],
				'leads'         => (int) $week['leads'],
				'while_closed'  => $hours['configured'] ? (int) $week['closed'] : null,
			),
			'since'            => $since,
			'missed_questions' => count( $questions ),
			'top_question'     => $questions ? (string) $questions[0]['text'] : '',
			'posts_to_review'  => $posts,
			'post_title'       => $title,
		);
	}

	/** Render the Home tab (plugin #654). Read only: nothing on it changes anything. */
	private static function render_home() {
		$home   = self::home_data();
		$chrome = self::app_chrome( 'home', $home['waiting'] );
		$now    = time();

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-home.php';
		exit;
	}

	/**
	 * What the Account tab shows (plugin #657, task P7; Account round 1, numbers 9, 6 and 10): the
	 * plan in its one wording per state, the phones and computers holding a pass, and who can sign
	 * in. Only render_account() calls this, after SiteStaffr_App::gate_get().
	 *
	 * Reads only what is already kept: the billing cache (refreshed through the existing
	 * account-state call when stale, as every billing screen does), the masked signers list the
	 * locked page already asks for, and the passes in the options table. No call of its own.
	 *
	 * @return array account_from() plus manage_url, signers (masked labels, null when they could not
	 *               be loaded), grant (this request's pass: id and expires, or null for an admin) and
	 *               devices (SiteStaffr_App_Grants::list_passes()) and reset_keeps (a reset from here
	 *               keeps this browser unlocked).
	 */
	public static function account_data() {
		$now     = time();
		$balance = SiteStaffr_Billing_State::get_minutes_balance();
		$cache   = SiteStaffr_Billing_State::get_cache();
		$checked = false === get_option( SiteStaffr_Billing_State::UNREACHABLE_OPTION, false );
		$people  = SiteStaffr_App_Codes::recipients();
		$grant   = SiteStaffr_App_Grants::from_request();

		return array_merge(
			self::account_from( $cache, $balance, $checked, $now ),
			array(
				'manage_url'  => self::MANAGE_URL,
				'signers'     => is_array( $people ) ? array_values( array_map( 'strval', wp_list_pluck( $people, 'label' ) ) ) : null,
				'grant'       => $grant ? array(
					'id'      => (string) $grant['id'],
					'expires' => (int) $grant['expires'],
				) : null,
				'devices'     => SiteStaffr_App_Passkeys::devices( $now ),
				// The Health data terms row (#765), only for a practice whose patients share health details.
				'health'      => class_exists( 'SiteStaffr_Health_Terms' ) ? SiteStaffr_Health_Terms::status() : null,
				// Whether Reset keeps this browser unlocked: only a pass's reset does. An admin resets
				// as the admin and stays in through WordPress, even with a pass here (plugin #723).
				'reset_keeps' => $grant && ! SiteStaffr_App::admin_request(),
			)
		);
	}

	/**
	 * The plan as the Account tab words it, from the billing cache alone. Pure, for tests.
	 *
	 * States: unknown (never synced), exempt, free, trial, trial_ended, payment (past due or unpaid;
	 * `paused` once out of grace), canceled (deleted, or ending at the period end), downgrade (a
	 * smaller plan from the period end) and paid. Nothing is promised that the cache cannot back:
	 * the next bill and the "back to" date show only for a paid plan the middleware confirmed just now.
	 *
	 * @param array      $cache   SiteStaffr_Billing_State::get_cache().
	 * @param array|null $balance SiteStaffr_Billing_State::get_minutes_balance().
	 * @param bool       $checked Whether the last refresh reached the middleware.
	 * @param int        $now     Clock.
	 * @return array{state:string,checked:bool,as_of:int,plan:string,price:string,next_bill:int,ends:int,days_left:int,then_plan:string,then_price:string,voice:array|null,free:array|null,paused:bool}
	 */
	public static function account_from( array $cache, $balance, $checked, $now ) {
		$out = array(
			'state'      => 'unknown',
			'checked'    => false,
			'as_of'      => 0,
			'plan'       => '',
			'price'      => '',
			'next_bill'  => 0,
			'ends'       => 0,
			'days_left'  => 0,
			'then_plan'  => '',
			'then_price' => '',
			'voice'      => null,
			'free'       => null,
			'paused'     => false,
		);
		if ( empty( $cache ) || ! isset( $cache['subscription_status'] ) ) {
			return $out;
		}

		$now    = (int) $now;
		$status = (string) $cache['subscription_status'];
		$key    = isset( $cache['plan_name'] ) ? strtolower( (string) $cache['plan_name'] ) : '';
		$quotas = SiteStaffr_Usage_Manager::plan_quota_table();
		$plans  = SiteStaffr_Usage_Keep_Voice::plans( $quotas );
		$ts     = static function ( $field ) use ( $cache ) {
			$value = isset( $cache[ $field ] ) && is_string( $cache[ $field ] ) && '' !== $cache[ $field ] ? strtotime( $cache[ $field ] ) : false;
			return false === $value ? 0 : (int) $value;
		};
		$period = $ts( 'subscription_current_period_end' );

		if ( SiteStaffr_Billing_State::is_exempt( $cache ) ) {
			$state = 'exempt';
		} elseif ( SiteStaffr_Billing_State::is_free_plan( $cache ) ) {
			$state = 'free';
		} elseif ( 'trial_active' === $status ) {
			$state = 'trial';
		} elseif ( 'trial_expired' === $status ) {
			$state = 'trial_ended';
		} elseif ( in_array( $status, array( 'past_due', 'unpaid', 'incomplete' ), true ) ) {
			$state = 'payment';
		} elseif ( 'canceled' === $status || ! empty( $cache['cancel_at_period_end'] ) ) {
			$state = 'canceled';
		} elseif ( ! empty( $cache['scheduled_downgrade_plan'] ) ) {
			$state = 'downgrade';
		} else {
			$state = 'paid';
		}

		$out['state']   = $state;
		$out['checked'] = (bool) $checked;
		$out['as_of']   = $ts( 'last_synced_at' );
		$out['paused']  = 'payment' === $state && ! SiteStaffr_Billing_State::past_due_answering( $cache );

		if ( 'trial' === $state || 'trial_ended' === $state ) {
			$out['plan'] = __( 'Free trial', 'sitestaffr' );
			$key         = 'trial';
		} elseif ( 'free' === $state ) {
			$out['plan'] = __( 'Free plan', 'sitestaffr' );
		} elseif ( isset( $plans[ $key ] ) ) {
			$out['plan'] = $plans[ $key ]['label'];
			if ( 'exempt' !== $state ) {
				$price        = SiteStaffr_Usage_Keep_Voice::paid_price( $plans[ $key ]['price'], $cache );
				$out['price'] = sprintf(
					/* translators: %s: dollar amount, e.g. "69". */
					'year' === $price['interval'] ? __( '$%s a year', 'sitestaffr' ) : __( '$%s a month', 'sitestaffr' ),
					$price['amount']
				);
			}
		} else {
			$out['plan'] = __( 'Paid plan', 'sitestaffr' );
		}

		if ( 'paid' === $state && $checked && $period > $now ) {
			$out['next_bill'] = $period;
		}
		if ( 'trial' === $state || 'trial_ended' === $state ) {
			$out['ends']      = $ts( 'trial_expires_at' );
			$out['days_left'] = 'trial' === $state && $out['ends'] > $now ? (int) ceil( ( $out['ends'] - $now ) / DAY_IN_SECONDS ) : 0;
		} elseif ( 'canceled' === $state || 'downgrade' === $state ) {
			$out['ends'] = $period;
		}
		if ( 'downgrade' === $state ) {
			$then = strtolower( (string) $cache['scheduled_downgrade_plan'] );
			if ( isset( $plans[ $then ] ) ) {
				$out['then_plan'] = $plans[ $then ]['label'];
				/* translators: %s: dollar amount, e.g. "29". */
				$out['then_price'] = sprintf( __( '$%s a month', 'sitestaffr' ), number_format( $plans[ $then ]['price'] ) );
			}
		}

		// Voice minutes: the plan's own, and the added ones on their own line (round 1, number 6).
		if ( is_array( $balance ) && in_array( $state, array( 'trial', 'payment', 'canceled', 'downgrade', 'paid' ), true ) ) {
			$left   = max( 0, (int) $balance['included'] );
			$quota  = 'canceled' === $status ? 0 : ( isset( $quotas[ $key ] ) ? (int) $quotas[ $key ] : 0 );
			$resets = 0;
			if ( 'paid' === $state && $checked ) {
				$monthly = SiteStaffr_Usage_Cycle::monthly_reset_ts( $cache, $now );
				$resets  = $monthly > 0 ? $monthly : ( $period > $now ? $period : 0 );
			}
			$out['voice'] = array(
				'left'   => $left,
				'total'  => max( $left, $quota ),
				'added'  => max( 0, (int) $balance['purchased'] ),
				'resets' => $resets,
			);
		}

		if ( 'free' === $state ) {
			$free = SiteStaffr_Billing_State::free_usage( $cache );
			if ( is_array( $free ) ) {
				$out['free'] = array(
					'used'   => (int) $free['used'],
					'limit'  => (int) $free['limit'],
					'resets' => null === $free['resets_ts'] ? 0 : (int) $free['resets_ts'],
				);
			}
		}

		return $out;
	}

	/**
	 * Render the Account tab (plugin #657): the tab itself, or one of the screens its sign-in rows
	 * open (Phones and computers, Who can sign in, Reset the App link and its done screen, #588).
	 *
	 * @param string $view `devices`, `signers`, `reset`, `reset-done` or anything else for the tab.
	 */
	private static function render_account( $view ) {
		if ( in_array( $view, SiteStaffr_App_Health_Terms::VIEWS, true ) ) {
			SiteStaffr_App_Health_Terms::render( $view );
		}
		$account = self::account_data();
		$screen  = in_array( $view, array( 'devices', 'remove-all', 'signers', 'reset', 'reset-done' ), true ) ? $view : 'account';
		$chrome  = self::app_chrome( 'account', count( self::waiting_people() ) );
		$now     = time();
		$reset   = array(
			'me'    => SiteStaffr_App_Emails::mask( SiteStaffr_App::actor_email() ),
			'flash' => null,
		);
		if ( 'reset-done' === $screen ) {
			// Shown once, to the pass (or admin) that reset; a reload is the Account tab again.
			$reset['flash'] = SiteStaffr_App_Reset::take_flash( SiteStaffr_App_Reset::who() );
			$screen         = $reset['flash'] ? $screen : 'account';
		}
		if ( $reset['flash'] ) {
			$reset['team'] = SiteStaffr_App_Reset::team( $reset['flash']['email'] );
			$reset['edit'] = SiteStaffr_App_Emails::url( SiteStaffr_Email_Recipients::EVENT_CONVERSATION );
		}

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-account.php';
		exit;
	}

	/**
	 * Render the Emails screen (plugin #658; Agent and Emails round 1, numbers 7 and 8): the list,
	 * one email's screen, Add someone, or the step-up code screen. Under the Agent tab. Only after
	 * SiteStaffr_App::gate_get(), or from SiteStaffr_App_Emails' handler after dispatch() decided `ok`.
	 *
	 * @param string $view  An event key, `add`, `confirm` (only with a challenge in $state), or '' for the list.
	 * @param array  $state From the handler: message, values (the posted change), sent_to, challenge_id.
	 */
	public static function render_emails( $view, array $state = array() ) {
		$state += array(
			'message'      => '',
			'values'       => array(),
			'sent_to'      => '',
			'challenge_id' => null,
		);
		$emails = SiteStaffr_App_Emails::screen_data();
		$screen = 'list';
		$event  = '';
		if ( 'add' === $view ) {
			$screen = 'add';
		} elseif ( 'confirm' === $view && null !== $state['challenge_id'] ) {
			$screen = 'confirm';
		} elseif ( is_string( $view ) && isset( $emails['events'][ $view ] ) ) {
			$screen = 'event';
			$event  = $view;
		}

		if ( 'confirm' === $screen ) {
			$chrome = self::locked_chrome();
			include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-emails-confirm.php';
			exit;
		}

		$chrome            = self::app_chrome( 'emails', count( self::waiting_people() ) );
		$chrome['section'] = 'agent';
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-emails.php';
		exit;
	}

	/**
	 * The Account tab's header, tab bar and footer, for the screens other classes render (#765).
	 *
	 * @return array app_chrome().
	 */
	public static function account_chrome() {
		return self::app_chrome( 'account', count( self::waiting_people() ) );
	}

	/**
	 * The Agent tab's header, tab bar and footer (SiteStaffr_App_Agent renders its screens).
	 *
	 * @return array app_chrome().
	 */
	public static function agent_chrome() {
		return self::app_chrome( 'agent', count( self::waiting_people() ) );
	}

	/**
	 * The `style` value that hands the brand to the stylesheet, '' without a brand. Built
	 * only from brand_palette(), whose values are validated six-digit hex.
	 *
	 * @param array|null $palette brand_palette() output.
	 * @return string
	 */
	public static function brand_style( $palette ) {
		if ( ! is_array( $palette ) ) {
			return '';
		}
		$css = '';
		foreach ( array( 'brand' => '--lp-brand', 'ink' => '--lp-brand-ink', 'tint' => '--lp-brand-tint' ) as $key => $var ) {
			if ( isset( $palette[ $key ] ) && preg_match( '/^#[0-9a-f]{6}$/', $palette[ $key ] ) ) {
				$css .= $var . ':' . $palette[ $key ] . ';';
			}
		}
		return $css;
	}

	/** Index of the person holding a conversation id, -1 when none. */
	private static function index_holding( array $people, $call_id ) {
		foreach ( $people as $i => $person ) {
			if ( in_array( (int) $call_id, $person['ids'], true ) ) {
				return $i;
			}
		}
		return -1;
	}

	/** Render the Qualified leads table (or its CSV) for a billing cycle. */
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
		$people_url     = add_query_arg( 'tab', 'leads', SiteStaffr_App::page_url() );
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

	public static function stream_csv( $leads, $cycle_label = '' ) {
		self::send_csv( SiteStaffr_Leads::build_csv_rows( $leads ), $cycle_label );
	}

	/** Send CSV rows as a download named for the site, the cycle (if any) and today. */
	private static function send_csv( array $rows, $cycle_label ) {
		$host       = wp_parse_url( home_url(), PHP_URL_HOST );
		$host       = $host ? preg_replace( '/[^a-z0-9.-]/i', '', $host ) : 'site';
		$cycle_slug = '' !== $cycle_label ? '-' . sanitize_title( $cycle_label ) : '';
		$filename   = 'sitestaffr-leads-' . $host . $cycle_slug . '-' . gmdate( 'Y-m-d' ) . '.csv';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// UTF-8 BOM so Excel detects encoding.
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$output = fopen( 'php://output', 'w' );
		foreach ( $rows as $row ) {
			fputcsv( $output, $row );
		}
		fclose( $output );
	}

	/**
	 * Addresses of the install pieces. The service worker's scope is the leads page's own
	 * address prefix (`/?sitestaffr_leads=1`), so it controls only leads pages and never
	 * replaces a worker another plugin registered for the whole site.
	 *
	 * The manifest carries the link from this address, and only once it is checked: never the link
	 * as stored, which after a reset is the new one (plugin #588, second security review, high).
	 *
	 * @return array|null Null when the address carries no working link.
	 */
	public static function app_urls() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential checked here.
		$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		if ( '' === $token || ! SiteStaffr_Leads::verify_token( $token ) ) {
			return null;
		}
		$home = home_url( '/' );
		return array(
			'manifest' => add_query_arg(
				array(
					'sitestaffr_leads_manifest' => 1,
					'token'                     => $token,
				),
				$home
			),
			'sw'       => add_query_arg( 'sitestaffr_leads_sw', 1, $home ),
			'scope'    => add_query_arg( 'sitestaffr_leads', 1, $home ),
			'icon'     => add_query_arg( 'sitestaffr_leads_icon', 180, $home ),
		);
	}

	/** The web app manifest (token-gated, because its start_url is the leads page). */
	private static function serve_manifest() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$business = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );
		/* translators: %s: business name. */
		$name = sprintf( __( '%s Leads', 'sitestaffr' ), wp_strip_all_tags( (string) $business ) );
		$home    = home_url( '/' );
		$palette = self::site_palette();
		$theme   = $palette ? $palette['brand'] : self::SITESTAFFR_THEME;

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
				'start_url'        => SiteStaffr_Leads::get_app_url( 'home' ),
				'scope'            => wp_make_link_relative( $home ),
				'display'          => 'standalone',
				// --sitestaffr-bg, and the brand's color or --sitestaffr-teal-dark (#580).
				'background_color' => '#FDFBF7',
				'theme_color'      => $theme,
				'icons'            => $icons,
			),
			JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/**
	 * The app icon: the business's square icon (Settings → Brand, else the site icon),
	 * center-cropped to size (180, 192 or 512), else the bundled SiteStaffr mark. Public, like
	 * any site icon.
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
	 * per request. Returns the absolute path, or '' when there is no icon or it cannot be resized.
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

	/** The service worker script. Static and secret-free; it caches nothing. */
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
