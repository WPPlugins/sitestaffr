<?php
/**
 * Public transcript pages behind HMAC-signed magic links, no login required.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Transcript_Viewer {

	/** Hooked to template_redirect. */
	public function maybe_render_transcript() {
		// Unauthenticated route: the HMAC signature checked below does the anti-tampering job a
		// nonce would, since nonces need a logged-in user.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sitestaffr_transcript'] ) || ! isset( $_GET['sig'] ) ) {
			return;
		}

		$call_id   = absint( wp_unslash( $_GET['sitestaffr_transcript'] ) );
		$signature = sanitize_text_field( wp_unslash( $_GET['sig'] ) );
		$expiry    = isset( $_GET['exp'] ) ? absint( wp_unslash( $_GET['exp'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Private signed surface: never page-cache and never index, error pages included (same
		// contract as the leads viewer).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'sitestaffr transcript viewer' );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		if ( ! $call_id || empty( $signature ) ) {
			status_header( 403 );
			wp_die(
				esc_html__( 'This transcript link is invalid or has expired.', 'sitestaffr' ),
				esc_html__( 'Invalid Link', 'sitestaffr' ),
				array( 'response' => 403 )
			);
		}

		// Links with exp are the scoped, expiring shape; links without are legacy non-expiring
		// owner links, honored only until SiteStaffr_Magic_Link::LEGACY_LINK_CUTOFF.
		if ( $expiry > 0 ) {
			if ( $expiry < time() ) {
				status_header( 410 );
				wp_die(
					esc_html__( 'This conversation link has expired. Links to conversations expire so a transcript is not left readable forever. Open the conversation from your SiteStaffr dashboard, or use the link in a more recent notification email.', 'sitestaffr' ),
					esc_html__( 'Link Expired', 'sitestaffr' ),
					array( 'response' => 410 )
				);
			}

			if ( ! SiteStaffr_Magic_Link::verify_scoped( 'transcript-view', $call_id, $expiry, $signature ) ) {
				status_header( 403 );
				wp_die(
					esc_html__( 'This transcript link is invalid or has expired.', 'sitestaffr' ),
					esc_html__( 'Invalid Link', 'sitestaffr' ),
					array( 'response' => 403 )
				);
			}
		} else {
			// Past the sunset, refuse with its own message: a generic "invalid link" would read as a
			// bug to an owner clicking a link that used to work.
			if ( SiteStaffr_Magic_Link::legacy_links_expired() ) {
				status_header( 410 );
				wp_die(
					esc_html__( 'This link is from an older email and no longer opens. Conversation links used to last forever; they now expire so a transcript is not left readable indefinitely. Open the conversation from your SiteStaffr dashboard, or use the link in a recent notification email.', 'sitestaffr' ),
					esc_html__( 'Link Expired', 'sitestaffr' ),
					array( 'response' => 410 )
				);
			}

			if ( ! SiteStaffr_Magic_Link::verify( $call_id, $signature ) ) {
				status_header( 403 );
				wp_die(
					esc_html__( 'This transcript link is invalid or has expired.', 'sitestaffr' ),
					esc_html__( 'Invalid Link', 'sitestaffr' ),
					array( 'response' => 403 )
				);
			}
		}

		self::render_conversation( $call_id, $expiry );
	}

	/**
	 * Render one conversation page and exit. Called by the signed link above, and by the
	 * SiteStaffr App's All conversations (plugin #655) only after SiteStaffr_App::gate_get(), so
	 * the App opens a conversation behind the pass instead of minting a 30-day link per row.
	 *
	 * @param int    $call_id  Conversation id, already authorized by the caller.
	 * @param int    $expiry   The signed link's expiry, 0 for none (no "This link stops working").
	 * @param string $back_url Where "All conversations" goes back to, '' for no back link.
	 * @param bool   $in_app   Opened inside the SiteStaffr App: the page prints only its own styles,
	 *                         never wp_head(), so no site script (tag managers, analytics, session
	 *                         replay) runs on an address that carries the token and the pass proof,
	 *                         and it takes the proof out of the address bar as every App page does.
	 */
	public static function render_conversation( $call_id, $expiry = 0, $back_url = '', $in_app = false ) {
		$in_app  = (bool) $in_app;
		$call_id = (int) $call_id;
		$viewer  = new self();
		$call    = SiteStaffr_Call_Manager::get_call_by_id( $call_id );

		if ( ! $call || ! empty( $call->deleted_at ) ) {
			status_header( 404 );
			wp_die(
				esc_html__( 'This conversation is no longer available.', 'sitestaffr' ),
				esc_html__( 'Not Found', 'sitestaffr' ),
				array( 'response' => 404 )
			);
		}

		// Prefixed name: the template reads it.
		$sitestaffr_transcripts = array_values( (array) SiteStaffr_Database::get_call_transcripts( $call_id ) );
		$sitestaffr_switches    = SiteStaffr_Conversation_Thread::switches( $call );

		$settings      = get_option( 'sitestaffr_settings', array() );
		$business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : get_bloginfo( 'name' );

		$summary_data = $viewer->parse_summary_data( $call->ai_summary );
		$person       = self::person( $call, $summary_data );
		$recap        = SiteStaffr_Leads_Page::recap_parts( (string) $call->ai_summary, isset( $call->service_type ) ? (string) $call->service_type : '' );
		if ( '' === $recap['narrative'] && ! empty( $call->lead_interest ) ) {
			$recap['narrative'] = (string) $call->lead_interest;
		}

		$started_ts         = $viewer->call_timestamp( $call );
		$formatted_date     = $started_ts ? SiteStaffr_Leads_Page::format_when( $started_ts ) : '';
		$formatted_duration = self::duration_words( SiteStaffr_Conversation_Thread::seconds( $call ) );
		$is_voice           = ! in_array( (string) $call->service_type, array( 'chat_widget', 'chat_button' ), true );
		$how_label          = SiteStaffr_Call_Manager::how_label( (string) $call->service_type );
		$how_icon           = SiteStaffr_Call_Manager::how_icon( (string) $call->service_type );
		$is_form            = SiteStaffr_Call_Manager::is_form( (string) $call->service_type );
		$ended_label        = self::ended_label( isset( $call->ended_by ) ? (string) $call->ended_by : '' );
		$source_page_title  = isset( $call->source_page_title ) ? trim( (string) $call->source_page_title ) : '';
		// Only the scoped shape carries an expiry; a legacy link has no date to show.
		$link_until = $expiry > 0 ? wp_date( 'F j', $expiry ) : '';
		// The letterhead every owner PDF shares (#643), drawn for paper only.
		$paper = SiteStaffr_Paper::letterhead( time(), $started_ts );

		// Enqueued so the template's wp_head() outputs them (inside the App, its wp_print_styles()).
		wp_enqueue_style(
			'sitestaffr-fonts',
			SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css',
			array(),
			SITESTAFFR_VERSION
		);
		wp_enqueue_style(
			'sitestaffr-leads-page',
			SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-leads-page.css',
			array( 'sitestaffr-fonts' ),
			SITESTAFFR_VERSION
		);
		wp_enqueue_style(
			SiteStaffr_Paper::HANDLE,
			SITESTAFFR_PLUGIN_URL . SiteStaffr_Paper::STYLE,
			array( 'sitestaffr-leads-page' ),
			SITESTAFFR_VERSION
		);
		wp_add_inline_style(
			SiteStaffr_Paper::HANDLE,
			SiteStaffr_Paper::page_css(
				SiteStaffr_Paper::foot_line(
					$business_name,
					'' !== $person['name']
						/* translators: %s: the visitor's name. Printed at the foot of every page. */
						? sprintf( __( 'Conversation with %s', 'sitestaffr' ), $person['name'] )
						: __( 'Conversation', 'sitestaffr' )
				)
			)
		);
		wp_enqueue_style(
			'sitestaffr-conversation-share',
			SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-conversation-share.css',
			array( SiteStaffr_Paper::HANDLE ),
			SITESTAFFR_VERSION
		);

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/transcript-viewer.php';
		exit;
	}

	/** When the conversation started, as a Unix timestamp, or 0. */
	private function call_timestamp( $call ) {
		if ( ! empty( $call->started_at ) && $call->started_at > 0 ) {
			$timestamp = (int) $call->started_at;

			// Milliseconds to seconds.
			if ( $timestamp > 9999999999 ) {
				$timestamp = (int) floor( $timestamp / 1000 );
			}
			return $timestamp;
		}

		if ( ! empty( $call->created_at ) ) {
			// created_at is MySQL DATETIME stored as UTC.
			$ts = strtotime( $call->created_at . ' UTC' );
			return $ts ? (int) $ts : 0;
		}

		return 0;
	}

	/**
	 * The person this conversation was with: the lead columns first, then the labeled
	 * lines in the recap. Phone and email come back '' when unusable as a button.
	 *
	 * @param object $call         Call row.
	 * @param array  $summary_data From parse_summary_data().
	 * @return array{name: string, phone: string, tel: string, email: string}
	 */
	public static function person( $call, array $summary_data ) {
		$pick = static function ( $column, $key ) use ( $call, $summary_data ) {
			$value = isset( $call->$column ) ? trim( (string) $call->$column ) : '';
			return '' !== $value ? $value : trim( (string) ( isset( $summary_data[ $key ] ) ? $summary_data[ $key ] : '' ) );
		};

		$phone = $pick( 'lead_phone', 'phone' );
		$tel   = preg_replace( '/[^0-9+]/', '', $phone );
		$email = $pick( 'lead_email', 'email' );

		return array(
			'name'  => $pick( 'lead_name', 'visitor_name' ),
			'phone' => strlen( $tel ) >= 7 ? $phone : '',
			'tel'   => strlen( $tel ) >= 7 ? $tel : '',
			'email' => SiteStaffr_Leads::mailto_email( $email ),
		);
	}

	/** "2 min 20 s", "45 s", or '' with no duration. */
	public static function duration_words( $duration ) {
		$duration = absint( $duration );
		if ( ! $duration ) {
			return '';
		}
		$minutes = (int) floor( $duration / 60 );
		$seconds = $duration % 60;
		if ( ! $minutes ) {
			/* translators: %d: seconds. */
			return sprintf( __( '%d s', 'sitestaffr' ), $seconds );
		}
		if ( ! $seconds ) {
			/* translators: %d: minutes. */
			return sprintf( __( '%d min', 'sitestaffr' ), $minutes );
		}
		/* translators: 1: minutes, 2: seconds. */
		return sprintf( __( '%1$d min %2$d s', 'sitestaffr' ), $minutes, $seconds );
	}

	/**
	 * How the conversation ended, in the same allowlist as the admin detail view, or ''.
	 *
	 * @param string $ended_by The call's ended_by value.
	 * @return string
	 */
	public static function ended_label( $ended_by ) {
		$labels = array(
			'ai_ended'     => __( 'your agent wrapped up', 'sitestaffr' ),
			'visitor_left' => __( 'the visitor left', 'sitestaffr' ),
			'timed_out'    => __( 'it timed out after no activity', 'sitestaffr' ),
			'link_clicked' => __( 'the visitor clicked a link', 'sitestaffr' ),
			'abuse'        => __( 'the AI ended it (abusive messages)', 'sitestaffr' ),
		);
		return isset( $labels[ $ended_by ] ) ? $labels[ $ended_by ] : '';
	}

	/** The labeled fields, and the first unlabeled line as the summary, from the AI summary HTML. */
	private function parse_summary_data( $summary_html ) {
		$data = array(
			'visitor_name' => '',
			'phone'        => '',
			'email'        => '',
			'reason'       => '',
			'followup'     => '',
			'summary_text' => '',
		);

		if ( empty( $summary_html ) ) {
			return $data;
		}

		$summary_html = stripslashes( $summary_html );

		if ( preg_match( '/Name:\s*([^\n<]+)/i', $summary_html, $matches ) ) {
			$data['visitor_name'] = trim( $matches[1] );
		} elseif ( preg_match( '/<strong>([^<]+)<\/strong>/i', $summary_html, $matches ) ) {
			$data['visitor_name'] = trim( $matches[1] );
		}

		if ( preg_match( '/Phone:\s*([^\n<]+)/i', $summary_html, $matches ) ) {
			$data['phone'] = trim( $matches[1] );
		}

		if ( preg_match( '/Email:\s*([^\n<]+)/i', $summary_html, $matches ) ) {
			$data['email'] = trim( $matches[1] );
		}

		if ( preg_match( '/Reason(?:\s+for\s+call)?:\s*([^\n<]+)/i', $summary_html, $matches ) ) {
			$data['reason'] = trim( $matches[1] );
		}

		if ( preg_match( '/Suggested\s+follow[- ]?up:\s*([^\n<]+)/i', $summary_html, $matches ) ) {
			$data['followup'] = trim( $matches[1] );
		}

		$stripped = wp_strip_all_tags( $summary_html );
		$lines    = preg_split( '/\r?\n/', $stripped );

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue;
			}
			if ( preg_match( '/^(Name|Phone|Email|Reason(?:\s+for\s+call)?|Suggested\s+follow[- ]?up):\s*/i', $line ) ) {
				continue;
			}
			$data['summary_text'] = $line;
			break;
		}

		return $data;
	}
}
