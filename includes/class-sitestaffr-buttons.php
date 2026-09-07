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
	 * Owner-authored prompt text reaching a live model is capped for the same reason the
	 * business profile's instructions are: an unbounded section crowds out the base rules it
	 * is supposed to extend.
	 */
	const MAX_INSTRUCTIONS = 8000;

	/**
	 * Max characters in ONE instruction.
	 *
	 * Instructions are a list of discrete directives, the same shape the business profile's
	 * Custom Instructions use — one idea per line, each independently switchable.
	 *
	 * 2000 rather than that screen's 200 because a button's instructions carry the job a whole
	 * persona used to do: the onboarding prompt this feature replaced is ~1500 characters and
	 * has to fit in ONE entry. An earlier build split anything longer across entries, which put
	 * the seams in places its author had not chosen and read as text being eaten.
	 */
	const MAX_INSTRUCTION = 2000;

	/**
	 * Persona values that predate button records and must keep working.
	 *
	 * `informational` was a middleware persona that `builder.js` folded into composable
	 * sections; it no longer changes the prompt, but sites still pass it and it is still
	 * written to the conversations table. Letting it fall through to `default` would silently
	 * rewrite the persona column for those sites and break their existing analytics.
	 */
	const LEGACY_KEYS = array( 'informational' );

	/**
	 * Opening words for a collection button whose owner did not write a greeting.
	 *
	 * ⚠️ The site-wide greeting is the WRONG fallback for a button that exists to collect
	 * details: "How can I help you today?" invites a question the button is not there to
	 * answer, and the visitor has to work out that they are supposed to start giving details.
	 *
	 * This is only the opening half. `default_collection_greeting()` completes it by asking
	 * for the button's FIRST declared field, so the visitor has a real question in front of
	 * them rather than a preamble to acknowledge. Text chat makes no server call until the
	 * visitor sends something, so the opening line has to be worth answering.
	 */
	const DEFAULT_GREETING_OPENER = 'Hi there! Happy to help.';

	/**
	 * The presentation attributes a preset carries.
	 *
	 * Mirrors the shortcode's own defaults at `class-sitestaffr-button-widget.php` exactly —
	 * same settings key, same fallback, same on/off coercion for the three booleans. That
	 * exactness is what makes a preset-less shortcode render byte-identically after upgrade.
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

			// Background.
			'background_color' => array( 'button_background_color', '#1FB6CC', 'str' ),
			'hover_background' => array( 'button_hover_background', '#17A2B8', 'str' ),
			'gradient'         => array( 'button_gradient', 'on', 'bool' ),
			'gradient_end'     => array( 'button_gradient_end', '#10b981', 'str' ),

			// Border.
			//
			// `border_radius` is 'computed': unlike every other attribute it is not a single
			// settings lookup but a shorthand assembled from four sub-settings with a legacy
			// fallback. Default leaves it empty so the shortcode's existing
			// get_button_border_radius_default() still produces it — that is what keeps a
			// preset-less shortcode's radius byte-identical. A named preset stores a concrete
			// value here and overrides it.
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
			// ⚠️ These belong to the BUTTON, not the site. Every other preset is a pure
			// pre-fill — it writes the advanced fields and then stops mattering — but Neon
			// also restyles the button itself, so the preset name has to survive to render
			// time. While it lived only in the global widget settings, setting Neon on one
			// button skinned EVERY button on the site, and a named button's own preset was
			// dropped on save because it was not a style field.
			'preset'           => array( 'button_preset', '', 'str' ),
			'glow_color'       => array( 'button_glow_color', '#1FB6CC', 'str' ),
			'glow_strength'    => array( 'button_glow_strength', '60', 'str' ),
		);
	}

	/**
	 * The four corners the admin screen posts border radius as, in CSS shorthand order.
	 *
	 * @var array
	 */
	const RADIUS_CORNERS = array( 'top', 'right', 'bottom', 'left' );

	/**
	 * A button's style, read out of the Button section's raw posted fields.
	 *
	 * ⚠️ **Lives here, not in the AJAX handler, because the whitelist lives here.** The section's
	 * inputs are named `sitestaffr_widget_settings[button_*]` — it was built to edit one global
	 * button — so the `button_` prefix is stripped and the rest matched against style_fields().
	 *
	 * ⚠️ **Matching by exact name is not enough, and that gap was a real bug.** `border_radius` is
	 * posted as FOUR sub-fields (`button_border_radius_top|right|bottom|left`, plus a `_locked`
	 * affordance), so none of them matched the attribute called `border_radius` and every one was
	 * dropped. A named button then stored no radius at all, fell back to the SITE's, and Pill,
	 * Rounded and Square rendered identically on it — which reads to an owner as "the preset I
	 * picked on one button was saved onto the other one" (Mario, 2026-08-27).
	 *
	 * Anything else the screen grows must round-trip too; `tests/dev/button-style-coverage-test.php`
	 * diffs the posted field names against this whitelist and fails on a new orphan.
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

			$style[ $att ] = sanitize_text_field( (string) $value );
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
	 * computing it from the widget settings, which is what makes a preset-less shortcode render
	 * byte-identically after upgrade. Inventing a value here would pin it.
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

			// The inputs are plain numbers; the renderer accepts either, but storing the unit
			// keeps the value readable in the option and identical to the computed fallback.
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
			// A list of { id, text, enabled }, not a blob — same shape as the business
			// profile's custom_instructions_list, so one directive can be switched off
			// without deleting it or hunting through a paragraph.
			'instructions'    => array(),
			'contact_fields'  => array(),
			// Open the conversation already collecting, instead of answering questions and
			// hoping the model decides to start. Text chat has no greeting turn, so without
			// this the first message lands in answering mode and a "how do I get started"
			// gets answered with a link to the Get Started page rather than a first question.
			'start_in_collection' => false,
			// A button that starts a specific flow should not open with the site's generic
			// "How can I help you today?". Empty means inherit the site-wide greeting.
			'greeting'        => '',
			// Business instructions this button opts OUT of, by their id. A button inherits
			// everything from My AI Agent by default; this is the exception list, so a new
			// business instruction is picked up by every button without being re-approved.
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
	 * ⚠️ Deliberately NOT a stored snapshot. If Default held a copy taken at upgrade time, an
	 * owner editing the widget settings screen afterwards would see their Default button stop
	 * following — two models of the same thing, drifting. Computing it on read keeps the global
	 * widget settings the single source of truth for Default, which is what the spec means by
	 * "the existing global widget settings become the Default preset rather than a parallel
	 * concept".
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
	 * A shortcode naming a preset that was deleted — or disabled, which is what delete does to
	 * a key already out in the wild — renders the Default button. Not an error, not nothing:
	 * the page keeps working and the owner sees a button rather than a gap.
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
	 * Returned whole — including the entries switched off there — because the Buttons screen
	 * shows the same rows and needs to render an inherited row the owner has already disabled
	 * differently from one this button excluded.
	 *
	 * @return array<int,array{id:string,text:string,enabled:bool}>
	 */
	public static function business_instructions() {
		$settings = get_option( 'sitestaffr_settings', array() );
		$list     = isset( $settings['custom_instructions_list'] ) && is_array( $settings['custom_instructions_list'] )
			? $settings['custom_instructions_list']
			: array();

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
	 * in `excluded`. That direction matters — a new instruction added on My AI Agent applies
	 * everywhere immediately, rather than silently missing from every button until each one is
	 * re-approved.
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
	 * `SiteStaffr_Widget_Settings_Provider` answers "is neon on?" and "what are the glow vars?"
	 * from a `$settings` array keyed `button_*`. Handing it the global widget settings makes the
	 * skin a site-wide decision, which is what let one button's preset repaint every other one.
	 * This synthesizes the same shape from one record so the provider answers per button.
	 *
	 * @param array $record Hydrated record.
	 * @return array
	 */
	public static function widget_settings_shape( $record ) {
		$style = isset( $record['style'] ) && is_array( $record['style'] ) ? $record['style'] : array();

		return array(
			'button_preset'        => isset( $style['preset'] ) ? $style['preset'] : '',
			'button_glow_color'    => isset( $style['glow_color'] ) ? $style['glow_color'] : '',
			'button_glow_strength' => isset( $style['glow_strength'] ) ? $style['glow_strength'] : '',
		);
	}

	/**
	 * Does any button on this site use the neon skin?
	 *
	 * The neon stylesheet is enqueued once for the page, but each button decides its own skin —
	 * so the enqueue cannot be gated on the global setting alone or a named neon button would
	 * render unstyled.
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
	 * ⚠️ This is the trust boundary. `persona` reaches us from a DOM attribute by way of a form
	 * post, so it is visitor-controlled. It replaces the hardcoded allow-list that used to live
	 * in the chat and WebRTC handlers — same guarantee, but the permitted set is now the records
	 * the owner created rather than three names frozen in code.
	 *
	 * A tampered key can therefore only ever select among buttons the owner already configured.
	 * Anything else becomes `default`: never an error, never the raw input, and never a key that
	 * would be written to `persona VARCHAR(50)` unbounded — an over-long value fails the record
	 * lookup and falls back with everything else.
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
	 * ⚠️ Instruction text is resolved HERE, server-side, from the site's own stored records —
	 * it is never read from the request. The browser sends a key and nothing else. Because
	 * `business_info` is assembled in PHP from get_option() and posted to the middleware over
	 * an HMAC-signed request, the resolved text cannot be reached or altered by a visitor.
	 *
	 * That is why no separate plugin-to-middleware sync is needed: the signed request the
	 * middleware already trusts for business instructions carries the button's too.
	 *
	 * @param string $raw Untrusted persona from the request.
	 * @return array Fields to merge into business_info.
	 */
	/**
	 * The opening line this button should actually use.
	 *
	 * One resolver rather than the same three-way choice written out at each call site: the
	 * text path renders it into a data attribute and the voice path sends it in the signed
	 * payload, and those two drifting apart is how a button ends up greeting differently
	 * depending on which channel the visitor picked.
	 *
	 * Returns '' when the button has nothing of its own to say and is not a collection button,
	 * which leaves the site-wide greeting in charge exactly as before.
	 *
	 * @param array $record Sanitized button record.
	 * @return string
	 */
	public static function resolved_greeting( $record ) {
		$own = isset( $record['greeting'] ) ? trim( (string) $record['greeting'] ) : '';
		if ( '' !== $own ) {
			return $own;
		}

		$collects = ! empty( $record['start_in_collection'] )
			&& ! empty( $record['contact_fields'] )
			&& is_array( $record['contact_fields'] );

		return $collects ? self::default_collection_greeting( $record['contact_fields'] ) : '';
	}

	/**
	 * The automatic opening line: a hello, then the first field, asked outright.
	 *
	 * Asking straight away rather than announcing that questions are coming — a preamble the
	 * visitor has to acknowledge wastes the one turn where they are most willing to answer.
	 *
	 * @param array $fields Declared contact fields, in order.
	 * @return string
	 */
	public static function default_collection_greeting( $fields ) {
		$phrase = self::first_field_question( $fields );

		if ( '' === $phrase ) {
			// Every collection button has at least one field with a key, so this is
			// unreachable in practice — but a greeting is visitor-facing, so it degrades to a
			// sentence rather than to "What's your ?".
			return self::DEFAULT_GREETING_OPENER . ' Let me take a few quick details. What should I put down first?';
		}

		return self::DEFAULT_GREETING_OPENER . ' First, what\'s ' . $phrase . '?';
	}

	/**
	 * The first declared field, phrased so it can follow "what's".
	 *
	 * Labels are written from the AI's side of the conversation ("their business name"), so
	 * the possessive is REWRITTEN rather than stripped. Stripping only a leading "their " was
	 * the first attempt and it produced "what's your the size of their property?" — the
	 * possessive is not always at the front. Rewriting in place handles both, and the "your"
	 * is only prepended when the phrase does not already carry one.
	 *
	 * Falls back to the key when a field has no label, because a key is always present and
	 * `business_name` reads perfectly well once the underscores are gone.
	 *
	 * @param array $fields Declared contact fields, in order.
	 * @return string Noun phrase ready to follow "what's", or '' when nothing is usable.
	 */
	private static function first_field_question( $fields ) {
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return '';
		}

		$first = reset( $fields );
		if ( ! is_array( $first ) ) {
			return '';
		}

		$phrase = isset( $first['label'] ) ? trim( (string) $first['label'] ) : '';

		if ( '' === $phrase ) {
			$phrase = isset( $first['key'] ) ? str_replace( '_', ' ', (string) $first['key'] ) : '';
		}

		// Rewrite the AI-side possessive wherever it sits, not just at the front.
		$phrase = preg_replace( '/\b(the\s+visitor\'?s|visitor\'?s|their)\b/i', 'your', $phrase );
		$phrase = trim( preg_replace( '/\s+/', ' ', $phrase ) );

		if ( '' === $phrase ) {
			return '';
		}

		// Lower-case a leading capital only when nothing else in the phrase is capitalised.
		// "Name" becomes "name"; "LLC number" and "Salesforce ID" keep their shape.
		if ( $phrase === ucfirst( strtolower( $phrase ) ) ) {
			$phrase = lcfirst( $phrase );
		}

		// Only add a possessive when the phrase does not already carry one.
		if ( ! preg_match( '/\byour\b/i', $phrase ) ) {
			$phrase = 'your ' . $phrase;
		}

		return $phrase;
	}

	public static function request_payload( $raw ) {
		$key    = self::resolve_key( $raw );
		$record = self::resolve( $key );

		$settings = get_option( 'sitestaffr_settings', array() );

		$payload = array(
			'persona'               => $key,
			// Composed here, not on the wire: the middleware takes one string, and only the
			// enabled entries belong in it.
			'button_instructions'   => self::instructions_text( $record ),
			'button_contact_fields' => $record['contact_fields'],
			// State, not a suggestion: the middleware opens the conversation in collection
			// mode when this is set, instead of leaving it to the model to decide.
			'button_start_in_collection' => ! empty( $record['start_in_collection'] ),
			// ⚠️ OVERRIDES the unfiltered list the handler already put in business_info. The
			// caller merges this payload last for exactly that reason: a button that opted out
			// of a business instruction must not have it arrive by the other route.
			'custom_instructions_user' => self::business_instructions_text( $record ),
		);

		// Tri-state switches. Only emitted when the button actually overrides, so an untouched
		// button leaves the site's own value in business_info untouched.
		if ( 'inherit' !== $record['collect_contact'] ) {
			$payload['collect_contact'] = self::resolve_override(
				$record['collect_contact'],
				isset( $settings['ai_collect_contact'] ) ? (bool) $settings['ai_collect_contact'] : true
			);
		}

		// The button's own opening line, overriding the site's. Emitted only when set, so an
		// untouched button keeps inheriting. TEXT reads this off a data attribute because the
		// bubble is rendered client-side before any request; VOICE has no such moment — the
		// agent speaks first, from the prompt — so the override has to travel in the payload
		// or a voice call opens with the site's generic greeting no matter what the button says.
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
		// Nothing is seeded.
		//
		// Default is computed from the widget settings, so it needs no stored record. Onboarding
		// used to be seeded here; it is not any more. The hardcoded onboarding persona is gone
		// from the middleware, and its replacement is an ordinary button the site owner creates
		// and writes instructions for — which is the whole point of the feature.
		//
		// Kept as a no-op rather than deleted because the upgrade routine calls it on every load.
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

		// Like style, Default's mode reads through to the widget settings rather than holding a
		// copy — the shortcode used to read `button_mode` directly, and a preset-less shortcode
		// has to keep resolving to the same value.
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

		// A record saved before a style field existed inherits that field from Default, so a
		// new presentation attribute does not render as an empty string on old records.
		$record['style'] = array_merge( self::default_style(), is_array( $record['style'] ) ? $record['style'] : array() );

		// Instructions were a single string before 1.47.0. Normalize on read so nothing has to
		// test which shape it got.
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

		// Ids of business instructions this button opts out of.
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

		// Only meaningful alongside a field list — a button that declares nothing to collect
		// cannot open in collection mode, so the flag is forced off rather than stored as a
		// setting that silently does nothing.
		$clean['start_in_collection'] = ! empty( $record['start_in_collection'] )
			&& ! empty( $clean['contact_fields'] );

		$clean['greeting'] = isset( $record['greeting'] )
			? sanitize_text_field( (string) $record['greeting'] )
			: '';

		$style        = isset( $record['style'] ) && is_array( $record['style'] ) ? $record['style'] : array();
		$allowed      = self::style_fields();
		$clean_style  = array();
		foreach ( $style as $att => $value ) {
			if ( ! isset( $allowed[ $att ] ) ) {
				continue; // Drop anything not a known presentation attribute.
			}
			$clean_style[ $att ] = sanitize_text_field( (string) $value );
		}
		$clean['style'] = $clean_style;

		return $clean;
	}

	/**
	 * Normalize an instruction list.
	 *
	 * Accepts a plain string too: a record written before instructions became a list arrives
	 * that way, and so does anything a filter hands us. It becomes a single entry rather than
	 * being dropped.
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

			// Owner-authored prompt text bound for a live model: strip markup, bound the length.
			// Newlines survive on purpose — they are what give a directive its structure.
			$text = wp_strip_all_tags( (string) $entry['text'] );

			if ( '' === trim( $text ) ) {
				continue;
			}

			// Bounded, never split. An earlier build broke an over-long entry across several,
			// which moved the seams somewhere its author had not chosen. The textarea enforces
			// the same limit, so reaching this is a paste or an API caller, not typing.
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
	 * Switched-off entries are omitted entirely rather than sent with a "do not follow" note —
	 * a model reads everything in its prompt, so the only reliable way to disable a directive
	 * is for it not to be there.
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
