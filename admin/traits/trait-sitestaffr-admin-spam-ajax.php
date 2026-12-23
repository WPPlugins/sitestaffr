<?php
/**
 * Settings > Spam protection (#466): save the optional extra check for page forms, and Check
 * keys. A stored secret key never leaves the server: replies carry admin_view(), which replaces
 * each secret with has_secret.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

trait SiteStaffr_Admin_Spam_Ajax_Trait {

	public function ajax_save_spam_protection() {
		check_ajax_referer( 'sitestaffr_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		// Only what the request carries goes to save(). A field that was not posted must not
		// reach it as an empty string, or saving one provider would wipe the other's keys.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$input = array( 'keys' => array() );
		if ( isset( $_POST['provider'] ) ) {
			$input['provider'] = sanitize_key( wp_unslash( $_POST['provider'] ) );
		}
		foreach ( array( 'turnstile', 'recaptcha' ) as $name ) {
			foreach ( array( 'site_key', 'secret_key' ) as $field ) {
				if ( isset( $_POST[ $name . '_' . $field ] ) ) {
					$input['keys'][ $name ][ $field ] = sanitize_text_field( wp_unslash( $_POST[ $name . '_' . $field ] ) );
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$before = SiteStaffr_Spam_Check::public_config();
		$saved  = SiteStaffr_Spam_Check::save( $input );

		// A cached page would keep the old check (or none): the browser would send no token and the
		// server would refuse it. verify() also forgives a missing token for 48 hours after a change.
		// Only when what a page carries changed (the provider that runs, or its site key): the purge
		// also flushes the object cache, which a save of the same values or of a secret must not do.
		if ( SiteStaffr_Spam_Check::public_config() !== $before ) {
			$this->purge_frontend_caches( 'spam_protection_saved' );
		}

		// reCAPTCHA cannot be tested without a real visitor's token, so point at Check keys. Turnstile can
		// be checked on its own, so it keeps the plain "Saved.".
		$message = 'recaptcha' === $saved['provider']
			? __( 'Saved. Use Check keys to confirm them.', 'sitestaffr' )
			: __( 'Saved.', 'sitestaffr' );

		wp_send_json_success(
			array(
				'message'  => $message,
				'settings' => SiteStaffr_Spam_Check::admin_view( $saved ),
				'status'   => SiteStaffr_Spam_Check::status_text(),
				'grace'    => SiteStaffr_Spam_Check::in_grace(),
			)
		);
	}

	/** "My pages are refreshed": end the 48 hour grace after a change, so a post with no token is a bot again. */
	public function ajax_end_spam_grace() {
		check_ajax_referer( 'sitestaffr_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		SiteStaffr_Spam_Check::end_grace();

		wp_send_json_success( array( 'message' => __( 'Done. Forms now expect the check on every page.', 'sitestaffr' ) ) );
	}

	public function ajax_check_spam_keys() {
		check_ajax_referer( 'sitestaffr_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		// The saved provider and keys are checked, whatever is typed in the card. For reCAPTCHA the card
		// sends a real token it got from Google after the click; check_keys() caps its length.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$result = SiteStaffr_Spam_Check::check_keys( SiteStaffr_Spam_Check::settings()['provider'], $token, $remote );

		wp_send_json_success(
			array(
				'state'   => $result['state'],
				'message' => $result['message'],
			)
		);
	}
}
