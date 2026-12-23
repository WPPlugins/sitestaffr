<?php
/**
 * The public route a form on a page posts to (#466): POST /wp-json/sitestaffr/v1/form-submit.
 *
 * Why there is no nonce (decided for #466, reviewed in the release security review):
 * - The request acts for nobody. It cannot read, change or delete anything; it can only add one
 *   lead, which is exactly what any visitor may do by filling the form. A forged cross-site
 *   POST gains an attacker nothing a direct POST would not.
 * - Pages with forms are served from page caches. A nonce printed into a cached page goes stale
 *   after 12 to 24 hours and every later visitor's lead would be refused, silently.
 * - REST cookie auth is never used here (no X-WP-Nonce), so a logged-in owner's session is not
 *   involved either; the handler never calls current_user_can().
 * What protects it instead: a body size cap, a same-site Origin or Referer when the browser sends
 * one, a honeypot, the ban list, a minimum fill time, per-device, per-address and per-site rate
 * limits, strict validation against the stored form, one lead per identical send, and the optional
 * Turnstile or reCAPTCHA check. Only forms that were shown on a page are accepted. permission_callback is '__return_true', the
 * same as the existing public /widget-token route.
 *
 * It never asks about billing: forms work on every plan, paused or not.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Form_Endpoint {

	const NAMESPACE_V1 = 'sitestaffr/v1';
	const ROUTE        = '/form-submit';
	/** #692: a page reports that its spam check could not load. Counts one; changes nothing else. */
	const FAILED_ROUTE   = '/form-check-failed';
	const FAILED_MAX_BODY = 1024;

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			self::FAILED_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'check_failed' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Whether the request names this site, or no site at all. A browser sends Origin with every
	 * fetch POST, so a form on someone else's page that posts here is caught; a script that forges the
	 * header gains nothing it could not do by posting directly. A request with neither header is let
	 * through: some privacy tools strip both, and a real lead must not be lost to that.
	 *
	 * This site is: the host this request reached (Host), the home and site addresses, and any host
	 * added through the `sitestaffr_spam_allowed_hosts` filter.
	 */
	private static $pending_claim       = null;
	private static $shutdown_registered = false;

	/** Gives back a duplicate claim whose lead was not saved. Also runs at shutdown. */
	public static function release_pending_claim() {
		if ( null !== self::$pending_claim ) {
			SiteStaffr_Public_Request_Guards::form_release( self::$pending_claim );
			self::$pending_claim = null;
		}
	}

	private static function is_same_site() {
		$null_origin = false;
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $header ) {
			$value = isset( $_SERVER[ $header ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) : '';
			if ( 'null' === strtolower( $value ) ) {
				$null_origin = true;
				continue;
			}
			if ( '' === $value ) {
				continue;
			}
			$host = wp_parse_url( $value, PHP_URL_HOST );
			$host = is_string( $host ) ? SiteStaffr_Spam_Check::normalize_host( $host ) : '';
			if ( '' === $host ) {
				return false;
			}
			$allowed = SiteStaffr_Spam_Check::allowed_hosts();
			$own     = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			$own     = SiteStaffr_Spam_Check::normalize_host( preg_replace( '/:\d+$/', '', $own ) );
			if ( '' !== $own ) {
				$allowed[] = $own;
			}
			return in_array( $host, $allowed, true );
		}
		// A page's own fetch always names its origin. "null" is a sandboxed frame or a file, and with
		// no Referer on this site to vouch for it, it is another site.
		return ! $null_origin;
	}

	/** A form that exists, has fields, and has been shown on a page; null otherwise. */
	private static function page_form( $key ) {
		$form = '' !== $key ? SiteStaffr_Forms::get( $key ) : null;
		if ( ! is_array( $form ) || empty( SiteStaffr_Forms::resolved_fields( $form ) ) ) {
			return null;
		}
		if ( SiteStaffr_Forms::is_on_page( $key ) ) {
			return $form;
		}
		// Not marked yet, but a post's content carries it (a page cached since before the mark existed).
		if ( class_exists( 'SiteStaffr_Form_Renderer' ) && ! empty( SiteStaffr_Form_Renderer::pages_by_form()[ $key ] ) ) {
			SiteStaffr_Forms::mark_on_page( $key );
			return $form;
		}
		return null;
	}

	/**
	 * A page's script says its spam check could not load (the form was refused, or kept as Not
	 * verified). Without this a wrong site key goes unnoticed. It only adds one to a capped 24 hour
	 * count for the Spam protection card (3 an hour per address), and always answers the same. A page
	 * that names a check other than the saved one is a cached copy from before a change: not counted,
	 * so it cannot blame the new site key.
	 */
	public static function check_failed( $request ) {
		$done = new WP_REST_Response( array( 'ok' => true ), 200 );
		if ( strlen( (string) $request->get_body() ) > self::FAILED_MAX_BODY || ! self::is_same_site() || 'none' === SiteStaffr_Spam_Check::provider() ) {
			return $done;
		}
		$params = $request->get_json_params();
		$key    = is_array( $params ) && isset( $params['form_key'] ) && is_string( $params['form_key'] ) ? sanitize_key( $params['form_key'] ) : '';
		if ( null === self::page_form( $key ) ) {
			return $done;
		}
		if ( ( isset( $params['check_provider'] ) || isset( $params['check_site_key'] ) ) && ! SiteStaffr_Spam_Check::is_current_check( isset( $params['check_provider'] ) ? $params['check_provider'] : null, isset( $params['check_site_key'] ) ? $params['check_site_key'] : null ) ) {
			return $done;
		}

		$pair     = SiteStaffr_Public_Request_Guards::client_ip_pair();
		$remote   = isset( $pair['remote'] ) ? (string) $pair['remote'] : '';
		$prefixes = SiteStaffr_Public_Request_Guards::ipv6_prefixes( $remote );
		$host     = null === $prefixes ? $remote : $prefixes['48'];
		if (
			'' !== $host
			&& SiteStaffr_Public_Request_Guards::form_bucket_open( 'beacon', $host )
			&& SiteStaffr_Public_Request_Guards::form_bucket_open( 'check_fail', 'all' )
			&& SiteStaffr_Public_Request_Guards::form_bucket_hit( 'beacon', $host ) <= SiteStaffr_Public_Request_Guards::FORM_LIMITS['beacon'][0]
		) {
			SiteStaffr_Public_Request_Guards::form_bucket_hit( 'check_fail', 'all' );
		}
		return $done;
	}

	public static function handle( $request ) {
		if ( strlen( (string) $request->get_body() ) > SiteStaffr_Form_Submissions::MAX_BODY_BYTES ) {
			return self::reply( 413, 'too_big', __( 'That is more than this form can take. Please shorten your answers.', 'sitestaffr' ) );
		}

		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		// The page's language (#701): it only picks which of SiteStaffr's own words answer.
		$lang = '';
		if ( isset( $params['page_lang'] ) && is_string( $params['page_lang'] ) && class_exists( 'SiteStaffr_Page_Language' ) ) {
			$lang = SiteStaffr_Page_Language::normalize( $params['page_lang'] );
			$lang = SiteStaffr_Page_Language::is_supported( $lang ) ? $lang : '';
		}

		$bot = self::reply( 403, 'bot', SiteStaffr_Forms::text( 'not_a_person', $lang, __( "We couldn't confirm you're a person. Please refresh the page and try again.", 'sitestaffr' ) ) );
		if ( ! self::is_same_site() ) {
			return $bot;
		}

		$key  = isset( $params['form_key'] ) && is_string( $params['form_key'] ) ? sanitize_key( $params['form_key'] ) : '';
		$form = self::page_form( $key );
		if ( null === $form ) {
			return self::reply( 404, 'gone', SiteStaffr_Forms::text( 'form_gone', $lang, __( 'This form is no longer available.', 'sitestaffr' ) ) );
		}

		// Honeypot and bans answer exactly like a success, so a bot learns nothing. The page's script
		// always sends the key (empty), so a request without it never came from the form: a hit. So
		// is a honeypot that is not a string (an array or object).
		if ( ! isset( $params['sitestaffr_hp'] ) || ! is_scalar( $params['sitestaffr_hp'] ) || '' !== trim( (string) $params['sitestaffr_hp'] ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$visitor_id = SiteStaffr_Public_Request_Guards::get_visitor_id();
		$pair       = SiteStaffr_Public_Request_Guards::client_ip_pair();
		$ip         = SiteStaffr_Public_Request_Guards::display_ip( $pair );
		// Both addresses are checked: the connecting one (a forged forwarded header cannot hide it)
		// and the claimed one (behind a proxy the connecting address is the edge, not the visitor).
		$remote = isset( $pair['remote'] ) ? (string) $pair['remote'] : '';
		if (
			SiteStaffr_Public_Request_Guards::is_banned_visitor( $visitor_id )
			|| ( '' !== $remote && SiteStaffr_Public_Request_Guards::is_banned_ip( $remote ) )
			|| ( '' !== $ip && SiteStaffr_Public_Request_Guards::is_banned_ip( $ip ) )
		) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$elapsed = isset( $params['elapsed_ms'] ) ? (int) $params['elapsed_ms'] : 0;
		if ( $elapsed < SiteStaffr_Form_Submissions::MIN_FILL_MS ) {
			return self::reply( 400, 'too_fast', SiteStaffr_Forms::text( 'too_fast', $lang, __( 'That was quick. Please check your answers and send again.', 'sitestaffr' ) ) );
		}

		$checked = SiteStaffr_Form_Submissions::validate( $form, isset( $params['answers'] ) && is_array( $params['answers'] ) ? $params['answers'] : array(), $lang );
		if ( ! empty( $checked['errors'] ) ) {
			return self::reply( 400, 'invalid', SiteStaffr_Forms::text( 'check_highlighted', $lang, __( 'Please check the highlighted answers.', 'sitestaffr' ) ), $checked['errors'] );
		}

		// Only valid submissions use up the budget, so a visitor's typos do not. This step only
		// READS the site ceiling and writes nothing for a refused request; the site budget is
		// charged below, after the spam check, so a refused bot never spends it.
		$busy = SiteStaffr_Forms::text( 'busy', $lang, __( "We're getting a lot of requests right now. Please try again in a little while, or call us.", 'sitestaffr' ) );
		if ( ! SiteStaffr_Public_Request_Guards::allow_form_submission( $pair, $visitor_id ) ) {
			return self::reply( 429, 'rate', $busy );
		}

		// The same answers from the same address within ten minutes are one lead: the visitor sees the
		// thank-you again and nothing more is written. The claim is given back on every path below that
		// does not save, so a send that was turned away can be tried again.
		$claim = hash_hmac( 'sha256', $key . '|' . $remote . '|' . wp_json_encode( $checked['clean'] ), wp_salt( 'auth' ) );
		if ( ! SiteStaffr_Public_Request_Guards::form_claim( $claim ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		// A crash between here and the save must not leave the claim answering the retry "thank you".
		self::$pending_claim = $claim;
		if ( ! self::$shutdown_registered ) {
			self::$shutdown_registered = true;
			register_shutdown_function( array( __CLASS__, 'release_pending_claim' ) );
		}

		// What the page says it was rendered with; verify() reads it only in the grace window.
		$rendered = isset( $params['check_provider'], $params['check_site_key'] ) && is_string( $params['check_provider'] ) && is_string( $params['check_site_key'] )
			? array( 'provider' => $params['check_provider'], 'site_key' => $params['check_site_key'] )
			: null;
		$check    = SiteStaffr_Spam_Check::verify(
			isset( $params['token'] ) && is_string( $params['token'] ) ? $params['token'] : '',
			$remote,
			$rendered,
			isset( $params['check_failed'] ) && true === $params['check_failed']
		);
		if ( SiteStaffr_Spam_Check::BOT === $check ) {
			self::release_pending_claim();
			return $bot;
		}

		// A lead kept only because Google gave an unclear refusal, or because the page could not load
		// reCAPTCHA while the keys have never worked here (#693; anyone can post either), is
		// saved as Not verified but kept cheap, in its own hourly bucket that never charges the shared
		// site budget below, and with no Salesforce push. Up to 30 an hour it gets the Not verified
		// email allowance; 31 to 120 are saved flagged throttled with no email; above 120 it is turned
		// away like a bot and nothing is written.
		$unclear   = SiteStaffr_Spam_Check::UNCLEAR === $check;
		$throttled = false;
		if ( $unclear ) {
			$lane = SiteStaffr_Public_Request_Guards::charge_form_unclear();
			if ( 'refused' === $lane ) {
				self::release_pending_claim();
				return $bot;
			}
			$throttled = 'quiet' === $lane;
			$check     = SiteStaffr_Spam_Check::NOT_VERIFIED;
		}

		// The site budget limits side effects, not acceptance: above 60 leads an hour the lead is
		// still saved (flagged) but sends no email and no CRM push; only the ceiling refuses.
		if ( ! $unclear ) {
			$charge = SiteStaffr_Public_Request_Guards::charge_form_site();
			if ( 'refused' === $charge ) {
				self::release_pending_claim();
				return self::reply( 429, 'rate', $busy );
			}
			$throttled = 'throttled' === $charge;
		}
		// A phone or email the owner banned (#647) answers "sent" and saves nothing. ⚠️ It must answer
		// exactly as a saved lead would at every step, or anyone could test which phones and emails are
		// on the owner's list: so it comes after every check and charge, and keeps the duplicate claim.
		$contact = SiteStaffr_Form_Submissions::lead_fields( $form, $checked['clean'] );
		if ( SiteStaffr_Ban_Manager::is_contact_banned( $contact['lead_phone'], $contact['lead_email'] ) ) {
			self::$pending_claim = null;
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$email_skipped = false;
		if ( ! $throttled ) {
			$email_skipped = ! SiteStaffr_Public_Request_Guards::allow_form_email( SiteStaffr_Spam_Check::NOT_VERIFIED !== $check );
		}
		if ( $throttled || $email_skipped ) {
			SiteStaffr_Form_Submissions::note_throttled();
		}

		$page_url = SiteStaffr_Public_Request_Guards::lead_page_url( isset( $params['page_url'] ) && is_string( $params['page_url'] ) ? $params['page_url'] : '' );
		$call_id  = SiteStaffr_Form_Submissions::submit(
			$form,
			$checked['clean'],
			array(
				'page_url'   => $page_url,
				'page_title' => self::page_title( $page_url ),
				'check'      => $check,
				'visitor_id' => $visitor_id,
				// Only an address that is really the visitor's (no forwarded claim, or one equal to
				// the connection's), else none: the Ban button bans whatever is stored here, behind a
				// CDN the connecting address is the edge, and a forwarded header can name anyone.
				'ip'         => SiteStaffr_Public_Request_Guards::form_lead_ip( $pair ),
				'throttled'     => $throttled,
				'email_skipped' => $email_skipped,
			)
		);
		if ( is_wp_error( $call_id ) ) {
			self::release_pending_claim();
			return self::reply( 500, 'error', SiteStaffr_Forms::text( 'msg_generic', $lang, __( 'Something went wrong. Please try again.', 'sitestaffr' ) ) );
		}
		self::$pending_claim = null;

		// A Not verified lead is never pushed to the CRM on its own: while the check cannot run (the
		// grace window, a wrong secret, an outage) anyone can post one. It is held for the owner, who
		// can send it from the lead with Retry Salesforce.
		$held = SiteStaffr_Spam_Check::NOT_VERIFIED === $check;
		if ( $held && class_exists( 'SiteStaffr_Salesforce' ) ) {
			SiteStaffr_Salesforce::hold( $call_id );
		}
		SiteStaffr_Form_Submissions::follow_up( $call_id, ! $throttled && ! $email_skipped, ! $throttled && ! $held );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/** The page's own title, looked up on this site (the browser's claim is never stored). */
	public static function page_title( $url ) {
		if ( '' === (string) $url || ! function_exists( 'url_to_postid' ) ) {
			return '';
		}
		$post_id = (int) url_to_postid( $url );
		// The address can be written to name any post by number. A locked page stays: a visitor may
		// have its password.
		if ( $post_id <= 0 || 'publish' !== get_post_status( $post_id ) || ! SiteStaffr_Knowledge_Manager::is_open_type( get_post_type( $post_id ) ) ) {
			return '';
		}
		return wp_strip_all_tags( (string) get_the_title( $post_id ) );
	}

	/** A refusal. $errors (field key => message) is added only for the "invalid" reply. */
	private static function reply( $status, $code, $message, $errors = null ) {
		$data = array(
			'ok'      => false,
			'code'    => $code,
			'message' => $message,
		);
		if ( null !== $errors ) {
			$data['errors'] = $errors;
		}
		return new WP_REST_Response( $data, $status );
	}
}
