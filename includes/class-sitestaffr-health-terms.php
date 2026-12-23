<?php
/**
 * The health data terms a medical practice accepts (plugin #765, middleware #562; approved mockups
 * 1 to 3 of 2026-11-19): whether the site handles patient information, whether the current version
 * is accepted, and the three ways to accept (the setup wizard, the App, a link sent to the person
 * who can sign).
 *
 * The acceptance record lives on the middleware, never only here, so a site admin cannot edit it.
 * This class only asks for it (status) and sends acceptances (accept), over the signed per-site
 * channel SiteStaffr_App_Codes::post() uses.
 *
 * The terms text is includes/health-terms/terms-<version>.html. The middleware holds a byte-for-byte
 * copy and refuses an acceptance whose hash is not the one it knows, so what a person read is what
 * the record says they accepted.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Health_Terms {

	const VERSION = '1.0';

	/** sha256 of includes/health-terms/terms-1.0.html; the middleware checks the same value. */
	const SHA256 = 'f4e35dd54556261e548b28d9f61f36ad51223f7d8545bf1f5cbc6dddb460fc7c';

	/** '1' when patients may share health details here, '0' when the practice said no. */
	const FLAG_OPTION = 'sitestaffr_handles_patient_info';

	/** '1' once the middleware has the flag as it stands here. */
	const FLAG_SYNCED_OPTION = 'sitestaffr_handles_patient_info_synced';

	/** The last status the middleware gave, with checked_at. A display cache only. */
	const STATUS_OPTION = 'sitestaffr_health_terms_status';

	/** How long a status is shown before asking again. */
	const STATUS_TTL = 600;

	/** The pending invitation: id (bumped per send, so only the newest link works), name, email, exp. */
	const INVITE_OPTION = 'sitestaffr_health_terms_invite';

	const INVITE_SCOPE = 'health-terms-invite';

	const INVITE_QUERY = 'sitestaffr_health_terms';

	const INVITE_TTL = 1209600; // 14 days.

	const MAX_NAME = 100;

	/* ---------------------------------------------------------------------------------------------
	 * The text.
	 * ------------------------------------------------------------------------------------------- */

	/** @return string Absolute path of the current version's text. */
	public static function terms_path() {
		return __DIR__ . '/health-terms/terms-' . self::VERSION . '.html';
	}

	/**
	 * The terms as shipped, or '' when the file is missing or not the text the middleware knows
	 * (nothing may be accepted then).
	 *
	 * @return string Trusted HTML from the plugin's own file.
	 */
	public static function terms_html() {
		$path = self::terms_path();
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$html = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file.
		return hash_equals( self::SHA256, hash( 'sha256', $html ) ) ? $html : '';
	}

	/* ---------------------------------------------------------------------------------------------
	 * Whether this site handles patient information.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Whether patients may share health details here. Read on every lead email, so it never waits on
	 * the network: the middleware's yes is copied here whenever a status comes back.
	 *
	 * @return bool
	 */
	public static function handles_patient_info() {
		return '1' === (string) get_option( self::FLAG_OPTION, '' );
	}

	/** @return bool Whether the practice has answered the wizard's question either way. */
	public static function answered() {
		return in_array( (string) get_option( self::FLAG_OPTION, '' ), array( '0', '1' ), true );
	}

	/**
	 * The practice's answer: saved here first, then sent to the middleware (which turns on the AI's
	 * rule against asking for medical details). A failed send is retried by sync_flag().
	 *
	 * @param bool $yes Patients may share health details.
	 * @return bool Whether the middleware has it now.
	 */
	public static function set_handles_patient_info( $yes ) {
		$changed = ( $yes ? '1' : '0' ) !== (string) get_option( self::FLAG_OPTION, '' ) && ( $yes || self::handles_patient_info() );
		update_option( self::FLAG_OPTION, $yes ? '1' : '0', false );
		if ( $changed ) {
			self::purge_pages();
		}
		update_option( self::FLAG_SYNCED_OPTION, '0', false );
		delete_option( self::STATUS_OPTION );
		return self::sync_flag();
	}

	/**
	 * Sends the flag when the middleware does not have it yet.
	 *
	 * @return bool
	 */
	public static function sync_flag() {
		if ( ! self::answered() ) {
			return true;
		}
		if ( '1' === (string) get_option( self::FLAG_SYNCED_OPTION, '' ) ) {
			return true;
		}
		$body = self::post( '/api/health-terms/flag', array( 'handles_patient_info' => self::handles_patient_info() ) );
		if ( is_wp_error( $body ) ) {
			return false;
		}
		update_option( self::FLAG_SYNCED_OPTION, '1', false );
		return true;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Status.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Where the terms stand, from the middleware (cached STATUS_TTL).
	 *
	 * @param bool $fresh Ask now, whatever the cache.
	 * @return array{handles:bool, accepted:bool, record:array|null, invite:array|null, checked:bool}
	 *         `checked` is false when the middleware could not be asked and nothing is cached.
	 */
	public static function status( $fresh = false ) {
		$cached = get_option( self::STATUS_OPTION, null );
		if ( ! $fresh && is_array( $cached ) && isset( $cached['checked_at'] ) && time() - (int) $cached['checked_at'] < self::STATUS_TTL ) {
			return self::shape( $cached );
		}
		if ( ! $fresh && get_transient( self::STATUS_OPTION . '_down' ) ) {
			return is_array( $cached ) ? self::shape( $cached ) : self::shape( array( 'checked' => false ) );
		}
		self::sync_flag();
		$body = self::post( '/api/health-terms/status', array() );
		if ( is_wp_error( $body ) ) {
			// The Account tab asks on every load: don't let each one wait out the timeout again.
			set_transient( self::STATUS_OPTION . '_down', 1, MINUTE_IN_SECONDS );
			return is_array( $cached ) ? self::shape( $cached ) : self::shape( array( 'checked' => false ) );
		}
		$state = self::from_body( $body );
		$state['checked_at'] = time();
		update_option( self::STATUS_OPTION, $state, false );
		if ( $state['handles'] && ! self::handles_patient_info() && '1' === (string) get_option( self::FLAG_SYNCED_OPTION, '1' ) ) {
			// SiteStaffr marked this practice (an existing client who never saw the wizard's question).
			update_option( self::FLAG_OPTION, '1', false );
			update_option( self::FLAG_SYNCED_OPTION, '1', false );
			self::purge_pages();
		}
		return self::shape( $state );
	}

	/**
	 * The hourly tick: a practice SiteStaffr marks gets its protections (the AI's rule, the chat
	 * line, the bare lead emails) within the hour, not only when someone opens a terms screen.
	 */
	public static function refresh() {
		self::status();
	}

	/**
	 * The chat line is part of each page, so a cached page keeps the old answer until it is purged.
	 */
	private static function purge_pages() {
		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
			LiteSpeed_Cache_API::purge_all();
		}
		if ( function_exists( 'has_action' ) && has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin hook.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}

	/**
	 * A middleware /status body as a state. Pure, for tests.
	 *
	 * @param array $body Decoded body.
	 * @return array
	 */
	public static function from_body( array $body ) {
		$record = isset( $body['record'] ) && is_array( $body['record'] ) ? $body['record'] : null;
		$invite = isset( $body['invite'] ) && is_array( $body['invite'] ) ? $body['invite'] : null;
		return array(
			'handles'  => ! empty( $body['handles_patient_info'] ),
			'accepted' => ! empty( $body['accepted'] ) && null !== $record,
			'record'   => $record ? self::clean_record( $record ) : null,
			'invite'   => $invite ? self::clean_invite( $invite ) : null,
			'checked'  => true,
		);
	}

	/**
	 * A cached state with every key present.
	 *
	 * @param array $state Stored or built state.
	 * @return array
	 */
	private static function shape( array $state ) {
		return array(
			'handles'  => ! empty( $state['handles'] ) || self::handles_patient_info(),
			'accepted' => ! empty( $state['accepted'] ),
			'record'   => isset( $state['record'] ) && is_array( $state['record'] ) ? $state['record'] : null,
			'invite'   => isset( $state['invite'] ) && is_array( $state['invite'] ) ? $state['invite'] : null,
			'checked'  => ! isset( $state['checked'] ) || ! empty( $state['checked'] ),
		);
	}

	/**
	 * Only the fields a receipt shows, as plain strings.
	 *
	 * @param array $record The middleware's record.
	 * @return array
	 */
	public static function clean_record( array $record ) {
		$out = array();
		foreach ( array( 'name', 'title', 'email_masked', 'practice_name', 'accepted_at', 'terms_version', 'confirmed_by', 'confirmed_to' ) as $key ) {
			$out[ $key ] = isset( $record[ $key ] ) && is_scalar( $record[ $key ] ) ? sanitize_text_field( (string) $record[ $key ] ) : '';
		}
		return $out;
	}

	/**
	 * @param array $invite The middleware's pending invitation.
	 * @return array
	 */
	private static function clean_invite( array $invite ) {
		$out = array();
		foreach ( array( 'name', 'email_masked', 'sent_by_name', 'sent_at', 'expires_at' ) as $key ) {
			$out[ $key ] = isset( $invite[ $key ] ) && is_scalar( $invite[ $key ] ) ? sanitize_text_field( (string) $invite[ $key ] ) : '';
		}
		return $out;
	}

	/**
	 * Whether the App shows "To accept": patients share health details and the current version is
	 * not accepted. Unknown (middleware down, nothing cached) counts as not accepted.
	 *
	 * @param array|null $status status(), or null to read it.
	 * @return bool
	 */
	public static function needs_acceptance( $status = null ) {
		$status = is_array( $status ) ? $status : self::status();
		return ! empty( $status['handles'] ) && empty( $status['accepted'] );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Accepting.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Checks what a person typed on any of the three screens.
	 *
	 * @param array $post Submitted fields (unslashed).
	 * @return array{name:string,title:string,authority:bool}|WP_Error
	 */
	public static function fields_from( array $post ) {
		$name  = isset( $post['ht_name'] ) && is_string( $post['ht_name'] ) ? self::clean_name( $post['ht_name'] ) : '';
		$title = isset( $post['ht_title'] ) && is_string( $post['ht_title'] ) ? self::clean_name( $post['ht_title'] ) : '';
		$auth  = isset( $post['ht_authority'] ) && '1' === (string) $post['ht_authority'];
		if ( '' === $name ) {
			return new WP_Error( 'ht_name', __( 'Please enter your full name.', 'sitestaffr' ) );
		}
		if ( '' === $title ) {
			return new WP_Error( 'ht_title', __( 'Please enter your title.', 'sitestaffr' ) );
		}
		if ( ! $auth ) {
			return new WP_Error( 'ht_authority', __( 'Please confirm you are authorized to accept for the practice.', 'sitestaffr' ) );
		}
		return array(
			'name'      => $name,
			'title'     => $title,
			'authority' => true,
		);
	}

	/**
	 * A name or title: one line, no control characters, at most MAX_NAME characters.
	 *
	 * @param string $raw Typed value.
	 * @return string
	 */
	public static function clean_name( $raw ) {
		$value = sanitize_text_field( (string) $raw );
		$value = preg_replace( '/[\p{Cc}\p{Cf}]+/u', '', $value );
		$value = trim( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_NAME, 'UTF-8' ) : substr( $value, 0, self::MAX_NAME );
	}

	/**
	 * Sends an acceptance. The middleware writes the record (append-only) and emails the copy.
	 *
	 * @param string $method  `wizard`, `app` or `invite`.
	 * @param array  $fields  fields_from().
	 * @param array  $proof   wizard: email (the signed-in admin's); app and invite: challenge_id, code.
	 * @return array|WP_Error The record (clean_record()), or the middleware's error code.
	 */
	public static function accept( $method, array $fields, array $proof ) {
		if ( ! in_array( $method, array( 'wizard', 'app', 'invite' ), true ) || empty( $fields['authority'] ) ) {
			return new WP_Error( 'invalid_input' );
		}
		if ( '' === self::terms_html() ) {
			return new WP_Error( 'terms_mismatch' );
		}
		$body = array(
			'method'        => $method,
			'name'          => (string) $fields['name'],
			'title'         => (string) $fields['title'],
			'practice_name' => self::practice_name(),
			'authority'     => true,
			'terms_version' => self::VERSION,
			'terms_sha256'  => self::SHA256,
		);
		$ip = self::client_ip();
		if ( '' !== $ip ) {
			$body['ip'] = $ip;
		}
		if ( 'wizard' === $method ) {
			$email = isset( $proof['email'] ) ? sanitize_email( (string) $proof['email'] ) : '';
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'invalid_input' );
			}
			$body['email'] = $email;
		} else {
			$challenge = isset( $proof['challenge_id'] ) && is_string( $proof['challenge_id'] ) ? $proof['challenge_id'] : '';
			$code      = isset( $proof['code'] ) && is_string( $proof['code'] ) ? $proof['code'] : '';
			if ( ! preg_match( '/^[0-9a-f]{32}\z/', $challenge ) || ! preg_match( '/^\d{6}\z/', $code ) ) {
				return new WP_Error( 'invalid_or_expired_code' );
			}
			$body['challenge_id'] = $challenge;
			$body['code']         = $code;
		}

		$answer = self::post( '/api/health-terms/accept', $body );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$record = isset( $answer['record'] ) && is_array( $answer['record'] ) ? self::clean_record( $answer['record'] ) : null;
		if ( null === $record ) {
			return new WP_Error( 'unreachable' );
		}
		if ( 'invite' === $method ) {
			// Keep the id: a reset counter would let an old link open the next invitation.
			$done = get_option( self::INVITE_OPTION, array() );
			update_option( self::INVITE_OPTION, array( 'id' => is_array( $done ) && isset( $done['id'] ) ? absint( $done['id'] ) : 0 ), false );
		}
		$state = array(
			'handles'    => true,
			'accepted'   => true,
			'record'     => $record,
			'invite'     => null,
			'checked'    => true,
			'checked_at' => time(),
		);
		update_option( self::STATUS_OPTION, $state, false );
		return $record;
	}

	/** @return string The practice's name as the terms name it. */
	public static function practice_name() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$name     = is_array( $settings ) && ! empty( $settings['business_name'] ) ? stripslashes( (string) $settings['business_name'] ) : (string) get_bloginfo( 'name' );
		return self::clean_name( $name );
	}

	/**
	 * The address the request came from. REMOTE_ADDR only: a forwarded header is the visitor's to
	 * write, and the record must not carry what they typed.
	 *
	 * @return string '' when not a valid address.
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated below.
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/* ---------------------------------------------------------------------------------------------
	 * Sending it to the person who can accept (mockup 3).
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Sends the invitation: a new link (any older one stops working) and the middleware's email.
	 *
	 * @param string $name    Their name.
	 * @param string $email   Their email.
	 * @param string $sent_by Who sent it, as the email and page say.
	 * @return array|WP_Error The pending invite (clean), or an error code.
	 */
	public static function send_invite( $name, $email, $sent_by ) {
		$name    = self::clean_name( $name );
		$email   = sanitize_email( (string) $email );
		$sent_by = self::clean_name( $sent_by );
		if ( '' === $name ) {
			return new WP_Error( 'ht_name', __( 'Please enter their name.', 'sitestaffr' ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'ht_email', __( 'Please enter a valid email address.', 'sitestaffr' ) );
		}
		$before = get_option( self::INVITE_OPTION, array() );
		$id     = ( is_array( $before ) && isset( $before['id'] ) ? absint( $before['id'] ) : 0 ) + 1;
		$link   = SiteStaffr_Magic_Link::generate_scoped_url( self::INVITE_SCOPE, $id, self::INVITE_QUERY, self::INVITE_TTL );
		if ( '' === $link ) {
			return new WP_Error( 'unreachable' );
		}
		// The new id first: if the email then fails, the old link is already dead, never two live.
		update_option(
			self::INVITE_OPTION,
			array(
				'id'      => $id,
				'name'    => $name,
				'email'   => strtolower( $email ),
				'sent_by' => $sent_by,
				'sent_at' => time(),
				'exp'     => time() + self::INVITE_TTL,
			),
			false
		);
		$answer = self::post(
			'/api/health-terms/invite',
			array(
				'name'          => $name,
				'email'         => $email,
				'sent_by_name'  => $sent_by,
				'practice_name' => self::practice_name(),
				'link_url'      => $link,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		delete_option( self::STATUS_OPTION );
		return isset( $answer['invite'] ) && is_array( $answer['invite'] ) ? self::clean_invite( $answer['invite'] ) : array();
	}

	/**
	 * The pending invitation a signed link opens, if the link is the newest one and still live.
	 *
	 * @param array $get The request's query values (unslashed).
	 * @return array|null id, name, email, sent_by, sent_at, exp.
	 */
	public static function invite_from_link( array $get ) {
		$id  = isset( $get[ self::INVITE_QUERY ] ) && is_scalar( $get[ self::INVITE_QUERY ] ) ? absint( $get[ self::INVITE_QUERY ] ) : 0;
		$exp = isset( $get['exp'] ) && is_scalar( $get['exp'] ) ? (int) $get['exp'] : 0;
		$sig = isset( $get['sig'] ) && is_string( $get['sig'] ) ? $get['sig'] : '';
		if ( ! $id || ! SiteStaffr_Magic_Link::verify_scoped( self::INVITE_SCOPE, $id, $exp, $sig ) ) {
			return null;
		}
		$invite = get_option( self::INVITE_OPTION, array() );
		if ( ! is_array( $invite ) || ! isset( $invite['id'], $invite['email'], $invite['exp'] ) || absint( $invite['id'] ) !== $id || (int) $invite['exp'] < time() ) {
			return null;
		}
		return $invite;
	}

	/**
	 * A code for accepting in the App, sent to the signed-in pass's address. It is a terms-only code
	 * (middleware #562): it cannot open the App, and an App sign-in code cannot accept the terms.
	 *
	 * @param string $email The pass's address; the middleware refuses one not on Who can sign in.
	 * @return array{challenge_id:string,sent_to:string}|WP_Error
	 */
	public static function send_app_code( $email ) {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		if ( false === strpos( $email, '@' ) ) {
			return new WP_Error( 'invalid_recipient' );
		}
		return self::challenge_from( self::post( '/api/health-terms/app-code', array( 'email' => $email ) ) );
	}

	/**
	 * Asks the middleware to send a code to the pending invite's address (only there).
	 *
	 * @return array{challenge_id:string,sent_to:string}|WP_Error
	 */
	public static function send_invite_code() {
		return self::challenge_from( self::post( '/api/health-terms/invite-code', array() ) );
	}

	/**
	 * A send-code answer, trusted only when its challenge has the middleware's shape.
	 *
	 * @param array|WP_Error $body The middleware's answer.
	 * @return array{challenge_id:string,sent_to:string}|WP_Error
	 */
	private static function challenge_from( $body ) {
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! isset( $body['challenge_id'] ) || ! is_string( $body['challenge_id'] ) || ! preg_match( '/^[0-9a-f]{32}\z/', $body['challenge_id'] ) ) {
			return new WP_Error( 'unreachable' );
		}
		return array(
			'challenge_id' => $body['challenge_id'],
			'sent_to'      => isset( $body['sent_to'] ) && is_string( $body['sent_to'] ) ? sanitize_text_field( $body['sent_to'] ) : '',
		);
	}

	/**
	 * The chat window's line asking visitors not to share medical details (terms section 4(a)),
	 * or '' for a site whose visitors are not patients.
	 *
	 * @return string Plain text; the scripts set it as text, never as HTML.
	 */
	public static function chat_note() {
		return self::handles_patient_info() ? __( 'Please don\'t share medical details here, such as symptoms, conditions or insurance.', 'sitestaffr' ) : '';
	}

	/**
	 * Marks a conversation's business_info for a practice, so the middleware turns on the AI's rule
	 * never to ask about health (terms section 4(a); middleware #562). Server-side per request only.
	 *
	 * @param array $business_info What the chat or voice request sends.
	 * @return array
	 */
	public static function attach_flag( array $business_info ) {
		unset( $business_info['handles_patient_info'] );
		if ( self::handles_patient_info() ) {
			$business_info['handles_patient_info'] = true;
		}
		return $business_info;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The date and time of an acceptance, as a receipt shows it, in the site's time zone.
	 *
	 * @param string $iso UTC timestamp.
	 * @return string
	 */
	public static function when( $iso ) {
		$ts = strtotime( (string) $iso );
		return $ts ? wp_date( 'M j, Y, g:i A', $ts ) : '';
	}

	/**
	 * A middleware error as words for the person.
	 *
	 * @param WP_Error $error From accept(), send_invite() or send_invite_code().
	 * @return string
	 */
	public static function message( WP_Error $error ) {
		switch ( $error->get_error_code() ) {
			case 'ht_name':
			case 'ht_title':
			case 'ht_authority':
			case 'ht_email':
				return $error->get_error_message();
			case 'invalid_or_expired_code':
				return __( 'That code didn\'t work. Check it, or send a new one.', 'sitestaffr' );
			case 'codes_paused':
				return __( 'Too many wrong codes. Codes are paused for a while; try again later.', 'sitestaffr' );
			case 'too_many_codes':
			case 'too_many_invites':
			case 'too_many_requests':
				return __( 'That has been tried too many times today. Try again tomorrow.', 'sitestaffr' );
			case 'terms_mismatch':
				return __( 'These terms are out of date. Update SiteStaffr, then try again.', 'sitestaffr' );
			case 'invalid_recipient':
				return __( 'Your email is no longer on the list of people who can sign in, so it can\'t accept the terms.', 'sitestaffr' );
			case 'no_invite':
			case 'invite_expired':
				return __( 'This link has expired. Ask for a new one.', 'sitestaffr' );
			case 'invalid_input':
				return __( 'Something in the form wasn\'t accepted. Check it and try again.', 'sitestaffr' );
			default:
				return __( 'We couldn\'t reach SiteStaffr right now. Try again in a minute.', 'sitestaffr' );
		}
	}

	/**
	 * One signed POST to the middleware (SiteStaffr_App_Codes::post()).
	 *
	 * @param string $path   Route.
	 * @param array  $fields Body.
	 * @return array|WP_Error
	 */
	private static function post( $path, array $fields ) {
		return SiteStaffr_App_Codes::post( $path, $fields );
	}
}
