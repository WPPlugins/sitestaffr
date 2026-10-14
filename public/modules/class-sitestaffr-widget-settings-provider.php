<?php
/**
 * Widget settings provider for SiteStaffr widget modules.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Widget_Settings_Provider {

	/**
	 * The chat-window controls, unprefixed.
	 *
	 * Unprefixed because there is one chat window for the whole widget, not one per
	 * section: the panel and the chooser are the same element whether a visitor opens
	 * them from the floating launcher or an in-page button, so `chat_*` is not
	 * `fixed_*` or `button_*` (see CHAT_PRESETS below).
	 *
	 * @since 1.56.0
	 * @var string[]
	 */
	const CHAT_KEYS = array( 'chat_header', 'chat_avatar', 'chat_visitor', 'chat_assistant', 'chat_background', 'chat_corners', 'chat_font', 'chat_labels', 'chat_header_color', 'chat_visitor_color', 'chat_assistant_color' );

	/**
	 * The owner's own colors, one per "Custom color" choice (#314). Hex or ''. Not part of
	 * any preset: a preset switches the choice back to the brand and leaves the picked
	 * color in its picker, so switching back to Custom restores it.
	 *
	 * @since 1.56.9
	 * The one copy of this mapping: the admin partial and its preview script receive it too.
	 *
	 * @var array<string,array{0:string,1:string}> Custom-color key => [ the choice key whose
	 *      'custom' uses it, the name its custom properties carry (--ss-<name>-custom) ].
	 */
	const CHAT_CUSTOM_COLORS = array(
		'chat_background_custom' => array( 'chat_background', 'bg' ),
		'chat_header_custom'     => array( 'chat_header_color', 'header' ),
		'chat_visitor_custom'    => array( 'chat_visitor_color', 'visitor' ),
		'chat_assistant_custom'  => array( 'chat_assistant_color', 'ai' ),
	);

	/**
	 * Allowed values for every chat-window control that is not a boolean or a number.
	 *
	 * @since 1.56.0
	 * @var array<string,string[]>
	 */
	const CHAT_ENUMS = array(
		'chat_header'          => array( 'brand', 'light', 'hero' ),
		'chat_avatar'          => array( 'on', 'off', 'logo' ),
		'chat_visitor'         => array( 'filled', 'outlined' ),
		'chat_assistant'       => array( 'card', 'soft', 'plain' ),
		'chat_background'      => array( 'white', 'gray', 'tint', 'wash', 'deep', 'custom' ),
		'chat_font'            => array( 'standard', 'site' ),
		'chat_labels'          => array( 'regular', 'caps' ),
		'chat_header_color'    => array( 'brand', 'custom' ),
		'chat_visitor_color'   => array( 'brand', 'custom' ),
		'chat_assistant_color' => array( 'neutral', 'brand', 'custom' ),
	);

	/**
	 * The chat-window presets, each pre-filling every CHAT_KEYS control.
	 *
	 * Presets are pre-fills, not modes (same contract as the launcher presets): picking
	 * one writes these eight values into the saved settings and then stops mattering —
	 * the saved controls are the source of truth from then on, and the preset name
	 * survives only as UI state (see CHAT_PRESET_NAMES). Signature is the read-time
	 * fallback for a missing key, because it is closest to the widget's original look,
	 * so a site that saved chat settings before this feature shipped still renders the
	 * way it always has. New installs are seeded with Refined instead (activator).
	 *
	 * @since 1.56.0
	 * @var array<string,array<string,mixed>>
	 */
	const CHAT_PRESETS = array(
		// Tint of the brand: a plain AI message shows its color as the line beside it
		// (#332), and Refined's line has always been the brand.
		'refined'   => array( 'chat_header' => 'light', 'chat_avatar' => 'off', 'chat_visitor' => 'outlined', 'chat_assistant' => 'plain', 'chat_background' => 'tint', 'chat_corners' => 0, 'chat_font' => 'site', 'chat_labels' => 'caps', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'brand' ),
		'signature' => array( 'chat_header' => 'brand', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'gray', 'chat_corners' => 20, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		// Brand wash (#314): Mario's pick for "more color" — the brand carries the whole
		// panel, not only the header, while staying light enough for any brand.
		'wash'      => array( 'chat_header' => 'brand', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'wash', 'chat_corners' => 20, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		'airy'      => array( 'chat_header' => 'light', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'soft', 'chat_background' => 'white', 'chat_corners' => 24, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		'bold'      => array( 'chat_header' => 'hero', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'gray', 'chat_corners' => 22, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
	);

	/**
	 * Valid values for the `chat_preset` UI-state field: the preset the owner started from.
	 *
	 * `custom` was a sixth value until 1.58.0, written the moment an owner edited a control,
	 * which made the screen forget the preset (#332). What the owner changed is now
	 * `chat_overrides`, and the preset name stays; see chat_preset_state().
	 *
	 * @since 1.56.0
	 * @var string[]
	 */
	const CHAT_PRESET_NAMES = array( 'refined', 'signature', 'wash', 'airy', 'bold' );

	/**
	 * Bumped when stored chat settings need a one-time rewrite; see migrate_chat_style().
	 *
	 * @since 1.58.0
	 */
	const CHAT_STYLE_VERSION = 2;

	/**
	 * Get fixed widget settings from options.
	 *
	 * @return array
	 */
	public static function get_widget_settings() {
		return get_option( 'sitestaffr_widget_settings', array() );
	}

	/**
	 * Is the neon skin turned on for one of the two widget types?
	 *
	 * Neon is a STYLE PRESET, not a separate switch. Every other preset is a pure
	 * pre-fill — it writes the advanced fields and then stops mattering — but neon
	 * also restyles the chat panel and the landing card, which no advanced field
	 * reaches, so the preset name has to survive to render time. Nothing else about
	 * presets changes: editing an advanced field does not clear the preset, so a
	 * neon widget the owner has recolored is still a neon widget.
	 *
	 * The legacy `*_neon_style` boolean is still honored on read. It shipped to the
	 * sandbox as a standalone toggle before neon became a preset, and a site that
	 * had it on should not silently lose its skin on upgrade.
	 *
	 * @since 1.43.0
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return bool
	 */
	public static function is_neon_enabled( $settings, $prefix ) {
		if ( isset( $settings[ $prefix . '_preset' ] ) && 'neon' === $settings[ $prefix . '_preset' ] ) {
			return true;
		}

		return ! empty( $settings[ $prefix . '_neon_style' ] );
	}

	/**
	 * Is the glow switched on for one of the two widget types?
	 *
	 * The glow used to come only with Neon (#377). It is now its own switch, so any style
	 * can glow. Unset follows Neon, so a site saved before the switch existed looks the
	 * same: Neon glows, nothing else does. Site-wide settings store a bool, a named
	 * button's style stores 'on'/'off'.
	 *
	 * @since 1.58.2
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return bool
	 */
	public static function is_glow_enabled( $settings, $prefix ) {
		$key = $prefix . '_glow';

		if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] ) {
			return self::is_neon_enabled( $settings, $prefix );
		}

		return true === $settings[ $key ] || in_array( (string) $settings[ $key ], array( '1', 'on' ), true );
	}

	/**
	 * The class that draws the glow on a style other than Neon, or ''.
	 *
	 * Neon draws its own glow in its own stylesheet; this one is drawn by the base
	 * stylesheet, which every page with a button already loads.
	 *
	 * @since 1.58.2
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return string Leading space included, for appending to a class attribute.
	 */
	public static function get_glow_class( $settings, $prefix ) {
		return ( ! self::is_neon_enabled( $settings, $prefix ) && self::is_glow_enabled( $settings, $prefix ) ) ? ' sitestaffr-glow' : '';
	}

	/**
	 * The glow color for a section, as a "r, g, b" triplet.
	 *
	 * The glow is its OWN control rather than being derived from the background,
	 * because the two are now independent: the background is whatever the owner
	 * picked, and on a dark background a glow of the same color is invisible. It
	 * falls back to the brand cyan rather than to the background for that reason.
	 *
	 * @since 1.44.0
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return string Triplet formatted as "31, 182, 204".
	 */
	public static function get_glow_rgb( $settings, $prefix ) {
		$key = $prefix . '_glow_color';
		$hex = isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : '#1FB6CC';

		return self::hex_to_rgb_triplet( $hex );
	}

	/**
	 * Glow strength, 0-100, as a unitless number the stylesheet scales its radii by.
	 *
	 * Unitless so one control drives four different blur and spread values without
	 * the admin having to expose four fields. 60 reproduces the original fixed glow.
	 *
	 * @since 1.44.0
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return int
	 */
	public static function get_glow_strength( $settings, $prefix ) {
		$key = $prefix . '_glow_strength';

		if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] ) {
			return 60;
		}

		return max( 0, min( 100, intval( $settings[ $key ] ) ) );
	}

	/**
	 * Icon glow strength, 0-100, set apart from the outline glow (#317) so an owner
	 * can have a lit outline around a crisp icon. 0 turns the icon glow off.
	 *
	 * Unset, it follows the outline glow, which is what the single control used to
	 * drive, so an upgrade changes nothing.
	 *
	 * @since 1.56.5
	 * @param array  $settings Widget settings.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return int
	 */
	public static function get_icon_glow_strength( $settings, $prefix ) {
		$key = $prefix . '_icon_glow_strength';

		if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] ) {
			return self::get_glow_strength( $settings, $prefix );
		}

		return max( 0, min( 100, intval( $settings[ $key ] ) ) );
	}

	/**
	 * Shift a hex color toward white or black by a 0-1 amount.
	 *
	 * The neon panel needs a second surface a step away from the first. Deriving it
	 * beats adding another color picker, and it has to move TOWARD the readable
	 * direction: lightening an already-light surface produces two indistinguishable
	 * whites, so the direction is chosen from the input's own luminance.
	 *
	 * @since 1.44.0
	 * @param string $hex    Hex color.
	 * @param float  $amount 0-1.
	 * @return string Hex color, with leading '#'.
	 */
	public static function shade_hex( $hex, $amount ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );

		$toward = self::is_light_color( $hex ) ? 0 : 255;

		foreach ( $rgb as $i => $channel ) {
			$rgb[ $i ] = (int) round( $channel + ( ( $toward - $channel ) * $amount ) );
		}

		return sprintf( '#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Is this color light enough that dark text belongs on it?
	 *
	 * This is what stops "pick your own background" from producing an unreadable
	 * widget: the neon ink was a fixed near-white when the surface was always a
	 * fixed near-black, and the moment the surface became the owner's choice that
	 * pairing stopped being safe.
	 *
	 * Uses the sRGB relative-luminance coefficients rather than a plain average —
	 * green carries most of the perceived brightness, so an average calls a
	 * saturated green dark and puts white text on it.
	 *
	 * @since 1.44.0
	 * @param string $hex Hex color.
	 * @return bool
	 */
	public static function is_light_color( $hex ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );

		$luminance = ( ( 0.2126 * $rgb[0] ) + ( 0.7152 * $rgb[1] ) + ( 0.0722 * $rgb[2] ) ) / 255;

		return $luminance > 0.55;
	}

	/**
	 * The CSS custom properties the neon skin and the glow read, as a "--k: v; --k: v;" string.
	 *
	 * Everything the skin used to hardcode is resolved here from the owner's own
	 * settings, so the stylesheet carries the design and the settings carry the
	 * palette. Returns '' when neither Neon nor the glow is on, so nothing is emitted
	 * for a widget that will never read it. Neon with the glow switched off keeps its
	 * surface and ink and draws at strength 0 (#377).
	 *
	 * @since 1.44.0
	 * @param array  $settings         Widget settings.
	 * @param string $prefix           'fixed' or 'button'.
	 * @param string $background_color The section's resolved background color.
	 * @return string
	 */
	public static function get_neon_style_vars( $settings, $prefix, $background_color ) {
		$neon = self::is_neon_enabled( $settings, $prefix );
		$glow = self::is_glow_enabled( $settings, $prefix );

		if ( ! $neon && ! $glow ) {
			return '';
		}

		$icon_strength = $glow ? self::get_icon_glow_strength( $settings, $prefix ) : 0;

		$vars = array(
			'--neon-rgb'         => self::get_glow_rgb( $settings, $prefix ),
			'--neon-strength'    => $glow ? (string) self::get_glow_strength( $settings, $prefix ) : '0',
			'--neon-icon-strength' => (string) $icon_strength,
		);

		if ( $neon ) {
			$surface = '' !== (string) $background_color ? $background_color : '#0B1A24';
			$light   = self::is_light_color( $surface );

			$vars['--neon-surface']   = $surface;
			$vars['--neon-surface-2'] = self::shade_hex( $surface, 0.10 );
			$vars['--neon-ink']       = $light ? '#0B1A24' : '#EEF7FA';
			$vars['--neon-ink-muted'] = $light ? '#3D5561' : '#9DB3BD';
			$vars['--neon-hairline']  = $light ? 'rgba(11, 26, 36, 0.16)' : 'rgba(238, 247, 250, 0.14)';
		}

		// A drop-shadow with no blur still paints a hard colored fringe around the
		// glyph, so "off" has to remove the filter, not shrink it to zero.
		if ( 0 === $icon_strength ) {
			$vars['--neon-icon-filter'] = 'none';
		}

		$out = '';
		foreach ( $vars as $name => $value ) {
			$out .= ' ' . $name . ': ' . $value . ';';
		}

		return $out;
	}

	/**
	 * Convert a hex color to the "r, g, b" triplet the neon skin composes into rgba().
	 *
	 * The glow is drawn from the owner's own brand color, so this sits between a
	 * color picker and every shadow the skin paints. An empty or malformed return
	 * would make each `rgba(var(--widget-bg-rgb), …)` an invalid declaration and
	 * the browser would drop it — the widget would still render, just with no glow
	 * and no error. So an unparseable input falls back to the brand cyan rather
	 * than returning nothing.
	 *
	 * @since 1.43.0
	 * @param string $hex Hex color, with or without '#', 3- or 6-digit.
	 * @return string Triplet formatted as "31, 182, 204".
	 */
	public static function hex_to_rgb_triplet( $hex ) {
		$hex = ltrim( (string) $hex, '#' );

		// WordPress color pickers can hand back the 3-digit form.
		if ( 3 === strlen( $hex ) && ctype_xdigit( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			$hex = '1FB6CC';
		}

		return implode(
			', ',
			array(
				hexdec( substr( $hex, 0, 2 ) ),
				hexdec( substr( $hex, 2, 2 ) ),
				hexdec( substr( $hex, 4, 2 ) ),
			)
		);
	}

	/**
	 * Validate the posted chat-window fields, keeping only what was actually posted.
	 *
	 * Walks CHAT_KEYS with isset() rather than filling in every key, so this can be
	 * merged straight over a stored option (or over another section's sanitized
	 * output) without ever writing a `chat_*` key nobody posted — the same hazard
	 * `sanitize_widget_settings()` already guards against per-prefix for `fixed_*` /
	 * `button_*` (see the comment above its glow loop). An out-of-range enum falls
	 * back to the Signature value for that key rather than to some other constant,
	 * because Signature is also the read-time default in chat_style(): a rejected
	 * value and a missing value end up looking the same to a visitor.
	 *
	 * @since 1.56.0
	 * @param array $input Raw posted values, keyed by CHAT_KEYS plus `chat_preset`.
	 * @return array Only the keys that were isset() in $input, validated.
	 */
	public static function sanitize_chat_style( array $input ) {
		$sanitized = array();
		$defaults  = self::CHAT_PRESETS['signature'];

		foreach ( self::CHAT_KEYS as $key ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}

			// Stored as a boolean before 1.56.9 ("Show business initial"); true is the initial.
			if ( 'chat_avatar' === $key && ! in_array( $input[ $key ], self::CHAT_ENUMS['chat_avatar'], true ) ) {
				$sanitized[ $key ] = ( ! empty( $input[ $key ] ) && 'false' !== $input[ $key ] ) ? 'on' : 'off';
				continue;
			}

			if ( 'chat_corners' === $key ) {
				$sanitized[ $key ] = max( 0, min( 24, intval( $input[ $key ] ) ) );
				continue;
			}

			$sanitized[ $key ] = in_array( $input[ $key ], self::CHAT_ENUMS[ $key ], true )
				? $input[ $key ]
				: $defaults[ $key ];
		}

		foreach ( array_keys( self::CHAT_CUSTOM_COLORS ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$hex               = sanitize_hex_color( strtolower( trim( (string) $input[ $key ] ) ) );
				$sanitized[ $key ] = $hex ? $hex : '';
			}
		}

		// UI state only — it never drives rendering. An unrecognized value (a legacy
		// 'custom', a preset renamed out from under a saved site) is not stored, and
		// chat_preset_state() derives the nearest preset instead.
		if ( isset( $input['chat_preset'] ) && in_array( sanitize_key( $input['chat_preset'] ), self::CHAT_PRESET_NAMES, true ) ) {
			$sanitized['chat_preset'] = sanitize_key( $input['chat_preset'] );
		}

		// The controls the owner changed by hand, as a comma-separated list. A scalar on
		// purpose: the section save posts flat fields.
		if ( isset( $input['chat_overrides'] ) ) {
			$allowed                     = array_merge( self::CHAT_KEYS, array_keys( self::CHAT_CUSTOM_COLORS ) );
			$keys                        = array_map( 'trim', explode( ',', (string) $input['chat_overrides'] ) );
			$sanitized['chat_overrides'] = implode( ',', array_values( array_unique( array_intersect( $keys, $allowed ) ) ) );
		}

		return $sanitized;
	}

	/**
	 * Which preset the owner started from, and which controls they have changed since
	 * (#332). A preset is a set of starting values: clicking one fills every control
	 * that is not an override, and Reset to preset clears the overrides.
	 *
	 * Stored overrides are read as stored. Without them (sites saved before 1.58.0) they
	 * are derived: the keys whose values differ from the preset, where the preset is the
	 * stored one or, for a legacy `custom`, the one with the fewest differences. Nothing
	 * is written here; the next save stores both.
	 *
	 * @since 1.58.0
	 * @param array $settings Saved widget settings.
	 * @return array{preset:string,overrides:string[]}
	 */
	public static function chat_preset_state( array $settings ) {
		$style  = self::chat_style( $settings );
		$stored = isset( $settings['chat_preset'] ) ? sanitize_key( (string) $settings['chat_preset'] ) : '';
		$diff   = static function ( $preset ) use ( $style ) {
			$keys = array();
			foreach ( self::CHAT_PRESETS[ $preset ] as $key => $value ) {
				if ( (string) $value !== (string) $style[ $key ] ) {
					$keys[] = $key;
				}
			}
			return $keys;
		};

		if ( in_array( $stored, self::CHAT_PRESET_NAMES, true ) ) {
			$preset = $stored;
		} else {
			// Signature first, so a tie lands on the read-time default.
			$preset = 'signature';
			foreach ( self::CHAT_PRESET_NAMES as $name ) {
				if ( count( $diff( $name ) ) < count( $diff( $preset ) ) ) {
					$preset = $name;
				}
			}
		}

		if ( isset( $settings['chat_overrides'] ) ) {
			$sanitized = self::sanitize_chat_style( array( 'chat_overrides' => $settings['chat_overrides'] ) );
			$overrides = '' === $sanitized['chat_overrides'] ? array() : explode( ',', $sanitized['chat_overrides'] );
		} else {
			$overrides = $diff( $preset );
		}

		return array(
			'preset'    => $preset,
			'overrides' => $overrides,
		);
	}

	/**
	 * One-time rewrite of stored chat settings, for a change of meaning (1.58.0, #332).
	 *
	 * A plain AI message ignored its color and always showed a brand line. Its color is
	 * now the line's color and Neutral is gray, so a stored plain + Neutral becomes Tint
	 * of the brand: the look it had.
	 *
	 * @since 1.58.0
	 * @param array $settings Saved widget settings.
	 * @return array The settings, rewritten where needed.
	 */
	public static function migrate_chat_style( array $settings ) {
		if ( isset( $settings['chat_assistant'], $settings['chat_assistant_color'] )
			&& 'plain' === $settings['chat_assistant'] && 'neutral' === $settings['chat_assistant_color'] ) {
			$settings['chat_assistant_color'] = 'brand';
		}

		return $settings;
	}

	/**
	 * Run migrate_chat_style() once per CHAT_STYLE_VERSION. Hooked to `init`.
	 *
	 * @since 1.58.0
	 * @return void
	 */
	public static function maybe_migrate_chat_style() {
		if ( (int) get_option( 'sitestaffr_chat_style_version', 0 ) >= self::CHAT_STYLE_VERSION ) {
			return;
		}

		$settings = get_option( 'sitestaffr_widget_settings', array() );
		if ( is_array( $settings ) && $settings ) {
			update_option( 'sitestaffr_widget_settings', self::migrate_chat_style( $settings ) );
		}
		update_option( 'sitestaffr_chat_style_version', self::CHAT_STYLE_VERSION );
	}

	/**
	 * The chat window's brand: Settings → Brand's primary color (#331).
	 *
	 * Never the launcher's colors. Under Neon the launcher's background is the dark
	 * inside of the tube and its glow can be anything, and the chat window took both.
	 *
	 * @since 1.58.0
	 * @return string Hex color.
	 */
	public static function chat_brand() {
		$brand = class_exists( 'SiteStaffr_Brand' ) ? sanitize_hex_color( (string) SiteStaffr_Brand::primary() ) : '';

		return $brand ? $brand : '#1fb6cc';
	}

	/**
	 * A color as a line, icon or label on the light surface: each channel scaled so its
	 * luminance is at most 0.16 (4.5:1 on near-white). A color already that dark is
	 * returned unchanged. The server copy of the stylesheet's --ss-accent-text rule, for
	 * the owner's own fixed colors.
	 *
	 * @since 1.58.0
	 * @param string $hex Hex color.
	 * @return string Lowercase six-digit hex.
	 */
	public static function text_step( $hex ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );
		$lum = self::luminance( $hex );
		$k   = $lum > 0.16 ? pow( 0.16 / $lum, 0.4545 ) : 1;

		return sprintf( '#%02x%02x%02x', (int) floor( $rgb[0] * $k ), (int) floor( $rgb[1] * $k ), (int) floor( $rgb[2] * $k ) );
	}

	/**
	 * The chat window's eight controls, normalized: missing keys fall back to
	 * Signature, the same default sanitize_chat_style() uses for a rejected value.
	 *
	 * @since 1.56.0
	 * @param array $settings Saved (or posted) widget settings.
	 * @return array Exactly CHAT_KEYS => value. `chat_preset` is UI state, not a
	 *               style, so it is not part of this return value even when present.
	 */
	public static function chat_style( array $settings ) {
		$sanitized = self::sanitize_chat_style( $settings );
		unset( $sanitized['chat_preset'] );

		$style = array_merge(
			self::CHAT_PRESETS['signature'],
			array_fill_keys( array_keys( self::CHAT_CUSTOM_COLORS ), '' ),
			$sanitized
		);

		// "Custom color" with no color picked renders as the default for that control,
		// never as an empty value the stylesheet would read as transparent.
		foreach ( self::CHAT_CUSTOM_COLORS as $color_key => $spec ) {
			$choice_key = $spec[0];
			if ( 'custom' === $style[ $choice_key ] && '' === $style[ $color_key ] ) {
				$style[ $choice_key ] = self::CHAT_PRESETS['signature'][ $choice_key ];
			}
		}

		return $style;
	}

	/**
	 * Ink for text on a color: pure black or white, by WCAG relative luminance, crossing
	 * over at 0.179 where both contrast equally. The same rule the stylesheet applies to
	 * the brand in the browser (--ss-on-accent), so an owner's own color is judged the
	 * way the brand is. Pure black, not near-black: on a mid-tone near the crossover only
	 * pure black clears 4.5:1.
	 *
	 * @since 1.56.9
	 * @param string $hex Six- or three-digit hex.
	 * @return string '#000000' or '#ffffff'.
	 */
	public static function wcag_ink( $hex ) {
		return self::luminance( $hex ) > 0.179 ? '#000000' : '#ffffff';
	}

	/**
	 * The fill to put text on: the color itself, except a mid-tone (L 0.179-0.30, such as
	 * a copper) is deepened to L 0.175 so it takes white ink. Black on those passes AA but
	 * reads as wrong (#314). The same rule the stylesheet applies to the brand.
	 *
	 * @since 1.56.9
	 * @param string $hex Hex color.
	 * @return string Lowercase six-digit hex.
	 */
	public static function text_safe_fill( $hex ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );
		$lum = self::luminance( $hex );
		$k   = ( $lum > 0.179 && $lum < 0.30 ) ? pow( 0.175 / $lum, 0.4545 ) : 1;

		return sprintf( '#%02x%02x%02x', (int) round( $rgb[0] * $k ), (int) round( $rgb[1] * $k ), (int) round( $rgb[2] * $k ) );
	}

	/**
	 * WCAG relative luminance, with the gamma 2.2 approximation the stylesheet uses.
	 *
	 * @since 1.56.9
	 * @param string $hex Hex color.
	 * @return float
	 */
	private static function luminance( $hex ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );

		return 0.2126 * pow( $rgb[0] / 255, 2.2 ) + 0.7152 * pow( $rgb[1] / 255, 2.2 ) + 0.0722 * pow( $rgb[2] / 255, 2.2 );
	}

	/**
	 * The chat window's style, as `data-ss-*` HTML attributes.
	 *
	 * One string both widget roots emit verbatim, so the stylesheet keys off the
	 * attributes instead of a style-specific CSS file per preset. Corners is
	 * deliberately absent — it is a number, not an enum, and is carried as the
	 * `--ss-corners` custom property by chat_style_vars() instead.
	 *
	 * @since 1.56.0
	 * @param array $settings Saved widget settings.
	 * @return string Leading-space-separated attributes, e.g.
	 *                ` data-ss-header="light" data-ss-avatar="off" …`.
	 */
	public static function chat_style_attrs( array $settings ) {
		$style = self::chat_style( $settings );

		// A logo avatar with no square icon to show falls back to the initial.
		$avatar = $style['chat_avatar'];
		if ( 'logo' === $avatar && '' === self::chat_logo_url() ) {
			$avatar = 'on';
		}

		$attrs = array(
			'data-ss-header'       => $style['chat_header'],
			'data-ss-avatar'       => $avatar,
			'data-ss-visitor'      => $style['chat_visitor'],
			'data-ss-assistant'    => $style['chat_assistant'],
			'data-ss-background'   => $style['chat_background'],
			'data-ss-font'         => $style['chat_font'],
			'data-ss-labels'       => $style['chat_labels'],
			'data-ss-header-color' => $style['chat_header_color'],
			'data-ss-visitor-color' => $style['chat_visitor_color'],
			'data-ss-ai-color'     => $style['chat_assistant_color'],
			// Deep, or an owner's dark background: the stylesheet switches every surface
			// token to light ink on dark, so no white card keeps light text.
			'data-ss-surface'      => self::chat_surface_is_dark( $style ) ? 'dark' : 'light',
		);

		$out = '';
		foreach ( $attrs as $name => $value ) {
			$out .= ' ' . $name . '="' . ( function_exists( 'esc_attr' ) ? esc_attr( $value ) : $value ) . '"';
		}

		return $out;
	}

	/**
	 * The chat window's custom properties: the corner radius, and each of the owner's own
	 * colors with the ink to write on it.
	 *
	 * A `style=""` value rather than `data-` attributes, because these are numbers and
	 * colors, not enums. Ink is decided here (wcag_ink()) rather than in the stylesheet
	 * because these colors are fixed hexes, not the brand the proposal builder swaps.
	 *
	 * @since 1.56.9 (was chat_corners_var(), 1.56.0)
	 * @param array $settings Saved widget settings.
	 * @return string e.g. ` --ss-corners: 20px; --ss-visitor-custom: #1f2a33; --ss-visitor-ink: #ffffff;`.
	 */
	public static function chat_style_vars( array $settings ) {
		$style = self::chat_style( $settings );
		$brand = self::chat_brand();
		$out   = ' --ss-corners: ' . intval( $style['chat_corners'] ) . 'px;'
			. ' --ss-brand: ' . $brand . ';'
			. ' --ss-brand-rgb: ' . self::hex_to_rgb_triplet( $brand ) . ';';

		// A light brand is fine as a fill but not as a line or an icon on the light surface.
		if ( self::is_light_color( $brand ) ) {
			$out .= ' --ss-brand-text: ' . self::shade_hex( $brand, 0.5 ) . ';';
		}

		foreach ( self::CHAT_CUSTOM_COLORS as $color_key => $spec ) {
			if ( 'custom' !== $style[ $spec[0] ] ) {
				continue;
			}
			$hex  = self::text_safe_fill( $style[ $color_key ] );
			$ink  = self::wcag_ink( $hex );
			$out .= ' --ss-' . $spec[1] . '-custom: ' . $hex . ';'
				. ' --ss-' . $spec[1] . '-ink: ' . $ink . ';'
				. ' --ss-' . $spec[1] . '-counter: ' . ( '#000000' === $ink ? '#ffffff' : '#000000' ) . ';'
				// The color as a line or text on the light surface: a light header's rule,
				// an outlined bubble's edge, a plain message's line (#332).
				. ' --ss-' . $spec[1] . '-text: ' . self::text_step( $hex ) . ';';
		}

		$logo = 'logo' === $style['chat_avatar'] ? self::chat_logo_url() : '';
		if ( '' !== $logo ) {
			$out .= ' --ss-logo: url("' . esc_url_raw( $logo ) . '");';
		}

		return $out;
	}

	/**
	 * Whether the panel's background is dark: always for Deep, and for an owner's own
	 * background when white text is what reads on it.
	 *
	 * @since 1.56.9
	 * @param array $style chat_style() output.
	 * @return bool
	 */
	public static function chat_surface_is_dark( array $style ) {
		if ( 'deep' === $style['chat_background'] ) {
			return true;
		}

		return 'custom' === $style['chat_background'] && '#ffffff' === self::wcag_ink( self::text_safe_fill( $style['chat_background_custom'] ) );
	}

	/**
	 * The square icon for a logo avatar (Settings → Brand → Icon), or ''.
	 *
	 * @since 1.56.9
	 * @return string
	 */
	public static function chat_logo_url() {
		static $url = null;

		if ( null === $url ) {
			$id  = ( class_exists( 'SiteStaffr_Brand' ) && function_exists( 'wp_get_attachment_image_url' ) ) ? SiteStaffr_Brand::icon_id() : 0;
			$url = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		}

		return $url;
	}

	/**
	 * The chat window's header title.
	 *
	 * Same field the greeting already reads (business name -> site title), so the
	 * header never introduces a second name for the same business. 'Chat' is the
	 * last resort rather than an empty header, which would leave the panel looking
	 * broken on a brand-new install with nothing configured yet.
	 *
	 * @since 1.56.0
	 * @return string
	 */
	public static function chat_title() {
		$business_name = '';
		$saved         = function_exists( 'get_option' ) ? get_option( 'sitestaffr_settings' ) : array();

		if ( is_array( $saved ) && isset( $saved['business_name'] ) ) {
			$business_name = trim( (string) $saved['business_name'] );
			if ( function_exists( 'sanitize_text_field' ) ) {
				$business_name = sanitize_text_field( $business_name );
			}
		}

		if ( '' !== $business_name ) {
			return $business_name;
		}

		$site_title = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
		if ( '' !== $site_title ) {
			return $site_title;
		}

		return function_exists( '__' ) ? __( 'Chat', 'sitestaffr' ) : 'Chat';
	}

	/**
	 * The brand-color custom properties the chat window reads: the RGB triplet every
	 * preset uses for tints and shadows, plus the Outline-only accent pair.
	 *
	 * `--widget-bg-rgb` is unconditional because every non-Outline preset paints the
	 * accent straight from `--widget-bg-color` / `--widget-icon-color` (already the
	 * owner's own controls) and only needs the RGB form for rgba() tints and shadows.
	 * `--widget-accent` / `--widget-accent-ink` are emitted ONLY when the background
	 * is light (the Outline case, where the background is white and the brand color
	 * has nowhere else to live): this is deliberate, not an oversight, because the
	 * proposal builder (`capture_widget.py`) sets `--widget-bg-color` to the
	 * prospect's brand color and nothing else, so every preset except Outline has to
	 * keep working unmodified from that one variable. $icon is accepted for
	 * signature symmetry with the other per-section emitters in this file
	 * (get_neon_style_vars, get_glow_rgb) — the ink is derived from the accent's own
	 * luminance, not from the icon color, because the icon is text-on-brand for a
	 * DIFFERENT surface (the launcher button) and has no bearing on what reads on the
	 * panel's white background.
	 *
	 * @since 1.56.0
	 * @param string $bg       The section's resolved background color (e.g. fixed_background_color).
	 * @param string $icon     The section's resolved icon/text color. Unused today; see above.
	 * @param array  $settings Saved widget settings, read for `{$prefix}_glow_color` / `{$prefix}_border_color`.
	 * @param string $prefix   'fixed' or 'button'.
	 * @return string Leading-space-separated custom properties, or '' when $bg is empty.
	 */
	public static function accent_style_vars( $bg, $icon, array $settings, $prefix ) {
		if ( '' === (string) $bg ) {
			return '';
		}

		$out = ' --widget-bg-rgb: ' . self::hex_to_rgb_triplet( $bg ) . ';';

		if ( ! self::is_light_color( $bg ) ) {
			return $out;
		}

		// A light brand (a gold, a pale mint) is fine as a fill but illegible as a line or
		// an icon on the panel's near-white surface. Those uses read --widget-accent-text,
		// a darker step of the same hue, so the brand still carries without the contrast
		// failing. Found in the browser: gold icons on a cream badge all but vanished.
		$text = static function ( $color ) {
			return self::is_light_color( $color ) ? ' --widget-accent-text: ' . self::shade_hex( $color, 0.5 ) . ';' : '';
		};

		$glow_key   = $prefix . '_glow_color';
		$border_key = $prefix . '_border_color';

		if ( ! empty( $settings[ $glow_key ] ) ) {
			$accent = $settings[ $glow_key ];
		} elseif ( ! empty( $settings[ $border_key ] ) ) {
			$accent = $settings[ $border_key ];
		} else {
			$accent = $bg;
		}

		// Nothing to add when the accent IS the background — Outline with no glow
		// and no border color configured is just white-on-white otherwise.
		if ( 0 === strcasecmp( (string) $accent, (string) $bg ) ) {
			return $out . $text( $bg );
		}

		$ink = self::is_light_color( $accent ) ? '#1D2327' : '#FFFFFF';

		$out .= ' --widget-accent: ' . $accent . '; --widget-accent-ink: ' . $ink . ';' . $text( $accent );

		return $out;
	}
}
