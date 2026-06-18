<?php
/**
 * Notification and contact settings AJAX handlers for SiteStaffr admin.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.263
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates notification and business contact AJAX actions.
 */
trait SiteStaffr_Admin_Notification_Ajax_Trait {

	/**
	 * AJAX handler to rotate the qualified-leads page token.
	 *
	 * Invalidates all previously distributed leads links and returns the new URL.
	 *
	 * @since 1.27.0
	 * @return void
	 */
	public function ajax_reset_leads_link() {

		// Verify nonce.
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Leads' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-leads.php';
		}

		SiteStaffr_Leads::reset_token();

		wp_send_json_success( array(
			'message' => __( 'Leads link reset. Previous links no longer work.', 'sitestaffr' ),
			'url'     => SiteStaffr_Leads::get_page_url(),
		) );
	}

	/**
	 * AJAX handler to send a test email notification.
	 *
	 * Sends a test email to verify that email notification settings
	 * are configured correctly and working.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_send_test_email() {

		// Verify nonce
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Test email nonce verification failed' );
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Test email permission denied' );
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		// Get optional custom email address from request
		$custom_email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : null;

		// Load the email notifications class if not already loaded
		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-notifications.php';
		}

		// Send test email
		$email_handler = new SiteStaffr_Email_Notifications();
		$sent          = $email_handler->send_test_email( $custom_email );

		if ( $sent ) {
			$settings  = get_option( 'sitestaffr_settings', array() );
			$recipient = $custom_email ? $custom_email : ( ! empty( $settings['notification_email'] ) ? $settings['notification_email'] : get_option( 'admin_email' ) );
			$message   = sprintf(
				/* translators: %s: Email address */
				__( 'Test email sent successfully to %s!', 'sitestaffr' ),
				$recipient
			);

			if ( ! $custom_email ) {
				$cc_emails = $this->parse_notification_email_list(
					isset( $settings['notification_cc_emails'] ) ? $settings['notification_cc_emails'] : ''
				);
				$all_recipients = $this->merge_unique_email_recipients( array_merge( array( $recipient ), $cc_emails ) );
				if ( count( $all_recipients ) > 1 ) {
					$message = sprintf(
						/* translators: %d: Number of recipients */
						__( 'Test emails sent successfully to %d recipients.', 'sitestaffr' ),
						count( $all_recipients )
					);
				}
			}

			wp_send_json_success(
				array(
					'message' => $message,
				)
			);
		} else {
			$error_detail = $email_handler->get_last_mail_error();
			$message      = __( 'Failed to send test email.', 'sitestaffr' );
			if ( ! empty( $error_detail ) ) {
				$message .= ' ' . $error_detail;
			}
			wp_send_json_error(
				array(
					'message' => $message,
				)
			);
		}
	}

	/**
	 * AJAX handler to update email notification enabled setting.
	 *
	 * Updates the email_notifications_enabled setting via AJAX
	 * to allow real-time toggle on the settings page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_update_email_setting() {
		// Verify nonce
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		// Get the enabled value from request
		$enabled = isset( $_POST['enabled'] ) ? (bool) absint( wp_unslash( $_POST['enabled'] ) ) : true;

		// Update settings
		$settings                                 = get_option( 'sitestaffr_settings', array() );
		$settings['email_notifications_enabled'] = $enabled;
		$updated                                  = update_option( 'sitestaffr_settings', $settings );

		if ( $updated || get_option( 'sitestaffr_settings' ) === $settings ) {
			wp_send_json_success(
				array(
					'message' => $enabled
						? __( 'Email notifications enabled.', 'sitestaffr' )
						: __( 'Email notifications disabled.', 'sitestaffr' ),
					'enabled' => $enabled,
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to update setting.', 'sitestaffr' ) ) );
		}
	}

	/**
	 * AJAX handler to save both notification enabled state and email address.
	 *
	 * @since 0.14.206
	 * @return void
	 */
	public function ajax_save_notification_settings() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$enabled = isset( $_POST['enabled'] ) ? (bool) absint( wp_unslash( $_POST['enabled'] ) ) : true;
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$cc_raw  = isset( $_POST['cc_emails'] )
			? sanitize_textarea_field( wp_unslash( $_POST['cc_emails'] ) )
			: '';
		$max_cc_recipients = 5;
		$invalid_cc_emails = array();
		$cc_emails = $this->parse_notification_email_list( $cc_raw, $invalid_cc_emails );

		$email_input = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! empty( $email_input ) && empty( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! empty( $invalid_cc_emails ) ) {
			$invalid_list = implode( ', ', array_slice( $invalid_cc_emails, 0, 3 ) );
			wp_send_json_error(
				array(
					/* translators: %s: Comma-separated invalid email values */
					'message' => sprintf( __( 'Please enter valid CC email address(es): %s', 'sitestaffr' ), $invalid_list ),
				)
			);
			return;
		}
		if ( count( $cc_emails ) > $max_cc_recipients ) {
			wp_send_json_error(
				array(
					/* translators: %d: Maximum CC recipients */
					'message' => sprintf( __( 'You can add up to %d CC email addresses.', 'sitestaffr' ), $max_cc_recipients ),
				)
			);
			return;
		}

		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['email_notifications_enabled'] = $enabled;
		if ( ! empty( $email ) ) {
			$settings['notification_email'] = $email;
		}
		$effective_primary = ! empty( $email )
			? $email
			: ( isset( $settings['notification_email'] ) ? sanitize_email( $settings['notification_email'] ) : '' );

		if ( ! empty( $effective_primary ) ) {
			$primary_normalized = strtolower( $effective_primary );
			$cc_emails = array_values(
				array_filter(
					$cc_emails,
					function ( $cc_email ) use ( $primary_normalized ) {
						return strtolower( $cc_email ) !== $primary_normalized;
					}
				)
			);
		}
		$settings['notification_cc_emails'] = ! empty( $cc_emails ) ? implode( ', ', $cc_emails ) : '';

		update_option( 'sitestaffr_settings', $settings );

		wp_send_json_success(
			array(
				'message'   => __( 'Notification settings saved.', 'sitestaffr' ),
				'enabled'   => $enabled,
				'email'     => ! empty( $email ) ? $email : ( isset( $settings['notification_email'] ) ? $settings['notification_email'] : '' ),
				'cc_emails' => $settings['notification_cc_emails'],
			)
		);
	}

	/**
	 * AJAX handler to update business phone number.
	 *
	 * Updates the business phone number setting via AJAX from the Settings page.
	 * This is the business's main contact number (not the AI phone number).
	 *
	 * @since 1.2.7
	 * @return void
	 */
	public function ajax_update_business_phone() {
		// Verify nonce
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		// Get and sanitize phone number
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

		// Update option
		update_option( 'sitestaffr_business_phone', $phone );

		// Also update in settings array for backward compatibility
		$settings                   = get_option( 'sitestaffr_settings', array() );
		$settings['business_phone'] = $phone;
		update_option( 'sitestaffr_settings', $settings );

		if ( ! empty( $phone ) ) {
			wp_send_json_success(
				array(
					'message' => __( 'Business phone number saved successfully!', 'sitestaffr' ),
					'phone'   => $phone,
				)
			);
		} else {
			wp_send_json_success(
				array(
					'message' => __( 'Business phone number cleared.', 'sitestaffr' ),
					'phone'   => '',
				)
			);
		}
	}

	/**
	 * AJAX handler for updating notification email.
	 *
	 * Updates the notification email address that receives call notifications.
	 * Validates email format and saves to settings.
	 *
	 * @since 0.5.10
	 * @return void
	 */
	public function ajax_update_notification_email() {
		// Verify nonce
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ) );
			return;
		}

		// Get and sanitize email
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'sitestaffr' ) ) );
			return;
		}

		// Update settings
		$settings                       = get_option( 'sitestaffr_settings', array() );
		$settings['notification_email'] = $email;
		update_option( 'sitestaffr_settings', $settings );

		wp_send_json_success(
			array(
				'message' => __( 'Email updated successfully.', 'sitestaffr' ),
				'email'   => $email,
			)
		);
	}

	/**
	 * Parse a comma/semicolon/newline-separated email list into unique valid emails.
	 *
	 * @since 0.14.269
	 *
	 * @param string $raw_emails Raw email list.
	 * @param array  $invalid_emails Invalid values found during parsing.
	 * @return array
	 */
	private function parse_notification_email_list( $raw_emails, &$invalid_emails = array() ) {
		$invalid_emails = array();
		if ( ! is_string( $raw_emails ) || '' === trim( $raw_emails ) ) {
			return array();
		}

		$parts = preg_split( '/[,;\r\n]+/', $raw_emails );
		if ( false === $parts || empty( $parts ) ) {
			return array();
		}

		$valid_emails = array();
		$seen         = array();

		foreach ( $parts as $part ) {
			$candidate = trim( (string) $part );
			if ( '' === $candidate ) {
				continue;
			}

			$email = sanitize_email( $candidate );
			if ( empty( $email ) || ! is_email( $email ) ) {
				$invalid_emails[] = $candidate;
				continue;
			}

			$key = strtolower( $email );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$valid_emails[] = $email;
		}

		return $valid_emails;
	}

	/**
	 * Merge a list of emails into a unique set.
	 *
	 * @since 0.14.269
	 *
	 * @param array $emails Raw email list.
	 * @return array
	 */
	private function merge_unique_email_recipients( $emails ) {
		if ( ! is_array( $emails ) || empty( $emails ) ) {
			return array();
		}

		$merged = array();
		$seen   = array();

		foreach ( $emails as $email ) {
			$sanitized_email = sanitize_email( (string) $email );
			if ( empty( $sanitized_email ) || ! is_email( $sanitized_email ) ) {
				continue;
			}

			$key = strtolower( $sanitized_email );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$merged[] = $sanitized_email;
		}

		return $merged;
	}
}
