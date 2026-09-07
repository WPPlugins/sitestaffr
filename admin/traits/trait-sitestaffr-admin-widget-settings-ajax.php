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
		if ( ! in_array( $section, array( 'fixed', 'button' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid section.', 'sitestaffr' ) ), 400 );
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
					)
				);
				return;
			}
		}

		// Sanitize through the existing sanitize callback.
		$sanitized = $this->sanitize_widget_settings( $raw );

		// Merge with existing settings so the other section is preserved.
		$existing = get_option( 'sitestaffr_widget_settings', array() );
		$merged   = array_merge( $existing, $sanitized );
		update_option( 'sitestaffr_widget_settings', $merged );

		$response = array( 'message' => __( 'Settings saved.', 'sitestaffr' ) );

		// Default's style IS the widget settings, so this save changed its record too.
		if ( 'button' === $section && class_exists( 'SiteStaffr_Buttons' ) ) {
			$response['buttons'] = SiteStaffr_Buttons::all();
		}

		wp_send_json_success( $response );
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
}
// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
