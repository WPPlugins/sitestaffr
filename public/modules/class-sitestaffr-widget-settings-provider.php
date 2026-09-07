<?php
/**
 * Widget settings provider for SiteStaffr widget modules.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Widget_Settings_Provider {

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
	 * The CSS custom properties the neon skin reads, as a "--k: v; --k: v;" string.
	 *
	 * Everything the skin used to hardcode is resolved here from the owner's own
	 * settings, so the stylesheet carries the design and the settings carry the
	 * palette. Returns '' when neon is off, so nothing is emitted for a widget that
	 * will never read it.
	 *
	 * @since 1.44.0
	 * @param array  $settings         Widget settings.
	 * @param string $prefix           'fixed' or 'button'.
	 * @param string $background_color The section's resolved background color.
	 * @return string
	 */
	public static function get_neon_style_vars( $settings, $prefix, $background_color ) {
		if ( ! self::is_neon_enabled( $settings, $prefix ) ) {
			return '';
		}

		$surface = '' !== (string) $background_color ? $background_color : '#0B1A24';
		$light   = self::is_light_color( $surface );

		$vars = array(
			'--neon-rgb'         => self::get_glow_rgb( $settings, $prefix ),
			'--neon-strength'    => (string) self::get_glow_strength( $settings, $prefix ),
			'--neon-surface'     => $surface,
			'--neon-surface-2'   => self::shade_hex( $surface, 0.10 ),
			'--neon-ink'         => $light ? '#0B1A24' : '#EEF7FA',
			'--neon-ink-muted'   => $light ? '#3D5561' : '#9DB3BD',
			'--neon-hairline'    => $light ? 'rgba(11, 26, 36, 0.16)' : 'rgba(238, 247, 250, 0.14)',
		);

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
}
