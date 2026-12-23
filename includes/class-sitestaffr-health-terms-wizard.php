<?php
/**
 * The setup wizard's health data step (plugin #765; approved mockup 1 of 2026-11-19): step 1 asks
 * whether patients may share health details; a Yes shows the Health data terms before the plan.
 *
 * Three admin-ajax actions, each behind the wizard's nonce and manage_options:
 *
 * - sitestaffr_wizard_health_flag: saves the answer once the site is registered (so the middleware
 *   turns on the AI's rule against asking for medical details), and says whether the terms are
 *   already accepted.
 * - sitestaffr_wizard_health_accept: accepts as the signed-in admin. No code: the admin is already
 *   signed in to WordPress, and the record says so (confirmed_by wordpress_admin).
 * - sitestaffr_wizard_health_invite: sends the terms to the person who can accept.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Health_Terms_Wizard {

	public static function init() {
		add_action( 'wp_ajax_sitestaffr_wizard_health_flag', array( __CLASS__, 'ajax_flag' ) );
		add_action( 'wp_ajax_sitestaffr_wizard_health_accept', array( __CLASS__, 'ajax_accept' ) );
		add_action( 'wp_ajax_sitestaffr_wizard_health_invite', array( __CLASS__, 'ajax_invite' ) );
	}

	/**
	 * What setup-wizard.js needs at load. Never asks the middleware: the site may not be registered yet.
	 *
	 * @return array
	 */
	public static function client_data() {
		$cached = get_option( SiteStaffr_Health_Terms::STATUS_OPTION, null );
		$user   = wp_get_current_user();
		return array(
			'answer'   => SiteStaffr_Health_Terms::answered() ? ( SiteStaffr_Health_Terms::handles_patient_info() ? '1' : '0' ) : '',
			'accepted' => is_array( $cached ) && ! empty( $cached['accepted'] ),
			'email'    => $user ? (string) $user->user_email : '',
		);
	}

	/** The checks every action shares. Ends the request when they fail. */
	private static function guard() {
		check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ), 403 );
		}
	}

	public static function ajax_flag() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$yes = isset( $_POST['handles_patient_info'] ) && '1' === sanitize_key( wp_unslash( $_POST['handles_patient_info'] ) );
		$synced = SiteStaffr_Health_Terms::set_handles_patient_info( $yes );
		$status = $yes ? SiteStaffr_Health_Terms::status( true ) : array( 'accepted' => false );
		wp_send_json_success(
			array(
				'synced'   => $synced,
				'accepted' => ! empty( $status['accepted'] ),
			)
		);
	}

	public static function ajax_accept() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$post   = wp_unslash( $_POST );
		$fields = SiteStaffr_Health_Terms::fields_from( is_array( $post ) ? $post : array() );
		if ( is_wp_error( $fields ) ) {
			wp_send_json_error( array( 'message' => SiteStaffr_Health_Terms::message( $fields ), 'field' => $fields->get_error_code() ) );
		}
		SiteStaffr_Health_Terms::sync_flag();
		$user   = wp_get_current_user();
		$record = SiteStaffr_Health_Terms::accept( 'wizard', $fields, array( 'email' => $user ? $user->user_email : '' ) );
		if ( is_wp_error( $record ) ) {
			wp_send_json_error( array( 'message' => SiteStaffr_Health_Terms::message( $record ) ) );
		}
		wp_send_json_success( array( 'accepted' => true ) );
	}

	public static function ajax_invite() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$name  = isset( $_POST['ht_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ht_name'] ) ) : '';
		$email = isset( $_POST['ht_email'] ) ? sanitize_text_field( wp_unslash( $_POST['ht_email'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		SiteStaffr_Health_Terms::sync_flag();
		$user = wp_get_current_user();
		$sent = SiteStaffr_Health_Terms::send_invite( $name, $email, $user ? $user->display_name : '' );
		if ( is_wp_error( $sent ) ) {
			wp_send_json_error( array( 'message' => SiteStaffr_Health_Terms::message( $sent ), 'field' => $sent->get_error_code() ) );
		}
		wp_send_json_success( array( 'sent' => true ) );
	}
}
