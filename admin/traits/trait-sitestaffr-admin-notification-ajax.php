<?php
/**
 * Notification and contact settings AJAX handlers.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

trait SiteStaffr_Admin_Notification_Ajax_Trait {

	public function ajax_send_test_email() {

		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Test email nonce verification failed' );
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Test email permission denied' );
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$custom_email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : null;

		// So the email itself says which agent it is for.
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( 'blog' === $source ) {
			$agent_label = __( 'Blog Agent', 'sitestaffr' );
		} elseif ( 'voice' === $source ) {
			$agent_label = __( 'Text & Voice Agent', 'sitestaffr' );
		} else {
			$agent_label = '';
		}

		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-notifications.php';
		}

		$email_handler = new SiteStaffr_Email_Notifications();
		$sent          = $email_handler->send_test_email( $custom_email, $agent_label );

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

	public function ajax_update_email_setting() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$enabled = isset( $_POST['enabled'] ) ? (bool) absint( wp_unslash( $_POST['enabled'] ) ) : true;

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
	 * Saves the business's main contact number (not the AI phone number).
	 */
	public function ajax_update_business_phone() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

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

	public function ajax_update_notification_email() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ) );
			return;
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'sitestaffr' ) ) );
			return;
		}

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
	 * The configured notification recipient set (primary + CC), deduped.
	 *
	 * Source of truth for the "Email Conversation" / "Email Review Link" pickers.
	 *
	 * @return array<int,string>
	 */
	public function get_configured_recipients() {
		return $this->merge_unique_email_recipients(
			SiteStaffr_Email_Recipients::all_for( SiteStaffr_Email_Recipients::EVENT_CONVERSATION )
		);
	}

	/**
	 * The Blog agent's own recipient set (primary + CC), deduped. Blog emails go
	 * here only, with no fallback to conversation recipients. Empty means none are sent.
	 *
	 * @return array<int,string>
	 */
	public function get_blog_recipients() {
		return $this->merge_unique_email_recipients(
			SiteStaffr_Email_Recipients::all_for( SiteStaffr_Email_Recipients::EVENT_BLOG_READY )
		);
	}

	/**
	 * Keep only requested addresses that are in the allowed recipient set.
	 *
	 * The Email actions are not an open relay: a request can only resolve to
	 * addresses the owner already configured.
	 *
	 * @param array $requested Raw requested emails from the picker.
	 * @param array $allowed   The allowed recipient set to validate against.
	 * @return array<int,string>
	 */
	private function filter_requested_recipients( $requested, $allowed ) {
		$allowed_lc = array_map( 'strtolower', (array) $allowed );
		$out        = array();
		foreach ( (array) $requested as $candidate ) {
			$email = sanitize_email( (string) $candidate );
			if ( $email && is_email( $email ) && in_array( strtolower( $email ), $allowed_lc, true ) ) {
				$out[] = $email;
			}
		}
		return $this->merge_unique_email_recipients( $out );
	}


	/**
	 * Saves the whole Email Notifications table. Takes the full table, not a delta:
	 * a partial write would silently switch off any event missing from the payload.
	 */
	public function ajax_save_email_notifications() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		// The body lives in SiteStaffr_Email_Recipients::save_from_input(), shared with the SiteStaffr
		// App's Emails screen (plugin #658). The nonce and capability above stay here.
		$saved = SiteStaffr_Email_Recipients::save_from_input( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above; each field is unslashed and sanitized inside.
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
			return;
		}

		wp_send_json_success( array(
			'message' => __( 'Notification settings saved.', 'sitestaffr' ),
			'config'  => $saved,
			'health_falls_back' => SiteStaffr_Email_Recipients::health_is_falling_back(),
		) );
	}

	public function ajax_email_conversation() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$call_id    = isset( $_POST['call_id'] ) ? absint( wp_unslash( $_POST['call_id'] ) ) : 0;
		$requested  = isset( $_POST['recipients'] ) ? (array) wp_unslash( $_POST['recipients'] ) : array();
		$recipients = $this->filter_requested_recipients( $requested, $this->get_configured_recipients() );

		if ( ! $call_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing conversation.', 'sitestaffr' ) ) );
			return;
		}
		if ( empty( $recipients ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one recipient.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-notifications.php';
		}
		$handler = new SiteStaffr_Email_Notifications();
		$sent    = $handler->send_call_notification( $call_id, '', $recipients );

		if ( $sent ) {
			wp_send_json_success(
				array(
					/* translators: %d: number of recipients */
					'message' => sprintf( _n( 'Conversation emailed to %d recipient.', 'Conversation emailed to %d recipients.', count( $recipients ), 'sitestaffr' ), count( $recipients ) ),
				)
			);
		} else {
			$detail = $handler->get_last_mail_error();
			wp_send_json_error( array( 'message' => __( 'Failed to email the conversation.', 'sitestaffr' ) . ( $detail ? ' ' . $detail : '' ) ) );
		}
	}

	public function ajax_email_review_link() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$post_id    = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$requested  = isset( $_POST['recipients'] ) ? (array) wp_unslash( $_POST['recipients'] ) : array();
		$recipients = $this->filter_requested_recipients( $requested, $this->get_blog_recipients() );

		if ( ! $post_id || ! class_exists( 'SiteStaffr_Blog_Review' ) || ! SiteStaffr_Blog_Review::is_blog_agent_post( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Not a Blog Agent post.', 'sitestaffr' ) ) );
			return;
		}
		if ( empty( $recipients ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one recipient.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-notifications.php';
		}
		$handler = new SiteStaffr_Email_Notifications();
		$sent    = $handler->send_blog_ready_notification( $post_id, $recipients, true );

		if ( $sent ) {
			wp_send_json_success(
				array(
					/* translators: %d: number of recipients */
					'message' => sprintf( _n( 'Review link emailed to %d recipient.', 'Review link emailed to %d recipients.', count( $recipients ), 'sitestaffr' ), count( $recipients ) ),
				)
			);
		} else {
			$detail = $handler->get_last_mail_error();
			wp_send_json_error( array( 'message' => __( 'Failed to email the review link.', 'sitestaffr' ) . ( $detail ? ' ' . $detail : '' ) ) );
		}
	}

	/**
	 * Settings → Email Notifications → Your app link → Reset (plugin #588, mockup 4). Every App
	 * link, transcript link and pass stops working; the new link is emailed only to this user.
	 */
	public function ajax_reset_app_link() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$email = (string) wp_get_current_user()->user_email;
		$done  = SiteStaffr_App_Reset::reset( $email, null, '' );
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			return;
		}

		wp_send_json_success( array(
			'email'  => $email,
			'mailed' => (bool) $done['mailed'],
			'url'    => $done['url'],
			'team'   => wp_list_pluck( SiteStaffr_App_Reset::team( $email ), 'email' ),
		) );
	}

	/**
	 * Settings → Email Notifications → SiteStaffr App → Remove every phone and computer (P9,
	 * plugin #688): every pass and every passkey ends; the link stays the same.
	 */
	public function ajax_remove_app_devices() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}
		SiteStaffr_App::remove_all_devices();
		wp_send_json_success( array( 'message' => __( 'Every phone and computer is locked until it unlocks with a code.', 'sitestaffr' ) ) );
	}

	/** The one tap that sends the new link to the team (Ruling 2026-11-02: never automatic). */
	public function ajax_send_app_link_team() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$sent = SiteStaffr_App_Reset::send_team( (string) wp_get_current_user()->user_email );
		if ( is_wp_error( $sent ) ) {
			wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
			return;
		}

		wp_send_json_success( array(
			/* translators: %d: number of people */
			'message' => sprintf( _n( 'Sent to %d person.', 'Sent to %d people.', count( $sent ), 'sitestaffr' ), count( $sent ) ),
		) );
	}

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
