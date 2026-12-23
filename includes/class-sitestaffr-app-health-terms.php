<?php
/**
 * The SiteStaffr App's Health data terms screen (plugin #765; approved mockups 2 and 3 of
 * 2026-11-19): the Account row opens its own screen; Accept asks for a fresh code to the pass's own
 * address, which is the proof of who accepted; a receipt shows the record the middleware keeps.
 * "Not the person who can accept?" sends the terms to someone who can.
 *
 * The rules:
 *
 * - Both actions go through SiteStaffr_App::dispatch() as `change`s: a pass or a WordPress admin,
 *   app_csrf and the signer check.
 * - A pass always gets a new code, however recently it unlocked: the code is the record's proof,
 *   and the middleware checks it inside the acceptance (a code checked here first would be spent).
 * - A WordPress admin with no pass accepts as the signed-in admin, as in the setup wizard.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Health_Terms {

	const VIEWS = array( 'health-terms', 'health-terms-full', 'health-terms-send' );

	/** @return array<string,callable> The App actions this screen adds. */
	public static function handlers() {
		return array(
			'accept_health_terms' => array( __CLASS__, 'handle_accept' ),
			'send_health_terms'   => array( __CLASS__, 'handle_send' ),
		);
	}

	/**
	 * The screen's address, unlocked (with this request's `v`).
	 *
	 * @param string $view One of VIEWS.
	 * @return string
	 */
	public static function url( $view = 'health-terms' ) {
		return add_query_arg(
			array(
				'tab'  => 'account',
				'view' => in_array( $view, self::VIEWS, true ) ? $view : 'health-terms',
			),
			SiteStaffr_App::page_url()
		);
	}

	/** `accept_health_terms`, after dispatch() decided `ok`. Ends the request. */
	public static function handle_accept() {
		$access = SiteStaffr_App::access();
		if ( empty( $access['can_change'] ) ) {
			SiteStaffr_App::render_locked( false, SiteStaffr_App::message( 'locked' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatch() checked app_csrf.
		$post   = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$fields = SiteStaffr_Health_Terms::fields_from( $post );
		if ( is_wp_error( $fields ) ) {
			self::render( 'health-terms', array( 'message' => SiteStaffr_Health_Terms::message( $fields ), 'values' => $post ) );
		}

		$grant = SiteStaffr_App_Grants::from_request();
		if ( ! $grant && ! empty( $access['admin'] ) ) {
			$user   = wp_get_current_user();
			$record = SiteStaffr_Health_Terms::accept( 'wizard', $fields, array( 'email' => $user ? $user->user_email : '' ) );
			self::after_accept( $record, $fields, '', '' );
		}
		if ( ! is_array( $grant ) || empty( $grant['email'] ) ) {
			SiteStaffr_App::render_locked( false, SiteStaffr_App::message( 'locked' ) );
		}

		$mine      = strtolower( (string) $grant['email'] );
		$code      = isset( $post['code'] ) && is_string( $post['code'] ) ? preg_replace( '/\D/', '', $post['code'] ) : '';
		$challenge = isset( $post['challenge_id'] ) && is_string( $post['challenge_id'] ) ? sanitize_key( $post['challenge_id'] ) : '';
		if ( '' !== $code && '' !== $challenge ) {
			$record = SiteStaffr_Health_Terms::accept(
				'app',
				$fields,
				array(
					'challenge_id' => $challenge,
					'code'         => $code,
				)
			);
			self::after_accept( $record, $fields, $challenge, SiteStaffr_App_Emails::mask( $mine ) );
		}

		$sent = SiteStaffr_Health_Terms::send_app_code( $mine );
		if ( is_wp_error( $sent ) ) {
			self::render( 'health-terms', array( 'message' => SiteStaffr_Health_Terms::message( $sent ), 'values' => $post ) );
		}
		self::render_confirm( '' !== $sent['sent_to'] ? $sent['sent_to'] : SiteStaffr_App_Emails::mask( $mine ), $sent['challenge_id'], $fields, '' );
	}

	/**
	 * The receipt on success; otherwise the code screen again or the form, saying why.
	 *
	 * @param array|WP_Error $record    accept().
	 * @param array          $fields    fields_from().
	 * @param string         $challenge The code's challenge, '' for an admin.
	 * @param string         $sent_to   The masked address the code went to.
	 */
	private static function after_accept( $record, array $fields, $challenge, $sent_to ) {
		if ( ! is_wp_error( $record ) ) {
			wp_safe_redirect( self::url(), 303 );
			exit;
		}
		$values = array(
			'ht_name'      => $fields['name'],
			'ht_title'     => $fields['title'],
			'ht_authority' => '1',
		);
		if ( '' !== $challenge && 'invalid_or_expired_code' === $record->get_error_code() ) {
			self::render_confirm( $sent_to, $challenge, $fields, SiteStaffr_Health_Terms::message( $record ) );
		}
		self::render( 'health-terms', array( 'message' => SiteStaffr_Health_Terms::message( $record ), 'values' => $values ) );
	}

	/** `send_health_terms`, after dispatch() decided `ok`. Ends the request. */
	public static function handle_send() {
		$access = SiteStaffr_App::access();
		if ( empty( $access['can_change'] ) ) {
			SiteStaffr_App::render_locked( false, SiteStaffr_App::message( 'locked' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatch() checked app_csrf.
		$post  = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$name  = isset( $post['ht_name'] ) && is_string( $post['ht_name'] ) ? $post['ht_name'] : '';
		$email = isset( $post['ht_email'] ) && is_string( $post['ht_email'] ) ? trim( $post['ht_email'] ) : '';
		$sent  = SiteStaffr_Health_Terms::send_invite( $name, $email, self::sender_name() );
		if ( is_wp_error( $sent ) ) {
			self::render( 'health-terms-send', array( 'message' => SiteStaffr_Health_Terms::message( $sent ), 'values' => $post ) );
		}
		wp_safe_redirect( self::url(), 303 );
		exit;
	}

	/**
	 * Who sent the invitation, as the email says it: the admin's display name, else the pass's address.
	 *
	 * @return string
	 */
	private static function sender_name() {
		$grant = SiteStaffr_App_Grants::from_request();
		if ( ! $grant && is_user_logged_in() ) {
			$user = wp_get_current_user();
			return $user && '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : '';
		}
		// The invitee sees this; a staff member's full address is not theirs to have.
		return is_array( $grant ) && ! empty( $grant['email'] ) ? SiteStaffr_App_Emails::mask( (string) $grant['email'] ) : '';
	}

	/**
	 * Render a screen. Only after SiteStaffr_App::gate_get(), or from a handler after dispatch().
	 *
	 * @param string $view  One of VIEWS.
	 * @param array  $state message, values.
	 */
	public static function render( $view, array $state = array() ) {
		$state += array(
			'message' => '',
			'values'  => array(),
		);
		$view   = in_array( $view, self::VIEWS, true ) ? $view : 'health-terms';
		$status = SiteStaffr_Health_Terms::status( 'health-terms' === $view );
		$screen = 'health-terms-full' === $view ? 'full' : ( 'health-terms-send' === $view ? 'send' : ( $status['accepted'] ? 'receipt' : 'terms' ) );
		$data   = array(
			'status'   => $status,
			'practice' => SiteStaffr_Health_Terms::practice_name(),
			'terms'    => 'full' === $screen ? SiteStaffr_Health_Terms::terms_html() : '',
			'me'       => SiteStaffr_App_Emails::mask( SiteStaffr_App::actor_email() ),
		);
		$chrome            = SiteStaffr_Leads_Page::account_chrome();
		$chrome['section'] = 'account';
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-health-terms.php';
		exit;
	}

	/**
	 * The code screen, carrying what the person typed.
	 *
	 * @param string $sent_to      Masked address.
	 * @param string $challenge_id The challenge.
	 * @param array  $fields       fields_from().
	 * @param string $message      Above the boxes.
	 */
	private static function render_confirm( $sent_to, $challenge_id, array $fields, $message ) {
		$chrome = SiteStaffr_Leads_Page::locked_chrome();
		$state  = array(
			'sent_to'      => (string) $sent_to,
			'challenge_id' => (string) $challenge_id,
			'fields'       => $fields,
			'message'      => (string) $message,
		);
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-health-terms-confirm.php';
		exit;
	}
}
