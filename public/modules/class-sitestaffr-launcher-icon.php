<?php
/**
 * The chat button's icons (#707): the filled set the owner picks from, the SVG they upload, and the
 * halo an icon gets when the button has no background behind it.
 *
 * PHP is the one source of every icon: the live button prints them from here and the Fixed Widget
 * tab receives the same markup through its localized data.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Launcher_Icon {

	const DEFAULT_ICON = 'fill-chat';

	const MAX_UPLOAD_BYTES = 51200;

	/**
	 * Filled only (Mario, 2026-11-21: outline or see-through icons are too hard to see with no
	 * background). Drawn on a 24px grid inside a root that strokes in currentColor. `ss-knock` marks
	 * the details cut out of the shape: they take the button's color, or the halo's with no background.
	 */
	const FILLED = array(
		'fill-chat'         => '<path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/><circle class="ss-knock" cx="8.25" cy="11.5" r="1.2"/><circle class="ss-knock" cx="12" cy="11.5" r="1.2"/><circle class="ss-knock" cx="15.75" cy="11.5" r="1.2"/>',
		'fill-conversation' => '<path fill="currentColor" stroke="none" d="M5.5 4h8a2 2 0 0 1 2 2v1.5H10a3.5 3.5 0 0 0-3.5 3.5v1.6L3.5 15V6a2 2 0 0 1 2-2z"/><path fill="currentColor" stroke="none" d="M10 9h9a2 2 0 0 1 2 2v9.5L17.5 18H10a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2z"/>',
		'fill-talk'         => '<path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/><path class="ss-knock-line" d="M8.5 10.4v2.2M10.83 8.9v5.2M13.17 9.7v3.6M15.5 10.6v1.8"/>',
		'fill-ai'           => '<path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/><path class="ss-knock" d="M12 7.7l1.1 2.7 2.7 1.1-2.7 1.1L12 15.3l-1.1-2.7-2.7-1.1 2.7-1.1z"/>',
		'fill-help'         => '<path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/><path class="ss-knock-line" d="M10.05 9.8a2.05 2.05 0 0 1 4 .55c0 1.35-2.05 1.65-2.05 2.85"/><circle class="ss-knock" cx="12" cy="15.25" r="1"/>',
		'fill-desk'         => '<path fill="currentColor" d="M4.5 16.5a7.5 7.5 0 0 1 15 0z"/><path d="M3 19.5h18"/><path d="M12 9V6.75M10.25 6.5h3.5"/><path class="ss-knock-line" d="M8.2 14.2a4.2 4.2 0 0 1 2.6-2.7"/>',
		'fill-hello'        => '<path fill="currentColor" d="M12 4.25c4.83 0 8.75 3.25 8.75 7.25s-3.92 7.25-8.75 7.25c-1.1 0-2.15-.17-3.12-.48L4 19.75l1.5-3.9C4.25 14.6 3.25 13.13 3.25 11.5c0-4 3.92-7.25 8.75-7.25z"/><circle class="ss-knock" cx="9.6" cy="10.1" r="1"/><circle class="ss-knock" cx="14.4" cy="10.1" r="1"/><path class="ss-knock-line" d="M9.1 13.2a3.5 3.5 0 0 0 5.8 0"/>',
		'fill-voice'        => '<path fill="currentColor" d="M12 3.5a3 3 0 0 0-3 3V11a3 3 0 0 0 6 0V6.5a3 3 0 0 0-3-3z"/><path d="M18.25 10.75a6.25 6.25 0 0 1-12.5 0M12 17v3.5"/>',
	);

	/** The filled icon closest to each older icon, used when the background is off. */
	const LEGACY_TO_FILLED = array(
		'typing'     => 'fill-chat',
		'bubble'     => 'fill-conversation',
		'chat'       => 'fill-conversation',
		'sparkle'    => 'fill-ai',
		'waveform'   => 'fill-talk',
		'microphone' => 'fill-voice',
		'headset'    => 'fill-chat',
		'phone'      => 'fill-chat',
	);

	/** Every name the sanitizer accepts besides the filled ones. `custom` also needs a stored file. */
	const LEGACY = array( 'typing', 'bubble', 'sparkle', 'waveform', 'microphone', 'chat', 'headset', 'phone' );

	/**
	 * The picker's label for an icon.
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function label( $name ) {
		$labels = array(
			'fill-chat'         => __( 'Chat', 'sitestaffr' ),
			'fill-conversation' => __( 'Conversation', 'sitestaffr' ),
			'fill-talk'         => __( 'Talk or type', 'sitestaffr' ),
			'fill-ai'           => __( 'AI chat', 'sitestaffr' ),
			'fill-help'         => __( 'Help', 'sitestaffr' ),
			'fill-desk'         => __( 'Front desk', 'sitestaffr' ),
			'fill-hello'        => __( 'Hello', 'sitestaffr' ),
			'fill-voice'        => __( 'Voice', 'sitestaffr' ),
			'sitestaffr'        => __( 'SiteStaffr', 'sitestaffr' ),
			'custom'            => __( 'Your icon', 'sitestaffr' ),
			'typing'            => __( 'Typing bubble', 'sitestaffr' ),
			'bubble'            => __( 'Speech bubble', 'sitestaffr' ),
			'chat'              => __( 'Chat', 'sitestaffr' ),
			'sparkle'           => __( 'AI sparkle', 'sitestaffr' ),
			'waveform'          => __( 'Voice waveform', 'sitestaffr' ),
			'microphone'        => __( 'Microphone', 'sitestaffr' ),
			'headset'           => __( 'Headset', 'sitestaffr' ),
			'phone'             => __( 'Phone', 'sitestaffr' ),
		);
		return isset( $labels[ $name ] ) ? $labels[ $name ] : '';
	}

	/**
	 * The filled icon to show for a name when the button has no background.
	 *
	 * @param string $name Saved icon name.
	 * @return string A FILLED key, 'sitestaffr' or 'custom'.
	 */
	public static function filled_for( $name ) {
		if ( isset( self::FILLED[ $name ] ) || 'sitestaffr' === $name || 'custom' === $name ) {
			return $name;
		}
		return isset( self::LEGACY_TO_FILLED[ $name ] ) ? self::LEGACY_TO_FILLED[ $name ] : self::DEFAULT_ICON;
	}

	/**
	 * What the Fixed Widget tab's picker and preview draw from, so PHP stays the only source of an icon.
	 *
	 * @param array $settings Stored widget settings.
	 * @return array
	 */
	public static function admin_data( array $settings ) {
		$svgs   = array();
		$labels = array();
		foreach ( array_merge( array_keys( self::FILLED ), array( 'sitestaffr' ) ) as $name ) {
			$svgs[ $name ]   = self::svg( $name );
			$labels[ $name ] = self::label( $name );
		}
		$stored = isset( $settings['fixed_icon_svg'] ) ? (string) $settings['fixed_icon_svg'] : '';
		return array(
			'default'    => self::DEFAULT_ICON,
			'svgs'       => $svgs,
			'labels'     => $labels,
			'legacy_map' => self::LEGACY_TO_FILLED,
			'custom'     => '' !== self::sanitize_svg( $stored ) ? self::svg( 'custom', $stored ) : '',
		);
	}

	/**
	 * Whether this module draws the name (the older stroke icons stay with SiteStaffr_Widget).
	 *
	 * @param string $name Icon name.
	 * @return bool
	 */
	public static function draws( $name ) {
		return isset( self::FILLED[ $name ] ) || 'sitestaffr' === $name || 'custom' === $name;
	}

	/**
	 * The button's idle icon. `sitestaffr-icon-phone` is the idle-state class the widget script shows.
	 *
	 * @param string $name       A FILLED key, 'sitestaffr' or 'custom'.
	 * @param string $custom_svg The stored upload, for 'custom'. Cleaned again here, so a stored value
	 *                           that was edited in the database still cannot reach the page.
	 * @return string SVG markup.
	 */
	public static function svg( $name, $custom_svg = '' ) {
		$open = '<svg class="sitestaffr-icon sitestaffr-icon-phone" width="24" height="24" aria-hidden="true" focusable="false" ';

		if ( 'custom' === $name ) {
			$clean = self::sanitize_svg( $custom_svg );
			if ( '' !== $clean ) {
				return preg_replace( '/^<svg /', $open, $clean, 1 );
			}
			$name = self::DEFAULT_ICON;
		}

		if ( 'sitestaffr' === $name && defined( 'SITESTAFFR_PLUGIN_DIR' ) && is_readable( SITESTAFFR_PLUGIN_DIR . 'assets/images/sitestaffr-icon.svg' ) ) {
			$file = file_get_contents( SITESTAFFR_PLUGIN_DIR . 'assets/images/sitestaffr-icon.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin asset
			return preg_replace( '/<svg[^>]*>/', $open . 'xmlns="http://www.w3.org/2000/svg" viewBox="74 104 412 412" fill="currentColor" stroke="none">', $file, 1 );
		}

		$inner = isset( self::FILLED[ $name ] ) ? self::FILLED[ $name ] : self::FILLED[ self::DEFAULT_ICON ];
		return $open . 'xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $inner . '</svg>';
	}

	/**
	 * The halo around an icon with no background: black or white, whichever the icon color needs,
	 * by the same WCAG rule as the tooltip's text. A white icon gets a dark halo.
	 *
	 * @param string $icon_hex Icon color.
	 * @return string '#000000' or '#ffffff'.
	 */
	public static function halo( $icon_hex ) {
		$hex = sanitize_hex_color( (string) $icon_hex );
		return $hex ? SiteStaffr_Widget_Settings_Provider::wcag_ink( $hex ) : '#ffffff';
	}

	/**
	 * The chat window's blend for an icon with no background (#808, round 2026-11-21 mockup 6): a hidden
	 * SVG holding the gradient the icon's shapes fill with (`fill: url(#sitestaffr-icon-blend)` in the
	 * stylesheet). It runs corner to corner over the icon's own viewBox, so an uploaded icon on another
	 * grid blends the same. Built only from checked hexes and numbers; printed through blend_allowed_html().
	 *
	 * @param string $icon_svg The icon, for its viewBox.
	 * @param string $from     First color.
	 * @param string $to       Second color.
	 * @return string SVG markup, or '' when a color is not a hex.
	 */
	public static function blend_defs( $icon_svg, $from, $to ) {
		$from = sanitize_hex_color( (string) $from );
		$to   = sanitize_hex_color( (string) $to );
		if ( ! $from || ! $to ) {
			return '';
		}
		$box = array( 0, 0, 24, 24 );
		if ( preg_match( '/viewBox="(-?[\d.]+) (-?[\d.]+) ([\d.]+) ([\d.]+)"/i', (string) $icon_svg, $m ) ) {
			$box = array( (float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4] );
		}
		$n = function ( $v ) {
			return rtrim( rtrim( sprintf( '%.3F', $v ), '0' ), '.' );
		};
		return '<svg class="sitestaffr-icon-blend-defs" width="0" height="0" aria-hidden="true" focusable="false">'
			. '<defs><linearGradient id="sitestaffr-icon-blend" gradientUnits="userSpaceOnUse"'
			. ' x1="' . $n( $box[0] ) . '" y1="' . $n( $box[1] ) . '" x2="' . $n( $box[0] + $box[2] ) . '" y2="' . $n( $box[1] + $box[3] ) . '">'
			. '<stop offset="0" stop-color="' . strtolower( $from ) . '"/><stop offset="1" stop-color="' . strtolower( $to ) . '"/>'
			. '</linearGradient></defs></svg>';
	}

	/**
	 * What wp_kses() must also let through for blend_defs(), for a filter that runs over the whole widget.
	 *
	 * @return array
	 */
	public static function blend_allowed_html() {
		return array(
			'svg'            => array( 'class' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true ),
			'defs'           => array(),
			'lineargradient' => array( 'id' => true, 'gradientunits' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
			'stop'           => array( 'offset' => true, 'stop-color' => true ),
		);
	}

	/**
	 * Clean an uploaded SVG down to plain shapes in the icon color, or '' to refuse it.
	 *
	 * Built fresh from an allowlist rather than by deleting what is known to be bad: only these
	 * elements, only these attributes, each value matched against what that attribute can hold.
	 * Every shape is recolored to currentColor and filled, so an outline icon shows solid.
	 *
	 * @param string $raw    The file's text.
	 * @param string $reason Set to 'too_big' or 'unusable' when the file is refused.
	 * @return string
	 */
	public static function sanitize_svg( $raw, &$reason = '' ) {
		$reason = 'unusable';
		$raw    = trim( (string) $raw );
		if ( strlen( $raw ) > self::MAX_UPLOAD_BYTES ) {
			$reason = 'too_big';
			return '';
		}
		// UTF-8 only, so the DOCTYPE check below sees the same text libxml parses: a UTF-16 or UTF-7 file
		// would carry a document type past it.
		if ( '' === $raw || false !== strpos( $raw, "\0" ) || ! preg_match( '//u', $raw )
			|| ( preg_match( '/^<\?xml[^>]*\bencoding\s*=\s*["\']([^"\']*)/i', $raw, $enc ) && 'utf-8' !== strtolower( $enc[1] ) ) ) {
			return '';
		}
		// No document type at all: it is how entity expansion and external entities get in.
		if ( false !== stripos( $raw, '<!DOCTYPE' ) || false !== stripos( $raw, '<!ENTITY' ) ) {
			return '';
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			return '';
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadXML( $raw, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || null !== $dom->doctype || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return '';
		}

		$root     = $dom->documentElement;
		$view_box = self::view_box( $root );
		if ( '' === $view_box ) {
			return '';
		}

		$inner = self::clean_children( $root, self::stroke_context( $root, array( 'on' => false ) ), 0 );
		if ( '' === $inner || ! preg_match( '/<(path|circle|ellipse|rect|polygon|polyline|line) /', $inner ) ) {
			return '';
		}

		$out = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $view_box . '">' . $inner . '</svg>';
		// Every later clean (the settings save, each render) applies the 50 KB limit to this, so a file that
		// grew past it here would be saved as nothing.
		if ( strlen( $out ) > self::MAX_UPLOAD_BYTES ) {
			$reason = 'too_big';
			return '';
		}
		$reason = '';
		return $out;
	}

	/** Attributes each kept element may carry, and the pattern each value must match. */
	const SHAPES = array(
		'g'        => array(),
		'path'     => array( 'd' => 'path' ),
		'circle'   => array( 'cx' => 'num', 'cy' => 'num', 'r' => 'num' ),
		'ellipse'  => array( 'cx' => 'num', 'cy' => 'num', 'rx' => 'num', 'ry' => 'num' ),
		'rect'     => array( 'x' => 'num', 'y' => 'num', 'width' => 'num', 'height' => 'num', 'rx' => 'num', 'ry' => 'num' ),
		'polygon'  => array( 'points' => 'points' ),
		'polyline' => array( 'points' => 'points' ),
		'line'     => array( 'x1' => 'num', 'y1' => 'num', 'x2' => 'num', 'y2' => 'num' ),
	);

	const PATTERNS = array(
		'num'       => '/^-?(?:\d++(?:\.\d*+)?|\.\d++)(?:e-?\d++)?$/iD',
		'path'      => '/^[MmZzLlHhVvCcSsQqTtAa0-9eE.,\s+-]+$/D',
		'points'    => '/^[0-9eE.,\s+-]+$/D',
		'transform' => '/^(\s*(matrix|translate|scale|rotate|skewX|skewY)\s*\([0-9eE.,\s+-]*\)\s*,?)+$/D',
		'rule'      => '/^(nonzero|evenodd)$/D',
		'cap'       => '/^(butt|round|square)$/D',
		'join'      => '/^(miter|round|bevel)$/D',
	);

	/** The longest value a pattern takes: path data and points can be long, a number or keyword cannot. */
	const MAX_LENGTH = array( 'path' => 20000, 'points' => 20000, 'transform' => 512 );
	const MAX_SHORT  = 32;

	/**
	 * A numeric viewBox: the file's own, or one made from its width and height.
	 *
	 * @param DOMElement $root The svg element.
	 * @return string
	 */
	private static function view_box( DOMElement $root ) {
		$box = trim( preg_replace( '/[\s,]+/', ' ', $root->getAttribute( 'viewBox' ) ) );
		if ( preg_match( '/^-?[\d.]+ -?[\d.]+ [\d.]+ [\d.]+\z/', $box ) ) {
			$parts = array_map( 'floatval', explode( ' ', $box ) );
			return $parts[2] > 0 && $parts[3] > 0 ? $box : '';
		}
		$w = preg_replace( '/px\z/', '', trim( $root->getAttribute( 'width' ) ) );
		$h = preg_replace( '/px\z/', '', trim( $root->getAttribute( 'height' ) ) );
		if ( preg_match( '/^\d+(\.\d+)?\z/', $w ) && preg_match( '/^\d+(\.\d+)?\z/', $h ) && (float) $w > 0 && (float) $h > 0 ) {
			return '0 0 ' . $w . ' ' . $h;
		}
		return '';
	}

	/**
	 * The stroke a shape inherits: on or off, and its width, caps and joins.
	 *
	 * @param DOMElement $el     Element.
	 * @param array      $parent Inherited context.
	 * @return array
	 */
	private static function stroke_context( DOMElement $el, array $parent ) {
		$ctx = $parent;
		if ( $el->hasAttribute( 'stroke' ) ) {
			$ctx['on'] = 'none' !== strtolower( trim( $el->getAttribute( 'stroke' ) ) );
		}
		foreach ( array( 'stroke-width' => 'num', 'stroke-linecap' => 'cap', 'stroke-linejoin' => 'join' ) as $attr => $pattern ) {
			$value = trim( $el->getAttribute( $attr ) );
			if ( '' !== $value && strlen( $value ) <= self::MAX_SHORT && preg_match( self::PATTERNS[ $pattern ], $value ) ) {
				$ctx[ $attr ] = $value;
			}
		}
		return $ctx;
	}

	/**
	 * Rebuild an element's kept children as markup.
	 *
	 * @param DOMElement $parent Element whose children to clean.
	 * @param array      $ctx    Inherited stroke context.
	 * @param int        $depth  Nesting depth, capped so a deeply nested file cannot exhaust the stack.
	 * @return string
	 */
	private static function clean_children( DOMElement $parent, array $ctx, $depth ) {
		if ( $depth > 32 ) {
			return '';
		}
		$out = '';
		foreach ( $parent->childNodes as $node ) {
			// Past the limit the file is refused anyway; stop building it.
			if ( strlen( $out ) > self::MAX_UPLOAD_BYTES ) {
				break;
			}
			if ( ! $node instanceof DOMElement ) {
				continue;
			}
			$tag = $node->localName;
			$ns  = (string) $node->namespaceURI;
			if ( ! isset( self::SHAPES[ $tag ] ) || ( '' !== $ns && 'http://www.w3.org/2000/svg' !== $ns ) ) {
				continue;
			}
			$child_ctx = self::stroke_context( $node, $ctx );

			if ( 'g' === $tag ) {
				$inner = self::clean_children( $node, $child_ctx, $depth + 1 );
				if ( '' !== $inner ) {
					$out .= '<g' . self::attr( 'transform', $node->getAttribute( 'transform' ), 'transform' ) . '>' . $inner . '</g>';
				}
				continue;
			}

			$attrs = '';
			foreach ( self::SHAPES[ $tag ] as $name => $pattern ) {
				if ( $node->hasAttribute( $name ) ) {
					$value = self::attr( $name, $node->getAttribute( $name ), $pattern );
					if ( '' === $value && in_array( $name, array( 'd', 'points' ), true ) ) {
						continue 2;
					}
					$attrs .= $value;
				}
			}
			if ( 'path' === $tag && '' === $attrs ) {
				continue;
			}

			$stroke = '';
			if ( $child_ctx['on'] ) {
				$stroke = ' stroke="currentColor"';
				foreach ( array( 'stroke-width' => 'num', 'stroke-linecap' => 'cap', 'stroke-linejoin' => 'join' ) as $name => $pattern ) {
					if ( isset( $child_ctx[ $name ] ) ) {
						$stroke .= self::attr( $name, $child_ctx[ $name ], $pattern );
					}
				}
			}

			$out .= '<' . $tag . ' fill="currentColor"' . $stroke . $attrs
				. self::attr( 'fill-rule', $node->getAttribute( 'fill-rule' ), 'rule' )
				. self::attr( 'clip-rule', $node->getAttribute( 'clip-rule' ), 'rule' )
				. self::attr( 'transform', $node->getAttribute( 'transform' ), 'transform' )
				. '/>';
		}
		return $out;
	}

	/**
	 * ` name="value"` when the value matches its pattern, otherwise ''.
	 *
	 * @param string $name    Attribute name.
	 * @param string $value   Raw value.
	 * @param string $pattern Key of PATTERNS.
	 * @return string
	 */
	private static function attr( $name, $value, $pattern ) {
		$value = trim( (string) $value );
		$max   = isset( self::MAX_LENGTH[ $pattern ] ) ? self::MAX_LENGTH[ $pattern ] : self::MAX_SHORT;
		if ( '' === $value || strlen( $value ) > $max || ! preg_match( self::PATTERNS[ $pattern ], $value ) ) {
			return '';
		}
		return ' ' . $name . '="' . htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ) . '"';
	}

	/**
	 * What wp_kses() lets through for the button's icons: these, the older stroke icons and the
	 * SiteStaffr mark.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$paint = array(
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'transform'       => true,
			'class'           => true,
		);
		return array(
			'svg'      => $paint + array(
				'xmlns'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'g'        => $paint,
			'path'     => $paint + array( 'd' => true ),
			'circle'   => $paint + array( 'cx' => true, 'cy' => true, 'r' => true ),
			'ellipse'  => $paint + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
			'rect'     => $paint + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'polygon'  => $paint + array( 'points' => true ),
			'polyline' => $paint + array( 'points' => true ),
			'line'     => $paint + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
		);
	}
}
