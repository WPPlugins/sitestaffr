<?php
/**
 * Business settings AJAX handlers for SiteStaffr admin.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw request values are immediately unslashed and sanitized via dedicated validators/sanitizers.
trait SiteStaffr_Admin_Business_Settings_Ajax_Trait {

	/**
	 * Sanitize a Detailed Business Profile body.
	 *
	 * Stored body-only (the summary lives in `business_context`), so a leading SUMMARY block is
	 * stripped. Shared by both save paths so they sanitize identically.
	 *
	 * @param string $raw Unslashed raw profile body.
	 * @return string Sanitized, length-capped body.
	 */
	private function sanitize_business_profile_body( $raw ) {
		$body = self::strip_summary_section( sanitize_textarea_field( (string) $raw ) );
		if ( strlen( $body ) > self::BUSINESS_PROFILE_BODY_MAX_LENGTH ) {
			$body = substr( $body, 0, self::BUSINESS_PROFILE_BODY_MAX_LENGTH );
		}
		return $body;
	}

	/**
	 * AJAX: save the Detailed Business Profile on its own (Blog Agent → Profile).
	 *
	 * Does NOT reuse ajax_save_business_settings(), which writes every business key
	 * unconditionally and would blank the phone, hours and greeting this screen never posts.
	 */
	public function ajax_save_business_profile() {
		if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$business_profile = $this->sanitize_business_profile_body(
			isset( $_POST['business_profile'] ) ? wp_unslash( $_POST['business_profile'] ) : '' // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_business_profile_body().
		);

		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings['business_profile'] = $business_profile;

		// Never touches `auto_update_summary`, which belongs to the Settings screen.
		if ( isset( $_POST['auto_update_profile'] ) ) {
			$settings['auto_update_profile'] = ! empty( $_POST['auto_update_profile'] ) ? 1 : 0;
		}

		update_option( 'sitestaffr_settings', $settings );

		wp_send_json_success(
			array(
				'message'          => __( 'Profile saved.', 'sitestaffr' ),
				'business_profile' => $business_profile,
			)
		);
	}

	/**
	 * AJAX: "Use New York time" on the time zone notice (#696). Writes WordPress's own timezone_string,
	 * as Settings > General would, and only a real zone name (SiteStaffr_Business_Hours::set_timezone()).
	 */
	public function ajax_set_site_timezone() {
		if ( ! check_ajax_referer( 'sitestaffr_set_site_timezone', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ), 403 );
			return;
		}

		$zone = isset( $_POST['zone'] ) ? sanitize_text_field( wp_unslash( $_POST['zone'] ) ) : '';
		if ( ! SiteStaffr_Business_Hours::set_timezone( $zone ) ) {
			wp_send_json_error( array( 'message' => __( 'That time zone isn\'t one WordPress knows.', 'sitestaffr' ) ), 400 );
			return;
		}

		// "America/Argentina/Buenos_Aires" reads as "Buenos Aires", as the button did.
		$city = str_replace( '_', ' ', substr( $zone, strrpos( $zone, '/' ) + 1 ) );

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: a city from the time zone, like "New York", 2: the time there now, like "1:20 pm". */
					__( 'Your site now runs on %1$s time, where it\'s %2$s. The chat tells visitors whether you\'re open again.', 'sitestaffr' ),
					$city,
					wp_date( get_option( 'time_format', 'g:i a' ), null, new DateTimeZone( $zone ) )
				),
			)
		);
	}

	/**
	 * AJAX: Settings → Account & Connection middleware health check.
	 */
	public function ajax_test_mw_connection() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$middleware_url = defined( 'SITESTAFFR_MIDDLEWARE_URL' )
			? SITESTAFFR_MIDDLEWARE_URL
			: get_option( 'sitestaffr_middleware_url', '' );

		if ( empty( $middleware_url ) ) {
			wp_send_json_error( array( 'message' => __( 'No service URL is configured.', 'sitestaffr' ) ) );
			return;
		}

		$started  = microtime( true );
		$response = wp_remote_get( trailingslashit( $middleware_url ) . 'health', array( 'timeout' => 10 ) );
		$latency  = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array(
				/* translators: %s: connection error detail. */
				'message' => sprintf( __( 'Could not reach the SiteStaffr service (%s).', 'sitestaffr' ), $response->get_error_message() ),
			) );
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			wp_send_json_error( array(
				/* translators: %d: HTTP status code. */
				'message' => sprintf( __( 'Service responded with HTTP %d.', 'sitestaffr' ), $code ),
			) );
			return;
		}

		wp_send_json_success( array(
			/* translators: %d: round-trip time in milliseconds. */
			'message' => sprintf( __( 'Connected — service healthy (%dms).', 'sitestaffr' ), $latency ),
		) );
	}

	/**
	 * AJAX: save all Business Information fields from the Settings page in one request.
	 */
	public function ajax_save_business_settings() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$business_name = isset( $_POST['business_name'] )
			? sanitize_text_field( wp_unslash( $_POST['business_name'] ) )
			: '';
		$business_name = trim( $business_name );

		if ( '' === $business_name ) {
			wp_send_json_error(
				array(
					'message' => __( 'Business name is required.', 'sitestaffr' ),
				)
			);
			return;
		}

		$business_phone = isset( $_POST['business_phone'] )
			? sanitize_text_field( wp_unslash( $_POST['business_phone'] ) )
			: '';

		$business_context_raw = isset( $_POST['business_context'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_business_description().
			? wp_unslash( $_POST['business_context'] )
			: '';
		$description_result   = $this->sanitize_business_description( $business_context_raw );
		$business_context     = $description_result['value'];

		// This form does not render the profile (it lives on Blog Agent → Profile), so an
		// ABSENT field means "leave it alone". Treating it as empty would wipe the profile.
		if ( isset( $_POST['business_profile'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_business_profile_body().
			$business_profile = $this->sanitize_business_profile_body( wp_unslash( $_POST['business_profile'] ) );
		} else {
			$stored_settings  = get_option( 'sitestaffr_settings', array() );
			$business_profile = is_array( $stored_settings ) && isset( $stored_settings['business_profile'] )
				? (string) $stored_settings['business_profile']
				: '';
		}

		$plan_key               = $this->get_current_plan_key();
		$custom_greeting_result = array(
			'value'     => '',
			'truncated' => false,
		);
		$custom_greeting_tone = self::CUSTOM_GREETING_TONE_DEFAULT;
		if ( $this->is_custom_greeting_allowed_for_plan( $plan_key ) ) {
			// The Settings page does not render the greeting or the tone (they live on My AI Agent):
			// an ABSENT field keeps the stored value, or every autosave here would reset the tone (#354).
			$stored_settings = get_option( 'sitestaffr_settings', array() );
			$stored_settings = is_array( $stored_settings ) ? $stored_settings : array();
			$custom_greeting_raw = isset( $_POST['custom_greeting'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_custom_greeting().
				? wp_unslash( $_POST['custom_greeting'] )
				: null;
			$custom_greeting_result = null === $custom_greeting_raw
				? $this->sanitize_custom_greeting( isset( $stored_settings['custom_greeting'] ) ? (string) $stored_settings['custom_greeting'] : '' )
				: $this->sanitize_custom_greeting( $custom_greeting_raw );
			$custom_greeting_tone = isset( $_POST['custom_greeting_tone'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_custom_greeting_tone().
				? $this->sanitize_custom_greeting_tone( wp_unslash( $_POST['custom_greeting_tone'] ) )
				: $this->sanitize_custom_greeting_tone( $stored_settings['custom_greeting_tone'] ?? '' );
		}
		$custom_greeting = $custom_greeting_result['value'];

		$business_hours_raw = isset( $_POST['business_hours'] )
			? sanitize_text_field( wp_unslash( $_POST['business_hours'] ) )
			: '';
		$hours_validation = $this->validate_business_hours( $business_hours_raw );

		if ( ! $hours_validation['valid'] ) {
			wp_send_json_error( array( 'message' => $hours_validation['error'] ) );
			return;
		}
		$business_hours = $hours_validation['sanitized'];

		$valid_voices = array(
			'marin',
			'cedar',
			'alloy',
			'ash',
			'coral',
			'echo',
			'sage',
			'shimmer',
			'ballad',
			'verse',
		);
		$ai_voice_raw = isset( $_POST['ai_voice'] )
			? sanitize_text_field( wp_unslash( $_POST['ai_voice'] ) )
			: 'marin';
		$ai_voice = in_array( $ai_voice_raw, $valid_voices, true ) ? $ai_voice_raw : 'marin';

		$plan_allowed_voices = SiteStaffr_Admin::get_voices_for_plan( $plan_key );
		if ( ! in_array( $ai_voice, $plan_allowed_voices, true ) ) {
			// Silently fall back to current saved voice or default.
			$current_settings = get_option( 'sitestaffr_settings', array() );
			$ai_voice         = isset( $current_settings['ai_voice'] ) && in_array( $current_settings['ai_voice'], $plan_allowed_voices, true )
				? $current_settings['ai_voice']
				: 'marin';
		}

		// Standalone options mirror sanitize_settings().
		update_option( 'sitestaffr_business_phone', $business_phone );
		self::save_business_description_option( $business_context );

		$widget_settings = get_option( 'sitestaffr_widget_settings', array() );
		if ( ! is_array( $widget_settings ) ) {
			$widget_settings = array();
		}
		$widget_settings['ai_voice'] = $ai_voice;
		update_option( 'sitestaffr_widget_settings', $widget_settings );

		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['business_name']         = $business_name;
		$settings['business_phone']        = $business_phone;
		$settings['business_context']      = $business_context;
		$settings['business_profile']      = $business_profile;
		SiteStaffr_Business_Hours::apply_to( $business_hours, $settings );
		$settings['custom_greeting']       = $custom_greeting;
		$settings['custom_greeting_tone']  = $custom_greeting_tone;
		$settings['ai_voice']              = $ai_voice;
		// This screen renders the summary checkbox, so absent means unticked.
		// `auto_update_profile` lives on Blog Agent → Profile: write it only when posted,
		// or every save here would switch that toggle off.
		$settings['auto_update_summary']   = ! empty( $_POST['auto_update_summary'] ) ? 1 : 0;
		if ( isset( $_POST['auto_update_profile'] ) ) {
			$settings['auto_update_profile'] = ! empty( $_POST['auto_update_profile'] ) ? 1 : 0;
		}

		update_option( 'sitestaffr_settings', $settings );

		wp_send_json_success(
			array(
				'message' => $custom_greeting_result['truncated']
					? sprintf(
						/* translators: %d is the max custom greeting length */
						__( 'Business settings saved. Custom greeting was trimmed to %d characters.', 'sitestaffr' ),
						self::CUSTOM_GREETING_MAX_LENGTH
					)
					: __( 'Business settings saved.', 'sitestaffr' ),
			)
		);
	}

	/**
	 * AJAX: update the AI voice in both main settings and widget settings.
	 */
	public function ajax_update_ai_voice() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ) );
			return;
		}

		$ai_voice       = isset( $_POST['ai_voice'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_voice'] ) ) : '';
		$allowed_voices = array( 'marin', 'cedar', 'alloy', 'ash', 'coral', 'echo', 'sage', 'shimmer', 'ballad', 'verse' );

		if ( empty( $ai_voice ) || ! in_array( $ai_voice, $allowed_voices, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid voice selection.', 'sitestaffr' ) ) );
			return;
		}

		$plan_key        = '';
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$billing_cache = SiteStaffr_Billing_State::get_cache();
			$plan_key      = isset( $billing_cache['plan_name'] ) ? sanitize_key( $billing_cache['plan_name'] ) : '';
		}
		if ( empty( $plan_key ) ) {
			$subscription = get_option( 'sitestaffr_subscription', array() );
			if ( is_array( $subscription ) ) {
				$plan_key = isset( $subscription['plan_name'] ) ? sanitize_key( $subscription['plan_name'] ) : '';
			}
		}
		if ( empty( $plan_key ) ) {
			$plan_key = 'trial';
		}
		$plan_allowed = SiteStaffr_Admin::get_voices_for_plan( $plan_key );
		if ( ! in_array( $ai_voice, $plan_allowed, true ) ) {
			$required_plan = SiteStaffr_Admin::get_required_plan_for_voice( $ai_voice );
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s is the required plan name */
						__( 'This voice requires the %s plan. Please upgrade to use it.', 'sitestaffr' ),
						ucfirst( $required_plan )
					),
				)
			);
			return;
		}

		$settings             = get_option( 'sitestaffr_settings', array() );
		$settings['ai_voice'] = $ai_voice;
		update_option( 'sitestaffr_settings', $settings );

		$widget_settings             = get_option( 'sitestaffr_widget_settings', array() );
		$widget_settings['ai_voice'] = $ai_voice;
		update_option( 'sitestaffr_widget_settings', $widget_settings );

		wp_send_json_success(
			array(
				'message'  => __( 'Voice updated.', 'sitestaffr' ),
				'ai_voice' => $ai_voice,
			)
		);
	}

	/**
	 * AJAX: save business hours and description from setup wizard Step 4.
	 */
	public function ajax_save_enhancement() {
		if ( ! check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Enhancement: Nonce verification failed' );
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Enhancement: Permission denied' );
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$hours      = isset( $_POST['business_hours'] ) ? sanitize_text_field( wp_unslash( $_POST['business_hours'] ) ) : '';
		$description = isset( $_POST['business_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['business_description'] ) ) : '';

		if ( strlen( $description ) > self::BUSINESS_DESCRIPTION_MAX_LENGTH ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d is the max business description length */
						__( 'Business description is too long. Maximum %d characters.', 'sitestaffr' ),
						self::BUSINESS_DESCRIPTION_MAX_LENGTH
					),
				)
			);
			return;
		}

		if ( ! empty( $hours ) ) {
			$validation = $this->validate_business_hours( $hours );
			if ( ! $validation['valid'] ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Business hours validation FAILED in AJAX handler: ' . $validation['error'] );
				wp_send_json_error( array( 'message' => $validation['error'] ) );
				return;
			}
			$hours = $validation['sanitized'];
		}

		// Read the settings array once to avoid race conditions.
		$settings = get_option( 'sitestaffr_settings', array() );

		if ( ! empty( $hours ) ) {
			SiteStaffr_Business_Hours::apply_to( $hours, $settings );
		}

		if ( ! empty( $description ) ) {
			self::save_business_description_option( $description );
			$settings['business_context'] = $description;
		}

		update_option( 'sitestaffr_settings', $settings );

		wp_send_json_success(
			array(
				'message'     => __( 'Enhancement data saved successfully', 'sitestaffr' ),
				'hours'       => $hours,
				'description' => $description,
			)
		);
	}

	/**
	 * AJAX: save the Brand card (colors and logo).
	 *
	 * The whole card is posted every time: a delta would read a removed color as
	 * "unchanged". The response names the widget sections a new primary color repainted.
	 */
	public function ajax_save_brand() {
		if ( ! check_ajax_referer( 'sitestaffr_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		$colors = isset( $_POST['colors'] ) && is_array( $_POST['colors'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['colors'] ) )
			: array();

		// Reject instead of sanitizing: dropping the only color falls back to the stock
		// teal, which repaints every section that follows the brand.
		$invalid = array_filter(
			$colors,
			static function ( $color ) {
				return ! sanitize_hex_color( trim( $color ) );
			}
		);
		if ( ! $colors || $invalid ) {
			wp_send_json_error( array( 'message' => __( 'Enter each color as a hex code, like #1a2b3c.', 'sitestaffr' ) ) );
			return;
		}

		$result = SiteStaffr_Brand::save(
			array(
				'colors'     => $colors,
				'logo_id'    => isset( $_POST['logo_id'] ) ? absint( wp_unslash( $_POST['logo_id'] ) ) : 0,
				'icon_id'    => isset( $_POST['icon_id'] ) ? absint( wp_unslash( $_POST['icon_id'] ) ) : 0,
				// The SiteStaffr App header: 'logo', 'mark', or '' to follow the logo's shape. sanitize() allowlists it.
				'app_header' => isset( $_POST['app_header'] ) ? sanitize_key( wp_unslash( $_POST['app_header'] ) ) : '',
			)
		);

		// The logo in use may be the WordPress one when none is chosen here.
		$logo_id        = SiteStaffr_Brand::logo_id();
		$result['logo'] = array(
			'url'     => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '',
			// Not "none chosen": a chosen logo that was deleted also falls back here.
			'is_site' => $logo_id && $logo_id !== $result['brand']['logo_id'],
		);

		$icon_id        = SiteStaffr_Brand::icon_id();
		$result['icon'] = array(
			'url'     => $icon_id ? (string) wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '',
			'is_site' => $icon_id && $icon_id !== $result['brand']['icon_id'],
		);

		// A new logo has a new shape: the page shows its preset until the owner picks.
		$result['app_header'] = array(
			'pick'   => $result['brand']['app_header'],
			'preset' => SiteStaffr_Brand::app_header_preset(),
		);

		wp_send_json_success( $result );
	}
}
// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
