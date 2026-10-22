<?php
/**
 * Named button records — styling and instructions per button.
 *
 * A button is one record whose key doubles as the `persona` value that already travels from
 * the shortcode to the middleware. The key is therefore bounded by the conversations table's
 * `persona VARCHAR(50)` column, and is validated at creation rather than truncated at insert:
 * truncating would let `agency-inquiries-...-north` and `...-south` collide at 50 characters
 * and silently merge two buttons' analytics.
 *
 * @package SiteStaffr
 * @since   1.46.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Buttons {

	/**
	 * Option holding every stored button record.
	 */
	const OPTION = 'sitestaffr_buttons';

	/**
	 * The reserved key every preset-less shortcode resolves to.
	 */
	const DEFAULT_KEY = 'default';

	/**
	 * Max key length — the width of `conversations.persona`.
	 *
	 * @see SiteStaffr_Database, calls table, `persona VARCHAR(50)`.
	 */
	const MAX_KEY_LENGTH = 50;

	/**
	 * Max characters across all of a button's instructions, once composed.
	 *
	 * Capped because an unbounded section crowds out the base rules it extends.
	 */
	const MAX_INSTRUCTIONS = 8000;

	/**
	 * Max characters in ONE instruction.
	 *
	 * 2000 rather than the business profile's 200: the onboarding prompt this feature replaced
	 * is ~1500 characters and has to fit in ONE entry. Do not split longer text across entries;
	 * the seams land where the author did not choose and read as text being eaten.
	 */
	const MAX_INSTRUCTION = 2000;

	/**
	 * Persona values that predate button records and must keep working.
	 *
	 * `informational` no longer changes the prompt (middleware `builder.js`), but sites still
	 * pass it and it is still written to the conversations table. Falling through to `default`
	 * would rewrite the persona column and break their existing analytics.
	 */
	const LEGACY_KEYS = array( 'informational' );

	/**
	 * Opening words for a collection button whose owner did not write a greeting.
	 *
	 * ⚠️ The site-wide greeting is the WRONG fallback for a button that exists to collect
	 * details: "How can I help you today?" invites a question the button is not there to answer.
	 *
	 * Only the opening half: `resolved_greeting()` completes it with the FIRST field's own
	 * question from {@see SiteStaffr_Form_Fields}. Text chat makes no server call until the
	 * visitor sends something, so the opening line has to be worth answering.
	 */
	const DEFAULT_GREETING_OPENER = 'Hi there! Happy to help.';

	/**
	 * Complete an opening line with the form's first question: "<opening> To start, <question>".
	 *
	 * One place builds this, for the automatic greeting and for an owner's own intro that asks
	 * nothing, so the form, the button and the admin preview cannot word it three ways.
	 *
	 * An intro that already ends in a question is the owner's own ask and is returned untouched.
	 *
	 * @since 1.54.2
	 * @param string $opening  Opening words (the default opener or the owner's intro).
	 * @param string $question The first field's question; '' when its type cannot phrase one.
	 * @return string
	 */
	public static function lead_into_first_question( $opening, $question ) {
		$opening  = trim( (string) $opening );
		$question = trim( (string) $question );

		if ( '?' === substr( $opening, -1 ) ) {
			return $opening;
		}
		if ( '' === $question ) {
			return trim( $opening . ' ' . __( 'Let me take a few quick details. What should I put down first?', 'sitestaffr' ) );
		}

		// Lower-case the first letter, unless it is "I" or an acronym.
		if ( ! preg_match( '/^(I|[A-Z]{2})/', $question ) ) {
			$question = lcfirst( $question );
		}

		/* translators: %s: the form's first question, e.g. "what's your name?" */
		return trim( $opening . ' ' . sprintf( __( 'To start, %s', 'sitestaffr' ), $question ) );
	}

	/**
	 * The presentation attributes a preset carries.
	 *
	 * Must mirror the shortcode's own defaults in `class-sitestaffr-button-widget.php` exactly
	 * (settings key, fallback, on/off coercion), so a preset-less shortcode renders
	 * byte-identically after upgrade.
	 *
	 * Shape: attribute => array( settings key, fallback, type ).
	 *
	 * @return array
	 */
	public static function style_fields() {
		return array(
			// Text.
			'text'             => array( 'button_text', 'Contact Us', 'str' ),
			'font_size'        => array( 'button_font_size', '16px', 'str' ),
			'font_weight'      => array( 'button_font_weight', '600', 'str' ),
			'text_color'       => array( 'button_text_color', '#ffffff', 'str' ),
			'text_transform'   => array( 'button_text_transform', 'none', 'str' ),

			// Background. `fill` off is a border-only button: Outline turns it off once (#367).
			'fill'             => array( 'button_fill', 'on', 'bool' ),
			'background_color' => array( 'button_background_color', '#1FB6CC', 'str' ),
			'hover_background' => array( 'button_hover_background', '#17A2B8', 'str' ),
			'gradient'         => array( 'button_gradient', 'on', 'bool' ),
			'gradient_end'     => array( 'button_gradient_end', '#10b981', 'str' ),

			// Border.
			//
			// `border_radius` is 'computed': a shorthand assembled from four sub-settings, not a
			// single lookup. Default leaves it empty so the shortcode's
			// get_button_border_radius_default() still produces it (keeps the radius
			// byte-identical). A named preset stores a concrete value and overrides it.
			'border_radius'    => array( '', '', 'computed' ),
			'border_width'     => array( 'button_border_width', '0', 'str' ),
			'border_color'     => array( 'button_border_color', '#1FB6CC', 'str' ),
			'border_style'     => array( 'button_border_style', 'solid', 'str' ),

			// Shadow.
			'box_shadow'       => array( 'button_box_shadow', 'on', 'bool' ),
			'shadow_color'     => array( 'button_shadow_color', 'rgba(0,0,0,0.2)', 'str' ),
			'shadow_blur'      => array( 'button_shadow_blur', '10px', 'str' ),
			'shadow_offset'    => array( 'button_shadow_offset', '4px', 'str' ),

			// Size.
			'padding_x'        => array( 'button_padding_x', '24px', 'str' ),
			'padding_y'        => array( 'button_padding_y', '12px', 'str' ),
			'full_width'       => array( 'button_full_width', 'off', 'bool' ),

			// Icon.
			'icon'             => array( 'button_icon', 'sitestaffr', 'str' ),
			'icon_position'    => array( 'button_icon_position', 'left', 'str' ),
			'icon_size'        => array( 'button_icon_size', '18px', 'str' ),
			'icon_color'       => array( 'button_icon_color', '#ffffff', 'str' ),
			'hover_icon_color' => array( 'button_hover_icon_color', '', 'str' ),

			// Animation.
			'hover_animation'  => array( 'button_hover_animation', 'none', 'str' ),

			// States.
			'listening_text'   => array( 'button_listening_text', 'Listening...', 'str' ),
			'listening_color'  => array( 'button_listening_color', '#e74c3c', 'str' ),

			// Style preset and its glow.
			//
			// ⚠️ These belong to the BUTTON, not the site. Other presets are pure pre-fills, but
			// Neon also restyles the button itself, so the preset name has to survive to render
			// time. Held only in the global settings, Neon on one button skinned EVERY button.
			'preset'           => array( 'button_preset', '', 'str' ),
			// Glow on any style (#377). Empty = follow the preset: Neon glows, the rest do not.
			'glow'             => array( 'button_glow', '', 'bool' ),
			'glow_color'       => array( 'button_glow_color', '#1FB6CC', 'str' ),
			'glow_strength'    => array( 'button_glow_strength', '60', 'str' ),
			// Empty = follow glow_strength, which is what the icon did before it had its own.
			'icon_glow_strength' => array( 'button_icon_glow_strength', '', 'str' ),
		);
	}

	/**
	 * The four corners the admin screen posts border radius as, in CSS shorthand order.
	 *
	 * @var array
	 */
	const RADIUS_CORNERS = array( 'top', 'right', 'bottom', 'left' );

	/**
	 * Style attributes stored as a pixel length ("16px") and edited in a number box.
	 *
	 * @var array
	 */
	const PX_LENGTHS = array( 'font_size', 'icon_size', 'padding_x', 'padding_y', 'shadow_blur', 'shadow_offset', 'border_width' );

	/**
	 * A button's style, read out of the Button section's raw posted fields.
	 *
	 * ⚠️ **Lives here, not in the AJAX handler, because the whitelist lives here.** The section's
	 * inputs are named `sitestaffr_widget_settings[button_*]`, so the `button_` prefix is
	 * stripped and the rest matched against style_fields().
	 *
	 * ⚠️ **Matching by exact name is not enough.** `border_radius` is posted as FOUR sub-fields
	 * (`button_border_radius_top|right|bottom|left`, plus a `_locked` affordance), none of which
	 * match the attribute name, so a named button stored no radius and fell back to the SITE's.
	 *
	 * `tests/dev/button-style-coverage-test.php` fails on any posted field this whitelist misses.
	 *
	 * @since 1.49.1
	 * @param array $raw Raw `sitestaffr_widget_settings` fields as posted.
	 * @return array Style attributes, ready to store on a record.
	 */
	public static function style_from_raw( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$allowed = self::style_fields();
		$style   = array();

		foreach ( $raw as $field => $value ) {
			if ( 0 !== strpos( $field, 'button_' ) ) {
				continue;
			}

			$att = substr( $field, strlen( 'button_' ) );

			if ( ! isset( $allowed[ $att ] ) ) {
				continue;
			}

			// The three on/off attributes arrive as '1'/'' from checkboxes.
			if ( 'bool' === $allowed[ $att ][2] ) {
				$style[ $att ] = '' !== $value && '0' !== $value ? 'on' : 'off';
				continue;
			}

			$value = sanitize_text_field( (string) $value );

			// Number inputs post "18"; store "18px". A bare "18" is not a CSS length.
			if ( in_array( $att, self::PX_LENGTHS, true ) && is_numeric( $value ) ) {
				$value = max( 0, intval( $value ) ) . 'px';
			}

			$style[ $att ] = $value;
		}

		$radius = self::radius_shorthand( $raw );
		if ( '' !== $radius ) {
			$style['border_radius'] = $radius;
		}

		return $style;
	}

	/**
	 * The four posted corners as one `border-radius` shorthand, or '' when none were posted.
	 *
	 * Returning '' matters: Default's radius is deliberately stored empty so the shortcode keeps
	 * computing it from the widget settings. Inventing a value here would pin it.
	 *
	 * @since 1.49.1
	 * @param array $raw Raw posted fields.
	 * @return string
	 */
	public static function radius_shorthand( $raw ) {
		$parts = array();

		foreach ( self::RADIUS_CORNERS as $corner ) {
			$key = 'button_border_radius_' . $corner;

			if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] ) {
				return '';
			}

			// Store the unit so the value matches the computed fallback.
			$parts[] = absint( $raw[ $key ] ) . 'px';
		}

		return implode( ' ', $parts );
	}

	/**
	 * An empty record with every field present.
	 *
	 * @return array
	 */
	public static function blank() {
		return array(
			'key'             => '',
			'label'           => '',
			'enabled'         => true,
			'mode'            => 'both',
			'style'           => array(),
			// A list of { id, text, enabled }, same shape as the business profile's
			// custom_instructions_list.
			'instructions'    => array(),
			// The Guided Form this button opens, by key. Many buttons can point at one form.
			// Empty means this button collects nothing, unless it still carries the pre-Forms
			// `contact_fields` list below.
			'form'            => '',
			// ⚠️ SUPERSEDED BY `form`, and deliberately still here: it keeps the migration
			// reversible, so a site can roll back a version without losing what its buttons
			// collect. `collected_fields()` prefers the form.
			'contact_fields'  => array(),
			// Open the conversation already collecting. Text chat has no greeting turn, so
			// without this the first message lands in answering mode.
			'start_in_collection' => false,
			// Empty means inherit the site-wide greeting.
			'greeting'        => '',
			// Business instructions this button opts OUT of, by id. Opt-out, so a new business
			// instruction reaches every button without being re-approved.
			'excluded'        => array(),
			// 'inherit' | 'on' | 'off'. The site's own switch stands unless a button overrides.
			'collect_contact' => 'inherit',
			'disregard_pii'   => 'inherit',
		);
	}

	/**
	 * Is this key syntactically usable?
	 *
	 * @param string $key Candidate key.
	 * @return true|WP_Error
	 */
	public static function validate_key( $key ) {
		$key = (string) $key;

		if ( '' === $key ) {
			return new WP_Error( 'sitestaffr_button_key_empty', __( 'A button needs a key.', 'sitestaffr' ) );
		}

		if ( strlen( $key ) > self::MAX_KEY_LENGTH ) {
			return new WP_Error(
				'sitestaffr_button_key_long',
				sprintf(
					/* translators: %d: maximum key length. */
					__( 'A button key can be at most %d characters.', 'sitestaffr' ),
					self::MAX_KEY_LENGTH
				)
			);
		}

		if ( ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
			return new WP_Error(
				'sitestaffr_button_key_chars',
				__( 'A button key can use lowercase letters, numbers and hyphens only.', 'sitestaffr' )
			);
		}

		return true;
	}

	/**
	 * The Default preset's style, computed live from the global widget settings.
	 *
	 * ⚠️ Deliberately NOT a stored snapshot: a copy would stop following the owner's later
	 * widget settings edits. The global widget settings stay the single source of truth.
	 *
	 * @return array
	 */
	public static function default_style() {
		$settings = class_exists( 'SiteStaffr_Widget_Settings_Provider' )
			? SiteStaffr_Widget_Settings_Provider::get_widget_settings()
			: get_option( 'sitestaffr_widget_settings', array() );

		$style = array();

		foreach ( self::style_fields() as $att => $spec ) {
			list( $settings_key, $fallback, $type ) = $spec;

			if ( 'computed' === $type ) {
				// Left empty on purpose — the shortcode computes it. See style_fields().
				$style[ $att ] = '';
				continue;
			}

			if ( 'bool' === $type ) {
				$style[ $att ] = isset( $settings[ $settings_key ] )
					? ( $settings[ $settings_key ] ? 'on' : 'off' )
					: $fallback;
				continue;
			}

			$style[ $att ] = isset( $settings[ $settings_key ] ) ? $settings[ $settings_key ] : $fallback;
		}

		return $style;
	}

	/**
	 * Every button, keyed by key, with Default always present and first.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$out = array( self::DEFAULT_KEY => self::default_record( $stored ) );

		foreach ( $stored as $key => $record ) {
			if ( self::DEFAULT_KEY === $key ) {
				continue;
			}
			$out[ $key ] = self::hydrate( $key, $record );
		}

		return $out;
	}

	/**
	 * One button, or null when there is no such record.
	 *
	 * @param string $key Button key.
	 * @return array|null
	 */
	public static function get( $key ) {
		$key = (string) $key;

		if ( self::DEFAULT_KEY === $key ) {
			$stored = get_option( self::OPTION, array() );
			return self::default_record( is_array( $stored ) ? $stored : array() );
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return null;
		}

		return self::hydrate( $key, $stored[ $key ] );
	}

	/**
	 * Resolve a key to a usable record. Never returns null.
	 *
	 * A shortcode naming a deleted or disabled preset renders the Default button, not an error
	 * and not nothing.
	 *
	 * @param string $key Button key, possibly unknown.
	 * @return array
	 */
	public static function resolve( $key ) {
		$record = self::get( (string) $key );

		if ( null === $record || empty( $record['enabled'] ) ) {
			return self::get( self::DEFAULT_KEY );
		}

		return $record;
	}

	/**
	 * The business-wide instruction list, as stored on the My AI Agent screen.
	 *
	 * Returned whole, including entries switched off there: the Buttons screen must render an
	 * owner-disabled inherited row differently from one this button excluded. Ones over the
	 * plan allowance come back switched off, as the My AI Agent screen shows them (#494).
	 *
	 * @return array<int,array{id:string,text:string,enabled:bool}>
	 */
	public static function business_instructions() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$list     = isset( $settings['custom_instructions_list'] ) && is_array( $settings['custom_instructions_list'] )
			? $settings['custom_instructions_list']
			: array();
		$list     = SiteStaffr_Admin::cap_custom_instructions( $list, SiteStaffr_Admin::current_custom_instructions_limit() );

		$out = array();

		foreach ( $list as $item ) {
			if ( empty( $item['text'] ) ) {
				continue;
			}

			$out[] = array(
				'id'      => isset( $item['id'] ) ? (string) $item['id'] : '',
				'text'    => (string) $item['text'],
				'enabled' => ! empty( $item['enabled'] ),
			);
		}

		return $out;
	}

	/**
	 * The business instructions THIS button actually sends, composed.
	 *
	 * Inheritance is opt-OUT: a button takes every enabled business instruction unless its id is
	 * in `excluded`, so a new instruction applies everywhere immediately.
	 *
	 * @param array $record Hydrated record.
	 * @return string
	 */
	public static function business_instructions_text( $record ) {
		$excluded = isset( $record['excluded'] ) && is_array( $record['excluded'] ) ? $record['excluded'] : array();
		$lines    = array();

		foreach ( self::business_instructions() as $item ) {
			// Off at the business level means off everywhere; this button cannot switch it back on.
			if ( ! $item['enabled'] ) {
				continue;
			}
			if ( '' !== $item['id'] && in_array( $item['id'], $excluded, true ) ) {
				continue;
			}
			$lines[] = trim( $item['text'] );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Resolve a tri-state override against the site's own switch.
	 *
	 * @param string $value    'inherit' | 'on' | 'off'.
	 * @param bool   $site     What the site setting says.
	 * @return bool
	 */
	private static function resolve_override( $value, $site ) {
		if ( 'on' === $value ) {
			return true;
		}
		if ( 'off' === $value ) {
			return false;
		}

		return $site;
	}

	/**
	 * A widget-settings-shaped array carrying THIS button's preset and glow.
	 *
	 * `SiteStaffr_Widget_Settings_Provider` reads neon and glow from a `button_*` settings
	 * array. Passing it the global settings makes the skin site-wide, so this synthesizes the
	 * same shape from one record to answer per button.
	 *
	 * @param array $record Hydrated record.
	 * @return array
	 */
	public static function widget_settings_shape( $record ) {
		$style = isset( $record['style'] ) && is_array( $record['style'] ) ? $record['style'] : array();

		return array(
			'button_preset'        => isset( $style['preset'] ) ? $style['preset'] : '',
			'button_glow'          => isset( $style['glow'] ) ? $style['glow'] : '',
			'button_glow_color'    => isset( $style['glow_color'] ) ? $style['glow_color'] : '',
			'button_glow_strength' => isset( $style['glow_strength'] ) ? $style['glow_strength'] : '',
			'button_icon_glow_strength' => isset( $style['icon_glow_strength'] ) ? $style['icon_glow_strength'] : '',
		);
	}

	/**
	 * Does any button on this site use the neon skin?
	 *
	 * The neon stylesheet is enqueued once per page but each button picks its own skin, so the
	 * enqueue cannot be gated on the global setting alone.
	 *
	 * @return bool
	 */
	public static function any_neon() {
		foreach ( self::all() as $record ) {
			if ( class_exists( 'SiteStaffr_Widget_Settings_Provider' )
				&& SiteStaffr_Widget_Settings_Provider::is_neon_enabled( self::widget_settings_shape( $record ), 'button' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Reduce a browser-supplied persona to a key this site actually has.
	 *
	 * ⚠️ This is the trust boundary. `persona` arrives from a DOM attribute via a form post, so
	 * it is visitor-controlled. A tampered key can only select among buttons the owner already
	 * configured; anything else becomes `default`: never an error, never the raw input, and
	 * never an unbounded value written to `persona VARCHAR(50)`.
	 *
	 * @param string $raw Untrusted persona from the request.
	 * @return string A key that exists, or 'default'.
	 */
	public static function resolve_key( $raw ) {
		$key = sanitize_key( (string) $raw );

		if ( '' === $key ) {
			return self::DEFAULT_KEY;
		}

		if ( in_array( $key, self::LEGACY_KEYS, true ) ) {
			return $key;
		}

		$record = self::get( $key );

		if ( null !== $record && ! empty( $record['enabled'] ) ) {
			return $key;
		}

		return self::DEFAULT_KEY;
	}

	/**
	 * The button fields that ride along in the signed `business_info` payload.
	 *
	 * ⚠️ Instruction text is resolved HERE, server-side, from the site's own stored records and
	 * never read from the request; the browser sends a key and nothing else. It travels in the
	 * HMAC-signed `business_info` request, so a visitor cannot reach or alter it.
	 *
	 * @param string $raw Untrusted persona from the request.
	 * @return array Fields to merge into business_info.
	 */
	/**
	 * The opening line this button should actually use.
	 *
	 * One resolver for both channels: text renders it into a data attribute and voice sends it
	 * in the signed payload, and they must not drift apart.
	 *
	 * Returns '' when the button has nothing of its own to say and is not a collection button,
	 * which leaves the site-wide greeting in charge.
	 *
	 * @param array $record Sanitized button record.
	 * @return string
	 */
	public static function resolved_greeting( $record ) {
		$own = isset( $record['greeting'] ) ? trim( (string) $record['greeting'] ) : '';
		if ( '' === $own ) {
			$form = self::resolve_form( $record );
			if ( null !== $form ) {
				$own = trim( (string) $form['greeting'] );
			}
		}

		if ( ! self::starts_in_collection( $record ) ) {
			return $own;
		}

		$fields = self::collected_fields( $record );
		if ( empty( $fields ) ) {
			return $own;
		}

		// ⚠️ The opening line must END IN A QUESTION. Text chat renders its greeting client-side
		// and makes no server call until the visitor sends something, so a greeting that only
		// announces itself never starts the conversation.
		$question = $fields[0]['question'];

		return self::lead_into_first_question( '' !== $own ? $own : self::DEFAULT_GREETING_OPENER, $question );
	}

	/**
	 * The Guided Form this button opens, or null.
	 *
	 * A dangling key (deleted or not yet built form) is not an error: it resolves to null and
	 * the button falls back to its legacy field list.
	 *
	 * @since 1.54.2
	 * @param array $record Hydrated button record.
	 * @return array|null
	 */
	/**
	 * Does this button open the conversation in collection?
	 *
	 * Pointing at a Guided Form IS the signal; it does not also need a checkbox.
	 *
	 * ⚠️ Without it the middleware opens the session in GREETING mode, which does not carry
	 * `update_contact_field`, while the form's own greeting (returned by `resolved_greeting()`
	 * BEFORE consulting this setting) already asks the first question. The model then improvises
	 * the lead without the collection rules. A derived value also cannot be cleared by a save
	 * path that forgot to round-trip a checkbox.
	 *
	 * ⚠️ Derived from the FORM POINTER, not from "declares any fields". Pre-Forms buttons with a
	 * legacy `contact_fields` list and the toggle off are live and deliberate; widening this
	 * would flip every one of them into opening with a question.
	 *
	 * @since 1.54.2
	 * @param array $record Hydrated button record.
	 * @return bool
	 */
	public static function starts_in_collection( $record ) {
		if ( ! empty( $record['start_in_collection'] ) ) {
			return true;
		}

		if ( null === self::resolve_form( $record ) ) {
			return false;
		}

		// The middleware requires a non-empty field list alongside the flag, and a dangling
		// form key must not put the session into a mode with nothing to ask for.
		return ! empty( self::collected_fields( $record ) );
	}

	public static function resolve_form( $record ) {
		$key = isset( $record['form'] ) ? (string) $record['form'] : '';

		if ( '' === $key || ! class_exists( 'SiteStaffr_Forms' ) ) {
			return null;
		}

		return SiteStaffr_Forms::get( $key );
	}

	/**
	 * The resolved field descriptors this button collects, in order.
	 *
	 * ⚠️ **This is the single resolver, and every consumer must use it.** The card, the client's
	 * contact memory, the signed payload and the recap all read from here, so none of them has
	 * to know whether a button is on a Guided Form or its pre-Forms field list. Do not add
	 * another list of field names.
	 *
	 * @since 1.54.2
	 * @param array $record Hydrated button record.
	 * @return array<int,array> Resolved descriptors, possibly empty.
	 */
	public static function collected_fields( $record ) {
		$form = self::resolve_form( $record );

		if ( null !== $form ) {
			$fields = SiteStaffr_Forms::resolved_fields( $form );
			if ( ! empty( $fields ) ) {
				return $fields;
			}
		}

		$legacy = isset( $record['contact_fields'] ) ? $record['contact_fields'] : array();

		return SiteStaffr_Form_Fields::resolve_legacy( $legacy );
	}

	public static function request_payload( $raw ) {
		$key    = self::resolve_key( $raw );
		$record = self::resolve( $key );

		$settings = get_option( 'sitestaffr_settings', array() );

		$form = self::resolve_form( $record );

		// ⚠️ RESOLVED descriptors, never the stored shape. The middleware is deliberately kept
		// ignorant of field names: it reads `{ key, type, label, ask, required, read_back,
		// validate, options }` and behaves from that.
		$fields = SiteStaffr_Form_Fields::wire( self::collected_fields( $record ) );

		$payload = array(
			'persona'               => $key,
			// The middleware takes one string, so instructions are composed here.
			'button_instructions'   => self::composed_instructions( $record, $form ),
			'button_contact_fields' => $fields,
			// State, not a suggestion: the middleware opens in collection mode when this is set.
			'button_start_in_collection' => self::starts_in_collection( $record ),
			// ⚠️ OVERRIDES the unfiltered list the handler already put in business_info. The
			// caller merges this payload last for exactly that reason: a button that opted out
			// of a business instruction must not have it arrive by the other route.
			'custom_instructions_user' => self::business_instructions_text( $record ),
		);

		// What this conversation is FOR, and what to do with a question it is not for.
		if ( ! empty( $fields ) ) {
			$payload['form_name'] = null !== $form && '' !== $form['name']
				? (string) $form['name']
				: (string) $record['label'];

			$payload['form_off_topic'] = null !== $form ? (string) $form['off_topic'] : 'brief';

			// The site's date in its timezone: a Date question has to turn "tomorrow" into a real
			// date, and the agent otherwise does not know what day it is.
			$payload['site_today'] = wp_date( 'l, F j, Y' );
		}

		// Tri-state switches: only emitted when the button overrides the site's value.
		if ( 'inherit' !== $record['collect_contact'] ) {
			$payload['collect_contact'] = self::resolve_override(
				$record['collect_contact'],
				isset( $settings['ai_collect_contact'] ) ? (bool) $settings['ai_collect_contact'] : true
			);
		}

		// The button's own opening line, emitted only when set. TEXT reads it off a data
		// attribute; VOICE speaks first from the prompt, so the override has to travel in the
		// payload or a voice call opens with the site's generic greeting.
		$resolved_greeting = self::resolved_greeting( $record );
		if ( '' !== $resolved_greeting ) {
			$payload['custom_greeting'] = $resolved_greeting;
		}

		if ( 'inherit' !== $record['disregard_pii'] ) {
			$payload['disregard_personal_info'] = self::resolve_override(
				$record['disregard_pii'],
				isset( $settings['ai_disregard_personal_info'] ) ? (bool) $settings['ai_disregard_personal_info'] : false
			);
		}

		return $payload;
	}

	/**
	 * Create or update a record.
	 *
	 * @param array $record Partial or whole record; `key` is required.
	 * @return true|WP_Error
	 */
	public static function save( $record ) {
		if ( ! is_array( $record ) || ! isset( $record['key'] ) ) {
			return new WP_Error( 'sitestaffr_button_no_key', __( 'A button needs a key.', 'sitestaffr' ) );
		}

		$key   = (string) $record['key'];
		$valid = self::validate_key( $key );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$existing = isset( $stored[ $key ] ) ? $stored[ $key ] : array();
		$merged   = array_merge( self::blank(), is_array( $existing ) ? $existing : array(), $record );

		$stored[ $key ] = self::sanitize_record( $key, $merged );

		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * Remove a record.
	 *
	 * Default is not deletable — every preset-less shortcode on the site resolves to it.
	 *
	 * @param string $key Button key.
	 * @return bool True when a record was removed.
	 */
	public static function delete( $key ) {
		$key = (string) $key;

		if ( self::DEFAULT_KEY === $key ) {
			return false;
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return false;
		}

		unset( $stored[ $key ] );
		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * Seed the records an upgraded site needs. Idempotent.
	 *
	 * Nothing is written: Default is computed, so there is nothing to store for it.
	 * An existing record is never overwritten, so an owner who has edited Onboarding keeps
	 * their edit across upgrades.
	 *
	 * @return void
	 */
	public static function seed() {
		// Nothing is seeded: Default is computed. Kept as a no-op because the upgrade routine
		// calls it on every load.
	}

	/**
	 * Build the computed Default record, honoring any stored non-style fields.
	 *
	 * @param array $stored The whole stored option.
	 * @return array
	 */
	private static function default_record( $stored ) {
		$saved = isset( $stored[ self::DEFAULT_KEY ] ) && is_array( $stored[ self::DEFAULT_KEY ] )
			? $stored[ self::DEFAULT_KEY ]
			: array();

		$record = array_merge( self::blank(), $saved );

		$record['key']     = self::DEFAULT_KEY;
		$record['enabled'] = true;
		$record['style']   = self::default_style();

		// Like style, Default's mode reads through to the widget settings, not a copy.
		$settings = class_exists( 'SiteStaffr_Widget_Settings_Provider' )
			? SiteStaffr_Widget_Settings_Provider::get_widget_settings()
			: get_option( 'sitestaffr_widget_settings', array() );

		$record['mode'] = isset( $settings['button_mode'] ) ? sanitize_key( $settings['button_mode'] ) : 'both';

		if ( '' === $record['label'] ) {
			$record['label'] = __( 'Default', 'sitestaffr' );
		}

		return $record;
	}

	/**
	 * Fill a stored record out to the full shape, so callers never test for missing keys.
	 *
	 * @param string $key    Button key.
	 * @param mixed  $record Stored record.
	 * @return array
	 */
	private static function hydrate( $key, $record ) {
		$record = array_merge( self::blank(), is_array( $record ) ? $record : array() );

		$record['key'] = $key;

		// Records saved before a style field existed inherit it from Default.
		$record['style'] = array_merge( self::default_style(), is_array( $record['style'] ) ? $record['style'] : array() );

		// Instructions were a single string before 1.47.0; normalize on read.
		$record['instructions'] = self::sanitize_instructions( $record['instructions'] );

		return $record;
	}

	/**
	 * Normalize and bound a record before it is written.
	 *
	 * @param string $key    Button key.
	 * @param array  $record Merged record.
	 * @return array
	 */
	private static function sanitize_record( $key, $record ) {
		$clean = self::blank();

		$clean['key']     = $key;
		$clean['label']   = sanitize_text_field( isset( $record['label'] ) ? $record['label'] : '' );
		$clean['enabled'] = ! empty( $record['enabled'] );

		$mode          = isset( $record['mode'] ) ? sanitize_key( $record['mode'] ) : 'both';
		$clean['mode'] = in_array( $mode, array( 'text', 'voice', 'both' ), true ) ? $mode : 'both';

		$clean['instructions'] = self::sanitize_instructions(
			isset( $record['instructions'] ) ? $record['instructions'] : array()
		);

		$clean['excluded'] = array();
		if ( isset( $record['excluded'] ) && is_array( $record['excluded'] ) ) {
			foreach ( $record['excluded'] as $id ) {
				$id = sanitize_text_field( (string) $id );
				if ( '' !== $id ) {
					$clean['excluded'][] = $id;
				}
			}
			$clean['excluded'] = array_values( array_unique( $clean['excluded'] ) );
		}

		foreach ( array( 'collect_contact', 'disregard_pii' ) as $switch ) {
			$value            = isset( $record[ $switch ] ) ? sanitize_key( $record[ $switch ] ) : 'inherit';
			$clean[ $switch ] = in_array( $value, array( 'inherit', 'on', 'off' ), true ) ? $value : 'inherit';
		}

		$clean['contact_fields'] = self::sanitize_contact_fields(
			isset( $record['contact_fields'] ) ? $record['contact_fields'] : array()
		);

		// Stored even when no such form exists yet; `resolve_form()` treats a dangling key as
		// no form.
		//
		// ⚠️ Validated by SiteStaffr_Forms' OWN rule, not by sanitize_key(): sanitize_key permits
		// an underscore and the form store does not, so `book_a_call` would be stored and then
		// resolve to no form silently.
		$form          = isset( $record['form'] ) ? sanitize_key( (string) $record['form'] ) : '';
		$clean['form'] = ( '' !== $form && true === SiteStaffr_Forms::validate_key( $form ) ) ? $form : '';

		// Forced off when there is nothing to collect.
		//
		// ⚠️ Tested against the FORM as well as the legacy list: checking only `contact_fields`
		// would force the flag off on every button whose fields moved to a form.
		$clean['start_in_collection'] = ! empty( $record['start_in_collection'] )
			&& ( ! empty( $clean['contact_fields'] ) || '' !== $clean['form'] );

		$clean['greeting'] = isset( $record['greeting'] )
			? sanitize_text_field( (string) $record['greeting'] )
			: '';

		$style        = isset( $record['style'] ) && is_array( $record['style'] ) ? $record['style'] : array();
		$allowed      = self::style_fields();
		$clean_style  = array();
		foreach ( $style as $att => $value ) {
			if ( ! isset( $allowed[ $att ] ) ) {
				continue;
			}
			$clean_style[ $att ] = sanitize_text_field( (string) $value );
		}
		$clean['style'] = $clean_style;

		return $clean;
	}

	/**
	 * Normalize an instruction list.
	 *
	 * Accepts a plain string too (pre-list records); it becomes a single entry, not dropped.
	 *
	 * @param mixed $instructions List, or a legacy string.
	 * @return array<int,array{id:string,text:string,enabled:bool}>
	 */
	private static function sanitize_instructions( $instructions ) {
		if ( is_string( $instructions ) ) {
			$instructions = '' === trim( $instructions )
				? array()
				: array( array( 'text' => $instructions, 'enabled' => true ) );
		}

		if ( ! is_array( $instructions ) ) {
			return array();
		}

		$out  = array();
		$seen = 0;

		foreach ( $instructions as $entry ) {
			if ( is_string( $entry ) ) {
				$entry = array( 'text' => $entry, 'enabled' => true );
			}

			if ( ! is_array( $entry ) || ! isset( $entry['text'] ) ) {
				continue;
			}

			// Newlines survive on purpose: they give a directive its structure.
			$text = wp_strip_all_tags( (string) $entry['text'] );

			if ( '' === trim( $text ) ) {
				continue;
			}

			// Bounded, never split.
			$text = self::truncate( $text, self::MAX_INSTRUCTION );

			$seen += strlen( $text );
			if ( $seen > self::MAX_INSTRUCTIONS ) {
				break;
			}

			$out[] = array(
				'id'      => isset( $entry['id'] ) && '' !== $entry['id']
					? sanitize_key( $entry['id'] )
					: 'i' . substr( md5( $text . microtime() . wp_rand() ), 0, 12 ),
				'text'    => $text,
				'enabled' => ! isset( $entry['enabled'] ) || ! empty( $entry['enabled'] ),
			);
		}

		return $out;
	}


	/**
	 * The enabled instructions, composed into the single string the middleware receives.
	 *
	 * Switched-off entries are omitted, not sent with a "do not follow" note: a model reads
	 * everything in its prompt.
	 *
	 * @param array $record Hydrated record.
	 * @return string
	 */
	public static function instructions_text( $record ) {
		if ( ! isset( $record['instructions'] ) || ! is_array( $record['instructions'] ) ) {
			return '';
		}

		$lines = array();

		foreach ( $record['instructions'] as $entry ) {
			if ( empty( $entry['enabled'] ) || ! isset( $entry['text'] ) ) {
				continue;
			}
			$lines[] = trim( (string) $entry['text'] );
		}

		return self::truncate( implode( "\n\n", $lines ), self::MAX_INSTRUCTIONS );
	}

	/**
	 * The button's instructions and its form's, composed into the one string the middleware takes.
	 *
	 * ⚠️ Both are expected to be EMPTY. If something needs an instruction to work, that is a
	 * missing control, not a missing sentence; do not add a default instruction string here.
	 *
	 * @since 1.54.2
	 * @param array      $record Hydrated button record.
	 * @param array|null $form   Resolved form, or null.
	 * @return string
	 */
	public static function composed_instructions( $record, $form = null ) {
		$parts = array();

		$button = self::instructions_text( $record );
		if ( '' !== $button ) {
			$parts[] = $button;
		}

		if ( null !== $form && class_exists( 'SiteStaffr_Forms' ) ) {
			$form_text = SiteStaffr_Forms::instructions_text( $form );
			if ( '' !== $form_text ) {
				$parts[] = $form_text;
			}
		}

		return self::truncate( implode( "\n\n", $parts ), self::MAX_INSTRUCTIONS );
	}

	/**
	 * Bound a string without splitting a multi-byte character.
	 *
	 * @param string $text  Input.
	 * @param int    $limit Max characters.
	 * @return string
	 */
	private static function truncate( $text, $limit ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $limit );
		}

		return substr( $text, 0, $limit );
	}

	/**
	 * Normalize the contact-field list a button collects.
	 *
	 * @param mixed $fields Raw list.
	 * @return array
	 */
	private static function sanitize_contact_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$formats = array( '', 'url', 'email', 'us_phone' );
		$out     = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['key'] ) ) {
				continue;
			}

			$format = isset( $field['format'] ) ? sanitize_key( $field['format'] ) : '';

			$out[] = array(
				'key'    => sanitize_key( $field['key'] ),
				'label'  => sanitize_text_field( isset( $field['label'] ) ? $field['label'] : '' ),
				'format' => in_array( $format, $formats, true ) ? $format : '',
			);
		}

		return $out;
	}
}
