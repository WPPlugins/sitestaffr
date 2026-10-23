<?php
/**
 * Widget settings AJAX handlers for SiteStaffr admin.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.261
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates widget-settings AJAX actions.
 */
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw request values are immediately unslashed and sanitized by sanitize_widget_settings().
trait SiteStaffr_Admin_Widget_Settings_Ajax_Trait {

	/**
	 * AJAX handler for per-section widget settings save.
	 *
	 * Collects form fields from the specified section and merges them into
	 * the sitestaffr_widget_settings option without a page reload.
	 *
	 * @since 0.14.167
	 * @return void
	 */
	public function ajax_save_widget_section() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		if ( ! in_array( $section, array( 'fixed', 'button', 'form', 'chat' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid section.', 'sitestaffr' ) ), 400 );
			return;
		}

		// A form saves on its own now. It used to ride along with whichever button was open,
		// which meant editing one form from two buttons had each write stomping the other's
		// questions — and a form no button pointed at could not be saved at all.
		if ( 'form' === $section ) {
			$saved = $this->save_form_record();

			if ( is_wp_error( $saved ) ) {
				wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
				return;
			}

			wp_send_json_success(
				array(
					'message' => __( 'Form saved.', 'sitestaffr' ),
					'forms'   => SiteStaffr_Forms::all(),
				)
			);
			return;
		}

		// Get incoming field data (already namespaced under sitestaffr_widget_settings[]).
		$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_widget_settings().
			? wp_unslash( $_POST['settings'] )
			: array();

		// Which button this save is for. The Button section edits one button at a time; the
		// picker decides which. Absent or 'default' means the Default button, whose styling IS
		// the global widget settings — one model, not two.
		$button_key = isset( $_POST['button_key'] ) ? sanitize_key( wp_unslash( $_POST['button_key'] ) ) : '';

		if ( 'button' === $section && class_exists( 'SiteStaffr_Buttons' ) ) {
			$this->save_button_behavior( '' !== $button_key ? $button_key : SiteStaffr_Buttons::DEFAULT_KEY );

			// A named button stores its own styling in its record and must NOT write to the
			// global widget settings — doing so would repaint the Default button (and every
			// preset-less shortcode on the site) with this button's colors.
			if ( '' !== $button_key && SiteStaffr_Buttons::DEFAULT_KEY !== $button_key ) {
				$this->save_button_style( $button_key, $raw );
				wp_send_json_success(
					array(
						'message' => __( 'Button saved.', 'sitestaffr' ),
						// The saved records go back to the screen so its in-memory copy is not left
						// holding the pre-save values — reloading a card from a stale copy wrote the
						// old look straight back over the edit.
						'buttons' => SiteStaffr_Buttons::all(),
						// Forms come back for the same reason: a form is shared between buttons,
						// so the screen's copy has to be refreshed after any save or switching to
						// the other button would render it from a stale one.
						'forms'   => SiteStaffr_Forms::all(),
					)
				);
				return;
			}
		}

		// The chat section is sanitized by its own function rather than the full
		// sanitize_widget_settings() callback. That callback writes some keys
		// UNCONDITIONALLY — fixed_icon falls back to 'typing' whether or not it was
		// posted — and this save posts only chat_* fields, so running it here would
		// reset fixed_icon (and anything else it writes outside an isset() guard)
		// on every chat-only save.
		$sanitized = 'chat' === $section
			// `mode` is not posted from here: the Fixed Widget section owns it, and the panel's
			// "Visitors can" is a view onto that field (decision 3).
			? array_merge(
				SiteStaffr_Widget_Settings_Provider::sanitize_chat_style( $raw ),
				SiteStaffr_Panel_Look::sanitize( $raw )
			)
			: $this->sanitize_widget_settings( $raw );

		// Merge with existing settings so the other section is preserved.
		$existing = get_option( 'sitestaffr_widget_settings', array() );
		$merged   = array_merge( $existing, $sanitized );
		update_option( 'sitestaffr_widget_settings', $merged );

		$response = array( 'message' => __( 'Settings saved.', 'sitestaffr' ) );

		// Default's style IS the widget settings, so this save changed its record too.
		if ( 'button' === $section && class_exists( 'SiteStaffr_Buttons' ) ) {
			$response['buttons'] = SiteStaffr_Buttons::all();
			$response['forms']   = SiteStaffr_Forms::all();
		}

		wp_send_json_success( $response );
	}

	/**
	 * The owner screen's live preview (#395, Task 7.3): what the panel would look like with the
	 * owner's unsaved controls, computed by the same code the live page prints. Saves nothing.
	 *
	 * @since 1.61.0
	 * @return void
	 */
	public function ajax_panel_preview() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! SiteStaffr_Panel_Look::redesign_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'The chat panel preview is not available.', 'sitestaffr' ) ), 400 );
			return;
		}

		// Only the panel's own keys, each validated by SiteStaffr_Panel_Look::sanitize(); nothing is saved.
		$raw    = array();
		$posted = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_ajax_referer() above; each key is sanitized by SiteStaffr_Panel_Look::sanitize().
		foreach ( array_merge( array( 'panel_look', 'panel_overrides' ), SiteStaffr_Panel_Look::CONTROL_KEYS ) as $key ) {
			if ( isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ) {
				$raw[ $key ] = (string) $posted[ $key ];
			}
		}
		$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$mode = in_array( $mode, array( 'voice', 'text', 'both' ), true ) ? $mode : null;

		$stored = get_option( 'sitestaffr_widget_settings', array() );
		wp_send_json_success( SiteStaffr_Panel_Look::preview_render( is_array( $stored ) ? $stored : array(), $raw, $mode ) );
	}

	/**
	 * Store what the owner's browser read from the home page (Match my site, #395), the owner's
	 * confirmation of it, or the owner cancelling it (`discard`). Only a color, a font, a radius,
	 * a source and a confirmed flag are accepted; SiteStaffr_Site_Style::save() allow-lists each
	 * and records the active theme. The reply carries the brand "From my site" now resolves to,
	 * so the open screen can repaint without a reload.
	 *
	 * @since 1.60.0
	 * @return void
	 */
	public function ajax_save_site_style() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! empty( $_POST['discard'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_ajax_referer() above.
			SiteStaffr_Site_Style::discard_pending();
			wp_send_json_success( $this->site_style_reply( array(), false ) );
			return;
		}

		$raw = array();
		foreach ( array( 'color', 'font', 'radius', 'source', 'confirmed' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}

		$style = SiteStaffr_Site_Style::save( $raw );
		wp_send_json_success( $this->site_style_reply( $style, true ) );
	}

	/**
	 * Read the home page on the server (Match my site, #395), for a site whose home page is on a
	 * different origin than this screen so the owner's browser cannot read it. Same result shape
	 * as the browser sampler; the sample is stored unconfirmed.
	 *
	 * @since 1.60.0
	 * @return void
	 */
	public function ajax_sample_site_style() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		$result = SiteStaffr_Site_Style::sample_from_server();
		if ( empty( $result['ok'] ) ) {
			wp_send_json_success( array( 'ok' => false, 'reason' => $result['reason'] ) );
			return;
		}

		$style = SiteStaffr_Site_Style::save( array_merge( $result['style'], array( 'source' => 'sampled', 'confirmed' => 0 ) ) );
		wp_send_json_success( $this->site_style_reply( $style, true ) );
	}

	/**
	 * The reply both site-style actions send. `empty` is true when the sample held nothing
	 * usable after sanitizing; the screen then says so instead of offering to confirm it.
	 *
	 * @param array $style     The sanitized style.
	 * @param bool  $with_style Whether a style was part of this request.
	 * @return array
	 */
	private function site_style_reply( array $style, $with_style ) {
		return array(
			'ok'      => true,
			'message' => __( 'Saved.', 'sitestaffr' ),
			'style'   => $style,
			'empty'   => $with_style && SiteStaffr_Site_Style::is_empty( $style ),
			'brand'   => SiteStaffr_Panel_Look::site_brand(),
		);
	}
	/**
	 * Persist a button's behavior: its own instructions, which business instructions it opts out
	 * of, and its two switch overrides.
	 *
	 * Applies to the Default button too: Default's STYLE lives in the widget settings, but its
	 * instructions are the widget-level instruction layer and have nowhere else to live.
	 *
	 * @since 1.46.0
	 * @param string $key Button key.
	 * @return void
	 */
	private function save_button_behavior( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
		$record = array( 'key' => $key );

		// Instructions arrive as a JSON list of { id, text, enabled }. JSON rather than nested
		// form fields because jQuery would flatten the objects into behavior[instructions][0][text]
		// keys, and the newlines inside each directive would not survive that trip intact.
		// SiteStaffr_Buttons::save() strips tags and bounds each entry.
		if ( isset( $_POST['instructions'] ) ) {
			$decoded = json_decode( wp_unslash( $_POST['instructions'] ), true );
			if ( is_array( $decoded ) ) {
				$record['instructions'] = $decoded;
			}
		}

		// The fields this button may capture — { key, label, format }. Same JSON reasoning, and
		// the same reason it cannot be inferred from the instruction text: the key becomes an
		// enum value in the tool the model is given, so it has to be declared, not described.
		if ( isset( $_POST['contact_fields'] ) ) {
			$decoded = json_decode( wp_unslash( $_POST['contact_fields'] ), true );
			if ( is_array( $decoded ) ) {
				$record['contact_fields'] = $decoded;
			}
		}

		if ( isset( $_POST['form'] ) ) {
			$record['form'] = sanitize_key( wp_unslash( $_POST['form'] ) );
		}

		// Business instructions this button opts out of, by id. Same JSON reasoning.
		if ( isset( $_POST['excluded'] ) ) {
			$decoded = json_decode( wp_unslash( $_POST['excluded'] ), true );
			if ( is_array( $decoded ) ) {
				$record['excluded'] = $decoded;
			}
		}

		foreach ( array( 'collect_contact', 'disregard_pii' ) as $switch ) {
			if ( isset( $_POST[ $switch ] ) ) {
				$record[ $switch ] = sanitize_key( wp_unslash( $_POST[ $switch ] ) );
			}
		}

		// Open the conversation already collecting. A checkbox posts nothing when unticked, so
		// the screen sends an explicit 0/1 rather than relying on the key's presence.
		if ( isset( $_POST['start_in_collection'] ) ) {
			$record['start_in_collection'] = (bool) absint( wp_unslash( $_POST['start_in_collection'] ) );
		}

		if ( isset( $_POST['greeting'] ) ) {
			$record['greeting'] = sanitize_text_field( wp_unslash( $_POST['greeting'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		SiteStaffr_Buttons::save( $record );
	}

	/**
	 * Persist a named button's styling from the section's widget-settings-shaped fields.
	 *
	 * The mapping itself is SiteStaffr_Buttons::style_from_raw() — it belongs beside the
	 * whitelist it matches against, and border radius has to be folded from four posted fields
	 * into one attribute, which is exactly what a copy of the loop over here missed.
	 *
	 * @since 1.46.0
	 * @param string $key Button key.
	 * @param array  $raw Raw section fields.
	 * @return void
	 */
	private function save_button_style( $key, $raw ) {
		$record = array(
			'key'   => $key,
			// The field-to-attribute mapping lives with the whitelist it matches against, in
			// SiteStaffr_Buttons — border radius alone needs four posted fields folded into one
			// attribute, and doing that here is how it got missed.
			'style' => SiteStaffr_Buttons::style_from_raw( $raw ),
		);

		if ( isset( $raw['button_mode'] ) ) {
			$record['mode'] = sanitize_key( $raw['button_mode'] );
		}

		SiteStaffr_Buttons::save( $record );
	}

	/**
	 * AJAX: create, duplicate or delete a button.
	 *
	 * @since 1.46.0
	 * @return void
	 */
	public function ajax_manage_button() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Buttons' ) ) {
			wp_send_json_error( array( 'message' => __( 'Buttons unavailable.', 'sitestaffr' ) ), 500 );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'delete' === $op ) {
			if ( ! SiteStaffr_Buttons::delete( $key ) ) {
				wp_send_json_error( array( 'message' => __( 'The Default button cannot be deleted.', 'sitestaffr' ) ), 400 );
				return;
			}
			wp_send_json_success( array( 'buttons' => SiteStaffr_Buttons::all() ) );
			return;
		}

		if ( 'create' === $op || 'duplicate' === $op ) {
			$new_key = $this->unique_button_key( 'create' === $op ? $label : $key . '-copy' );

			if ( '' === $new_key ) {
				wp_send_json_error( array( 'message' => __( 'Could not make a key from that name. Use letters and numbers.', 'sitestaffr' ) ), 400 );
				return;
			}

			if ( 'duplicate' === $op ) {
				$source = SiteStaffr_Buttons::get( $key );
				if ( null === $source ) {
					wp_send_json_error( array( 'message' => __( 'No such button.', 'sitestaffr' ) ), 400 );
					return;
				}
				$record            = $source;
				$record['key']     = $new_key;
				$record['label']   = sprintf(
					/* translators: %s: source button label. */
					__( '%s (copy)', 'sitestaffr' ),
					$source['label']
				);
				// A duplicate starts off so it cannot go live unreviewed.
				$record['enabled'] = false;
			} else {
				$record = array(
					'key'     => $new_key,
					'label'   => '' !== $label ? $label : __( 'New button', 'sitestaffr' ),
					// A new button inherits Default's look, so it is immediately usable and the
					// owner changes only what they want different.
					'style'   => SiteStaffr_Buttons::get( SiteStaffr_Buttons::DEFAULT_KEY )['style'],
					'enabled' => true,
				);
			}

			$saved = SiteStaffr_Buttons::save( $record );

			if ( is_wp_error( $saved ) ) {
				wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
				return;
			}

			wp_send_json_success( array( 'key' => $new_key, 'buttons' => SiteStaffr_Buttons::all() ) );
			return;
		}

		wp_send_json_error( array( 'message' => __( 'Unknown operation.', 'sitestaffr' ) ), 400 );
	}

	/**
	 * Find a free key near the requested one, inside the 50-character bound.
	 *
	 * @since 1.46.0
	 * @param string $base Desired key or label.
	 * @return string A usable key, or '' if none could be formed.
	 */
	private function unique_button_key( $base ) {
		$base = strtolower( (string) $base );
		$base = preg_replace( '/[^a-z0-9]+/', '-', $base );
		$base = trim( (string) $base, '-' );
		$base = substr( $base, 0, SiteStaffr_Buttons::MAX_KEY_LENGTH );

		if ( '' === $base ) {
			return '';
		}

		if ( null === SiteStaffr_Buttons::get( $base ) ) {
			return $base;
		}

		for ( $i = 2; $i < 100; $i++ ) {
			$suffix    = '-' . $i;
			$candidate = substr( $base, 0, SiteStaffr_Buttons::MAX_KEY_LENGTH - strlen( $suffix ) ) . $suffix;

			if ( null === SiteStaffr_Buttons::get( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Persist the form the Form tab is editing.
	 *
	 * JSON for the same reason instructions are: jQuery flattens nested objects into
	 * `form_record[fields][0][label]` keys, and a Choice field's option list does not survive
	 * that trip. SiteStaffr_Forms::save() sanitizes and bounds everything.
	 *
	 * @since 1.54.2
	 * @return true|WP_Error
	 */
	private function save_form_record() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
		if ( ! isset( $_POST['form_record'] ) || ! is_string( $_POST['form_record'] ) ) {
			return new WP_Error( 'sitestaffr_form_missing', __( 'No form was sent.', 'sitestaffr' ) );
		}

		$decoded = json_decode( wp_unslash( $_POST['form_record'] ), true );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! is_array( $decoded ) || empty( $decoded['key'] ) ) {
			return new WP_Error( 'sitestaffr_form_malformed', __( 'That form could not be read.', 'sitestaffr' ) );
		}

		return SiteStaffr_Forms::save( $decoded );
	}

	/**
	 * AJAX: create, duplicate or delete a form.
	 *
	 * Mirrors ajax_manage_button(). Deleting is safe at the data layer — a button whose form is
	 * gone falls back to its legacy field list via SiteStaffr_Buttons::collected_fields() — but
	 * the screen names the affected buttons before it happens.
	 *
	 * @since 1.54.2
	 * @return void
	 */
	public function ajax_manage_form() {
		check_ajax_referer( 'sitestaffr_save_widget_settings', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Forms' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forms unavailable.', 'sitestaffr' ) ), 500 );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'delete' === $op ) {
			if ( ! SiteStaffr_Forms::delete( $key ) ) {
				wp_send_json_error( array( 'message' => __( 'No such form.', 'sitestaffr' ) ), 400 );
				return;
			}
			wp_send_json_success( array( 'forms' => SiteStaffr_Forms::all() ) );
			return;
		}

		if ( 'create' === $op || 'duplicate' === $op ) {
			$source = null;

			if ( 'duplicate' === $op ) {
				$source = SiteStaffr_Forms::get( $key );
				if ( null === $source ) {
					wp_send_json_error( array( 'message' => __( 'No such form.', 'sitestaffr' ) ), 400 );
					return;
				}
				$name = sprintf(
					/* translators: %s: source form name. */
					__( '%s (copy)', 'sitestaffr' ),
					$source['name']
				);
			}

			$new_key = $this->unique_form_key( '' !== $name ? $name : __( 'New form', 'sitestaffr' ) );

			if ( '' === $new_key ) {
				wp_send_json_error( array( 'message' => __( 'Could not make a key from that name. Use letters and numbers.', 'sitestaffr' ) ), 400 );
				return;
			}

			// ⚠️ A new form starts EMPTY of instructions and stays that way for an ordinary
			// setup. Seeding a default instruction here defeats the whole feature.
			$record = null !== $source ? $source : SiteStaffr_Forms::blank();
			$record['key']          = $new_key;
			$record['name']         = '' !== $name ? $name : __( 'New form', 'sitestaffr' );
			$record['instructions'] = array();

			$saved = SiteStaffr_Forms::save( $record );

			if ( is_wp_error( $saved ) ) {
				wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
				return;
			}

			wp_send_json_success( array( 'key' => $new_key, 'forms' => SiteStaffr_Forms::all() ) );
			return;
		}

		wp_send_json_error( array( 'message' => __( 'Unknown operation.', 'sitestaffr' ) ), 400 );
	}

	/**
	 * Find a free form key near the requested name, inside the key-length bound.
	 *
	 * @since 1.54.2
	 * @param string $base Desired name.
	 * @return string A usable key, or '' if none could be formed.
	 */
	private function unique_form_key( $base ) {
		$base = strtolower( (string) $base );
		$base = preg_replace( '/[^a-z0-9]+/', '-', $base );
		$base = trim( (string) $base, '-' );
		$base = substr( $base, 0, SiteStaffr_Forms::MAX_KEY_LENGTH );

		if ( '' === $base ) {
			return '';
		}

		if ( null === SiteStaffr_Forms::get( $base ) ) {
			return $base;
		}

		for ( $i = 2; $i < 100; $i++ ) {
			$suffix    = '-' . $i;
			$candidate = substr( $base, 0, SiteStaffr_Forms::MAX_KEY_LENGTH - strlen( $suffix ) ) . $suffix;

			if ( null === SiteStaffr_Forms::get( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}
}
// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
