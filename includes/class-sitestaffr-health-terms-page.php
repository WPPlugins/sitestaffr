<?php
/**
 * The page a health data terms invitation opens (plugin #765; approved mockup 3 of 2026-11-19): no
 * sign-in, the practice's own branding, the terms, then a code to the invited address, then accept.
 *
 * The rules:
 *
 * - Only the newest invitation's signed link opens it, for 14 days (SiteStaffr_Health_Terms::
 *   invite_from_link()). Anything else gets the same "This link has expired" page.
 * - The link is the secret, so every POST must carry it again and come from this site's own page.
 * - The code goes only to the invited address (the middleware decides that, not this page), and
 *   the middleware checks the code inside the acceptance.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Health_Terms_Page {

	/** Route the invitation link. Hooked to `template_redirect`. */
	public static function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification -- the signed link is the check.
		if ( ! isset( $_GET[ SiteStaffr_Health_Terms::INVITE_QUERY ] ) ) {
			return;
		}
		SiteStaffr_Leads_Page::send_private_headers();
		$get    = wp_unslash( $_GET );
		$invite = SiteStaffr_Health_Terms::invite_from_link( is_array( $get ) ? $get : array() );
		if ( null === $invite ) {
			self::render( 'expired', array(), 410 );
		}
		$link   = self::link_url( $get );
		$status = SiteStaffr_Health_Terms::status( true );
		if ( ! empty( $status['accepted'] ) && is_array( $status['record'] ) ) {
			self::render( 'done', array( 'record' => $status['record'], 'link' => $link ) );
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			if ( ! SiteStaffr_App::same_site_post() ) {
				self::render( 'expired', array(), 403 );
			}
			$post = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
			self::handle_post( $invite, $link, $post );
		}
		$full = isset( $get['full'] ) && '1' === (string) $get['full'];
		self::render(
			$full ? 'full' : 'terms',
			array(
				'invite' => $invite,
				'link'   => $link,
				'values' => array( 'ht_name' => (string) $invite['name'] ),
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * The form's two steps: the fields (then a code is sent), then the code (then accept).
	 *
	 * @param array  $invite invite_from_link().
	 * @param string $link   This page's signed address.
	 * @param array  $post   Submitted fields (unslashed).
	 */
	private static function handle_post( array $invite, $link, array $post ) {
		$fields = SiteStaffr_Health_Terms::fields_from( $post );
		$base   = array(
			'invite' => $invite,
			'link'   => $link,
			'values' => $post,
		);
		if ( is_wp_error( $fields ) ) {
			self::render( 'terms', $base + array( 'message' => SiteStaffr_Health_Terms::message( $fields ) ), 400 );
		}
		$code      = isset( $post['code'] ) && is_string( $post['code'] ) ? preg_replace( '/\D/', '', $post['code'] ) : '';
		$challenge = isset( $post['challenge_id'] ) && is_string( $post['challenge_id'] ) ? sanitize_key( $post['challenge_id'] ) : '';
		$sent_to   = isset( $post['sent_to'] ) && is_string( $post['sent_to'] ) ? sanitize_text_field( $post['sent_to'] ) : '';
		$state     = $base + array(
			'fields'       => $fields,
			'challenge_id' => $challenge,
			'sent_to'      => $sent_to,
		);

		if ( '' !== $code && '' !== $challenge ) {
			$record = SiteStaffr_Health_Terms::accept(
				'invite',
				$fields,
				array(
					'challenge_id' => $challenge,
					'code'         => $code,
				)
			);
			if ( ! is_wp_error( $record ) ) {
				self::render( 'done', array( 'record' => $record, 'link' => $link ) );
			}
			if ( 'invalid_or_expired_code' === $record->get_error_code() ) {
				self::render( 'code', array_merge( $state, array( 'message' => SiteStaffr_Health_Terms::message( $record ) ) ), 400 );
			}
			self::render( 'terms', $base + array( 'message' => SiteStaffr_Health_Terms::message( $record ) ), 400 );
		}

		$sent = SiteStaffr_Health_Terms::send_invite_code();
		if ( is_wp_error( $sent ) ) {
			self::render( 'terms', $base + array( 'message' => SiteStaffr_Health_Terms::message( $sent ) ), 503 );
		}
		$state['challenge_id'] = $sent['challenge_id'];
		$state['sent_to']      = $sent['sent_to'];
		self::render( 'code', $state );
	}

	/**
	 * This page's address with only the signed parameters (anything else a link carried is dropped).
	 *
	 * @param array $get The request's query values.
	 * @return string
	 */
	public static function link_url( array $get ) {
		$args = array();
		foreach ( array( SiteStaffr_Health_Terms::INVITE_QUERY, 'exp', 'sig' ) as $key ) {
			if ( isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) ) {
				$args[ $key ] = rawurlencode( (string) $get[ $key ] );
			}
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Render one screen and end.
	 *
	 * @param string $screen `terms`, `full`, `code`, `done` or `expired`.
	 * @param array  $state  What the screen shows.
	 * @param int    $status HTTP status.
	 */
	private static function render( $screen, array $state, $status = 200 ) {
		status_header( (int) $status );
		$state += array(
			'message'      => '',
			'values'       => array(),
			'invite'       => array(),
			'link'         => '',
			'fields'       => array(),
			'challenge_id' => '',
			'sent_to'      => '',
			'record'       => array(),
		);
		$chrome   = SiteStaffr_Leads_Page::locked_chrome();
		$practice = SiteStaffr_Health_Terms::practice_name();
		$terms    = 'full' === $screen ? SiteStaffr_Health_Terms::terms_html() : '';
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/health-terms-signer.php';
		exit;
	}
}
