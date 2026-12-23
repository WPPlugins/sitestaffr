<?php
/**
 * Parses the business-hours display string (which the wizard and Settings flatten a
 * per-day schedule into) back into a schedule, so conversations can be bucketed as
 * in-hours or after-hours. The display string is never modified: it feeds the AI prompt.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Business_Hours {

	/** parse_legacy_string()'s sentinel for a 24/7 business. */
	const ALWAYS_OPEN = 'always_open';

	/**
	 * ⚠️ Deliberately its own option, not a key inside sitestaffr_settings: admin AJAX
	 * handlers read-modify-write that blob without locking, and this cache is refreshed
	 * from *read* paths (including the public shareable report), so a refresh could
	 * clobber a concurrent settings save.
	 */
	const CACHE_OPTION = 'sitestaffr_business_hours_schedule';

	/** Monday-first, matching the order the editors emit. */
	private static $day_keys = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/** Per-request memo, so get_state() and get_schedule() resolve the cache once. */
	private static $memo = null;

	/**
	 * @return string One of 'configured', 'always_open', 'unknown'.
	 */
	public static function get_state() {
		$cache = self::maybe_refresh_cache();
		return $cache['state'];
	}

	/**
	 * @return array<string,array>|null Null when the state is not 'configured'.
	 */
	public static function get_schedule() {
		$cache = self::maybe_refresh_cache();
		return ( 'configured' === $cache['state'] ) ? $cache['days'] : null;
	}

	/** Settings array first, standalone option as fallback (as for notification_email). */
	public static function get_display_string() {
		$settings = get_option( 'sitestaffr_settings', array() );
		if ( is_array( $settings ) && ! empty( $settings['business_hours'] ) ) {
			return trim( (string) $settings['business_hours'] );
		}
		return trim( (string) get_option( 'sitestaffr_business_hours', '' ) );
	}

	/**
	 * Read-through cache that records the exact string it was derived from and rebuilds
	 * when the display string differs, so no save path needs to know it exists (the
	 * legacy REST endpoint writes business_hours without knowing).
	 *
	 * @return array{state:string,days:array,parsed_of:string}
	 */
	private static function maybe_refresh_cache() {
		$display = self::get_display_string();

		if ( is_array( self::$memo ) && self::$memo['parsed_of'] === $display ) {
			return self::$memo;
		}

		$cached = get_option( self::CACHE_OPTION, null );
		if ( is_array( $cached )
			&& isset( $cached['state'], $cached['parsed_of'] )
			&& $cached['parsed_of'] === $display ) {
			if ( ! isset( $cached['days'] ) || ! is_array( $cached['days'] ) ) {
				$cached['days'] = array();
			}
			self::$memo = $cached;
			return $cached;
		}

		$parsed = self::parse_legacy_string( $display );

		if ( self::ALWAYS_OPEN === $parsed ) {
			$fresh = array(
				'state'     => self::ALWAYS_OPEN,
				'days'      => array(),
				'parsed_of' => $display,
			);
		} elseif ( is_array( $parsed ) ) {
			$fresh = array(
				'state'     => 'configured',
				'days'      => $parsed,
				'parsed_of' => $display,
			);
		} else {
			$fresh = array(
				'state'     => 'unknown',
				'days'      => array(),
				'parsed_of' => $display,
			);
		}

		update_option( self::CACHE_OPTION, $fresh, false );
		self::$memo = $fresh;

		return $fresh;
	}

	/**
	 * ALWAYS_OPEN for 24/7, a 7-day array when understood, null otherwise. It must never
	 * guess: free-text hours give null, which surfaces as an empty state rather than a
	 * wrong number on a billing page.
	 *
	 * @param string $string Hours display string.
	 * @return array<string,array>|string|null
	 */
	public static function parse_legacy_string( $string ) {
		$string = trim( (string) $string );
		if ( '' === $string ) {
			return null;
		}

		$normalized = strtolower( $string );

		if ( '24/7' === $normalized || '24-7' === $normalized ) {
			return self::ALWAYS_OPEN;
		}

		// Per-day custom builder output: "Mon: 9:00 AM-5:00 PM, Sat: Closed".
		if ( false !== strpos( $string, ':' ) && preg_match( '/\b(mon|tue|wed|thu|fri|sat|sun)\s*:/i', $string ) ) {
			return self::parse_per_day( $string );
		}

		// Weekday presets: "Mon-Fri 9am-5pm, Sat-Sun Closed" and
		// "Monday-Friday 9am-5pm".
		if ( preg_match( '/(mon|monday)\s*-\s*(fri|friday)\s+(.+?)(?:,|$)/i', $string, $m ) ) {
			$range = self::parse_time_range( $m[3] );
			if ( null === $range ) {
				return null;
			}
			$schedule = array();
			foreach ( self::$day_keys as $day ) {
				$is_weekday       = ! in_array( $day, array( 'sat', 'sun' ), true );
				$schedule[ $day ] = $is_weekday
					? array(
						'open'  => true,
						'start' => $range['start'],
						'end'   => $range['end'],
					)
					: array(
						'open'  => false,
						'start' => '',
						'end'   => '',
					);
			}
			return $schedule;
		}

		return null;
	}

	/**
	 * A partial string is unparseable rather than silently defaulting the missing days.
	 *
	 * @param string $string Hours display string.
	 * @return array<string,array>|null
	 */
	private static function parse_per_day( $string ) {
		$schedule = array();

		foreach ( self::$day_keys as $day ) {
			if ( ! preg_match( '/\b' . $day . '\s*:\s*([^,]+)/i', $string, $m ) ) {
				return null;
			}

			$value = trim( $m[1] );
			if ( 0 === strcasecmp( $value, 'closed' ) ) {
				$schedule[ $day ] = array(
					'open'  => false,
					'start' => '',
					'end'   => '',
				);
				continue;
			}

			$range = self::parse_time_range( $value );
			if ( null === $range ) {
				return null;
			}
			$schedule[ $day ] = array(
				'open'  => true,
				'start' => $range['start'],
				'end'   => $range['end'],
			);
		}

		return $schedule;
	}

	/**
	 * "9:00 AM-5:00 PM" or "9am-5pm" to 24-hour start/end.
	 *
	 * @return array{start:string,end:string}|null
	 */
	private static function parse_time_range( $value ) {
		$parts = explode( '-', str_replace( '–', '-', trim( $value ) ) );
		if ( 2 !== count( $parts ) ) {
			return null;
		}

		$start = self::parse_clock_time( $parts[0] );
		$end   = self::parse_clock_time( $parts[1] );

		if ( null === $start || null === $end ) {
			return null;
		}

		return array(
			'start' => $start,
			'end'   => $end,
		);
	}

	/** "9:00 AM", "9am" or "17:00" to "HH:MM", or null. */
	private static function parse_clock_time( $value ) {
		$value = strtolower( trim( $value ) );

		if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)?$/', $value, $m ) ) {
			return null;
		}

		$hour   = (int) $m[1];
		$minute = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$suffix = isset( $m[3] ) ? $m[3] : '';

		if ( 'pm' === $suffix && $hour < 12 ) {
			$hour += 12;
		} elseif ( 'am' === $suffix && 12 === $hour ) {
			$hour = 0;
		}

		if ( $hour > 23 || $minute > 59 ) {
			return null;
		}

		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Start is inclusive, end exclusive. A window whose end is at or before its start
	 * wraps midnight.
	 *
	 * @param DateTimeImmutable   $local_dt Moment in the site timezone.
	 * @param array<string,array> $schedule Structured schedule.
	 * @return bool
	 */
	public static function is_after_hours( $local_dt, $schedule ) {
		if ( ! is_array( $schedule ) || empty( $schedule ) ) {
			return false;
		}

		$day_index = (int) $local_dt->format( 'N' ); // 1 = Monday.
		$day_key   = self::$day_keys[ $day_index - 1 ];

		if ( empty( $schedule[ $day_key ]['open'] ) ) {
			return true;
		}

		$now   = $local_dt->format( 'H:i' );
		$start = $schedule[ $day_key ]['start'];
		$end   = $schedule[ $day_key ]['end'];

		if ( '' === $start || '' === $end ) {
			return true;
		}

		if ( $end <= $start ) {
			// Wraps midnight.
			return ! ( $now >= $start || $now < $end );
		}

		return ! ( $now >= $start && $now < $end );
	}

	/**
	 * The open/closed state to send the middleware as `business_info.open_status` (middleware #483),
	 * or null when there is nothing to say.
	 *
	 * ⚠️ Computed at REQUEST time and never put in page HTML: pages are cached, so a state baked into
	 * one would be wrong within hours. The rule is the chat panel header's `hoursLine()` in
	 * public/js/sitestaffr-panel.js (start inclusive, end exclusive, an end at or before the start
	 * wraps midnight; closed means the next open day within a week), so the panel and the AI never
	 * disagree. Change them together.
	 *
	 * Shape: `{ state: 'open'|'closed', summary: '<plain English sentence>' }`.
	 *
	 * @param array<string,array>|null $schedule Structured schedule (get_schedule()).
	 * @param DateTimeImmutable        $local_dt Moment in the site timezone.
	 * @return array{state:string,summary:string}|null
	 */
	public static function open_status_for( $schedule, $local_dt ) {
		if ( ! is_array( $schedule ) || empty( $schedule ) ) {
			return null;
		}

		$day_index = (int) $local_dt->format( 'N' ); // 1 = Monday.
		$today     = isset( $schedule[ self::$day_keys[ $day_index - 1 ] ] ) ? $schedule[ self::$day_keys[ $day_index - 1 ] ] : null;
		$now       = $local_dt->format( 'H:i' );

		if ( is_array( $today ) && ! empty( $today['open'] ) && ! empty( $today['start'] ) && ! empty( $today['end'] ) ) {
			$wraps = $today['end'] <= $today['start'];
			$open  = $wraps ? ( $now >= $today['start'] || $now < $today['end'] ) : ( $now >= $today['start'] && $now < $today['end'] );
			if ( $open ) {
				return array(
					'state'   => 'open',
					'summary' => 'Open now until ' . self::clock_label( $today['end'] ) . '.',
				);
			}
			if ( $now < $today['start'] ) {
				return array(
					'state'   => 'closed',
					'summary' => 'Closed now. Opens today at ' . self::clock_label( $today['start'] ) . '.',
				);
			}
		}

		$names = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
		for ( $k = 1; $k <= 7; $k++ ) {
			$idx  = ( $day_index - 1 + $k ) % 7;
			$next = isset( $schedule[ self::$day_keys[ $idx ] ] ) ? $schedule[ self::$day_keys[ $idx ] ] : null;
			if ( is_array( $next ) && ! empty( $next['open'] ) && ! empty( $next['start'] ) ) {
				// Seven days on is today's weekday again: "Monday" alone would read as today.
				$when = 1 === $k ? 'tomorrow' : ( 7 === $k ? 'next ' . $names[ $idx ] : $names[ $idx ] );
				return array(
					'state'   => 'closed',
					'summary' => 'Closed now. Opens ' . $when . ' at ' . self::clock_label( $next['start'] ) . '.',
				);
			}
		}

		return array(
			'state'   => 'closed',
			'summary' => 'Closed now.',
		);
	}

	/**
	 * Add `open_status` to a business-info payload from the saved hours and the site timezone.
	 * Returned unchanged when no readable hours are set (the field is optional on the wire).
	 *
	 * @param array                  $business_info Payload going to the middleware.
	 * @param DateTimeImmutable|null $local_dt      Test hook: the moment to judge. Defaults to now.
	 * @return array
	 */
	public static function attach_open_status( $business_info, $local_dt = null ) {
		$state = self::get_state();

		if ( self::ALWAYS_OPEN === $state ) {
			$business_info['open_status'] = array(
				'state'   => 'open',
				'summary' => 'Open 24 hours, every day.',
			);
			return $business_info;
		}

		if ( 'configured' !== $state ) {
			return $business_info;
		}

		// Better silent than wrong (#696): see timezone_unset().
		if ( self::timezone_unset() ) {
			return $business_info;
		}

		if ( null === $local_dt ) {
			$local_dt = new DateTimeImmutable( 'now', wp_timezone() );
		}

		$status = self::open_status_for( self::get_schedule(), $local_dt );
		if ( null !== $status ) {
			$business_info['open_status'] = $status;
		}

		return $business_info;
	}

	/**
	 * True while the site still runs on WordPress's default clock: no zone name and a zero offset
	 * (Settings > General shows "UTC+0"). Hours are then read on UTC, so a Florida business reads as
	 * closed from noon on (#696). Every open/closed claim (the AI's open_status, the chat header) stays
	 * silent until the owner picks a zone, and the hours editors and the Dashboard ask them to.
	 *
	 * A zone picked on purpose, even "UTC" or Europe/London, is a name and counts as set; so does any
	 * non-zero manual offset.
	 *
	 * @return bool
	 */
	public static function timezone_unset() {
		return '' === trim( (string) get_option( 'timezone_string', '' ) ) && 0.0 === (float) get_option( 'gmt_offset', 0 );
	}

	/**
	 * Whether visitors would be told open or closed on a clock the owner never set: there are readable
	 * day-by-day hours (24/7 needs no clock) and timezone_unset().
	 *
	 * @return bool
	 */
	public static function hours_need_timezone() {
		return 'configured' === self::get_state() && self::timezone_unset();
	}

	/**
	 * Set the site's time zone (Settings > General's own option) to a named zone. Only real zone names
	 * are taken, and not "UTC": that is the clock the owner is being asked to replace.
	 *
	 * @param string $zone A zone name such as "America/New_York".
	 * @return bool True when saved.
	 */
	public static function set_timezone( $zone ) {
		$zone = trim( (string) $zone );
		if ( '' === $zone || 'UTC' === $zone || ! in_array( $zone, timezone_identifiers_list(), true ) ) {
			return false;
		}
		update_option( 'timezone_string', $zone );
		return true;
	}

	/**
	 * Validate a business-hours display string before it is saved. Moved here verbatim from
	 * SiteStaffr_Admin::validate_business_hours() (which now calls it), so wp-admin and the SiteStaffr
	 * App's Hours screen refuse exactly the same strings with the same words.
	 *
	 * @since 0.8.4 (here since 1.73.1)
	 *
	 * @param string $hours Business hours string to validate.
	 * @return array Validation result: array('valid' => bool, 'error' => string|null, 'sanitized' => string)
	 */
	public static function validate( $hours ) {
		// Empty is allowed (not required field)
		if ( empty( $hours ) ) {
			return array( 'valid' => true, 'error' => null, 'sanitized' => '' );
		}

		$hours_trimmed = trim( $hours );
		$hours_lower = strtolower( $hours_trimmed );

		// Check for corruption patterns that should NEVER be saved
		$corrupt_patterns = array( 'minutes seconds', 'minutes', 'seconds' );
		foreach ( $corrupt_patterns as $pattern ) {
			if ( $hours_lower === $pattern ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: REJECTED corrupt business hours: "' . $hours . '"' );
				return array(
					'valid' => false,
					'error' => __( 'Invalid business hours format detected. Please select valid hours or use a preset option.', 'sitestaffr' ),
					'sanitized' => '',
				);
			}
		}

		// Check minimum length (too short = likely corrupt)
		if ( strlen( $hours_trimmed ) < 3 ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr: REJECTED suspiciously short business hours: "' . $hours . '"' );
			return array(
				'valid' => false,
				'error' => __( 'Business hours are too short. Please provide valid hours or leave blank.', 'sitestaffr' ),
				'sanitized' => '',
			);
		}

		// Passed all validation checks
		return array( 'valid' => true, 'error' => null, 'sanitized' => $hours_trimmed );
	}

	/**
	 * Save the hours display string where every reader looks: the standalone option and the
	 * `business_hours` key of sitestaffr_settings, as Settings' and the wizard's saves write them. The
	 * string is sanitized and validated first; nothing is written when it is refused.
	 *
	 * @since 1.73.1
	 *
	 * @param string $hours Raw hours string ("Mon: 9:00 AM-5:00 PM, ..., Sun: Closed" or "24/7").
	 * @return true|WP_Error
	 */
	public static function save( $hours ) {
		$settings = get_option( 'sitestaffr_settings', array() );
		$applied  = self::apply_to( sanitize_text_field( (string) $hours ), $settings );
		if ( is_wp_error( $applied ) ) {
			return $applied;
		}
		update_option( 'sitestaffr_settings', $settings );

		return true;
	}

	/**
	 * The one hours write every save shares: validate, write the standalone option, and set the
	 * `business_hours` key of the caller's settings array, which the caller writes in its own single
	 * update. save() is it plus that write; wp-admin's Settings screen, Business Information, the
	 * wizard and its enhancement step call it with the settings array they are already saving, so
	 * hours never cost a second write of sitestaffr_settings (and the Settings API's own sanitize
	 * callback never writes the option it is sanitizing).
	 *
	 * The caller sanitizes first, as each always has; validate() is idempotent on its own output, so
	 * a string the caller already validated is written byte for byte as before.
	 *
	 * @since 1.73.1
	 *
	 * @param string $hours    Sanitized hours string.
	 * @param mixed  $settings The sitestaffr_settings array being saved (by reference).
	 * @return true|WP_Error Nothing is written when it is refused.
	 */
	public static function apply_to( $hours, &$settings ) {
		$validation = self::validate( (string) $hours );
		if ( ! $validation['valid'] ) {
			return new WP_Error( 'invalid_hours', $validation['error'] );
		}
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		update_option( 'sitestaffr_business_hours', $validation['sanitized'] );
		$settings['business_hours'] = $validation['sanitized'];
		self::$memo                 = null;

		return true;
	}

	/** "08:30" to "8:30 AM". */
	private static function clock_label( $hm ) {
		$parts = explode( ':', (string) $hm );
		$hour  = (int) $parts[0];
		$min   = isset( $parts[1] ) ? (int) $parts[1] : 0;
		return sprintf( '%d:%02d %s', $hour % 12 ? $hour % 12 : 12, $min, $hour >= 12 ? 'PM' : 'AM' );
	}
}
