<?php
/**
 * Match my site: the color, font and corners the owner's own theme already uses (#395).
 *
 * Block themes are read from theme.json (wp_get_global_settings() / wp_get_global_styles()),
 * which is cheap and exact, so it is done live and nothing is stored. Classic and
 * page-builder themes have no theme.json: the owner's browser samples the real home page from
 * the admin (admin/js/admin-site-style-sampler.js) and the result is stored in
 * `sitestaffr_site_style`, but is used only once the owner confirms it.
 *
 * The color is read from where a theme declares its brand (the button element, then the
 * palette's primary / accent / brand), never from the page background or text color. That is
 * the fix for the black and salmon brand-color bugs: they came from reading the wrong place.
 * A color that is nearly black or nearly white is never a brand; when nothing qualifies the
 * color is '' and the caller keeps Settings -> Brand.
 *
 * Nothing here runs on a visitor's page load except effective(), which is one option read on
 * a classic theme and one cached theme.json read on a block theme. Sampling is never done
 * on a page load.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.60.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'SiteStaffr_Widget_Settings_Provider' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-settings-provider.php';
}

class SiteStaffr_Site_Style {

	const OPTION = 'sitestaffr_site_style';

	/** WCAG relative luminance (gamma 2.2, as the stylesheet computes it). Outside this range a color is text or a page base, not a brand. */
	const LUMINANCE_MIN = 0.03;
	const LUMINANCE_MAX = 0.85;

	/** Largest corner radius kept, in px: past this the shape is a pill whatever the number. */
	const MAX_RADIUS = 48;

	const MAX_FONT = 200;

	/**
	 * Read a block theme's brand color, font and button corners. Pure: callers pass
	 * wp_get_global_settings() and wp_get_global_styles(), so fixtures can stand in for a theme.
	 *
	 * @param array $settings theme.json `settings` as wp_get_global_settings() returns it.
	 * @param array $styles   theme.json `styles` as wp_get_global_styles() returns it.
	 * @return array{color:string,font:string,text_font:string,radius:int|null}
	 */
	public static function from_block_theme( array $settings, array $styles ) {
		$palette = self::slug_map( self::path( $settings, array( 'color', 'palette' ) ), self::palette_origins( $settings ) );
		$fonts   = self::slug_map( self::path( $settings, array( 'typography', 'fontFamilies' ) ), array( 'default', 'theme', 'custom' ) );

		return array(
			'color'  => self::pick_color( $styles, $palette ),
			'font'      => self::pick_font( $styles, $fonts ),
			'text_font' => self::font_value( self::path( $styles, array( 'typography', 'fontFamily' ) ), $fonts ),
			'radius'    => self::pick_radius( $styles ),
		);
	}

	/**
	 * What the active theme says today, plus the Site Identity logo. Block themes are read
	 * live; a classic theme gives no color, font or radius here (they come from sampling).
	 *
	 * @return array{color:string,logo_id:int,font:string,radius:int|null,source:string} source is 'block' or 'none'.
	 */
	public static function read() {
		$out = array(
			'color'     => '',
			'logo_id'   => self::logo_id(),
			'font'      => '',
			'text_font' => '',
			'radius'    => null,
			'source'    => 'none',
		);

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$settings = wp_get_global_settings();
			$styles   = wp_get_global_styles();
			$out      = array_merge(
				$out,
				self::from_block_theme( is_array( $settings ) ? $settings : array(), is_array( $styles ) ? $styles : array() ),
				array( 'source' => 'block' )
			);
		}

		return $out;
	}

	/** The sample waiting for the owner's "Looks right". Kept apart from the confirmed style so a re-read never unseats it. */
	const PENDING_OPTION = 'sitestaffr_site_style_pending';

	/** @var array|null effective() for this request. */
	private static $effective = null;

	/**
	 * Forget this request's cached reading. Called after every write; tests call it when they swap the theme.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$effective = null;
	}

	/**
	 * The style the owner confirmed, as stored. Empty values and `confirmed` 0 when nothing is stored.
	 *
	 * @return array{color:string,font:string,radius:int|null,source:string,confirmed:int,theme:string}
	 */
	public static function stored() {
		$raw = get_option( self::OPTION, array() );

		return self::sanitize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * A sample the owner has not confirmed yet. Empty when there is none.
	 *
	 * @return array{color:string,font:string,radius:int|null,source:string,confirmed:int,theme:string}
	 */
	public static function pending() {
		$raw = get_option( self::PENDING_OPTION, array() );

		return self::sanitize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Is there an unconfirmed sample for the active theme that has something in it?
	 *
	 * @return bool
	 */
	public static function has_pending() {
		$pending = self::pending();

		return ! self::is_empty( $pending ) && self::theme() === $pending['theme'];
	}

	/**
	 * Drop the unconfirmed sample (the owner cancelled). The confirmed style is untouched.
	 *
	 * @return void
	 */
	public static function discard_pending() {
		delete_option( self::PENDING_OPTION );
		self::flush();
	}

	/**
	 * Does a style hold nothing usable (no color, no font, no radius)? A body text font alone does
	 * not count: every page has one, and confirming it would replace the owner's confirmed style.
	 *
	 * @param array $style A sanitized style.
	 * @return bool
	 */
	public static function is_empty( array $style ) {
		return ( ! isset( $style['color'] ) || '' === $style['color'] )
			&& ( ! isset( $style['font'] ) || '' === $style['font'] )
			&& ( ! isset( $style['radius'] ) || null === $style['radius'] );
	}

	/**
	 * Store a sampled style, or the owner's confirmation of one. The browser sends only a color,
	 * a font, a radius, where it came from and whether the owner confirmed it; everything else is
	 * decided here. The theme that was active is recorded by the server, so a sample taken on one
	 * theme is never applied to another.
	 *
	 * An unconfirmed sample waits in PENDING_OPTION and changes nothing a visitor sees; a
	 * confirmed one replaces the stored style and clears the pending one. A style with nothing
	 * usable left after sanitizing is returned but never stored, so it can neither be offered
	 * for confirmation nor wipe a confirmed style.
	 *
	 * @param array $raw Untrusted input.
	 * @return array The sanitized style (stored unless empty).
	 */
	public static function save( array $raw ) {
		$style = self::sanitize( $raw );

		$style['source'] = '' === $style['source'] ? 'sampled' : $style['source'];
		$style['theme']  = self::theme();

		// A block theme's reading is live (read()): a stored copy would outrank the theme and freeze it.
		// Only an owner's pick or a home page sample (source 'sampled') is ever kept.
		if ( ! self::is_empty( $style ) && 'block' !== $style['source'] ) {
			if ( 1 === $style['confirmed'] ) {
				update_option( self::OPTION, $style, false );
				delete_option( self::PENDING_OPTION );
			} else {
				update_option( self::PENDING_OPTION, $style, false );
			}
		}
		self::flush();

		return $style;
	}

	/**
	 * The style "From my site" and "Like my site" use: what the owner confirmed for this theme,
	 * else a block theme's live reading, else nothing (callers keep Settings -> Brand and
	 * their own radius and font). An unconfirmed sample is never used: it may have read a
	 * maintenance page or a popup. Computed once per request.
	 *
	 * `font` is the heading font when the theme names one (the chat's "Like my site" font since #395);
	 * `text_font` is the body text font (#820), offered beside it in the font list.
	 *
	 * @return array{color:string,font:string,text_font:string,radius:int|null,source:string}
	 */
	public static function effective() {
		if ( null !== self::$effective ) {
			return self::$effective;
		}

		$stored = self::stored();
		$use    = ( 1 === $stored['confirmed'] && self::theme() === $stored['theme'] ) ? $stored : self::read();

		self::$effective = array(
			'color'     => $use['color'],
			'font'      => $use['font'],
			'text_font' => isset( $use['text_font'] ) ? $use['text_font'] : '',
			'radius'    => $use['radius'],
			'source'    => $use['source'],
		);

		return self::$effective;
	}

	/**
	 * Is this request the owner's browser sampling the home page? The page then renders without
	 * our own widget, so the chat's buttons cannot be mistaken for the site's.
	 *
	 * @return bool
	 */
	public static function is_sampling_request() {
		return ! is_admin() && isset( $_GET['sitestaffr_sample'] ) && '1' === (string) $_GET['sitestaffr_sample']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only render switch, no state change.
	}

	/**
	 * Allow-list a style: a brand-like hex color, a safe font stack, a radius of 0 to 48, a
	 * known source and a 0/1 flag. Anything else is dropped to "unknown".
	 *
	 * @param array $raw Untrusted input.
	 * @return array{color:string,font:string,text_font:string,radius:int|null,source:string,confirmed:int,theme:string}
	 */
	private static function sanitize( array $raw ) {
		$color = isset( $raw['color'] ) && is_string( $raw['color'] ) && 1 === preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $raw['color'] ) )
			? self::literal_color( $raw['color'] )
			: '';

		return array(
			'color'     => '' !== $color && self::is_brand_like( $color ) ? $color : '',
			'font'      => isset( $raw['font'] ) && is_string( $raw['font'] ) ? self::sanitize_font( $raw['font'] ) : '',
			'text_font' => isset( $raw['text_font'] ) && is_string( $raw['text_font'] ) ? self::sanitize_font( $raw['text_font'] ) : '',
			'radius'    => isset( $raw['radius'] ) ? self::parse_radius( $raw['radius'] ) : null,
			'source'    => isset( $raw['source'] ) && in_array( $raw['source'], array( 'block', 'sampled' ), true ) ? $raw['source'] : '',
			'confirmed' => isset( $raw['confirmed'] ) && ( 1 === $raw['confirmed'] || '1' === $raw['confirmed'] || true === $raw['confirmed'] ) ? 1 : 0,
			'theme'     => isset( $raw['theme'] ) && is_string( $raw['theme'] ) ? self::normalize_theme( $raw['theme'] ) : '',
		);
	}

	/** Theme slugs keep their case in WordPress (Divi). Stored and compared through this one function. */
	private static function normalize_theme( $slug ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $slug );
	}

	/** The active theme, in the form stored() holds. */
	public static function theme() {
		return function_exists( 'get_stylesheet' ) ? self::normalize_theme( get_stylesheet() ) : '';
	}

	/**
	 * The Site Identity logo (Brand's own logo first, then the WordPress site logo, then the
	 * site icon): the first candidate that is an image.
	 *
	 * @return int Attachment ID, 0 when the site has none.
	 */
	private static function logo_id() {
		if ( ! class_exists( 'SiteStaffr_Brand' ) ) {
			return 0;
		}

		foreach ( SiteStaffr_Brand::logo_candidates() as $candidate ) {
			$candidate = (int) $candidate;
			if ( $candidate > 0 && ( ! function_exists( 'wp_attachment_is_image' ) || wp_attachment_is_image( $candidate ) ) ) {
				return $candidate;
			}
		}

		return 0;
	}

	/* ----------------------------------------- the home page, read by the server */

	/** Selectors that name a theme's call-to-action button, in the rules a stylesheet writes. */
	const BUTTON_RULE = '/(wp-block-button__link|elementor-button|et_pb_button|fl-button|a\.button|\.button\b|\.btn\b)/i';

	/**
	 * Do two URLs share an origin (scheme, host and port)? A browser can read a sampled frame
	 * only when they do: http vs https, www vs bare and a split site/home URL all fail.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	public static function same_origin( $a, $b ) {
		$origin = static function ( $url ) {
			$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- origin parts only, no WordPress needed.
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return '';
			}
			$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http';
			$port   = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );

			return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
		};

		$left = $origin( $a );

		return '' !== $left && $left === $origin( $b );
	}

	/**
	 * Why a fetched home page is not the owner's site: 'blocked' for a password form or a
	 * firewall challenge, 'unavailable' for a maintenance or coming-soon plugin's own marker,
	 * '' otherwise. A title alone is never enough ("Coming Soon Bakery" is a business name).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function html_wall( $html ) {
		$html = (string) $html;

		if ( 1 === preg_match( '/name=["\']post_password["\']|action=["\'][^"\']*postpass/i', $html )
			|| 1 === preg_match( '/id=["\'](?:challenge-form|cf-challenge-running|cf-wrapper)["\']|cf-browser-verification/i', $html ) ) {
			return 'blocked';
		}

		if ( 1 === preg_match( '/<body[^>]*class=["\'][^"\']*(?:maintenance|coming-soon|comingsoon|under-construction)[^"\']*["\']/i', $html )
			|| 1 === preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+content=["\'][^"\']*(?:coming soon|maintenance mode|under construction)/i', $html ) ) {
			return 'unavailable';
		}

		return '';
	}

	/**
	 * The same signals the browser sampler reads, taken from the page's HTML for the case a
	 * browser cannot read it (a different origin): the button rule's background and radius, the
	 * heading rule's font, from inline <style> blocks; the theme-color meta for a color when no
	 * button rule has one. Linked stylesheets are not fetched. Rules are matched by selector
	 * name, not computed, so this is a best effort and the owner still confirms the result.
	 *
	 * @param string $html Page HTML.
	 * @return array{color:string,font:string,text_font:string,radius:int|null}
	 */
	public static function from_html( $html ) {
		$html = (string) $html;
		$css  = '';
		if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $html, $blocks ) ) {
			$css = implode( "\n", $blocks[1] );
		}
		$css = preg_replace( '/\/\*.*?\*\//s', '', $css );

		$color  = '';
		$radius = null;
		$font   = '';
		$text   = '';

		if ( preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER ) ) {
			foreach ( $rules as $rule ) {
				$selector = $rule[1];
				$body     = $rule[2];

				if ( 1 === preg_match( self::BUTTON_RULE, $selector ) && 1 !== preg_match( '/search|menu-toggle|nav/i', $selector ) ) {
					if ( '' === $color && 1 === preg_match( '/(?:^|;)\s*background(?:-color)?\s*:\s*(#[0-9a-f]{3,6}|rgba?\([^)]*\))/i', $body, $m ) ) {
						$candidate = self::literal_color( $m[1] );
						$color     = '' !== $candidate && self::is_brand_like( $candidate ) ? $candidate : '';
					}
					if ( null === $radius && 1 === preg_match( '/(?:^|;)\s*border-radius\s*:\s*([^;]+)/i', $body, $m ) ) {
						$radius = self::parse_radius( trim( strtok( trim( $m[1] ), ' ' ) ) );
					}
				}

				if ( '' === $font && 1 === preg_match( '/(?:^|[\s,])h[12]\s*(?:,|$)/i', $selector ) && 1 === preg_match( '/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', $body, $m ) ) {
					$font = self::sanitize_font( trim( $m[1] ) );
				}

				if ( '' === $text && 1 === preg_match( '/(?:^|,)\s*(?:html|body)\s*(?:,|$)/i', $selector ) && 1 === preg_match( '/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', $body, $m ) ) {
					$text = self::sanitize_font( trim( $m[1] ) );
				}
			}
		}

		if ( '' === $color && 1 === preg_match( '/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\'](#[0-9a-f]{3,6})["\']/i', $html, $m ) ) {
			$candidate = self::literal_color( $m[1] );
			$color     = '' !== $candidate && self::is_brand_like( $candidate ) ? $candidate : '';
		}

		return array(
			'color'     => $color,
			'font'      => $font,
			'text_font' => $text,
			'radius'    => $radius,
		);
	}

	/**
	 * Fetch the home page from the server and read it with from_html(): the fallback when the
	 * owner's browser cannot (a different origin). Short timeout; never fatal.
	 *
	 * @return array{ok:bool,style?:array,reason?:string} reason is one of the sampler's keys
	 *                                                    (blocked, unavailable, not_found, network, nothing_found).
	 */
	public static function sample_from_server() {
		$response = wp_remote_get(
			add_query_arg( 'sitestaffr_sample', '1', home_url( '/' ) ),
			array(
				'timeout'     => 6,
				'redirection' => 3,
				'user-agent'  => 'SiteStaffr/' . ( defined( 'SITESTAFFR_VERSION' ) ? SITESTAFFR_VERSION : '' ) . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'reason' => 'network' );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return array( 'ok' => false, 'reason' => 'blocked' );
		}
		if ( 404 === $code ) {
			return array( 'ok' => false, 'reason' => 'not_found' );
		}
		if ( $code < 200 || $code >= 300 ) {
			return array( 'ok' => false, 'reason' => 'unavailable' );
		}

		$html = (string) wp_remote_retrieve_body( $response );
		$wall = self::html_wall( $html );
		if ( '' !== $wall ) {
			return array( 'ok' => false, 'reason' => $wall );
		}

		$style = self::from_html( $html );
		if ( self::is_empty( $style ) ) {
			return array( 'ok' => false, 'reason' => 'nothing_found' );
		}

		return array( 'ok' => true, 'style' => $style );
	}

	/* ------------------------------------------------------------------ color */

	/**
	 * Button background first (a theme's clearest statement of its brand), then the palette.
	 */
	private static function pick_color( array $styles, array $palette ) {
		$button = self::path( $styles, array( 'elements', 'button', 'color', 'background' ) );
		if ( null === $button ) {
			$button = self::path( $styles, array( 'blocks', 'core/button', 'color', 'background' ) );
		}

		$hex = is_string( $button ) ? self::resolve_color( $button, $palette ) : '';
		if ( '' !== $hex && self::is_brand_like( $hex ) ) {
			return $hex;
		}

		// Palette entries in theme order within each family; families in this order.
		foreach ( array( '/^primary(-\d+)?$/', '/^accent(-\d+)?$/', '/^brand(-\d+)?$/', '/^vivid-/' ) as $family ) {
			foreach ( $palette['list'] as $slug => $color ) {
				$hex = self::resolve_color( $color, $palette );
				if ( 1 === preg_match( $family, $slug ) && '' !== $hex && self::is_brand_like( $hex ) ) {
					return $hex;
				}
			}
		}

		return '';
	}

	private static function is_brand_like( $hex ) {
		$lum = SiteStaffr_Widget_Settings_Provider::luminance( $hex );
		return $lum >= self::LUMINANCE_MIN && $lum <= self::LUMINANCE_MAX;
	}

	/**
	 * A theme.json color value as lowercase six-digit hex: a literal (#rgb, #rrggbb, rgb()),
	 * or a reference to a palette color (`var:preset|color|slug`, `var(--wp--preset--color--slug)`).
	 * '' for anything else: gradients, `transparent`, `currentColor`, translucent colors.
	 */
	private static function resolve_color( $value, array $palette ) {
		$value = trim( (string) $value );

		$slug = self::preset_slug( $value, 'color' );
		if ( null !== $slug ) {
			return isset( $palette['by_slug'][ $slug ] ) ? self::literal_color( $palette['by_slug'][ $slug ] ) : '';
		}

		return self::literal_color( $value );
	}

	private static function literal_color( $value ) {
		$value = strtolower( trim( (string) $value ) );

		if ( 1 === preg_match( '/^#([0-9a-f]{3})$/', $value, $m ) ) {
			return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		if ( 1 === preg_match( '/^#([0-9a-f]{6})(ff)?$/', $value, $m ) ) {
			return '#' . $m[1];
		}
		if ( 1 === preg_match( '/^rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*(?:[,\/]\s*(1(?:\.0+)?|100%)\s*)?\)$/', $value, $m ) ) {
			if ( max( (int) $m[1], (int) $m[2], (int) $m[3] ) <= 255 ) {
				return sprintf( '#%02x%02x%02x', (int) $m[1], (int) $m[2], (int) $m[3] );
			}
		}

		return '';
	}

	/* ------------------------------------------------------------------- font */

	private static function pick_font( array $styles, array $fonts ) {
		$value = self::path( $styles, array( 'elements', 'heading', 'typography', 'fontFamily' ) );
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			$value = self::path( $styles, array( 'typography', 'fontFamily' ) );
		}

		return self::font_value( $value, $fonts );
	}

	/** A theme.json fontFamily value (a stack or a preset reference) as a safe stack, '' when there is none. */
	private static function font_value( $value, array $fonts ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$slug = self::preset_slug( trim( $value ), 'font-family' );
		if ( null !== $slug ) {
			$value = isset( $fonts['by_slug'][ $slug ] ) ? $fonts['by_slug'][ $slug ] : '';
		}

		return self::sanitize_font( $value );
	}

	/**
	 * A font-family stack that is safe to put in a CSS custom property: names, commas, spaces,
	 * hyphens and quotes only. A value with anything that could end the declaration is
	 * rejected whole rather than "cleaned" into something nobody wrote. Quotes come out single.
	 *
	 * @param mixed $font Raw value.
	 * @return string '' when empty or unsafe.
	 */
	public static function sanitize_font( $font ) {
		$font = trim( preg_replace( '/\s+/', ' ', (string) $font ) );

		if ( '' === $font || 1 === preg_match( '/[^\p{L}\p{N} ,\-_.\'"]/u', $font ) ) {
			return '';
		}

		// An opened quote must be closed by the same kind; otherwise it would end the style attribute's value early.
		if ( 1 !== preg_match( '/^(?:[^\'"]|\'[^\']*\'|"[^"]*")*$/', $font ) ) {
			return '';
		}

		$font = str_replace( '"', "'", $font );

		// Cut between whole families: a cut inside a quoted name leaves a quote open in the style attribute.
		if ( strlen( $font ) > self::MAX_FONT ) {
			preg_match_all( "/(?:[^,']|'[^']*')+/", $font, $families );
			$kept = '';
			foreach ( $families[0] as $family ) {
				$next = '' === $kept ? trim( $family ) : $kept . ', ' . trim( $family );
				if ( strlen( $next ) > self::MAX_FONT ) {
					break;
				}
				$kept = $next;
			}
			$font = $kept;
		}

		return $font;
	}

	/* ----------------------------------------------------------------- radius */

	private static function pick_radius( array $styles ) {
		$value = self::path( $styles, array( 'elements', 'button', 'border', 'radius' ) );
		if ( null === $value ) {
			$value = self::path( $styles, array( 'blocks', 'core/button', 'border', 'radius' ) );
		}

		return self::parse_radius( $value );
	}

	/**
	 * A CSS length as whole px, 0 to MAX_RADIUS. px, rem and em (x16); a bare number is px.
	 * Per-corner objects, percentages and variables are not guessed at.
	 *
	 * @param mixed $value Raw radius.
	 * @return int|null
	 */
	public static function parse_radius( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\s*(\d*\.?\d+)\s*(px|rem|em)?\s*$/i', $value, $m ) ) {
			return null;
		}

		$px = (float) $m[1] * ( isset( $m[2] ) && '' !== $m[2] && 'px' !== strtolower( $m[2] ) ? 16 : 1 );

		return (int) min( self::MAX_RADIUS, max( 0, round( $px ) ) );
	}

	/* ---------------------------------------------------------------- helpers */

	/** A value at a nested key path, or null. */
	private static function path( $data, array $keys ) {
		foreach ( $keys as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return null;
			}
			$data = $data[ $key ];
		}

		return $data;
	}

	/** The slug in `var:preset|<type>|slug` or `var(--wp--preset--<type>--slug)`, else null. */
	private static function preset_slug( $value, $type ) {
		$type = preg_quote( $type, '/' );
		if ( 1 === preg_match( '/^var:preset\|' . $type . '\|([a-z0-9-]+)$/i', $value, $m )
			|| 1 === preg_match( '/^var\(\s*--wp--preset--' . $type . '--([a-z0-9-]+)\s*\)$/i', $value, $m ) ) {
			return strtolower( $m[1] );
		}

		return null;
	}

	/** Palette origins to read, lowest priority first. The WordPress default palette only when the theme leaves it on. */
	private static function palette_origins( array $settings ) {
		$default_on = self::path( $settings, array( 'color', 'defaultPalette' ) );
		return false === $default_on ? array( 'theme', 'custom' ) : array( 'default', 'theme', 'custom' );
	}

	/**
	 * Palette or font-family entries as {list: slug => value in theme order, by_slug: slug => value}.
	 * wp_get_global_settings() keys them by origin (theme / custom / default); a raw theme.json
	 * has a flat list, which counts as the theme's. A later origin overrides an earlier one by
	 * slug (custom over theme over default).
	 *
	 * @param mixed    $entries  Entries, flat or keyed by origin.
	 * @param string[] $origins  Origins to read, lowest priority first.
	 */
	private static function slug_map( $entries, array $origins ) {
		$groups = array();
		if ( is_array( $entries ) && array_key_exists( 0, $entries ) ) {
			$groups = array( $entries );
		} elseif ( is_array( $entries ) ) {
			foreach ( $origins as $origin ) {
				if ( isset( $entries[ $origin ] ) && is_array( $entries[ $origin ] ) ) {
					$groups[] = $entries[ $origin ];
				}
			}
		}

		$by_slug = array();
		foreach ( $groups as $group ) {
			foreach ( $group as $entry ) {
				$slug  = self::entry_slug( $entry );
				$value = self::entry_value( $entry );
				if ( null !== $slug && null !== $value ) {
					$by_slug[ $slug ] = $value;
				}
			}
		}

		// Highest-priority origin first, each in the theme's own order.
		$list = array();
		foreach ( array_reverse( $groups ) as $group ) {
			foreach ( $group as $entry ) {
				$slug = self::entry_slug( $entry );
				if ( null !== $slug && isset( $by_slug[ $slug ] ) && ! isset( $list[ $slug ] ) ) {
					$list[ $slug ] = $by_slug[ $slug ];
				}
			}
		}

		return array(
			'list'    => $list,
			'by_slug' => $by_slug,
		);
	}

	private static function entry_slug( $entry ) {
		return is_array( $entry ) && ! empty( $entry['slug'] ) && is_string( $entry['slug'] ) ? strtolower( $entry['slug'] ) : null;
	}

	private static function entry_value( $entry ) {
		foreach ( array( 'color', 'fontFamily' ) as $key ) {
			if ( is_array( $entry ) && isset( $entry[ $key ] ) && is_string( $entry[ $key ] ) ) {
				return $entry[ $key ];
			}
		}

		return null;
	}
}
