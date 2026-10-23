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

		$call = SiteStaffr_Call_Manager::get_call_by_id( $call_id );

		if ( ! $call || ! empty( $call->deleted_at ) ) {
			status_header( 404 );
			wp_die(
				esc_html__( 'This conversation is no longer available.', 'sitestaffr' ),
				esc_html__( 'Not Found', 'sitestaffr' ),
				array( 'response' => 404 )
			);
		}

		// Prefixed name: the template reads it.
		$sitestaffr_transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );

		$formatted_date = $this->format_call_date( $call );

		$formatted_duration = ( ! empty( $call->call_duration ) && $call->call_duration > 0 )
			? $this->format_call_duration( $call->call_duration )
			: '';

		$settings      = get_option( 'sitestaffr_settings', array() );
		$business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : '';

		$logo_url = SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png';

		$summary_data = $this->parse_summary_data( $call->ai_summary );

		$ai_followup = ! empty( $call->ai_followup ) ? $call->ai_followup : '';

		// Enqueued so the template's wp_head() outputs it.
		wp_enqueue_style(
			'sitestaffr-transcript-viewer',
			SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-transcript-viewer.css',
			array(),
			SITESTAFFR_VERSION
		);

		include SITESTAFFR_PLUGIN_DIR . 'templates/public/transcript-viewer.php';
		exit;
	}

	/** A call's date in Eastern Time, like "March 6, 2026 2:30 PM EST". */
	private function format_call_date( $call ) {
		$timestamp = 0;

		if ( ! empty( $call->started_at ) && $call->started_at > 0 ) {
			$timestamp = (int) $call->started_at;

			// Milliseconds to seconds.
			if ( $timestamp > 9999999999 ) {
				$timestamp = (int) floor( $timestamp / 1000 );
			}
		}

		try {
			if ( $timestamp > 0 ) {
				$date = new DateTime( '@' . $timestamp );
			} elseif ( ! empty( $call->created_at ) ) {
				// created_at is MySQL DATETIME stored as UTC.
				$date = new DateTime( $call->created_at, new DateTimeZone( 'UTC' ) );
			} else {
				return '';
			}

			$date->setTimezone( new DateTimeZone( 'America/New_York' ) );
			return $date->format( 'F j, Y g:i A T' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	private function format_call_duration( $duration ) {
		$duration = absint( $duration );
		$minutes  = floor( $duration / 60 );
		$seconds  = $duration % 60;

		return sprintf( '%d:%02d', $minutes, $seconds );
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
