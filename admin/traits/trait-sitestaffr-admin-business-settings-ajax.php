<?php
/**
 * Business settings AJAX handlers for SiteStaffr admin.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.264
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates business profile/settings AJAX actions.
 */
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw request values are immediately unslashed and sanitized via dedicated validators/sanitizers.
trait SiteStaffr_Admin_Business_Settings_Ajax_Trait {

	/**
	 * Sanitize a Detailed Business Profile body.
	 *
	 * Stored body-only — the summary lives separately in `business_context` — so a leading
	 * SUMMARY block is stripped defensively and never duplicated. Shared by the Business
	 * Information save and the Blog Agent → Profile save so the two entry points cannot
	 * drift into sanitizing the same field differently.
	 *
	 * @since 1.42.17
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
	 * AJAX: save the Detailed Business Profile on its own.
	 *
	 * My AI Agent → Blog Agent → Profile edits this one field. It deliberately does NOT reuse
	 * ajax_save_business_settings(), which writes every business key unconditionally — a partial
	 * post from this screen would blank the phone, hours and greeting it never rendered.
	 *
	 * @since 1.42.17
	 * @return void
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

		// This screen owns the Detailed Profile's automatic opt-in, so it writes it
		// on every save — and, mirroring the rule on the Settings side, it never
		// touches `auto_update_summary`, which belongs to the other screen.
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
	 * AJAX: Settings → Account & Connection middleware health check.
	 *
	 * @since 1.34.0
	 * @return void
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
	 * AJAX handler to save all Business Information fields from the Settings page.
	 *
	 * Handles the Business Name, Business Phone, Business Description, Business Hours,
	 * and AI Voice fields in a single AJAX request, replacing the WP Settings API
	 * form POST to options.php.
	 *
	 * @since 0.14.88
	 * @return void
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

		// --- Sanitize inputs ---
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

		// Detailed Business Profile body — stored body-only (summary lives in business_context).
		//
		// Since 1.42.17 this field is edited on My AI Agent → Blog Agent → Profile, NOT on this
		// screen, so this form no longer posts it. An ABSENT field must therefore mean "leave it
		// alone" — treating it as an empty string would silently wipe the profile every time
		// someone saved Business Information from a screen that cannot even show it.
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
			$custom_greeting_raw    = isset( $_POST['custom_greeting'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_custom_greeting().
				? wp_unslash( $_POST['custom_greeting'] )
				: '';
			$custom_greeting_result = $this->sanitize_custom_greeting( $custom_greeting_raw );
			$custom_greeting_tone_raw = isset( $_POST['custom_greeting_tone'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_custom_greeting_tone().
				? wp_unslash( $_POST['custom_greeting_tone'] )
				: self::CUSTOM_GREETING_TONE_DEFAULT;
			$custom_greeting_tone = $this->sanitize_custom_greeting_tone( $custom_greeting_tone_raw );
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

		// Enforce plan-based voice gating.
		$plan_allowed_voices = SiteStaffr_Admin::get_voices_for_plan( $plan_key );
		if ( ! in_array( $ai_voice, $plan_allowed_voices, true ) ) {
			// Silently fall back to current saved voice or default.
			$current_settings = get_option( 'sitestaffr_settings', array() );
			$ai_voice         = isset( $current_settings['ai_voice'] ) && in_array( $current_settings['ai_voice'], $plan_allowed_voices, true )
				? $current_settings['ai_voice']
				: 'marin';
		}

		// --- Persist standalone options (mirrors sanitize_settings behavior) ---
		update_option( 'sitestaffr_business_phone', $business_phone );
		self::save_business_description_option( $business_context );
		update_option( 'sitestaffr_business_hours', $business_hours );

		$widget_settings = get_option( 'sitestaffr_widget_settings', array() );
		if ( ! is_array( $widget_settings ) ) {
			$widget_settings = array();
		}
		$widget_settings['ai_voice'] = $ai_voice;
		update_option( 'sitestaffr_widget_settings', $widget_settings );

		// --- Merge into sitestaffr_settings option ---
		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['business_name']         = $business_name;
		$settings['business_phone']        = $business_phone;
		$settings['business_context']      = $business_context;
		$settings['business_profile']      = $business_profile;
		$settings['business_hours']        = $business_hours;
		$settings['custom_greeting']       = $custom_greeting;
		$settings['custom_greeting_tone']  = $custom_greeting_tone;
		$settings['ai_voice']              = $ai_voice;
		// Opt-in: let an update rewrite the Agent Summary without being asked. Off
		// unless the box is ticked — for a checkbox this screen DOES render, an
		// absent value is an unticked one, so this must not fall back to the stored
		// value.
		//
		// Since 1.42.17 the Detailed Profile has its own opt-in on Blog Agent →
		// Profile, and this screen no longer renders it. `auto_update_profile` is
		// therefore only written when it is actually posted: applying the same
		// "absent means unticked" rule to a control that is not on this screen
		// would switch the other screen's toggle off every time somebody saved
		// Business Information. Same trap as `business_profile` itself.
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
	 * AJAX handler for updating AI receptionist voice selection.
	 *
	 * Saves voice selection to both main settings and widget settings so
	 * frontend widgets and admin Settings stay synchronized.
	 *
	 * @since 0.14.106
	 * @return void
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

		// Plan-based voice gating.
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
	 * AJAX handler to save enhancement data from setup wizard Step 4.
	 *
	 * Saves business hours and description to WordPress options.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_save_enhancement() {
		// Verify nonce
		if ( ! check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce', false ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Enhancement: Nonce verification failed' );
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
			return;
		}

		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Enhancement: Permission denied' );
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
			return;
		}

		// Get and sanitize inputs
		$hours       = isset( $_POST['business_hours'] ) ? sanitize_text_field( wp_unslash( $_POST['business_hours'] ) ) : '';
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

		// Validate business hours BEFORE saving
		if ( ! empty( $hours ) ) {
			$validation = $this->validate_business_hours( $hours );
			if ( ! $validation['valid'] ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Business hours validation FAILED in AJAX handler: ' . $validation['error'] );
				wp_send_json_error( array( 'message' => $validation['error'] ) );
				return;
			}
			// Use sanitized value from validation
			$hours = $validation['sanitized'];
		}

		// Get settings array ONCE to avoid race conditions
		$settings = get_option( 'sitestaffr_settings', array() );

		// Save business hours to standalone option AND settings array
		if ( ! empty( $hours ) ) {
			update_option( 'sitestaffr_business_hours', $hours );
			$settings['business_hours'] = $hours;
		}

		// Save business description to standalone option AND settings array
		if ( ! empty( $description ) ) {
			self::save_business_description_option( $description );
			$settings['business_context'] = $description;
		}

		// Save settings array once with both values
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
	 * The whole card is posted every time, like Email Notifications: a delta would
	 * read a removed color as "unchanged". The response names the widget sections a
	 * new primary color repainted, so the card can say where the change went.
	 *
	 * @since 1.57.0
	 * @return void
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

		// Every posted color must be a color. Sanitizing would drop a half-typed one,
		// and dropping the only one falls back to the stock teal — which then repaints
		// every section that follows the brand.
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
				'colors'  => $colors,
				'logo_id' => isset( $_POST['logo_id'] ) ? absint( wp_unslash( $_POST['logo_id'] ) ) : 0,
				'icon_id' => isset( $_POST['icon_id'] ) ? absint( wp_unslash( $_POST['icon_id'] ) ) : 0,
			)
		);

		// The logo actually in use, which may be the WordPress one when none is chosen
		// here. The card shows it rather than guessing.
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

		wp_send_json_success( $result );
	}
}
// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
