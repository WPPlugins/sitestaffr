<?php
/**
 * Dashboard triage: pure partition/grouping logic for the admin dashboard.
 *
 * Splits conversation rows into Follow-ups (unread with captured contact),
 * Activity (everything real), and Brief (no-info rows aggregated into one
 * line per day). WP-independent by contract so it is testable under plain
 * PHP — see tests/dev/dashboard-triage-self-test.php.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.34.1
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Pure static helpers that decide where a conversation row belongs on the
 * dashboard. No DB access, no WP functions — rows in, buckets out.
 */
class SiteStaffr_Dashboard_Triage {

	/**
	 * A follow-up is a not-yet-handled conversation with captured contact info.
	 * Gated on the deliberate handled_at flag, NOT is_read, so opening a
	 * transcript never clears a lead that still needs a reply.
	 *
	 * @param object $call Call row.
	 * @return bool
	 */
	public static function is_follow_up( $call ) {
		if ( self::is_handled( $call ) ) {
			return false;
		}
		return self::has_contact( $call );
	}

	/**
	 * Whether the row was deliberately marked handled/followed-up (handled_at set).
	 *
	 * @param object $call Call row.
	 * @return bool
	 */
	private static function is_handled( $call ) {
		if ( empty( $call->handled_at ) ) {
			return false;
		}
		return '0000-00-00 00:00:00' !== (string) $call->handled_at;
	}

	/**
	 * A brief no-info row: nothing captured and nothing said worth reading.
	 *
	 * @param object $call Call row.
	 * @return bool
	 */
	public static function is_brief_no_info( $call ) {
		if ( self::has_contact( $call ) ) {
			return false;
		}
		$summary = isset( $call->ai_summary ) ? trim( (string) $call->ai_summary ) : '';
		if ( '' === $summary ) {
			return true;
		}
		return false !== stripos( $summary, 'no information collected' );
	}

	/**
	 * Rows for the Activity feed: everything that is not a follow-up, cut off after
	 * the Nth non-brief conversation. Brief rows newer than the cut-off stay so
	 * they still collapse into their day's line.
	 *
	 * @param object[] $calls         Call rows, newest first.
	 * @param int[]    $follow_up_ids Ids already shown as Follow-ups.
	 * @param int      $real_limit    How many non-brief conversations to show.
	 * @return object[]
	 */
	public static function build_activity_feed( $calls, $follow_up_ids, $real_limit = 6 ) {
		$out  = array();
		$real = 0;
		$skip = array_map( 'intval', (array) $follow_up_ids );
		foreach ( (array) $calls as $call ) {
			if ( in_array( (int) $call->id, $skip, true ) ) {
				continue;
			}
			if ( $real >= $real_limit ) {
				break;
			}
			if ( ! self::is_brief_no_info( $call ) ) {
				$real++;
			}
			$out[] = $call;
		}
		return $out;
	}

	/**
	 * A lead that was followed up: contact captured and handled_at set.
	 *
	 * @param object $call Call row.
	 * @return bool
	 */
	public static function is_handled_lead( $call ) {
		return self::is_handled( $call ) && self::has_contact( $call );
	}

	/**
	 * Partition rows into follow_ups / activity / brief buckets (input order kept).
	 *
	 * @param object[] $calls Call rows.
	 * @return array{follow_ups: object[], activity: object[], brief: object[]}
	 */
	public static function partition( $calls ) {
		$parts = array(
			'follow_ups' => array(),
			'activity'   => array(),
			'brief'      => array(),
		);
		foreach ( (array) $calls as $call ) {
			if ( self::is_follow_up( $call ) ) {
				$parts['follow_ups'][] = $call;
			} elseif ( self::is_brief_no_info( $call ) ) {
				$parts['brief'][] = $call;
			} else {
				$parts['activity'][] = $call;
			}
		}
		return $parts;
	}

	/**
	 * Day bucket key for a timestamp: 'today', 'yesterday', or 'Y-m-d'.
	 *
	 * Both timestamps must already be in the display timezone (the caller
	 * converts; this class stays timezone-agnostic).
	 *
	 * @param int $call_ts Row timestamp.
	 * @param int $now_ts  Current timestamp.
	 * @return string
	 */
	public static function day_key( $call_ts, $now_ts ) {
		$call_day = gmdate( 'Y-m-d', (int) $call_ts );
		if ( gmdate( 'Y-m-d', (int) $now_ts ) === $call_day ) {
			return 'today';
		}
		if ( gmdate( 'Y-m-d', (int) $now_ts - self::DAY_SECONDS ) === $call_day ) {
			return 'yesterday';
		}
		return $call_day;
	}

	/**
	 * One day in seconds (WP's DAY_IN_SECONDS without requiring WP to load).
	 *
	 * @var int
	 */
	const DAY_SECONDS = 86400;

	/**
	 * Group non-follow-up rows into ordered day buckets, separating real
	 * activity from brief no-info rows within each day.
	 *
	 * @param object[] $calls  Call rows, newest first.
	 * @param int      $now_ts Current timestamp (display timezone).
	 * @return array<string, array{calls: object[], brief: object[]}>
	 */
	public static function group_activity_by_day( $calls, $now_ts ) {
		$groups = array();
		foreach ( (array) $calls as $call ) {
			$call_ts = isset( $call->created_at ) ? strtotime( (string) $call->created_at ) : 0;
			$key     = self::day_key( $call_ts, $now_ts );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'calls' => array(),
					'brief' => array(),
				);
			}
			if ( self::is_brief_no_info( $call ) ) {
				$groups[ $key ]['brief'][] = $call;
			} else {
				$groups[ $key ]['calls'][] = $call;
			}
		}
		return $groups;
	}

	/**
	 * What the lead said they want, as one short plain-text line for the slip tag.
	 *
	 * @param object $call Call row.
	 * @param int    $max  Maximum characters before cutting at a word boundary.
	 * @return string '' when nothing was saved.
	 */
	public static function slip_wants( $call, $max = 60 ) {
		$raw = isset( $call->lead_interest ) ? (string) $call->lead_interest : '';
		$raw = trim( preg_replace( '/\s+/', ' ', strip_tags( $raw ) ) );
		// Count letters, not bytes: a byte cut can split an accented letter, and
		// esc_html() prints invalid UTF-8 as an empty string.
		if ( '' === $raw || mb_strlen( $raw, 'UTF-8' ) <= $max ) {
			return $raw;
		}
		$cut   = mb_substr( $raw, 0, $max, 'UTF-8' );
		// A space is one byte, so cutting the bytes at it is always safe. (WordPress
		// polyfills mb_substr and mb_strlen without mbstring, but not mb_strrpos.)
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > 0 ) {
			$cut = substr( $cut, 0, $space );
		}
		return rtrim( $cut, " ,.;:" ) . '...';
	}

	/**
	 * The one way to reach the lead that the slip's filled button uses.
	 *
	 * @param object $call Call row.
	 * @return array{type: string, value: string} type is phone, email or none.
	 */
	public static function primary_contact( $call ) {
		$phone = isset( $call->lead_phone ) ? trim( (string) $call->lead_phone ) : '';
		$email = isset( $call->lead_email ) ? trim( (string) $call->lead_email ) : '';
		if ( '' !== $phone ) {
			return array( 'type' => 'phone', 'value' => $phone );
		}
		if ( '' !== $email ) {
			return array( 'type' => 'email', 'value' => $email );
		}
		return array( 'type' => 'none', 'value' => '' );
	}

	/**
	 * First word of a name, for "Email Marisol".
	 *
	 * @param string $name Full name.
	 * @return string
	 */
	public static function first_name( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		return ( is_array( $parts ) && isset( $parts[0] ) ) ? $parts[0] : '';
	}

	/**
	 * Buy More Minutes shows only when minutes are not healthy, and never on the
	 * Free plan.
	 *
	 * @param string $minutes_tier healthy, medium or critical.
	 * @param bool   $is_free      Whether the site is on the Free plan.
	 * @return bool
	 */
	public static function buy_minutes_visible( $minutes_tier, $is_free ) {
		return ! $is_free && 'healthy' !== (string) $minutes_tier;
	}

	/**
	 * Whether the row captured any way to reach the visitor.
	 *
	 * @param object $call Call row.
	 * @return bool
	 */
	private static function has_contact( $call ) {
		if ( ! empty( $call->is_qualified_lead ) ) {
			return true;
		}
		$phone = isset( $call->lead_phone ) ? trim( (string) $call->lead_phone ) : '';
		$email = isset( $call->lead_email ) ? trim( (string) $call->lead_email ) : '';
		return '' !== $phone || '' !== $email;
	}
}
