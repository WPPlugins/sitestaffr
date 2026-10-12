<?php
/**
 * Free plan presentation.
 *
 * The middleware decides whether a site is on the Free plan and enforces every Free limit
 * (middleware #300). This class only words what the plugin shows about it, as pure functions
 * over the billing cache, so the wording is testable without WordPress.
 *
 * @package SiteStaffr
 * @since   1.57.2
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

	/**
	 * The Free notice for this cache, or null when there is none to show.
	 *
	 * @param array $cache Billing cache.
	 * @return array|null { level, message, cta_label, cta_url }
	 */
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
	 * @param array  $cache     Billing cache.
	 * @param string $site_name Site name.
	 * @param string $url       Where the plans are.
	 * @return array|null { subject, body, marker }
	 */
	public static function denied_email( $cache, $site_name, $url ) {
		if ( ! SiteStaffr_Billing_State::is_free_plan( $cache ) ) {
			return null;
		}
		$usage = SiteStaffr_Billing_State::free_usage( $cache );
		if ( null === $usage || $usage['previous_denied'] <= 0 || null === $usage['resets_ts'] || '' === $usage['resets_at'] ) {
			return null;
		}
		$last_month = new DateTime( '@' . $usage['resets_ts'] );
		$last_month->setTimezone( new DateTimeZone( 'America/New_York' ) );
		$last_month->modify( 'first day of -2 months' );
		$month = wp_date( 'F', $last_month->getTimestamp(), new DateTimeZone( 'America/New_York' ) );

		$subject = sprintf(
			/* translators: %1$s: site name, %2$s: month name. */
			__( '[%1$s] Your AI reached its Free plan limit in %2$s', 'sitestaffr' ),
			$site_name,
			$month
		);
		$times = sprintf(
			/* translators: %d: number of times visitors were shown the contact form. */
			_n( '%d time', '%d times', $usage['previous_denied'], 'sitestaffr' ),
			$usage['previous_denied']
		);
		$body = sprintf(
			/* translators: %1$s: site name, %2$d: monthly conversation limit, %3$s: month name, %4$s: like "7 times". */
			__( 'Your AI on %1$s answers up to %2$d visitor conversations a month on the Free plan. In %3$s it reached the plan\'s monthly limit, and visitors were shown your contact form %4$s instead of getting an answer. Any details they left still reached you.', 'sitestaffr' ),
			$site_name,
			$usage['limit'],
			$month,
			$times
		);
		$body .= "\n\n" . __( 'Upgrade to have the AI answer every visitor, with unlimited text chat, voice, the Blog Agent and AI Visibility.', 'sitestaffr' );
		$body .= "\n\n" . sprintf(
			/* translators: %s: link to the plans. */
			__( 'Restore full access: %s', 'sitestaffr' ),
			$url
		);

		return array(
			'subject' => $subject,
			'body'    => $body,
			'marker'  => $usage['resets_at'],
		);
	}

	/**
	 * Send the monthly email once per period. Hooked to `sitestaffr_billing_cache_refreshed`,
	 * which fires after a successful account-state pull.
	 *
	 * @return void
	 */
	public static function maybe_send_denied_email() {
		if ( ! class_exists( 'SiteStaffr_Billing_State' ) ) {
			return;
		}
		// Plain text email: "Smith &amp; Sons" must read "Smith & Sons".
		$email = self::denied_email( SiteStaffr_Billing_State::get_cache(), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), self::plans_url() );
		if ( null === $email || get_option( self::DENIED_EMAIL_OPTION, '' ) === $email['marker'] ) {
			return;
		}
		// This is an upsell email, not an alert: it goes where the owner pointed the health alerts
		// and stays silent when they switched those off or gave no address. It never falls back to
		// the WordPress admin address. Checked after the Free test, so paid sites never read it.
		if ( ! class_exists( 'SiteStaffr_Email_Recipients' ) || ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_HEALTH ) ) {
			return;
		}
		list( $to, $cc ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_HEALTH );
		if ( empty( $to ) ) {
			return;
		}
		$headers = array();
		foreach ( $cc as $address ) {
			$headers[] = 'Cc: ' . $address;
		}
		// Claim the period before sending: a mail server that times out must not be retried on
		// every page load, and a retry after a slow success would send twice. A missed upsell
		// email is acceptable.
		if ( ! self::claim_denied_email_period( $email['marker'] ) ) {
			return;
		}
		if ( ! wp_mail( $to, $email['subject'], $email['body'], $headers ) && class_exists( 'SiteStaffr_Logger' ) ) {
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
	 *
	 * @param string $marker The period's reset time.
	 * @return bool True when this request claimed it.
	 */
	public static function claim_denied_email_period( $marker ) {
		global $wpdb;
		// The row has to exist for the UPDATE to find it. A no-op when it already does.
		add_option( self::DENIED_EMAIL_OPTION, '', '', 'no' );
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

	/**
	 * A date as owners read it: `F j` in America/New_York.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	public static function format_date( $ts ) {
		return wp_date( 'F j', (int) $ts, new DateTimeZone( 'America/New_York' ) );
	}

	/**
	 * Where "Restore full access" goes: the plan cards on the Usage page.
	 *
	 * @return string
	 */
	public static function plans_url() {
		return admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' );
	}

	/**
	 * How long closing a SiteStaffr alert lasts. The Free notice stays closed until the month
	 * resets, so an owner who closed it sees it once a month, plus once more if the limit is
	 * reached (a different level). Everything else keeps the existing one day.
	 *
	 * @param string $level Alert level being closed.
	 * @param array  $cache Billing cache.
	 * @param int    $now   Unix time.
	 * @return int Unix time the close lasts until.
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

	/**
	 * The Usage page's monthly line, like "12 of 50 conversations this month, resets November 1".
	 *
	 * @param array $usage Result of SiteStaffr_Billing_State::free_usage().
	 * @return string
	 */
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

	/**
	 * The plan name on the Usage page.
	 *
	 * @param array|null $usage Result of SiteStaffr_Billing_State::free_usage().
	 * @return string
	 */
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

	/**
	 * The service's own message for a Free refusal, or '' when the body is not one.
	 *
	 * @param mixed $data Decoded middleware response body.
	 * @return string
	 */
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
