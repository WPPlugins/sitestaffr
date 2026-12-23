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
	 * section, so `chat_*` is not `fixed_*` or `button_*`.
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
	 * Presets are pre-fills, not modes: picking one writes these values into the saved
	 * settings and then stops mattering; the preset name survives only as UI state (see
	 * CHAT_PRESET_NAMES). Signature is the read-time fallback for a missing key because
	 * it is the widget's original look, so sites saved before this feature render as
	 * they always have. New installs are seeded with Refined instead (activator).
	 *
	 * @since 1.56.0
	 * @var array<string,array<string,mixed>>
	 */
	const CHAT_PRESETS = array(
		// Tint of the brand: a plain AI message shows its color as the line beside it
		// (#332), and Refined's line has always been the brand.
		'refined'   => array( 'chat_header' => 'light', 'chat_avatar' => 'off', 'chat_visitor' => 'outlined', 'chat_assistant' => 'plain', 'chat_background' => 'tint', 'chat_corners' => 0, 'chat_font' => 'site', 'chat_labels' => 'caps', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'brand' ),
		'signature' => array( 'chat_header' => 'brand', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'gray', 'chat_corners' => 20, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		'wash'      => array( 'chat_header' => 'brand', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'wash', 'chat_corners' => 20, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		'airy'      => array( 'chat_header' => 'light', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'soft', 'chat_background' => 'white', 'chat_corners' => 24, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
		'bold'      => array( 'chat_header' => 'hero', 'chat_avatar' => 'on', 'chat_visitor' => 'filled', 'chat_assistant' => 'card', 'chat_background' => 'gray', 'chat_corners' => 22, 'chat_font' => 'standard', 'chat_labels' => 'regular', 'chat_header_color' => 'brand', 'chat_visitor_color' => 'brand', 'chat_assistant_color' => 'neutral' ),
	);

	/**
	 * Valid values for the `chat_preset` UI-state field: the preset the owner started from.
	 *
	 * `custom` was a sixth value until 1.58.0; stored sites may still hold it. What the
	 * owner changed is now `chat_overrides`; see chat_preset_state().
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
		// Cast: the chat/accent helpers type-hint array and would fatal on a corrupt option.
		return (array) get_option( 'sitestaffr_widget_settings', array() );
	}

	/**
	 * Is the neon skin turned on for one of the two widget types?
	 *
	 * Neon is a style preset, not a separate switch. Every other preset is a pure
	 * pre-fill, but neon also restyles the chat panel and the landing card, which no
	 * advanced field reaches, so the preset name has to survive to render time. Editing
	 * an advanced field does not clear it.
	 *
	 * The legacy `*_neon_style` boolean is still honored on read so a site that had it
	 * on does not lose its skin on upgrade.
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
	 * Unset follows Neon, so a site saved before the switch existed looks the same.
	 * Site-wide settings store a bool, a named button's style stores 'on'/'off'.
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
	 * Neon draws its own glow in its own stylesheet; this one is drawn by the base one.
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
	 * Falls back to the brand cyan, not the background color: on a dark background a
	 * glow of the same color is invisible.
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
	 * Unitless so one control drives four blur and spread values. 60 reproduces the
	 * original fixed glow.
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
	 * Icon glow strength, 0-100, separate from the outline glow. 0 turns the icon glow off.
	 *
	 * Unset, it follows the outline glow, so an upgrade changes nothing.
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
	 * The direction is chosen from the input's own luminance: lightening an
	 * already-light surface produces two indistinguishable whites.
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
	 * Uses the sRGB relative-luminance coefficients, not a plain average: an average
	 * calls a saturated green dark and puts white text on it.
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
	 * Returns '' when neither Neon nor the glow is on. Neon with the glow switched off
	 * keeps its surface and ink and draws at strength 0.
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
			$ink     = self::neon_ink( $surface );
			$light   = '#0B1A24' === $ink || '#000000' === $ink;

			$vars['--neon-surface']   = $surface;
			$vars['--neon-surface-2'] = self::shade_hex( $surface, 0.10 );
			$vars['--neon-ink']       = $ink;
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
	 * Ink for text on the Neon surface: the tooltip, and the icon when none is set (#334).
	 *
	 * Light or dark is the WCAG crossover wcag_ink() uses, not is_light_color(): that one
	 * called a bright orange-red (#e84900) dark and put near-white on it at 3.6:1. The
	 * skin's own tinted tones are kept wherever they clear 4.5:1; near the crossover only
	 * pure black or white does, so those are the fallback.
	 *
	 * @since 1.59.5
	 * @param string $surface Hex color.
	 * @return string '#0B1A24', '#000000', '#EEF7FA' or '#FFFFFF'.
	 */
	public static function neon_ink( $surface ) {
		if ( self::luminance( $surface ) > 0.179 ) {
			return self::contrast_ratio( $surface, '#0B1A24' ) >= 4.5 ? '#0B1A24' : '#000000';
		}

		return self::contrast_ratio( $surface, '#EEF7FA' ) >= 4.5 ? '#EEF7FA' : '#FFFFFF';
	}

	/**
	 * WCAG contrast ratio on the exact sRGB curve. luminance() is the stylesheet's gamma
	 * 2.2 copy, which is good enough to pick a side but reads #0B1A24 on #e84900 as 4.8:1
	 * when it is 4.5:1, so a pass/fail test needs this one.
	 *
	 * @since 1.59.5
	 * @param string $a Hex color.
	 * @param string $b Hex color.
	 * @return float
	 */
	private static function contrast_ratio( $a, $b ) {
		$lum = static function ( $hex ) {
			$c = array_map(
				static function ( $v ) {
					$v /= 255;
					return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
				},
				array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) )
			);
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};

		$x = $lum( $a );
		$y = $lum( $b );

		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/**
	 * Convert a hex color to the "r, g, b" triplet the neon skin composes into rgba().
	 *
	 * An empty or malformed return would make each `rgba(var(--widget-bg-rgb), …)` an
	 * invalid declaration that the browser silently drops (no glow, no error), so an
	 * unparseable input falls back to the brand cyan rather than returning nothing.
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
	 * Walks CHAT_KEYS with isset() rather than filling in every key, so the result can
	 * be merged straight over a stored option without writing a `chat_*` key nobody
	 * posted (the same hazard `sanitize_widget_settings()` guards against per-prefix).
	 * An out-of-range enum falls back to the Signature value, the read-time default in
	 * chat_style(), so a rejected value and a missing value look the same.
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

		// UI state only; it never drives rendering. An unrecognized value (a legacy
		// 'custom') is not stored, and chat_preset_state() derives the nearest preset.
		if ( isset( $input['chat_preset'] ) && in_array( sanitize_key( $input['chat_preset'] ), self::CHAT_PRESET_NAMES, true ) ) {
			$sanitized['chat_preset'] = sanitize_key( $input['chat_preset'] );
		}

		// A comma-separated scalar on purpose: the section save posts flat fields.
		if ( isset( $input['chat_overrides'] ) ) {
			$allowed                     = array_merge( self::CHAT_KEYS, array_keys( self::CHAT_CUSTOM_COLORS ) );
			$keys                        = array_map( 'trim', explode( ',', (string) $input['chat_overrides'] ) );
			$sanitized['chat_overrides'] = implode( ',', array_values( array_unique( array_intersect( $keys, $allowed ) ) ) );
		}

		return $sanitized;
	}

	/**
	 * Which preset the owner started from, and which controls they have changed since
	 * (#332).
	 *
	 * Without stored overrides (sites saved before 1.58.0) they are derived: the keys
	 * whose values differ from the preset, where the preset is the stored one or, for a
	 * legacy `custom`, the one with the fewest differences. Nothing is written here.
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
	 * The chat window's brand: Settings → Brand's primary color.
	 *
	 * Never the launcher's colors: under Neon the launcher's background is dark and its
	 * glow can be anything.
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
	public static function luminance( $hex ) {
		$rgb = array_map( 'intval', explode( ', ', self::hex_to_rgb_triplet( $hex ) ) );

		return 0.2126 * pow( $rgb[0] / 255, 2.2 ) + 0.7152 * pow( $rgb[1] / 255, 2.2 ) + 0.0722 * pow( $rgb[2] / 255, 2.2 );
	}

	/**
	 * The chat window's style, as `data-ss-*` attribute => value pairs.
	 *
	 * Both widget roots and the admin preview print these, escaping at output. Corners
	 * is deliberately absent: it is a number, carried as `--ss-corners` by chat_style_vars().
	 *
	 * @since 1.59.5 (split from chat_style_attrs(), 1.56.0)
	 * @param array $settings Saved widget settings.
	 * @return array<string,string> e.g. `array( 'data-ss-header' => 'light', … )`.
	 */
	public static function chat_style_attr_map( array $settings ) {
		$style = self::chat_style( $settings );

		$avatar = $style['chat_avatar'];
		if ( 'logo' === $avatar && '' === self::chat_logo_url() ) {
			$avatar = 'on';
		}

		return array(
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
	}

	/**
	 * chat_style_attr_map() as one escaped attribute string, for tests and callers that
	 * need a string. Templates print the map instead, escaping at output.
	 *
	 * @since 1.56.0
	 * @param array $settings Saved widget settings.
	 * @return string Leading-space-separated attributes, e.g.
	 *                ` data-ss-header="light" data-ss-avatar="off" …`.
	 */
	public static function chat_style_attrs( array $settings ) {
		$out = '';
		foreach ( self::chat_style_attr_map( $settings ) as $name => $value ) {
			$out .= ' ' . $name . '="' . ( function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ) ) . '"';
		}

		return $out;
	}

	/**
	 * The brand as custom properties: the color, its RGB triplet and, for a light brand, a
	 * darker step that reads as a line or an icon on the light surface. Shared by the 1.56
	 * chat window and the #395 panel so the two cannot drift.
	 *
	 * @since 1.60.0
	 * @param string $brand Hex color.
	 * @return string e.g. ` --ss-brand: #1fb6cc; --ss-brand-rgb: 31, 182, 204;`.
	 */
	public static function brand_vars( $brand ) {
		$out = ' --ss-brand: ' . $brand . ';'
			. ' --ss-brand-rgb: ' . self::hex_to_rgb_triplet( $brand ) . ';';

		// A light brand is fine as a fill but not as a line or an icon on the light surface.
		if ( self::is_light_color( $brand ) ) {
			$out .= ' --ss-brand-text: ' . self::shade_hex( $brand, 0.5 ) . ';';
		}

		return $out;
	}

	/**
	 * The chat window's custom properties: the corner radius, and each of the owner's own
	 * colors with the ink to write on it.
	 *
	 * Ink is decided here (wcag_ink()) rather than in the stylesheet because these are
	 * fixed hexes, not the brand the proposal builder swaps.
	 *
	 * @since 1.56.9 (was chat_corners_var(), 1.56.0)
	 * @param array $settings Saved widget settings.
	 * @return string e.g. ` --ss-corners: 20px; --ss-visitor-custom: #1f2a33; --ss-visitor-ink: #ffffff;`.
	 */
	public static function chat_style_vars( array $settings ) {
		$style = self::chat_style( $settings );
		$brand = self::chat_brand();
		$out   = ' --ss-corners: ' . intval( $style['chat_corners'] ) . 'px;' . self::brand_vars( $brand );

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
	 * Same field the greeting reads (business name, then site title), so the header
	 * never introduces a second name. 'Chat' is the last resort, not an empty header.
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
	 * `--widget-bg-rgb` is unconditional: every non-Outline preset paints the accent
	 * from `--widget-bg-color` / `--widget-icon-color` and only needs the RGB form for
	 * rgba() tints and shadows. `--widget-accent` / `--widget-accent-ink` are emitted
	 * ONLY when the background is light (the Outline case), deliberately: the proposal
	 * builder (`capture_widget.py`) sets `--widget-bg-color` to the prospect's brand
	 * color and nothing else, so every other preset must keep working from that one
	 * variable. $icon is accepted for signature symmetry with the other per-section
	 * emitters; the ink comes from the accent's own luminance, because the icon color
	 * belongs to the launcher button, a different surface.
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

		// A light brand is fine as a fill but illegible as a line or icon on the panel's
		// near-white surface; those uses read --widget-accent-text, a darker step of the hue.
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

		// Accent equal to the background would be white-on-white.
		if ( 0 === strcasecmp( (string) $accent, (string) $bg ) ) {
			return $out . $text( $bg );
		}

		// Defense in depth: the save paths sanitize these, but this lands in a style
		// attribute, so a value that is not a hex color never reaches it.
		$accent = function_exists( 'sanitize_hex_color' ) ? sanitize_hex_color( $accent ) : $accent;
		if ( empty( $accent ) ) {
			return $out . $text( $bg );
		}

		// The fallback for browsers without relative colors, so it follows the stylesheet's WCAG rule (#408):
		// is_light_color() called #e84900 and mid grays dark and put white on them at about 3.9:1.
		$ink = self::wcag_ink( $accent );

		$out .= ' --widget-accent: ' . $accent . '; --widget-accent-ink: ' . $ink . ';' . $text( $accent );

		return $out;
	}
}
