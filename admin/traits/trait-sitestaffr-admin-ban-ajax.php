<?php
/**
 * Ban management AJAX handlers for SiteStaffr admin.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.259
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates banned-visitor management AJAX actions.
 */
trait SiteStaffr_Admin_Ban_Ajax_Trait {

	/**
	 * AJAX handler: Get all banned visitors.
	 *
	 * @since 0.11.45
	 * @return void
	 */
	public function ajax_get_banned_visitors() {
		if ( ! check_ajax_referer( 'sitestaffr_banned_numbers_nonce', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Get banned visitors nonce verification failed' );
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Get banned visitors permission denied' );
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to view banned visitors.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Ban_Manager' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: SiteStaffr_Ban_Manager class not found' );
			wp_send_json_error(
				array(
					'message' => __( 'Banned numbers manager not available. Please try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		$banned_numbers = SiteStaffr_Ban_Manager::get_bans();

		wp_send_json_success(
			array(
				'banned_numbers' => $banned_numbers,
				'count'          => count( $banned_numbers ),
			)
		);
	}

	/**
	 * AJAX handler: Ban a visitor.
	 *
	 * @since 0.11.45
	 * @return void
	 */
	public function ajax_ban_visitor() {
		if ( ! check_ajax_referer( 'sitestaffr_banned_numbers_nonce', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Ban visitor nonce verification failed' );
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Ban visitor permission denied' );
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to ban visitors.', 'sitestaffr' ),
				)
			);
			return;
		}

		$identifier = isset( $_POST['identifier'] ) ? sanitize_text_field( wp_unslash( $_POST['identifier'] ) ) : '';
		$reason     = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		// Set by the conversation screen when the conversation has a device ID: ban the device
		// (permanently) together with the IP in `identifier`.
		$visitor_id = isset( $_POST['visitor_id'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) ) : '';
		// Set by the conversation screen. Its phone and email are read from the row, never posted.
		$call_id = isset( $_POST['call_id'] ) ? absint( wp_unslash( $_POST['call_id'] ) ) : 0;

		if ( empty( $identifier ) && empty( $visitor_id ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Ban visitor - visitor identifier is required' );
			wp_send_json_error(
				array(
					'message' => __( 'Identifier is required.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Ban_Manager' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: SiteStaffr_Ban_Manager class not found' );
			wp_send_json_error(
				array(
					'message' => __( 'Banned numbers manager not available. Please try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		// What to ban, as type => identifier. A device ID bans the device and, when one came with
		// it, the IP; otherwise the type is guessed from the identifier as before (an IP, a phone
		// number, an email, or a 32-character device ID).
		$targets = array();
		if ( '' !== $visitor_id ) {
			if ( ! SiteStaffr_Ban_Manager::is_valid_visitor_id( $visitor_id ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Invalid visitor ID.', 'sitestaffr' ),
					)
				);
				return;
			}
			$targets['visitor'] = $visitor_id;
			if ( filter_var( $identifier, FILTER_VALIDATE_IP ) ) {
				$targets['ip'] = $identifier;
			}
		} else {
			$ban_type = 'visitor';
			if ( filter_var( $identifier, FILTER_VALIDATE_IP ) ) {
				$ban_type = 'ip';
			} elseif ( is_email( $identifier ) ) {
				$ban_type = 'email';
			} elseif ( ! SiteStaffr_Ban_Manager::is_valid_visitor_id( $identifier ) ) {
				$digits_only = preg_replace( '/\D+/', '', $identifier );
				if ( strlen( $digits_only ) === 10 || strlen( $digits_only ) === 11 ) {
					$ban_type = 'phone';
				}
			}
			$targets[ $ban_type ] = $identifier;
		}

		// From a conversation, the IP is banned for 24 hours only: carriers and offices share and
		// reassign addresses, so a lasting IP ban ends up blocking other people (#647). The device,
		// phone and email are the visitor's own and stay banned. An IP the owner types into the
		// banned list is their explicit choice and stays permanent.
		$from_conversation = $call_id > 0 || '' !== $visitor_id;
		if ( $call_id > 0 ) {
			$targets = array_merge( $targets, $this->ban_contact_targets( $call_id ) );
		}

		$metadata = array();
		if ( filter_var( $identifier, FILTER_VALIDATE_IP ) ) {
			$metadata['ip_address'] = $identifier;
		}

		$banned_types = array();
		$skipped      = array();
		$first_error  = null;
		foreach ( $targets as $ban_type => $target ) {
			$expires_at = ( 'ip' === $ban_type && $from_conversation ) ? time() + DAY_IN_SECONDS : 0;
			$result     = SiteStaffr_Ban_Manager::ban( $ban_type, $target, $reason, 'visitor' === $ban_type ? $metadata : array(), $expires_at );
			if ( ! is_wp_error( $result ) ) {
				$banned_types[] = $ban_type;
				continue;
			}
			if ( null === $first_error ) {
				$first_error = $result;
			}
			if ( in_array( $ban_type, array( 'phone', 'email' ), true ) && 'already_banned' !== $result->get_error_code() ) {
				$skipped[] = $ban_type;
			}
		}

		// Banning a device and its IP together: the half that was already banned is not a failure.
		if ( empty( $banned_types ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Ban visitor failed - ' . $first_error->get_error_message() );
			wp_send_json_error(
				array(
					'message' => $first_error->get_error_message(),
				)
			);
			return;
		}

		$ban_type = $banned_types[0];

		wp_send_json_success(
			array(
				// translators: %s: the banned user identifier (IP or fingerprint).
				'message'    => sprintf( __( 'User %s has been banned.', 'sitestaffr' ), '' !== $identifier ? $identifier : $visitor_id ),
				'identifier' => '' !== $identifier ? $identifier : $visitor_id,
				'ban_type'   => $ban_type,
				// A phone or email the list cannot hold (an international number, a malformed email)
				// is skipped; the owner must not think it is banned.
				'skipped'    => $skipped,
				'notice'     => $this->ban_skipped_notice( $skipped ),
			)
		);
	}

	/**
	 * Says which captured contacts could not be banned.
	 *
	 * @param string[] $skipped 'phone' and/or 'email'.
	 * @return string Empty when nothing was skipped.
	 */
	private function ban_skipped_notice( $skipped ) {
		if ( array( 'phone', 'email' ) === $skipped ) {
			return __( 'Their phone number and email could not be banned, so they were left off.', 'sitestaffr' );
		}
		if ( array( 'phone' ) === $skipped ) {
			return __( 'Their phone number could not be banned, so it was left off.', 'sitestaffr' );
		}
		if ( array( 'email' ) === $skipped ) {
			return __( 'Their email could not be banned, so it was left off.', 'sitestaffr' );
		}
		return '';
	}

	/**
	 * The phone and email a conversation captured, as ban targets.
	 *
	 * @param int $call_id Conversation ID.
	 * @return array type => identifier.
	 */
	private function ban_contact_targets( $call_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT lead_phone, lead_email FROM %i WHERE id = %d',
				$wpdb->prefix . 'phoneease_calls',
				$call_id
			)
		);
		$targets = array();
		if ( $row && isset( $row->lead_phone ) && '' !== trim( (string) $row->lead_phone ) ) {
			$targets['phone'] = (string) $row->lead_phone;
		}
		if ( $row && isset( $row->lead_email ) && '' !== trim( (string) $row->lead_email ) ) {
			$targets['email'] = (string) $row->lead_email;
		}
		return $targets;
	}

	/**
	 * AJAX handler: Unban a visitor.
	 *
	 * @since 0.11.45
	 * @return void
	 */
	public function ajax_unban_visitor() {
		if ( ! check_ajax_referer( 'sitestaffr_banned_numbers_nonce', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Unban visitor nonce verification failed' );
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Unban visitor permission denied' );
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to unban visitors.', 'sitestaffr' ),
				)
			);
			return;
		}

		$identifier = isset( $_POST['identifier'] ) ? sanitize_text_field( wp_unslash( $_POST['identifier'] ) ) : '';
		$ban_type   = isset( $_POST['ban_type'] ) ? sanitize_key( wp_unslash( $_POST['ban_type'] ) ) : '';
		$ban_key    = isset( $_POST['ban_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ban_key'] ) ) : '';

		if ( empty( $identifier ) ) {
			$identifier = isset( $_POST['phone_number'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_number'] ) ) : '';
		}
		if ( empty( $ban_type ) ) {
			$ban_type = 'phone';
		}

		if ( empty( $identifier ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Unban visitor - visitor identifier is required' );
			wp_send_json_error(
				array(
					'message' => __( 'Identifier is required.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Ban_Manager' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: SiteStaffr_Ban_Manager class not found' );
			wp_send_json_error(
				array(
					'message' => __( 'Banned numbers manager not available. Please try again.', 'sitestaffr' ),
				)
			);
			return;
		}

		if ( ! empty( $ban_key ) && method_exists( 'SiteStaffr_Ban_Manager', 'unban_by_key' ) ) {
			$result = SiteStaffr_Ban_Manager::unban_by_key( $ban_key );
		} else {
			if ( ! in_array( $ban_type, SiteStaffr_Ban_Manager::VALID_TYPES, true ) ) {
				$ban_type = 'phone';
			}
			$result = SiteStaffr_Ban_Manager::unban( $ban_type, $identifier );
		}

		if ( is_wp_error( $result ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Admin: Unban visitor failed - ' . $result->get_error_message() );
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				)
			);
			return;
		}

		wp_send_json_success(
			array(
				// translators: %s: the unbanned user identifier (IP or fingerprint).
				'message'    => sprintf( __( 'User %s has been unbanned.', 'sitestaffr' ), $identifier ),
				'identifier' => $identifier,
				'ban_type'   => $ban_type,
			)
		);
	}
}
