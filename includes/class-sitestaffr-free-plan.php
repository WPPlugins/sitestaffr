<?php
/**
 * Free plan presentation.
 *
 * The middleware decides whether a site is on the Free plan and enforces every Free limit
 * (middleware #300). This class only words what the plugin shows about it, as pure functions
 * over the billing cache, so the wording is testable without WordPress.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Free_Plan {

	/** Dismiss level of the notice while under the monthly limit. */
	const NOTICE_LEVEL = 'free';

	/** Dismiss level of the notice once the monthly limit is reached. */
	const NOTICE_LEVEL_CAP = 'free_cap';

	/** Option holding the reset instant of the period whose email was sent. */
	const DENIED_EMAIL_OPTION = 'sitestaffr_free_denied_email_sent_for';

	/** The Free notice for this cache, or null when there is none to show. */
	public static function notice( $cache ) {
		if ( ! SiteStaffr_Billing_State::is_free_plan( $cache ) ) {
			return null;
		}
		$usage = SiteStaffr_Billing_State::free_usage( $cache );
		if ( null === $usage || $usage['limit'] <= 0 || null === $usage['resets_ts'] ) {
			return null;
		}

		$resets = self::format_date( $usage['resets_ts'] );

		if ( $usage['used'] >= $usage['limit'] ) {
			$message = sprintf(
				/* translators: %1$d: monthly conversation limit, %2$s: date the month resets, like November 1. */
				__( 'Your AI answered %1$d visitor conversations this month, the Free plan\'s limit. Until %2$s, new visitors see your contact form instead, and their details still reach you. Upgrade to have the AI answer them.', 'sitestaffr' ),
				$usage['limit'],
				$resets
			);
			$level = self::NOTICE_LEVEL_CAP;
		} else {
			// A former subscriber keeps a period end from Stripe; a trial never had one.
			$opening = empty( $cache['subscription_current_period_end'] )
				? __( 'Your free trial has ended, and your AI chat is still on.', 'sitestaffr' )
				: __( 'Your subscription has ended, and your AI chat is still on.', 'sitestaffr' );
			$message = $opening . ' ' . sprintf(
				/* translators: %1$d: monthly conversation limit, %2$d: conversations used this month, %3$s: date the month resets, like November 1. */
				__( 'The Free plan answers up to %1$d visitor conversations a month by text. %2$d of %1$d used this month, resets %3$s. Upgrade for unlimited text chat, voice, the Blog Agent and AI Visibility.', 'sitestaffr' ),
				$usage['limit'],
				$usage['used'],
				$resets
			);
			$level = self::NOTICE_LEVEL;
		}

		return array(
			'level'     => $level,
			'message'   => $message,
			'cta_label' => __( 'Restore full access', 'sitestaffr' ),
			'cta_url'   => self::plans_url(),
		);
	}

	/**
	 * The monthly owner email about visitors who reached the contact form because the Free
	 * limit was reached last month, or null when there is nothing to say.
	 *
	 * SiteStaffr draws and words it in the business's brand (owner emails round 1, #532); this
	 * only supplies the numbers.
	 *
	 * @return array{data:array,marker:string}|null
	 */
	public static function denied_email( $cache, $url ) {
		if ( ! SiteStaffr_Billing_State::is_free_plan( $cache ) ) {
			return null;
		}
		$usage = SiteStaffr_Billing_State::free_usage( $cache );
		if ( null === $usage || $usage['previous_denied'] <= 0 || null === $usage['resets_ts'] || '' === $usage['resets_at'] ) {
			return null;
		}
		$tz         = new DateTimeZone( 'America/New_York' );
		$last_month = new DateTime( '@' . $usage['resets_ts'] );
		$last_month->setTimezone( $tz );
		$last_month->modify( 'first day of -2 months' );

		return array(
			'data'   => array(
				'month'          => $last_month->format( 'Y-m' ),
				'shown_form'     => $usage['previous_denied'],
				'so_far'         => $usage['used'],
				'free_limit'     => $usage['limit'],
				'free_resets_on' => wp_date( 'Y-m-d', $usage['resets_ts'], $tz ),
				'plans_url'      => $url,
			),
			'marker' => $usage['resets_at'],
		);
	}

	/**
	 * Send the monthly email once per period. Hooked to `sitestaffr_billing_cache_refreshed`,
	 * which fires after a successful account-state pull.
	 */
	public static function maybe_send_denied_email() {
		if ( ! class_exists( 'SiteStaffr_Billing_State' ) || ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			return;
		}
		$email = self::denied_email( SiteStaffr_Billing_State::get_cache(), self::plans_url() );
		if ( null === $email || get_option( self::DENIED_EMAIL_OPTION, '' ) === $email['marker'] ) {
			return;
		}
		// This is an upsell email, not an alert: it goes where the owner pointed the health alerts
		// and stays silent when they switched those off or gave no address. It never falls back to
		// the WordPress admin address (send_usage_alert() applies the same rule). Checked here too,
		// so a switched-off month is not claimed.
		if ( ! class_exists( 'SiteStaffr_Email_Recipients' ) || ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_HEALTH ) ) {
			return;
		}
		// Claim the period before sending: a request that times out must not be retried on every
		// page load, and a retry after a slow success would send twice. A missed upsell email is
		// acceptable.
		if ( ! self::claim_denied_email_period( $email['marker'] ) ) {
			return;
		}
		$notifier = new SiteStaffr_Email_Notifications();
		if ( ! $notifier->send_usage_alert( 'free_month', $email['data'] ) && class_exists( 'SiteStaffr_Logger' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Free plan: monthly email send failed - not retried this month' );
		}
	}

	/**
	 * Claim a period for the monthly email, atomically.
	 *
	 * ⚠️ Not get_option() then update_option(). Two page loads can refresh a stale billing cache
	 * at the same moment; both would read "not sent yet" and both would send. The UPDATE only
	 * changes a row that does not already hold this period, so exactly one request sees a
	 * changed row and sends.
	 */
	public static function claim_denied_email_period( $marker ) {
		global $wpdb;
		// The row has to exist for the UPDATE to find it; created as '', never overwritten.
		SiteStaffr_Billing_State::create_option_row( self::DENIED_EMAIL_OPTION );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-set; the options API has none. The cache is cleared below.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value <> %s",
				$marker,
				self::DENIED_EMAIL_OPTION,
				$marker
			)
		);
		wp_cache_delete( self::DENIED_EMAIL_OPTION, 'options' );
		return 1 === (int) $changed;
	}

	/** A date as owners read it: `F j` in America/New_York. */
	public static function format_date( $ts ) {
		return wp_date( 'F j', (int) $ts, new DateTimeZone( 'America/New_York' ) );
	}

	/** Where "Restore full access" goes: the plan cards on the Usage page. */
	public static function plans_url() {
		return admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' );
	}

	/**
	 * How long closing a SiteStaffr alert lasts. The Free notice stays closed until the month
	 * resets, so an owner who closed it sees it once a month, plus once more if the limit is
	 * reached (a different level). Everything else keeps the existing one day.
	 */
	public static function dismiss_until( $level, $cache, $now ) {
		$one_day = (int) $now + 86400;
		if ( self::NOTICE_LEVEL !== $level && self::NOTICE_LEVEL_CAP !== $level ) {
			return $one_day;
		}
		$usage = is_array( $cache ) ? SiteStaffr_Billing_State::free_usage( $cache ) : null;
		if ( null === $usage || null === $usage['resets_ts'] ) {
			return $one_day;
		}
		$resets = (int) $usage['resets_ts'];
		if ( $resets <= (int) $now || $resets > (int) $now + 32 * 86400 ) {
			return $one_day;
		}
		return $resets;
	}

	/** The Usage page's monthly line, like "12 of 50 conversations this month, resets November 1". */
	public static function usage_line( $usage ) {
		if ( null === $usage['resets_ts'] ) {
			return sprintf(
				/* translators: %1$d: conversations used this month, %2$d: monthly limit. */
				__( '%1$d of %2$d conversations this month', 'sitestaffr' ),
				$usage['used'],
				$usage['limit']
			);
		}
		return sprintf(
			/* translators: %1$d: conversations used this month, %2$d: monthly limit, %3$s: reset date, like November 1. */
			__( '%1$d of %2$d conversations this month, resets %3$s', 'sitestaffr' ),
			$usage['used'],
			$usage['limit'],
			self::format_date( $usage['resets_ts'] )
		);
	}

	public static function plan_label( $usage ) {
		if ( ! is_array( $usage ) || $usage['limit'] <= 0 ) {
			return __( 'Free plan', 'sitestaffr' );
		}
		return sprintf(
			/* translators: %d: monthly AI conversation limit. */
			__( 'Free plan (up to %d AI conversations a month)', 'sitestaffr' ),
			$usage['limit']
		);
	}

	/** The middleware's own message for a Free refusal, or '' when the body is not one. */
	public static function refusal_message( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['reason'], $data['error'] ) || ! is_string( $data['error'] ) ) {
			return '';
		}
		if ( ! in_array( $data['reason'], array( 'free_plan', 'free_profile_limit' ), true ) ) {
			return '';
		}
		return sanitize_text_field( $data['error'] );
	}
}
