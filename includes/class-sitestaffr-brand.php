<?php
/**
 * The business's brand: its colors and its logo, in one place.
 *
 * Every place that shows the brand FOLLOWS this by default and can override it.
 * Following means the value is the brand's; overriding keeps the place's own value.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Brand {

	const OPTION = 'sitestaffr_brand';

	/** Most colors a brand may hold: past five the Blog Agent's image model stops honoring a palette. */
	const MAX_COLORS = 5;

	const DEFAULT_COLOR = '#1fb6cc';

	/** The surface Neon pre-fills, and its hover step. Literals: darken_hex() with a negative amount would overflow a channel. */
	const NEON_SURFACE       = '#0B1A24';
	const NEON_SURFACE_HOVER = '#122432';

	/**
	 * The brand as stored; before maybe_migrate() has stored it, the seed it would store.
	 *
	 * @return array{colors:string[],logo_id:int,icon_id:int,app_header:string}
	 */
	public static function get() {
		$stored = get_option( self::OPTION, null );

		return is_array( $stored ) ? self::sanitize( $stored ) : self::seed();
	}

	/**
	 * The brand an upgraded site starts with: the launcher's color, no logo of its own.
	 * No secondary colors are seeded: launcher and blog swatches can differ, so neither
	 * can be assumed to be "the brand".
	 */
	private static function seed() {
		$widget = get_option( 'sitestaffr_widget_settings', array() );

		return array(
			'colors'  => array( self::section_color( is_array( $widget ) ? $widget : array(), 'fixed' ) ),
			'logo_id'    => 0,
			'icon_id'    => 0,
			'app_header' => '',
		);
	}

	/**
	 * Store the brand once, and record who follows it, the first time the plugin
	 * runs with this class.
	 *
	 * Every "does it follow?" answer is decided HERE, once, against the brand as it is at
	 * upgrade, and written down; decided at read time, the answers drift. After this
	 * runs, only an owner's choice changes them. Hooked to `init` so cron runs see it too.
	 */
	public static function maybe_migrate() {
		if ( is_array( get_option( self::OPTION, null ) ) ) {
			return;
		}

		$brand  = self::seed();
		$widget = get_option( 'sitestaffr_widget_settings', array() );
		$widget = is_array( $widget ) ? $widget : array();

		foreach ( array( 'fixed', 'button' ) as $section ) {
			$widget[ $section . '_brand_follow' ] = self::follows( $widget, $section, $brand['colors'][0] );
		}
		update_option( 'sitestaffr_widget_settings', $widget );

		if ( class_exists( 'SiteStaffr_Blog_Manager' ) ) {
			$blog                        = SiteStaffr_Blog_Manager::get_settings();
			$blog['image_colors_source'] = self::blog_colors_source( $blog, $brand['colors'] );
			SiteStaffr_Blog_Manager::save_settings( $blog );
		}

		update_option( self::OPTION, $brand );
	}

	/** The brand colors, primary first. */
	public static function colors() {
		$brand = self::get();
		return $brand['colors'];
	}

	public static function primary() {
		$colors = self::colors();
		return $colors[0];
	}

	/**
	 * The logo attachment to show: the one chosen here, else the WordPress site
	 * logo, else the site icon. 0 when the site has none.
	 */
	public static function logo_id() {
		foreach ( self::logo_candidates() as $candidate ) {
			if ( $candidate > 0 && wp_attachment_is_image( $candidate ) ) {
				return $candidate;
			}
		}

		return 0;
	}

	/**
	 * The square icon (a logo mark, not a wordmark) for small round spots such as the
	 * chat avatar: the one chosen here, else the WordPress site icon. 0 when neither.
	 * The wide logo is deliberately not a fallback: a wordmark in a 36px circle is a
	 * smudge.
	 */
	public static function icon_id() {
		$brand = self::get();

		foreach ( array( $brand['icon_id'], (int) get_option( 'site_icon' ) ) as $candidate ) {
			if ( $candidate > 0 && wp_attachment_is_image( $candidate ) ) {
				return $candidate;
			}
		}

		return 0;
	}

	/**
	 * Logo sources in order: chosen here, the WordPress site logo, the site icon. The
	 * Blog Agent walks the same list after its own override, with a stricter check
	 * (it cannot resize an SVG).
	 *
	 * @return int[]
	 */
	public static function logo_candidates() {
		$brand = self::get();
		return array( $brand['logo_id'], (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ) );
	}

	/**
	 * Normalize a list of colors: six-digit lowercase hex, de-duplicated, at most
	 * MAX_COLORS. Shared with the Blog Agent's swatches, so a brand and a blog palette
	 * holding the same colors compare equal.
	 *
	 * @param mixed $raw Raw colors.
	 * @return string[]
	 */
	public static function sanitize_colors( $raw ) {
		$colors = array();

		foreach ( is_array( $raw ) ? $raw : array() as $value ) {
			$color = sanitize_hex_color( strtolower( trim( (string) $value ) ) );
			if ( ! $color ) {
				continue;
			}
			// Expand #f60: stored widget colors and darken_hex() are six-digit, so a short primary never compared equal.
			if ( 4 === strlen( $color ) ) {
				$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
			}
			if ( ! in_array( $color, $colors, true ) ) {
				$colors[] = $color;
			}
		}

		return array_slice( $colors, 0, self::MAX_COLORS );
	}

	/**
	 * Normalize a brand: 1–5 colors (never empty), non-negative logo/icon IDs, and the owner's
	 * pick for the SiteStaffr App header ('logo', 'mark', or '' to follow the logo's shape).
	 * Every key kept is named here; anything else is dropped.
	 */
	public static function sanitize( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$colors = self::sanitize_colors( isset( $input['colors'] ) ? $input['colors'] : array() );

		return array(
			'colors'     => $colors ? $colors : array( self::DEFAULT_COLOR ),
			'logo_id'    => isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0,
			'icon_id'    => isset( $input['icon_id'] ) ? absint( $input['icon_id'] ) : 0,
			'app_header' => isset( $input['app_header'] ) && in_array( $input['app_header'], self::APP_HEADER_PICKS, true ) ? $input['app_header'] : '',
		);
	}

	/** The owner's picks for the App header: the logo alone, or the icon and the business name. */
	const APP_HEADER_PICKS = array( 'logo', 'mark' );

	/**
	 * Whether a logo is wide enough to show alone in the App header (header round 1, number 1):
	 * at least twice as wide as it is tall. No stored size (an SVG) counts as wide.
	 *
	 * @param int $width  Pixels.
	 * @param int $height Pixels.
	 * @return bool
	 */
	public static function is_wide( $width, $height ) {
		$width  = (int) $width;
		$height = (int) $height;
		if ( $width <= 1 || $height <= 1 ) {
			return true;
		}
		return $width / $height >= 2;
	}

	/**
	 * The logo the App header may show: the one chosen here, else the WordPress site logo. Not the
	 * site icon, which is the header's icon. Its URL and size, or null when there is none.
	 *
	 * @return array{id:int,url:string,width:int,height:int}|null
	 */
	public static function app_logo() {
		$brand = self::get();
		foreach ( array( (int) $brand['logo_id'], (int) get_theme_mod( 'custom_logo' ) ) as $candidate ) {
			if ( $candidate > 0 && wp_attachment_is_image( $candidate ) ) {
				$src = wp_get_attachment_image_src( $candidate, 'medium' );
				if ( is_array( $src ) && ! empty( $src[0] ) ) {
					return array(
						'id'     => $candidate,
						'url'    => (string) $src[0],
						'width'  => (int) $src[1],
						'height' => (int) $src[2],
					);
				}
			}
		}
		return null;
	}

	/**
	 * What the App header shows by the logo's shape (number 5's preset): 'logo' for a wide logo,
	 * 'mark' for any other, '' with no logo (nothing to pick).
	 */
	public static function app_header_preset() {
		$logo = self::app_logo();
		if ( null === $logo ) {
			return '';
		}
		return self::is_wide( $logo['width'], $logo['height'] ) ? 'logo' : 'mark';
	}

	/** What the App header shows: the owner's pick, else the preset. '' with no logo. */
	public static function app_header_choice() {
		$preset = self::app_header_preset();
		if ( '' === $preset ) {
			return '';
		}
		$brand = self::get();
		return '' !== $brand['app_header'] ? $brand['app_header'] : $preset;
	}

	/**
	 * Store the brand, and carry a new primary color to every section that follows it.
	 *
	 * A repaint moves only what shows the brand (see rebrand_fields()); the preset's
	 * literal pre-fills and any color the owner picked are left as they are.
	 *
	 * @param array $input Raw brand.
	 * @return array{brand:array,updated:string[]} The stored brand and the sections repainted.
	 */
	public static function save( $input ) {
		$old_primary = self::primary();
		$brand       = self::sanitize( $input );
		$updated     = array();

		$widget = get_option( 'sitestaffr_widget_settings', array() );
		$widget = is_array( $widget ) ? $widget : array();

		foreach ( array( 'fixed', 'button' ) as $section ) {
			// Recorded either way, so the answer cannot change later.
			$follows                              = self::follows( $widget, $section, $old_primary );
			$widget[ $section . '_brand_follow' ] = $follows;

			if ( $follows && $brand['colors'][0] !== $old_primary ) {
				$preset = isset( $widget[ $section . '_preset' ] ) ? (string) $widget[ $section . '_preset' ] : '';
				$widget = array_merge( $widget, self::rebrand_fields( $widget, $section, $preset, $old_primary, $brand['colors'][0] ) );
				$updated[] = $section;
			}
		}

		update_option( 'sitestaffr_widget_settings', $widget );
		update_option( self::OPTION, $brand );

		return array(
			'brand'   => $brand,
			'updated' => $updated,
		);
	}

	/**
	 * The brand color a widget section is showing: the GLOW under Neon and Outline
	 * (their background is a dark surface or white), the background otherwise.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $section  'fixed' or 'button'.
	 * @return string Lowercase hex.
	 */
	public static function section_color( $settings, $section ) {
		$preset = isset( $settings[ $section . '_preset' ] ) ? (string) $settings[ $section . '_preset' ] : '';
		$keys   = in_array( $preset, array( 'neon', 'outline' ), true )
			? array( $section . '_glow_color', $section . '_background_color' )
			: array( $section . '_background_color' );

		foreach ( $keys as $key ) {
			$color = isset( $settings[ $key ] ) ? sanitize_hex_color( strtolower( (string) $settings[ $key ] ) ) : '';
			if ( $color ) {
				return $color;
			}
		}

		return self::DEFAULT_COLOR;
	}

	/**
	 * Whether a widget section follows the brand. An explicit choice wins. Unset, the
	 * launcher follows (the brand was seeded from it) and the button follows only if it
	 * already shows the brand primary, so an upgrade repaints nothing.
	 *
	 * @param array       $settings Widget settings.
	 * @param string      $section  'fixed' or 'button'.
	 * @param string|null $primary  Brand primary to compare against; the stored one when null.
	 * @return bool
	 */
	public static function follows( $settings, $section, $primary = null ) {
		$key = $section . '_brand_follow';

		if ( isset( $settings[ $key ] ) ) {
			return rest_sanitize_boolean( $settings[ $key ] );
		}

		if ( 'fixed' === $section ) {
			return true;
		}

		return self::section_color( $settings, $section ) === ( null === $primary ? self::primary() : $primary );
	}

	/**
	 * Which color field takes which color, per section and preset kind.
	 *
	 * The ONE copy of this table. The Widget & Button page receives it as
	 * `sitestaffr_admin_data.brand_color_fields` and applyBrandColor() fills it in the
	 * browser; a Brand save fills it here. Values are tokens (`brand`, `hover` 15%
	 * darker, `deep` 30% darker) or literal colors.
	 *
	 * EVERY kind writes EVERY field for its section; otherwise switching kinds leaves the
	 * old kind's color behind and the icon can vanish on hover. Add a new color field to
	 * all three of a section's kinds.
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function color_field_templates() {
		// Neon's dark surface is a pre-fill the owner can change; the brand goes in the glow.
		$surface_deep = self::darken_hex( self::NEON_SURFACE, 0.3 );

		return array(
			'fixed'  => array(
				'neon'    => array(
					'fixed_background_color'       => self::NEON_SURFACE,
					'fixed_hover_background_color' => self::NEON_SURFACE_HOVER,
					'fixed_icon_color'             => 'brand',
					'fixed_hover_icon_color'       => '#ffffff',
					'fixed_border_color'           => 'brand',
					'fixed_glow_color'             => 'brand',
				),
				'outline' => array(
					'fixed_background_color'       => '#ffffff',
					'fixed_hover_background_color' => '#f2f2f2',
					'fixed_icon_color'             => 'brand',
					'fixed_hover_icon_color'       => 'hover',
					'fixed_border_color'           => 'brand',
					'fixed_glow_color'             => 'brand',
				),
				'plain'   => array(
					'fixed_background_color'       => 'brand',
					'fixed_hover_background_color' => 'hover',
					'fixed_icon_color'             => '#ffffff',
					'fixed_hover_icon_color'       => '#ffffff',
					'fixed_border_color'           => 'brand',
					'fixed_glow_color'             => 'brand',
				),
			),
			'button' => array(
				'neon'    => array(
					'button_background_color' => self::NEON_SURFACE,
					'button_hover_background' => self::NEON_SURFACE_HOVER,
					'button_text_color'       => 'brand',
					'button_icon_color'       => 'brand',
					'button_hover_icon_color' => '#ffffff',
					'button_border_color'     => 'brand',
					'button_gradient_end'     => $surface_deep,
					'button_glow_color'       => 'brand',
				),
				'outline' => array(
					'button_background_color' => '#ffffff',
					'button_hover_background' => '#f2f2f2',
					'button_text_color'       => 'brand',
					'button_icon_color'       => 'brand',
					'button_hover_icon_color' => 'hover',
					'button_border_color'     => 'brand',
					'button_gradient_end'     => 'deep',
					'button_glow_color'       => 'brand',
				),
				'plain'   => array(
					'button_background_color' => 'brand',
					'button_hover_background' => 'hover',
					'button_text_color'       => '#ffffff',
					'button_icon_color'       => '#ffffff',
					'button_hover_icon_color' => '#ffffff',
					'button_border_color'     => 'brand',
					'button_gradient_end'     => 'deep',
					'button_glow_color'       => 'brand',
				),
			),
		);
	}

	/**
	 * color_field_templates() filled in for one section and preset, exactly as
	 * applyBrandColor() fills it.
	 *
	 * @param string $section     'fixed' or 'button'.
	 * @param string $preset      The section's preset key.
	 * @param string $color       Hex brand color.
	 * @param bool   $brand_only  Only the fields that come from the brand, not the preset's literals.
	 * @return array<string,string>
	 */
	public static function widget_color_fields( $section, $preset, $color, $brand_only = false ) {
		$kind      = in_array( $preset, array( 'neon', 'outline' ), true ) ? $preset : 'plain';
		$templates = self::color_field_templates();
		$tokens    = array(
			'brand' => $color,
			'hover' => self::darken_hex( $color, 0.15 ),
			'deep'  => self::darken_hex( $color, 0.3 ),
		);

		$fields = array();
		foreach ( $templates[ $section ][ $kind ] as $field => $value ) {
			if ( isset( $tokens[ $value ] ) ) {
				$fields[ $field ] = $tokens[ $value ];
			} elseif ( ! $brand_only ) {
				$fields[ $field ] = $value;
			}
		}

		return $fields;
	}

	/**
	 * The color fields a brand change rewrites for a section that follows the brand.
	 *
	 * A field holding the OLD brand, or one of its darker steps, takes the same step of
	 * the new one. A field never set takes what the brand writes for the section's
	 * preset. Anything else is the owner's and is kept.
	 *
	 * Not the preset's table alone: a preset no longer recolors, so after a preset switch
	 * the section still shows the old colors, and applying the new preset's table would
	 * repaint into a look the owner never saw.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $section  'fixed' or 'button'.
	 * @param string $preset   The section's preset key.
	 * @param string $old      Previous brand primary.
	 * @param string $new      New brand primary.
	 * @return array<string,string>
	 */
	public static function rebrand_fields( $settings, $section, $preset, $old, $new ) {
		$step = static function ( $color ) {
			return array(
				'brand' => strtolower( $color ),
				'hover' => self::darken_hex( strtolower( $color ), 0.15 ),
				'deep'  => self::darken_hex( strtolower( $color ), 0.3 ),
			);
		};
		$from     = $step( $old );
		$to       = $step( $new );
		$defaults = self::widget_color_fields( $section, $preset, $new, true );

		$fields = array();
		foreach ( self::color_field_templates()[ $section ] as $kind ) {
			$fields += $kind;
		}

		$out = array();
		foreach ( array_keys( $fields ) as $field ) {
			$current = isset( $settings[ $field ] ) ? strtolower( trim( (string) $settings[ $field ] ) ) : '';

			if ( '' === $current ) {
				if ( isset( $defaults[ $field ] ) ) {
					$out[ $field ] = $defaults[ $field ];
				}
				continue;
			}

			$token = array_search( $current, $from, true );
			if ( false !== $token ) {
				$out[ $field ] = $to[ $token ];
			}
		}

		return $out;
	}

	/**
	 * Where the Blog Agent's image palette comes from: 'brand' or 'custom'.
	 *
	 * Recorded by maybe_migrate(), then only the owner changes it. Unset (before the
	 * migration), swatches equal to the brand follow it; others are kept.
	 *
	 * @param array         $blog_settings Blog Agent settings.
	 * @param string[]|null $brand_colors  Brand to compare against; the stored one when null.
	 * @return string
	 */
	public static function blog_colors_source( $blog_settings, $brand_colors = null ) {
		if ( isset( $blog_settings['image_colors_source'] ) && in_array( $blog_settings['image_colors_source'], array( 'brand', 'custom' ), true ) ) {
			return $blog_settings['image_colors_source'];
		}

		if ( ! isset( $blog_settings['image_brand_colors'] ) || ! is_array( $blog_settings['image_brand_colors'] ) ) {
			return 'brand';
		}

		return self::sanitize_colors( $blog_settings['image_brand_colors'] ) === ( null === $brand_colors ? self::colors() : $brand_colors )
			? 'brand'
			: 'custom';
	}

	/**
	 * Darken a hex color by scaling each channel by (1 - amount).
	 *
	 * Same arithmetic as darkenHex() in admin-widget-settings.js, rounding included, so
	 * the page and a Brand save fill the template identically. Not a general shading
	 * helper: for "a step away from this color" use
	 * SiteStaffr_Widget_Settings_Provider::shade_hex().
	 *
	 * @param string $hex    Six-digit hex, with or without '#'.
	 * @param float  $amount 0–1.
	 * @return string Lowercase hex, or the input unchanged if it is not a six-digit hex.
	 */
	public static function darken_hex( $hex, $amount ) {
		if ( ! preg_match( '/^#?([0-9a-f]{6})$/i', trim( (string) $hex ), $m ) ) {
			return $hex;
		}

		$num = hexdec( $m[1] );
		$out = '#';
		foreach ( array( 16, 8, 0 ) as $shift ) {
			// Matches JS Math.round(): channels are never negative, so .5 rounds the same way.
			$out .= sprintf( '%02x', (int) round( ( ( $num >> $shift ) & 255 ) * ( 1 - $amount ) ) );
		}

		return $out;
	}
}
