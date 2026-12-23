<?php
/**
 * Bans for phone numbers, emails, web visitors and IP addresses in one option, keyed by
 * prefixed identifier: phone:+15555550142, email:a@b.co, visitor:abc123, ip:192.0.2.1.
 * A row with `expires_at` (Unix time) stops counting after it; a row without one is permanent.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Ban_Manager {

	const OPTION_NAME = 'sitestaffr_banned_users';

	/** Pre-unification phone-only bans, migrated on first read. */
	const LEGACY_OPTION_NAME = 'sitestaffr_banned_numbers';

	/** Stops legacy rows being re-imported once the unified list is emptied. */
	const LEGACY_MIGRATION_FLAG = 'sitestaffr_bans_legacy_migrated';

	/** The device ID the widget keeps in the sitestaffr_vid cookie: 32 lowercase hex characters. */
	const VISITOR_ID_PATTERN = '/^[a-f0-9]{32}$/';

	/** ⚠️ Must match the transient SiteStaffr_Public_Request_Guards::is_banned_visitor() reads. */
	const DEVICE_LOCK_PREFIX = 'sitestaffr_vlock_';

	const VALID_TYPES = array( 'phone', 'email', 'visitor', 'ip' );

	/**
	 * @param    string    $type         Ban type ('phone', 'email', 'visitor', 'ip').
	 * @param    string    $identifier   Identifier to ban (phone number, email, visitor hash, IP address).
	 * @param    string    $reason       Ban reason (optional).
	 * @param    array     $metadata     Additional metadata (optional).
	 * @param    int       $expires_at   Unix time the ban ends; 0 for permanent.
	 * @return   bool|WP_Error           True on success, WP_Error on failure.
	 */
	public static function ban( $type, $identifier, $reason = '', $metadata = array(), $expires_at = 0 ) {
		$type       = sanitize_text_field( $type );
		$identifier = sanitize_text_field( $identifier );
		$reason     = sanitize_text_field( $reason );
		$expires_at = max( 0, (int) $expires_at );

		$valid_types = self::VALID_TYPES;
		if ( ! in_array( $type, $valid_types, true ) ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Invalid ban type '{$type}'" );
			return new WP_Error(
				'invalid_type',
				sprintf( 'Invalid ban type. Must be one of: %s', implode( ', ', $valid_types ) )
			);
		}

		if ( 'phone' === $type ) {
			$identifier = self::format_phone_number( $identifier );
			if ( ! self::is_valid_phone_number( $identifier ) ) {
				SiteStaffr_Logger::legacy( "SiteStaffr Ban: Invalid phone number '{$identifier}'" );
				return new WP_Error(
					'invalid_phone',
					'Invalid phone number format. Must be a valid US/Canada number.'
				);
			}
		} elseif ( 'ip' === $type ) {
			if ( ! filter_var( $identifier, FILTER_VALIDATE_IP ) ) {
				SiteStaffr_Logger::legacy( "SiteStaffr Ban: Invalid IP address '{$identifier}'" );
				return new WP_Error(
					'invalid_ip',
					'Invalid IP address format.'
				);
			}

			$identifier = self::normalize_ip_identifier( $identifier );
		} elseif ( 'email' === $type ) {
			$identifier = self::normalize_email( $identifier );
			if ( '' === $identifier ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr Ban: Invalid email address' );
				return new WP_Error(
					'invalid_email',
					'Invalid email address.'
				);
			}
		} elseif ( 'visitor' === $type ) {
			if ( ! self::is_valid_visitor_id( $identifier ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr Ban: Invalid visitor ID' );
				return new WP_Error(
					'invalid_visitor',
					'Invalid visitor ID format.'
				);
			}
		}

		$key = $type . ':' . $identifier;

		$banned_users = self::drop_expired( self::get_all_bans_raw() );

		// A ban that would end sooner is a repeat; one that lasts longer (or for good) replaces it,
		// so an owner can make a 24-hour IP ban permanent.
		$existing_end = isset( $banned_users[ $key ]['expires_at'] ) ? (int) $banned_users[ $key ]['expires_at'] : 0;
		if ( isset( $banned_users[ $key ] ) && ( 0 === $existing_end || ( $expires_at > 0 && $expires_at <= $existing_end ) ) ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Already banned - {$key}" );
			return new WP_Error(
				'already_banned',
				'This identifier is already banned.'
			);
		}

		$user_id = get_current_user_id();

		if ( empty( $reason ) ) {
			$reason = 'Manual ban by admin';
		}

		$display = self::build_display_name( $type, $identifier, $metadata );

		$row = array(
			'type'       => $type,
			'identifier' => $identifier,
			'display'    => $display,
			'flagged_at' => current_time( 'mysql' ),
			'reason'     => $reason,
			'banned_by'  => $user_id,
			'ban_type'   => ! empty( $metadata['auto'] ) ? 'auto' : 'manual',
			'source'     => ( 'phone' === $type ) ? 'phone' : 'webrtc',
			'metadata'   => $metadata,
		);
		if ( $expires_at > 0 ) {
			$row['expires_at'] = $expires_at;
		}
		$banned_users[ $key ] = $row;

		$updated = update_option( self::OPTION_NAME, $banned_users, false );

		if ( ! $updated && get_option( self::OPTION_NAME ) !== $banned_users ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Failed to update banned users option for {$key}" );
			return new WP_Error(
				'update_failed',
				'Failed to save banned user to database.'
			);
		}

		SiteStaffr_Logger::legacy( "SiteStaffr Ban: Banned {$key} - {$reason}" );

		return true;
	}

	/**
	 * @param    string    $type         Ban type ('phone', 'visitor', 'ip').
	 * @param    string    $identifier   Identifier to unban.
	 * @return   bool|WP_Error           True on success, WP_Error on failure.
	 */
	public static function unban( $type, $identifier ) {
		$type       = sanitize_text_field( $type );
		$identifier = sanitize_text_field( $identifier );

		$identifier = self::normalize_identifier( $type, $identifier );

		$key = $type . ':' . $identifier;

		$banned_users = self::get_all_bans_raw();

		if ( ! isset( $banned_users[ $key ] ) ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Attempted to unban non-banned identifier: {$key}" );
			return new WP_Error(
				'not_banned',
				'This identifier is not currently banned.'
			);
		}

		unset( $banned_users[ $key ] );

		$updated = update_option( self::OPTION_NAME, $banned_users, false );

		if ( ! $updated && get_option( self::OPTION_NAME ) !== $banned_users ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Failed to update banned users option when unbanning: {$key}" );
			return new WP_Error(
				'update_failed',
				'Failed to remove banned user from database.'
			);
		}

		SiteStaffr_Logger::legacy( "SiteStaffr Ban: Unbanned {$key}" );

		// Keep legacy storage in sync so removed entries do not reappear.
		if ( 'phone' === $type ) {
			self::purge_legacy_phone_ban( $identifier );
		}

		return true;
	}

	/**
	 * Unban by exact stored key, for legacy/migrated rows whose key normalization
	 * may not reconstruct.
	 *
	 * @param    string    $key    Prefixed key, e.g. phone:+15555550142.
	 * @return   bool|WP_Error     True on success, WP_Error on failure.
	 */
	public static function unban_by_key( $key ) {
		$key = sanitize_text_field( $key );
		if ( '' === $key ) {
			return new WP_Error( 'invalid_key', 'Invalid ban key.' );
		}

		$banned_users = self::get_all_bans_raw();
		if ( ! isset( $banned_users[ $key ] ) ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Attempted to unban non-banned key: {$key}" );
			return new WP_Error( 'not_banned', 'This identifier is not currently banned.' );
		}

		$removed_entry = $banned_users[ $key ];
		unset( $banned_users[ $key ] );
		$updated = update_option( self::OPTION_NAME, $banned_users, false );
		if ( ! $updated && get_option( self::OPTION_NAME ) !== $banned_users ) {
			SiteStaffr_Logger::legacy( "SiteStaffr Ban: Failed to update banned users option when unbanning key: {$key}" );
			return new WP_Error( 'update_failed', 'Failed to remove banned user from database.' );
		}

		SiteStaffr_Logger::legacy( "SiteStaffr Ban: Unbanned by key {$key}" );

		// Keep legacy storage in sync so removed entries do not reappear.
		if ( isset( $removed_entry['type'] ) && 'phone' === $removed_entry['type'] && isset( $removed_entry['identifier'] ) ) {
			self::purge_legacy_phone_ban( (string) $removed_entry['identifier'] );
		}

		return true;
	}

	public static function is_banned( $type, $identifier ) {
		$type       = sanitize_text_field( $type );
		$identifier = sanitize_text_field( $identifier );

		$identifier = self::normalize_identifier( $type, $identifier );
		if ( '' === $identifier ) {
			return false;
		}

		$key = $type . ':' . $identifier;

		$banned_users = self::drop_expired( self::get_all_bans_raw() );

		if ( isset( $banned_users[ $key ] ) ) {
			return true;
		}

		// Backward-compatibility for pre-normalization IP keys.
		if ( 'ip' === $type && ! empty( $banned_users ) ) {
			$target_ip_normalized = self::normalize_ip_identifier( $identifier );

			foreach ( $banned_users as $row ) {
				if ( ! is_array( $row ) || empty( $row['type'] ) || 'ip' !== $row['type'] || empty( $row['identifier'] ) ) {
					continue;
				}

				$row_ip_normalized = self::normalize_ip_identifier( (string) $row['identifier'] );
				if ( $row_ip_normalized === $target_ip_normalized ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a phone number or email a visitor gave is banned. Either may be empty.
	 *
	 * @param string $phone Phone in any format.
	 * @param string $email Email in any case.
	 * @return bool
	 */
	public static function is_contact_banned( $phone, $email ) {
		$phone = trim( (string) $phone );
		$email = trim( (string) $email );
		return ( '' !== $phone && self::is_banned( 'phone', $phone ) )
			|| ( '' !== $email && self::is_banned( 'email', $email ) );
	}

	/**
	 * When a finished conversation captured a banned phone or email, lock the device it came from
	 * for 24 hours, so its next chat is refused. Hooked to `sitestaffr_call_completed` after the
	 * lead step that stores lead_phone and lead_email.
	 *
	 * ⚠️ A transient, never a row in the owner's list: what a visitor says is not the owner's
	 * decision, and the save that fires this is a public endpoint (see
	 * SiteStaffr_Public_Request_Guards::lock_device_for_abuse()). The device is read from the
	 * conversation row, not a cookie: this can run in a request that is not the visitor's.
	 *
	 * @param int $call_id Conversation ID.
	 * @return bool True when a lock was set.
	 */
	public static function lock_device_if_contact_banned( $call_id ) {
		global $wpdb;
		$call_id = absint( $call_id );
		if ( ! $call_id || ! isset( $wpdb ) ) {
			return false;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT visitor_id, lead_phone, lead_email FROM %i WHERE id = %d',
				$wpdb->prefix . 'phoneease_calls',
				$call_id
			)
		);
		if ( ! $row ) {
			return false;
		}

		$visitor_id = isset( $row->visitor_id ) ? (string) $row->visitor_id : '';
		if ( ! self::is_valid_visitor_id( $visitor_id ) ) {
			return false;
		}
		if ( ! self::is_contact_banned( isset( $row->lead_phone ) ? $row->lead_phone : '', isset( $row->lead_email ) ? $row->lead_email : '' ) ) {
			return false;
		}

		SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Ban: Conversation %d captured a banned contact; device locked for 24 hours', $call_id ) );
		return set_transient( self::DEVICE_LOCK_PREFIX . $visitor_id, array( 'call_id' => $call_id ), DAY_IN_SECONDS );
	}

	/**
	 * @param    array    $filters    Optional filters (type, source, ban_type).
	 * @return   array                Formatted bans, most recent first. Expired bans are left out.
	 */
	public static function get_bans( $filters = array() ) {
		$banned_users = self::drop_expired( self::get_all_bans_raw() );

		if ( empty( $banned_users ) ) {
			return array();
		}

		$formatted = array();
		foreach ( $banned_users as $key => $data ) {
			if ( ! empty( $filters ) ) {
				if ( isset( $filters['type'] ) && $data['type'] !== $filters['type'] ) {
					continue;
				}

				if ( isset( $filters['source'] ) && $data['source'] !== $filters['source'] ) {
					continue;
				}

				if ( isset( $filters['ban_type'] ) && $data['ban_type'] !== $filters['ban_type'] ) {
					continue;
				}
			}

			$formatted[] = array(
				'key'         => $key,
				'type'        => $data['type'],
				'identifier'  => $data['identifier'],
				'display'     => $data['display'],
				'date'        => self::format_date( $data['flagged_at'] ),
				'reason'      => stripslashes( $data['reason'] ),
				'ban_type'    => $data['ban_type'],
				'source'      => $data['source'],
				'banned_by'   => $data['banned_by'],
				'metadata'    => isset( $data['metadata'] ) ? $data['metadata'] : array(),
				'flagged_at'  => $data['flagged_at'],
				'expires_at'  => isset( $data['expires_at'] ) ? (int) $data['expires_at'] : 0,
				'ends'        => ! empty( $data['expires_at'] ) ? wp_date( 'M j, Y g:i A', (int) $data['expires_at'], new DateTimeZone( 'America/New_York' ) ) : '',
			);
		}

		usort( $formatted, function( $a, $b ) {
			return strcmp( $b['flagged_at'], $a['flagged_at'] );
		});

		return $formatted;
	}

	/** Whether an identifier is a device ID as the widget generates it. */
	public static function is_valid_visitor_id( $identifier ) {
		return is_string( $identifier ) && 1 === preg_match( self::VISITOR_ID_PATTERN, $identifier );
	}

	/** The rows whose `expires_at` has not passed; rows without one never expire. */
	private static function drop_expired( $banned_users ) {
		$now = time();
		return array_filter(
			$banned_users,
			static function ( $row ) use ( $now ) {
				return ! is_array( $row ) || empty( $row['expires_at'] ) || (int) $row['expires_at'] > $now;
			}
		);
	}

	/** One stored form per identifier, so any spelling of it finds the same key. */
	private static function normalize_identifier( $type, $identifier ) {
		if ( 'phone' === $type ) {
			return self::format_phone_number( $identifier );
		}
		if ( 'ip' === $type ) {
			return self::normalize_ip_identifier( $identifier );
		}
		if ( 'email' === $type ) {
			return self::normalize_email( $identifier );
		}
		return $identifier;
	}

	/** Lowercased address, or '' when it is not one. */
	private static function normalize_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return ( '' !== $email && is_email( $email ) ) ? sanitize_email( $email ) : '';
	}

	/** Raw ban rows; migrates legacy phone-only bans on first access. */
	private static function get_all_bans_raw() {
		$banned_users = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $banned_users ) ) {
			$banned_users = array();
		}

		$legacy_migrated = (bool) get_option( self::LEGACY_MIGRATION_FLAG, false );

		// Older versions have a unified list but no flag: mark it migrated so legacy rows are
		// never re-imported.
		if ( ! $legacy_migrated && ! empty( $banned_users ) ) {
			update_option( self::LEGACY_MIGRATION_FLAG, true, false );
			$legacy_migrated = true;
		}

		$legacy_bans = get_option( self::LEGACY_OPTION_NAME, array() );
		if ( ! empty( $legacy_bans ) && is_array( $legacy_bans ) && empty( $banned_users ) && ! $legacy_migrated ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Ban: Migrating ' . count( $legacy_bans ) . ' legacy phone bans to unified system' );

			foreach ( $legacy_bans as $phone => $data ) {
				$key = 'phone:' . $phone;

				$display = self::format_phone_display( $phone );

				$banned_users[ $key ] = array(
					'type'       => 'phone',
					'identifier' => $phone,
					'display'    => $display,
					'flagged_at' => isset( $data['flagged_at'] ) ? $data['flagged_at'] : current_time( 'mysql' ),
					'reason'     => isset( $data['reason'] ) ? $data['reason'] : 'Migrated from legacy system',
					'banned_by'  => isset( $data['banned_by'] ) ? $data['banned_by'] : 0,
					'ban_type'   => isset( $data['ban_type'] ) ? $data['ban_type'] : 'manual',
					'source'     => 'phone',
					'metadata'   => array(
						'migrated'        => true,
						'legacy_call_id'  => isset( $data['call_id'] ) ? $data['call_id'] : null,
					),
				);
			}

			update_option( self::OPTION_NAME, $banned_users, false );
			update_option( self::LEGACY_OPTION_NAME, array(), false );
			update_option( self::LEGACY_MIGRATION_FLAG, true, false );

			SiteStaffr_Logger::legacy( 'SiteStaffr Ban: Migration complete - ' . count( $banned_users ) . ' phone bans migrated' );
		}

		return $banned_users;
	}

	/**
	 * Older installs still hold rows in the legacy option; left behind, they can
	 * repopulate an emptied unified list.
	 */
	private static function purge_legacy_phone_ban( $identifier ) {
		$legacy_bans = get_option( self::LEGACY_OPTION_NAME, array() );
		if ( ! is_array( $legacy_bans ) || empty( $legacy_bans ) ) {
			return;
		}

		$identifier = sanitize_text_field( $identifier );
		$id_digits = preg_replace( '/\D+/', '', $identifier );
		$id_digits_10 = ( strlen( $id_digits ) >= 10 ) ? substr( $id_digits, -10 ) : $id_digits;
		$changed = false;

		foreach ( array_keys( $legacy_bans ) as $legacy_key ) {
			$legacy_digits = preg_replace( '/\D+/', '', (string) $legacy_key );
			$legacy_digits_10 = ( strlen( $legacy_digits ) >= 10 ) ? substr( $legacy_digits, -10 ) : $legacy_digits;

			if ( (string) $legacy_key === $identifier || ( '' !== $id_digits_10 && $legacy_digits_10 === $id_digits_10 ) ) {
				unset( $legacy_bans[ $legacy_key ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( self::LEGACY_OPTION_NAME, $legacy_bans, false );
			if ( empty( $legacy_bans ) ) {
				update_option( self::LEGACY_MIGRATION_FLAG, true, false );
			}
		}
	}

	/** Different textual forms of one IPv6 address must map to one ban key. */
	private static function normalize_ip_identifier( $identifier ) {
		$identifier = sanitize_text_field( $identifier );
		if ( ! filter_var( $identifier, FILTER_VALIDATE_IP ) ) {
			return $identifier;
		}

		$packed = @inet_pton( $identifier );
		if ( false === $packed ) {
			return $identifier;
		}

		$normalized = @inet_ntop( $packed );
		if ( false === $normalized ) {
			return $identifier;
		}

		return $normalized;
	}

	private static function build_display_name( $type, $identifier, $metadata ) {
		switch ( $type ) {
			case 'phone':
				return self::format_phone_display( $identifier );

			case 'visitor':
				$short_id = substr( $identifier, 0, 8 );
				if ( ! empty( $metadata['ip_address'] ) ) {
					// Mask the IPv4 address for privacy. IPv6 (and anything else) shows the ID alone.
					$ip_parts = explode( '.', (string) $metadata['ip_address'] );
					if ( count( $ip_parts ) === 4 ) {
						return sprintf( 'Web Visitor (%s, %s.%s.x.x)', $short_id, $ip_parts[0], $ip_parts[1] );
					}
				}
				return sprintf( 'Web Visitor (%s)', $short_id );

			case 'ip':
				return sprintf( 'IP: %s', $identifier );

			default:
				return $identifier;
		}
	}

	/** E.164 for US/Canada only (+1); anything else is returned unchanged. */
	private static function format_phone_number( $phone_number ) {
		$cleaned = preg_replace( '/[^0-9+]/', '', $phone_number );

		if ( strpos( $cleaned, '+1' ) === 0 ) {
			return $cleaned;
		}

		// A + prefix other than +1 is invalid for US/Canada: return the original.
		if ( strpos( $cleaned, '+' ) === 0 ) {
			return $phone_number;
		}

		if ( strpos( $cleaned, '1' ) === 0 && strlen( $cleaned ) === 11 ) {
			return '+' . $cleaned;
		}

		if ( strlen( $cleaned ) === 10 ) {
			return '+1' . $cleaned;
		}

		return $phone_number;
	}

	/** +1 then exactly 10 digits. */
	private static function is_valid_phone_number( $phone_number ) {
		if ( strpos( $phone_number, '+1' ) !== 0 ) {
			return false;
		}

		$digits = substr( $phone_number, 2 );

		if ( strlen( $digits ) !== 10 || ! ctype_digit( $digits ) ) {
			return false;
		}

		return true;
	}

	/** +15555550142 => (555) 555-0142 */
	private static function format_phone_display( $phone_number ) {
		$digits = preg_replace( '/[^0-9]/', '', $phone_number );

		if ( strlen( $digits ) < 10 ) {
			return $phone_number;
		}

		// Last 10 digits drops the +1 prefix.
		$digits = substr( $digits, -10 );

		return sprintf(
			'(%s) %s-%s',
			substr( $digits, 0, 3 ),
			substr( $digits, 3, 3 ),
			substr( $digits, 6, 4 )
		);
	}

	private static function format_date( $datetime ) {
		// current_time('mysql') is a site-local wall-clock string: parse it in the site timezone,
		// then display in Eastern Time (the site-wide convention).
		try {
			$date = new DateTime( $datetime, wp_timezone() );
		} catch ( Exception $e ) {
			return '';
		}

		return wp_date( 'M j, Y g:i A', $date->getTimestamp(), new DateTimeZone( 'America/New_York' ) );
	}
}
