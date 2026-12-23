<?php
/**
 * Agency code AJAX handlers for SiteStaffr admin (#520).
 *
 * A web agency gives its client one code. Entering it (setup step 2, or Settings → Account &
 * Connection → Agency) asks the middleware to give the agency's email billing access to this
 * site: plan, card and invoices, nothing else. The middleware owns the link, the rate limit and
 * every email; WordPress only forwards the code over the per-site HMAC channel and caches the
 * answer in `sitestaffr_agency_state` for display. The code itself is never stored or logged.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      1.67.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Connect, remove, status and dismiss for the site's agency.
 */
trait SiteStaffr_Admin_Agency_Ajax_Trait {

	/**
	 * Verify the nonce for where the request came from, and the capability.
	 *
	 * Setup posts the wizard's nonce, Settings the admin nonce. Either way only an administrator
	 * may change who manages this site's billing.
	 *
	 * @return string 'setup' or 'settings'.
	 */
	private function agency_guard() {
		$source = ( isset( $_POST['source'] ) && 'setup' === $_POST['source'] ) ? 'setup' : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- picks which nonce to verify, verified on the next line.
		check_ajax_referer( 'setup' === $source ? 'sitestaffr_setup_wizard' : 'sitestaffr_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'sitestaffr' ) ), 403 );
		}
		return $source;
	}

	/**
	 * The identity fields every per-site billing request carries.
	 *
	 * @param array $extra Endpoint-specific fields.
	 * @return array
	 */
	private function agency_payload( array $extra = array() ) {
		return array_merge(
			array(
				'account_id'      => sanitize_text_field( (string) get_option( 'sitestaffr_account_id', '' ) ),
				'installation_id' => sanitize_text_field( (string) get_option( 'sitestaffr_installation_id', '' ) ),
				'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
			),
			$extra
		);
	}

	/**
	 * Enter an agency code.
	 *
	 * @return void
	 */
	public function ajax_agency_connect() {
		$source = $this->agency_guard();
		$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in agency_guard().
		if ( '' === $code ) {
			// An empty box is not sent: the middleware would count it as a wrong code.
			wp_send_json_error( self::map_agency_error( new WP_Error( 'http_400', '', array( 'error' => 'invalid_code' ) ), $source ) );
		}
		$result = $this->post_billing_middleware_endpoint(
			'/api/agency/connect',
			$this->agency_payload(
				array(
					'code'         => substr( $code, 0, 40 ),
					// A setup connection is quiet: the middleware leaves the "connected" email to the
					// welcome email. Once the welcome has gone, the wizard reopened from the Dashboard
					// is no longer setup, or the owner would never hear about the agency.
					'source'       => ( 'setup' === $source && ! get_option( 'sitestaffr_welcome_email_sent' ) ) ? 'setup' : 'settings',
					'settings_url' => admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-agency' ),
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			// No answer at all (a timeout, say) may still have connected: the middleware sends the
			// owner's email before it replies. Ask once, so the box never hides a live connection.
			$data = $result->get_error_data();
			if ( ! is_array( $data ) || empty( $data['error'] ) ) {
				$status = $this->post_billing_middleware_endpoint( '/api/agency/status', $this->agency_payload() );
				if ( ! is_wp_error( $status ) && ! empty( $status['agency'] ) ) {
					$state = $this->agency_cache_update( self::agency_state_from_status( $status ) );
					wp_send_json_success( array( 'agency' => self::agency_view( $state ) ) );
				}
			}
			wp_send_json_error( self::map_agency_error( $result, $source ) );
		}
		$agency = isset( $result['agency'] ) && is_array( $result['agency'] ) ? $result['agency'] : array();
		$state  = $this->agency_cache_update(
			array(
				'status'       => 'connected',
				'name'         => isset( $agency['name'] ) ? $agency['name'] : '',
				'email'        => isset( $agency['email'] ) ? $agency['email'] : '',
				'connected_at' => isset( $agency['connected_at'] ) ? $agency['connected_at'] : '',
			)
		);
		wp_send_json_success( array( 'agency' => self::agency_view( $state ) ) );
	}

	/**
	 * "Remove agency access": the site's admin ends the link. The agency is not emailed.
	 *
	 * @return void
	 */
	public function ajax_agency_remove() {
		$this->agency_guard();
		$before = self::agency_cached_state();
		$result = $this->post_billing_middleware_endpoint( '/api/agency/remove', $this->agency_payload() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Connection error. Please try again.', 'sitestaffr' ) ) );
		}
		$state = $this->agency_cache_update(
			array(
				'status'        => 'none',
				'billing_email' => ! empty( $result['agency_is_billing_email'] ),
			)
		);
		$name  = '' !== $before['name'] ? $before['name'] : __( 'Your agency', 'sitestaffr' );
		wp_send_json_success(
			array(
				'agency' => self::agency_view( $state ),
				'notice' => ! empty( $result['agency_is_billing_email'] )
					? __( 'Agency access removed.', 'sitestaffr' ) . ' ' . self::agency_billing_email_note()
					: sprintf(
						/* translators: %s: the agency's name. */
						__( 'Agency access removed. %s can no longer see this site or manage its billing.', 'sitestaffr' ),
						$name
					),
			)
		);
	}

	/**
	 * Ask the middleware who the site's agency is now, and refresh the cache.
	 *
	 * The agency can remove the site from /manage without wp-admin, so the cache can be stale
	 * whenever Settings opens.
	 *
	 * @return void
	 */
	public function ajax_agency_status() {
		$this->agency_guard();
		$result = $this->post_billing_middleware_endpoint( '/api/agency/status', $this->agency_payload() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Connection error. Please try again.', 'sitestaffr' ) ) );
		}
		$state = $this->agency_cache_update( self::agency_state_from_status( $result ) );
		wp_send_json_success( array( 'agency' => self::agency_view( $state ) ) );
	}

	/**
	 * Hide the "your agency removed this site" notice for the removal it describes.
	 *
	 * Keyed on that removal's time, read from the cache rather than the request, so a later
	 * removal shows again.
	 *
	 * @return void
	 */
	public function ajax_agency_dismiss_removed() {
		$this->agency_guard();
		$before = self::agency_cached_state();
		if ( 'removed' !== $before['status'] ) {
			// Stale tab: the agency may have been reconnected since; leave that state alone.
			wp_send_json_success( array( 'agency' => self::agency_view( $before ) ) );
		}
		if ( '' !== $before['removed_at'] ) {
			update_option( 'sitestaffr_agency_removed_dismissed', $before['removed_at'], false );
		}
		$state = $this->agency_cache_update( array( 'status' => 'none' ) );
		wp_send_json_success( array( 'agency' => self::agency_view( $state ) ) );
	}

	/**
	 * Map the middleware's `/api/agency/status` answer to the cached state.
	 *
	 * Only a removal BY THE AGENCY gets its own notice; when the owner removed it, Settings has
	 * already said so and the row is simply empty again.
	 *
	 * @param array $result Decoded middleware body.
	 * @return array
	 */
	public static function agency_state_from_status( $result ) {
		$agency  = isset( $result['agency'] ) && is_array( $result['agency'] ) ? $result['agency'] : null;
		$removed = isset( $result['removed'] ) && is_array( $result['removed'] ) ? $result['removed'] : null;
		$billing = ! empty( $result['agency_is_billing_email'] );
		if ( $agency ) {
			return array(
				'status'        => 'connected',
				'name'          => isset( $agency['name'] ) ? $agency['name'] : '',
				'email'         => isset( $agency['email'] ) ? $agency['email'] : '',
				'connected_at'  => isset( $agency['connected_at'] ) ? $agency['connected_at'] : '',
				'billing_email' => $billing,
			);
		}
		if ( $removed && isset( $removed['removed_by'] ) && 'agency' === $removed['removed_by'] ) {
			$removed_at = isset( $removed['removed_at'] ) ? sanitize_text_field( (string) $removed['removed_at'] ) : '';
			if ( '' !== $removed_at && (string) get_option( 'sitestaffr_agency_removed_dismissed', '' ) !== $removed_at ) {
				return array(
					'status'        => 'removed',
					'name'          => isset( $removed['name'] ) ? $removed['name'] : '',
					'email'         => isset( $removed['email'] ) ? $removed['email'] : '',
					'removed_at'    => $removed_at,
					'removed_by'    => 'agency',
					'billing_email' => $billing,
				);
			}
		}
		return array( 'status' => 'none' );
	}

	/**
	 * Replace the cached agency state with a sanitized copy of `$state`.
	 *
	 * @param array $state Fields from the middleware.
	 * @return array The stored state.
	 */
	private function agency_cache_update( array $state ) {
		$clean = array(
			'status'        => in_array( isset( $state['status'] ) ? $state['status'] : '', array( 'connected', 'removed' ), true ) ? $state['status'] : 'none',
			'name'          => sanitize_text_field( (string) ( isset( $state['name'] ) ? $state['name'] : '' ) ),
			'email'         => sanitize_email( (string) ( isset( $state['email'] ) ? $state['email'] : '' ) ),
			'connected_at'  => sanitize_text_field( (string) ( isset( $state['connected_at'] ) ? $state['connected_at'] : '' ) ),
			'removed_at'    => sanitize_text_field( (string) ( isset( $state['removed_at'] ) ? $state['removed_at'] : '' ) ),
			'removed_by'    => sanitize_key( (string) ( isset( $state['removed_by'] ) ? $state['removed_by'] : '' ) ),
			'billing_email' => ! empty( $state['billing_email'] ),
			'checked_at'    => time(),
		);
		update_option( 'sitestaffr_agency_state', $clean, false );
		return $clean;
	}

	/**
	 * The cached state, with every key present.
	 *
	 * @return array
	 */
	public static function agency_cached_state() {
		$state = get_option( 'sitestaffr_agency_state', array() );
		$state = is_array( $state ) ? $state : array();
		return array_merge(
			array(
				'status'        => 'none',
				'name'          => '',
				'email'         => '',
				'connected_at'  => '',
				'removed_at'    => '',
				'removed_by'    => '',
				'billing_email' => false,
			),
			$state
		);
	}

	/**
	 * Every sentence the Agency row and the setup box show for `$state`, ready to print.
	 *
	 * Settings renders it in PHP and the scripts drop the same strings in with textContent, so
	 * the wording and the dates exist in one place.
	 *
	 * @param array|null $state Cached state; null reads it.
	 * @return array
	 */
	public static function agency_view( $state = null ) {
		$state = null === $state ? self::agency_cached_state() : array_merge( self::agency_cached_state(), $state );
		$name  = '' !== $state['name'] ? $state['name'] : __( 'Your agency', 'sitestaffr' );
		$who   = '' !== $state['email'] ? $state['email'] : $name;

		$words    = preg_split( '/\s+/', trim( $name ) );
		$initials = '';
		foreach ( array_slice( $words, 0, 2 ) as $word ) {
			$initials .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
		}
		$initials = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials ) : strtoupper( $initials );

		$plan  = '';
		$cache = class_exists( 'SiteStaffr_Billing_State' ) ? SiteStaffr_Billing_State::get_cache() : array();
		$key   = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
		$plans = class_exists( 'SiteStaffr_Usage_Keep_Voice' ) ? SiteStaffr_Usage_Keep_Voice::plans() : array();
		if ( isset( $plans[ $key ] ) ) {
			$plan = $plans[ $key ]['label'];
		}
		$has_plan = class_exists( 'SiteStaffr_Wizard_Plan_State' )
			&& in_array( SiteStaffr_Wizard_Plan_State::from_cache( $cache, time() )['kind'], array( 'paid', 'free', 'comped' ), true );
		$stays = '' !== $plan
			/* translators: %s: plan name, e.g. Business. */
			? sprintf( __( 'this site stays on the %s plan', 'sitestaffr' ), $plan )
			: __( 'this site stays on its current plan', 'sitestaffr' );

		return array(
			'status'         => $state['status'],
			'name'           => $name,
			'email'          => $state['email'],
			'initials'       => $initials,
			'setup_title'    => sprintf(
				/* translators: %s: the agency's name. */
				__( 'Connected to %s', 'sitestaffr' ),
				$name
			),
			'setup_body'     => sprintf(
				$has_plan
					/* translators: 1: the agency's name, 2: the agency's email. */
					? __( '%1$s (%2$s) can now manage this site\'s plan, card and invoices at sitestaffr.com/manage. Nothing was charged. Press Continue above to keep going.', 'sitestaffr' )
					/* translators: 1: the agency's name, 2: the agency's email. */
					: __( '%1$s (%2$s) can now manage this site\'s plan, card and invoices at sitestaffr.com/manage. Nothing was charged. Choose a plan above to keep going.', 'sitestaffr' ),
				$name,
				$who
			),
			'access'         => sprintf(
				/* translators: %s: the agency's email. */
				__( '%s can manage this site\'s plan, card and invoices at sitestaffr.com/manage. It cannot change your agent, your settings or your conversations.', 'sitestaffr' ),
				$who
			),
			'since'          => '' !== self::agency_date( $state['connected_at'] )
				? sprintf(
					/* translators: %s: a date, e.g. October 22, 2026. */
					__( 'Connected %s with an agency code.', 'sitestaffr' ),
					self::agency_date( $state['connected_at'] )
				)
				: __( 'Connected with an agency code.', 'sitestaffr' ),
			'remove_confirm' => $state['billing_email'] ? self::agency_billing_email_note() : sprintf(
				/* translators: %s: the agency's name. */
				__( '%s will no longer be able to see this site or manage its plan, card and invoices, and the site leaves its list at sitestaffr.com/manage. Your plan, your agent and your card on file stay as they are.', 'sitestaffr' ),
				$name
			),
			'removed_title'  => sprintf(
				/* translators: 1: the agency's name, 2: a date, e.g. October 25, 2026. */
				__( '%1$s removed this site from its agency list on %2$s.', 'sitestaffr' ),
				$name,
				self::agency_date( $state['removed_at'] )
			),
			'removed_body'   => $state['billing_email'] ? self::agency_billing_email_note() : sprintf(
				/* translators: 1: the agency's email, 2: "this site stays on the Business plan". */
				__( '%1$s can no longer see this site or manage its billing. Nothing else changed: %2$s, your agent keeps answering visitors, and your card on file and invoices stay as they are. You still manage billing in Usage & Billing.', 'sitestaffr' ),
				$who,
				$stays
			),
			'removed_help'   => sprintf(
				/* translators: %s: the agency's name. */
				__( 'If this was a mistake, ask %s for its current agency code and enter it here. Agencies can replace their code at any time, so an old one may no longer work.', 'sitestaffr' ),
				$name
			),
		);
	}

	/**
	 * What the owner is told instead of "no longer sees this site" when the agency is also the
	 * billing email: the middleware keeps that address authorized for billing.
	 *
	 * @return string
	 */
	private static function agency_billing_email_note() {
		return __( 'This agency is also this site\'s billing email, so it keeps billing access until you change the billing email at sitestaffr.com/manage.', 'sitestaffr' );
	}

	/**
	 * "October 22, 2026" in the site's time zone, or '' for a missing date.
	 *
	 * @param string $iso ISO 8601 time from the middleware.
	 * @return string
	 */
	private static function agency_date( $iso ) {
		$ts = '' !== (string) $iso ? strtotime( (string) $iso ) : false;
		return false === $ts ? '' : wp_date( 'F j, Y', $ts );
	}

	/**
	 * Turn a middleware refusal into what the code box says.
	 *
	 * A mistyped code and a replaced one get the same answer, as the middleware intends.
	 *
	 * @param WP_Error $error  From post_billing_middleware_endpoint().
	 * @param string   $source 'setup' or 'settings'.
	 * @return array { code, message, retry_minutes }
	 */
	public static function map_agency_error( $error, $source = 'settings' ) {
		$data    = $error->get_error_data();
		$code    = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : '';
		$setup   = 'setup' === $source;
		$minutes = 0;

		switch ( $code ) {
			case 'invalid_code':
				$message = __( 'That code didn\'t work. Check it with your agency. If they made a new code recently, ask them for the current one.', 'sitestaffr' );
				break;
			case 'too_many_tries':
				$seconds = isset( $data['retry_after_seconds'] ) ? (int) $data['retry_after_seconds'] : 900;
				$minutes = max( 1, (int) ceil( $seconds / 60 ) );
				$message = $setup
					/* translators: %d: minutes until the box can be used again. */
					? sprintf( _n( 'Too many tries for now. You can try again in %d minute, or skip this and add the code later in Settings.', 'Too many tries for now. You can try again in %d minutes, or skip this and add the code later in Settings.', $minutes, 'sitestaffr' ), $minutes )
					/* translators: %d: minutes until the box can be used again. */
					: sprintf( _n( 'Too many tries for now. You can try again in %d minute.', 'Too many tries for now. You can try again in %d minutes.', $minutes, 'sitestaffr' ), $minutes );
				break;
			case 'agency_already_connected':
				$message = $setup
					? __( 'An agency is already connected to this site. You can remove it in Settings.', 'sitestaffr' )
					: __( 'An agency is already connected to this site.', 'sitestaffr' );
				break;
			case 'max_emails_reached':
				$message = __( 'This site already has 10 people who can manage billing. Remove one at sitestaffr.com/manage first.', 'sitestaffr' );
				break;
			case 'agency_codes_not_configured':
				$message = __( 'Agency codes aren\'t available right now. Please try again later.', 'sitestaffr' );
				break;
			default:
				$code    = 'connection_error';
				$message = __( 'Connection error. Please try again.', 'sitestaffr' );
		}

		return array(
			'code'          => $code,
			'message'       => $message,
			'retry_minutes' => $minutes,
		);
	}
}
