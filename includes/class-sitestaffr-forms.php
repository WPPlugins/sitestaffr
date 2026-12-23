<?php
/**
 * Guided Forms — a form is its own object, not a property of a button.
 *
 * Any number of buttons point at one form, and a form can exist without a button at all
 * (embedded in a page, opened from a link).
 *
 * Storage mirrors {@see SiteStaffr_Buttons}: one option, sanitized on write, resolved
 * server-side. ⚠️ **A form key is never read from an unsigned request.** It is resolved from the
 * button, the same way `SiteStaffr_Buttons::request_payload()` resolves instruction text, so the
 * only forms a tampered request can select among are ones the owner already created.
 *
 * @package SiteStaffr
 * @since   1.54.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Forms {

	const OPTION = 'sitestaffr_forms';

	/** Set once button `contact_fields` have been migrated into forms. */
	const MIGRATED_OPTION = 'sitestaffr_forms_migrated';

	/**
	 * Keys of the forms that have been shown on a page (#692). The public form route takes a lead
	 * only for these, so a form built for the chat alone cannot be posted to from outside.
	 */
	const PAGE_KEYS_OPTION = 'sitestaffr_page_form_keys';

	/** Bounded like a button key so a form key can safely be logged and indexed alongside one. */
	const MAX_KEY_LENGTH = 50;

	/**
	 * Every field is a question the visitor answers out loud, and the whole list is rendered into
	 * the prompt and the tool enum. Longer than this is a multi-step form, deliberately out of v1.
	 */
	const MAX_FIELDS = 20;

	/**
	 * Bounds on the owner-authored strings.
	 *
	 * ⚠️ **These replaced instructions, which were bounded — so they have to be bounded too.**
	 * A form's `name` becomes the purpose line in all three lifecycle prompts, and a field's
	 * label and a Choice option's text land in the field list and the JSON schema's enum. The
	 * screen's `maxlength` attributes are client-side only; this handler is the real boundary.
	 * Unbounded, the worst case is a 400 from the Responses API on schema size, plus prompt bloat
	 * crowding out the base rules (the reason SiteStaffr_Buttons caps instruction text).
	 */
	const MAX_NAME = 120;
	const MAX_GREETING = 300;
	const MAX_COPY = 300;
	const MAX_LABEL = 80;
	/** A Checkbox's label is the wording the visitor agrees to (a texting consent runs long). */
	const MAX_CHECKBOX_LABEL = 400;

	/** How the agent handles a question the form is not there to answer. */
	const OFF_TOPIC_MODES = array( 'brief', 'free', 'stay' );

	// #466: how the form looks on a page.
	const MAX_BUTTON_TEXT = 40;
	const MAX_CSS         = 5000;
	const MAX_NOTIFY      = 3;
	const CORNERS         = array( 'rounded', 'square', 'pill' );
	const LABEL_MODES     = array( 'above', 'caps', 'inside' );
	const FORM_STYLES     = array( 'simple', 'refined', 'soft', 'compact' );
	const BACKGROUNDS     = array( 'light', 'dark' );
	const FIELD_MODES     = array( 'boxed', 'underline', 'filled' );
	const BUTTON_SHAPES   = array( 'filled', 'outline' );
	const BUTTON_CASES    = array( 'normal', 'upper' );
	const BUTTON_SIZES    = array( 'regular', 'large' );
	const SPACINGS        = array( 'comfortable', 'compact', 'roomy' );
	const COLOR_KEYS      = array( 'background', 'text', 'label', 'line', 'button_text' );

	/**
	 * What a form style writes into the look (the chat window's looks work the same way, see
	 * SiteStaffr_Panel_Look::STYLE_KEYS). The values are mockup 2's four styles. Simple is also what
	 * every look key falls back to, so a form saved before styles existed keeps its look.
	 */
	const LOOK_STYLE_KEYS = array( 'fields', 'labels', 'button_shape', 'button_case', 'button_size', 'button_wide', 'corners', 'spacing' );

	/** What a style never changes: the owner's own choices. Never in LOOK_STYLES, on purpose. */
	const LOOK_KEPT_KEYS = array( 'background', 'colors', 'button_color', 'button_text', 'custom_css' );

	const LOOK_STYLES = array(
		'simple'  => array( 'fields' => 'boxed', 'labels' => 'above', 'button_shape' => 'filled', 'button_case' => 'normal', 'button_size' => 'regular', 'button_wide' => false, 'corners' => 'rounded', 'spacing' => 'comfortable' ),
		'refined' => array( 'fields' => 'underline', 'labels' => 'caps', 'button_shape' => 'filled', 'button_case' => 'upper', 'button_size' => 'large', 'button_wide' => false, 'corners' => 'square', 'spacing' => 'roomy' ),
		'soft'    => array( 'fields' => 'filled', 'labels' => 'inside', 'button_shape' => 'filled', 'button_case' => 'normal', 'button_size' => 'regular', 'button_wide' => true, 'corners' => 'pill', 'spacing' => 'comfortable' ),
		'compact' => array( 'fields' => 'boxed', 'labels' => 'above', 'button_shape' => 'outline', 'button_case' => 'normal', 'button_size' => 'regular', 'button_wide' => false, 'corners' => 'square', 'spacing' => 'compact' ),
	);

	/**
	 * The page look a new form starts with. Empty button text and color mean "use the default"
	 * (see look()), so a brand change later still reaches forms nobody customized.
	 */
	public static function blank_look() {
		return array(
			'button_text'  => '',
			'button_color' => '',
			'corners'      => 'rounded',
			'labels'       => 'above',
			'custom_css'   => '',
			'style'        => 'simple',
			'background'   => 'light',
			'fields'       => 'boxed',
			'button_shape' => 'filled',
			'button_case'  => 'normal',
			'button_size'  => 'regular',
			'button_wide'  => false,
			'spacing'      => 'comfortable',
			'colors'       => array_fill_keys( self::COLOR_KEYS, '' ),
		);
	}

	/** The four form styles by name, for the admin to localize instead of keeping a second copy. */
	public static function look_styles() {
		return self::LOOK_STYLES;
	}

	/** '#rgb' or '#rrggbb' in any case becomes lowercase '#rrggbb'; anything else is ''. */
	private static function normalize_hex( $value ) {
		$color = strtolower( trim( is_scalar( $value ) ? (string) $value : '' ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $short ) ) {
			$color = '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
	}

	/** One enumerated look value: the stored one when known, else the default (the first). */
	private static function look_choice( $look, $key, $allowed ) {
		$value = isset( $look[ $key ] ) && is_scalar( $look[ $key ] ) ? (string) $look[ $key ] : '';
		return in_array( $value, $allowed, true ) ? $value : $allowed[0];
	}

	public static function blank() {
		return array(
			'key'          => '',
			// Shown to the owner AND used to tell the agent what this conversation is for.
			'name'         => '',
			'fields'       => array(),
			// Optional. Empty means the agent opens by asking the first field; see `resolved_greeting()`.
			'greeting'     => '',
			'card_heading' => '',
			'completion'   => array(
				'title'   => '',
				'message' => '',
			),
			'off_topic'    => 'brief',
			// #466: the page form's look, and who gets its lead emails ('' = Settings recipients).
			'look'         => self::blank_look(),
			'notify_email' => '',
			// ADVANCED, and expected to stay empty: an escape hatch for what the controls do not cover.
			'instructions' => array(),
			// #701: the owner's words in the site's second language, by language code. Questions keep
			// theirs on each field (`fields[n].i18n`), so a reorder or a rename carries them along.
			'i18n'         => array(),
		);
	}

	/** The form-level words a second language can carry, with their bounds. */
	const I18N_COPY = array(
		'greeting'     => self::MAX_GREETING,
		'card_heading' => self::MAX_COPY,
		'button_text'  => self::MAX_BUTTON_TEXT,
	);

	/**
	 * The form's own words for a page language (#701). On a page in the owner's main language (or
	 * any unsupported one) these are the stored words exactly; on a page in the second language
	 * they are the owner's words for it, '' where they wrote none, so SiteStaffr's own word in
	 * that language shows instead of a main-language one.
	 */
	public static function words_for( $form, $lang = '' ) {
		$form = is_array( $form ) ? $form : array();
		$slot = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::owner_slot( (string) $lang ) : '';
		if ( '' === $slot ) {
			$completion = isset( $form['completion'] ) && is_array( $form['completion'] ) ? $form['completion'] : array();
			return array(
				'greeting'     => isset( $form['greeting'] ) ? trim( (string) $form['greeting'] ) : '',
				'card_heading' => isset( $form['card_heading'] ) ? trim( (string) $form['card_heading'] ) : '',
				'title'        => isset( $completion['title'] ) ? trim( (string) $completion['title'] ) : '',
				'message'      => isset( $completion['message'] ) ? trim( (string) $completion['message'] ) : '',
				'button_text'  => isset( $form['look']['button_text'] ) ? trim( (string) $form['look']['button_text'] ) : '',
			);
		}
		$words      = isset( $form['i18n'][ $slot ] ) && is_array( $form['i18n'][ $slot ] ) ? $form['i18n'][ $slot ] : array();
		$completion = isset( $words['completion'] ) && is_array( $words['completion'] ) ? $words['completion'] : array();
		return array(
			'greeting'     => isset( $words['greeting'] ) ? trim( (string) $words['greeting'] ) : '',
			'card_heading' => isset( $words['card_heading'] ) ? trim( (string) $words['card_heading'] ) : '',
			'title'        => isset( $completion['title'] ) ? trim( (string) $completion['title'] ) : '',
			'message'      => isset( $completion['message'] ) ? trim( (string) $completion['message'] ) : '',
			'button_text'  => isset( $words['button_text'] ) ? trim( (string) $words['button_text'] ) : '',
		);
	}

	public static function validate_key( $key ) {
		$key = (string) $key;

		if ( '' === $key ) {
			return new WP_Error( 'sitestaffr_form_key_empty', __( 'A form needs a key.', 'sitestaffr' ) );
		}

		if ( strlen( $key ) > self::MAX_KEY_LENGTH ) {
			return new WP_Error(
				'sitestaffr_form_key_long',
				sprintf(
					/* translators: %d: maximum key length. */
					__( 'A form key can be at most %d characters.', 'sitestaffr' ),
					self::MAX_KEY_LENGTH
				)
			);
		}

		if ( ! preg_match( '/^[a-z0-9-]+$/D', $key ) ) {
			return new WP_Error(
				'sitestaffr_form_key_chars',
				__( 'A form key can use lowercase letters, numbers and hyphens only.', 'sitestaffr' )
			);
		}

		return true;
	}

	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $key => $record ) {
			$out[ $key ] = self::hydrate( $key, $record );
		}

		return $out;
	}

	public static function get( $key ) {
		$key    = (string) $key;
		$stored = get_option( self::OPTION, array() );

		if ( '' === $key || ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return null;
		}

		return self::hydrate( $key, $stored[ $key ] );
	}

	/**
	 * The keys of forms shown on a page. The first read after updating to this version starts the
	 * list with every form that exists: a page cache may still be serving one of them, and that page
	 * will not be rendered again (so never marked) until the cache expires. A lead must not be lost
	 * to that.
	 *
	 * @return string[]
	 */
	private static function page_keys() {
		$stored = get_option( self::PAGE_KEYS_OPTION, null );
		if ( is_array( $stored ) ) {
			return $stored;
		}
		$forms  = get_option( self::OPTION, array() );
		$stored = is_array( $forms ) ? array_map( 'strval', array_keys( $forms ) ) : array();
		update_option( self::PAGE_KEYS_OPTION, $stored, true );
		return $stored;
	}

	/** Whether this form has been shown on a page. */
	public static function is_on_page( $key ) {
		return in_array( (string) $key, self::page_keys(), true );
	}

	/** Remember that a page showed this form. Writes only the first time. */
	public static function mark_on_page( $key ) {
		$key  = (string) $key;
		$keys = self::page_keys();
		if ( '' === $key || in_array( $key, $keys, true ) ) {
			return;
		}
		$keys[] = $key;
		update_option( self::PAGE_KEYS_OPTION, $keys, true );
	}

	public static function save( $record ) {
		if ( ! is_array( $record ) || ! isset( $record['key'] ) ) {
			return new WP_Error( 'sitestaffr_form_no_key', __( 'A form needs a key.', 'sitestaffr' ) );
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

		$existing = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
		$merged   = array_merge( self::blank(), $existing, $record );

		// Custom CSS that would break out of its wrapper is refused, not silently emptied: the
		// owner typed it and needs to know it did not take.
		$look = isset( $merged['look'] ) && is_array( $merged['look'] ) ? $merged['look'] : array();
		$css  = self::sanitize_css( isset( $look['custom_css'] ) ? $look['custom_css'] : '' );
		if ( is_wp_error( $css ) ) {
			return $css;
		}

		$stored[ $key ] = self::sanitize_record( $key, $merged );

		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * Remove a form. Buttons pointing at it are left alone rather than rewritten: a dangling key
	 * resolves to null in SiteStaffr_Buttons::resolve_form(), and collected_fields() falls back to
	 * the button's legacy contact_fields. The owner sees an empty selector, not a silent
	 * reassignment.
	 *
	 * @return bool True when a record was removed.
	 */
	public static function delete( $key ) {
		$key    = (string) $key;
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) ) {
			return false;
		}

		unset( $stored[ $key ] );
		update_option( self::OPTION, $stored );

		return true;
	}

	/**
	 * The buttons pointing at this form, as { key, label } in button order.
	 *
	 * Derived, never stored: a stored count would drift the first time a button was deleted
	 * outside this class.
	 */
	public static function used_by( $key ) {
		$key = (string) $key;
		$out = array();

		if ( '' === $key || ! class_exists( 'SiteStaffr_Buttons' ) ) {
			return $out;
		}

		foreach ( SiteStaffr_Buttons::all() as $button_key => $button ) {
			if ( isset( $button['form'] ) && (string) $button['form'] === $key ) {
				$out[] = array(
					'key'   => (string) $button_key,
					'label' => isset( $button['label'] ) ? (string) $button['label'] : (string) $button_key,
				);
			}
		}

		return $out;
	}

	/** @param string $lang A page language (#701); '' resolves the owner's own words, as before. */
	public static function resolved_fields( $form, $lang = '' ) {
		$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();

		return SiteStaffr_Form_Fields::resolve_all( $fields, $lang );
	}

	public static function instructions_text( $form ) {
		if ( ! isset( $form['instructions'] ) || ! is_array( $form['instructions'] ) ) {
			return '';
		}

		$lines = array();

		foreach ( $form['instructions'] as $entry ) {
			if ( empty( $entry['enabled'] ) || ! isset( $entry['text'] ) ) {
				continue;
			}
			$lines[] = trim( (string) $entry['text'] );
		}

		return implode( "\n\n", $lines );
	}

	/**
	 * The opening line this form should use.
	 *
	 * ⚠️ **An automatic greeting has to end in the form's first question.** Text chat renders its
	 * greeting client-side and makes no server call until the visitor sends something, so a
	 * greeting that only announces itself leaves the visitor with nothing to answer and the
	 * conversation never starts. Asking outright also spends the one turn where a visitor is
	 * most willing to answer, instead of on a preamble they have to acknowledge.
	 */
	public static function resolved_greeting( $form, $lang = '' ) {
		$own    = self::words_for( $form, $lang )['greeting'];
		$fields = self::resolved_fields( $form, $lang );
		if ( empty( $fields ) ) {
			return $own;
		}

		// An owner's intro that asks nothing is completed with the first question too.
		return SiteStaffr_Buttons::lead_into_first_question(
			'' !== $own ? $own : self::text( 'opener', $lang, SiteStaffr_Buttons::DEFAULT_GREETING_OPENER ),
			$fields[0]['question'],
			$lang
		);
	}

	/** SiteStaffr's own word in a page language, or $fallback (today's __() text). */
	public static function text( $key, $lang, $fallback ) {
		return class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::text( $key, (string) $lang, $fallback ) : $fallback;
	}

	/**
	 * ⚠️ Defaults may never mention SiteStaffr — see
	 * {@see SiteStaffr_Button_Widget::card_copy()} for the incident that rule comes from.
	 */
	public static function card_copy( $form, $lang = '' ) {
		$words = self::words_for( $form, $lang );

		return array(
			'heading' => $words['card_heading'],
			'title'   => $words['title'],
			'message' => $words['message'],
		);
	}

	/**
	 * Custom CSS as it may be stored and printed (#466).
	 *
	 * It is printed inside `<style>.sitestaffr-form--{key}{ ... }</style>`, so the two ways out
	 * are closing the element and closing the wrapper. Both are closed here, and the checks run
	 * on the text that will actually be stored, because that is what the browser will parse:
	 *
	 * - `<` is removed outright (CSS never needs it), so the element cannot be closed.
	 * - Backslashes are removed outright. CSS escapes (`\6a avascript:`) are the only way to
	 *   spell a blocked word past a text filter, and an owner's stylesheet rarely needs them.
	 * - Comments are removed, including an unterminated one, so a `{` or `}` hidden in a comment
	 *   cannot throw off the brace count and a comment cannot split a blocked word.
	 * - `@import`, `expression(`, `javascript:`, `vbscript:`, `behavior:` and `-moz-binding` are
	 *   removed. This runs in a loop until the text stops changing, because one pass can rebuild
	 *   a word (`javajavascript:script:` becomes `javascript:` after a single strip). A `url()`
	 *   pointing at an image or font is allowed; script URLs cannot survive the strip above.
	 * - Braces must balance, counted the way a browser reads CSS: braces inside a quoted string
	 *   do not count, and neither do braces inside an unquoted `url()`, which browsers read as
	 *   one token. A string left open at the end, or braces inside an unquoted `url()`, are
	 *   refused rather than guessed at. Depth never goes below zero.
	 *
	 * Only `unfiltered_html` users may change it at all (guard_custom_css()). The wrapper is NOT
	 * containment: a nested selector with `&` can match elements outside
	 * the form. It is a convenience for an administrator who is allowed to publish raw HTML anyway.
	 * The hard boundary is that `<` is stripped, so CSS cannot leave its `<style>` element.
	 *
	 * @return string|WP_Error
	 */
	public static function sanitize_css( $css ) {
		// A form feed is a newline to a CSS parser, so it ends a string like one. Fold it in with the
		// other line breaks before the brace count below, or `"<FF>}body{...}.x{"` would count as one
		// quoted string while a browser reads it as a closing brace and a rule outside the wrapper.
		$css = str_replace( array( "\r\n", "\r", "\f" ), "\n", (string) $css );

		do {
			$before = $css;
			$css    = str_replace( array( '<', '\\' ), '', $css );
			$css    = (string) preg_replace( '~/\*.*?(?:\*/|\z)~s', '', $css );
			$css    = (string) preg_replace( '/@import[^;]*;?/i', '', $css );
			$css    = (string) preg_replace( '/expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding/i', '', $css );
		} while ( $css !== $before );

		$css = trim( $css );

		if ( strlen( $css ) > self::MAX_CSS ) {
			return new WP_Error(
				'sitestaffr_form_css_long',
				/* translators: %d: maximum number of characters. */
				sprintf( __( 'Custom CSS can be up to %d characters.', 'sitestaffr' ), self::MAX_CSS )
			);
		}

		$unpaired = new WP_Error( 'sitestaffr_form_css_braces', __( 'Custom CSS has a { or } without its pair.', 'sitestaffr' ) );

		// An unquoted url( ... ) is one token to a browser, so a brace or quote inside it is
		// invisible to the browser but visible to the counter below (a stray quote would start a
		// string there that the browser never sees). Refuse it.
		if ( preg_match( '/url\(\s*(?!["\'])[^)]*[{}"\']/i', $css ) ) {
			return $unpaired;
		}

		$depth  = 0;
		$length = strlen( $css );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $css[ $i ];

			if ( '"' === $char || "'" === $char ) {
				// A string ends at its closing quote, or at a newline (a browser drops a broken
				// string there). Open at the very end of the CSS would swallow the wrapper's
				// closing brace, so that is refused.
				$closed = false;
				for ( $i++; $i < $length; $i++ ) {
					if ( $css[ $i ] === $char || "\n" === $css[ $i ] ) {
						$closed = true;
						break;
					}
				}
				if ( ! $closed ) {
					return $unpaired;
				}
			} elseif ( '{' === $char ) {
				$depth++;
			} elseif ( '}' === $char ) {
				$depth--;
				if ( $depth < 0 ) {
					return $unpaired;
				}
			}
		}
		if ( 0 !== $depth ) {
			return $unpaired;
		}

		return $css;
	}

	/** Up to MAX_NOTIFY valid, unique addresses from a comma, semicolon or space separated list. */
	public static function parse_emails( $raw ) {
		$out  = array();
		$seen = array();

		foreach ( preg_split( '/[\s,;]+/', (string) $raw ) as $part ) {
			$email = sanitize_email( $part );
			if ( '' === $email || ! is_email( $email ) || isset( $seen[ strtolower( $email ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $email ) ] = true;
			$out[]                        = $email;
			if ( count( $out ) >= self::MAX_NOTIFY ) {
				break;
			}
		}

		return $out;
	}

	public static function notify_recipients( $form ) {
		return self::parse_emails( isset( $form['notify_email'] ) ? $form['notify_email'] : '' );
	}

	/**
	 * The thank-you heading and message, with the same defaults the chat card uses.
	 * ⚠️ Defaults may never mention SiteStaffr (see SiteStaffr_Button_Widget::card_copy()).
	 */
	public static function thank_you( $form, $lang = '' ) {
		$copy = self::card_copy( is_array( $form ) ? $form : array(), $lang );

		return array(
			'title'   => '' !== $copy['title'] ? $copy['title'] : self::text( 'thanks_title', $lang, __( "You're all set", 'sitestaffr' ) ),
			'message' => '' !== $copy['message'] ? $copy['message'] : self::text( 'thanks_message', $lang, __( "Thanks, we've got your details and someone will be in touch soon.", 'sitestaffr' ) ),
		);
	}

	/** The look the renderer uses: stored choices, with "Send" and the brand color as defaults. */
	public static function look( $form, $lang = '' ) {
		$look = self::sanitize_look( isset( $form['look'] ) ? $form['look'] : array() );

		// #701: the button's words follow the page; its look does not.
		if ( class_exists( 'SiteStaffr_Page_Language' ) && '' !== SiteStaffr_Page_Language::owner_slot( (string) $lang ) ) {
			$look['button_text'] = self::words_for( $form, $lang )['button_text'];
		}
		if ( '' === $look['button_text'] ) {
			$look['button_text'] = self::text( 'send', $lang, __( 'Send', 'sitestaffr' ) );
		}
		if ( '' === $look['button_color'] && class_exists( 'SiteStaffr_Brand' ) ) {
			$brand                = strtolower( (string) SiteStaffr_Brand::primary() );
			$look['button_color'] = preg_match( '/^#[0-9a-f]{6}$/', $brand ) ? $brand : '';
		}

		return $look;
	}

	/** A sanitized copy of an unsaved record, for the admin preview. Never stored. */
	public static function clean( $record ) {
		$record = is_array( $record ) ? $record : array();
		$key    = isset( $record['key'] ) ? (string) $record['key'] : '';
		if ( is_wp_error( self::validate_key( $key ) ) ) {
			$key = 'preview';
		}

		return self::sanitize_record( $key, array_merge( self::blank(), $record ) );
	}

	/**
	 * Keep the stored custom CSS unless the current user may write raw HTML (#466). The rest of
	 * the look still saves, so an editor without the capability can change colors and labels.
	 */
	public static function guard_custom_css( $record, $existing, $allowed ) {
		if ( $allowed || ! is_array( $record ) ) {
			return $record;
		}

		$old = ( is_array( $existing ) && isset( $existing['look']['custom_css'] ) ) ? (string) $existing['look']['custom_css'] : '';

		if ( ! isset( $record['look'] ) || ! is_array( $record['look'] ) ) {
			$record['look'] = is_array( $existing ) && isset( $existing['look'] ) ? $existing['look'] : self::blank_look();
		}
		$record['look']['custom_css'] = $old;

		return $record;
	}

	/**
	 * The form fields that ride along in the signed `business_info` payload.
	 *
	 * ⚠️ **The middleware receives RESOLVED descriptors, never a type registry.** Field behavior
	 * is decided here, in one library, and travels as data — which is what stops the middleware
	 * from growing yet another list of field names to fall out of sync (spec §11).
	 *
	 * `format` is emitted alongside the new shape on purpose: a middleware revision that predates
	 * Guided Forms reads only `format` and keeps working, so the two repos stay independently
	 * deployable rather than needing a lockstep release.
	 */
	public static function request_payload( $form, $lang = '' ) {
		$wire = SiteStaffr_Form_Fields::wire( self::resolved_fields( $form, $lang ) );

		if ( empty( $wire ) ) {
			return array();
		}

		return array(
			'button_contact_fields' => $wire,
			'form_name'             => isset( $form['name'] ) ? (string) $form['name'] : '',
			'form_off_topic'        => isset( $form['off_topic'] ) ? (string) $form['off_topic'] : 'brief',
		);
	}

	private static function hydrate( $key, $record ) {
		$record = array_merge( self::blank(), is_array( $record ) ? $record : array() );

		$record['key']        = $key;
		$record['completion'] = array_merge(
			self::blank()['completion'],
			is_array( $record['completion'] ) ? $record['completion'] : array()
		);

		$record['look'] = array_merge(
			self::blank_look(),
			is_array( $record['look'] ) ? $record['look'] : array()
		);

		return $record;
	}

	private static function sanitize_record( $key, $record ) {
		$clean = self::blank();

		$clean['key']          = $key;
		$clean['name']         = self::bounded( isset( $record['name'] ) ? $record['name'] : '', self::MAX_NAME );
		$clean['greeting']     = self::bounded( isset( $record['greeting'] ) ? $record['greeting'] : '', self::MAX_GREETING );
		$clean['card_heading'] = self::bounded( isset( $record['card_heading'] ) ? $record['card_heading'] : '', self::MAX_COPY );

		$completion          = isset( $record['completion'] ) && is_array( $record['completion'] )
			? $record['completion']
			: array();
		$clean['completion'] = array(
			'title'   => self::bounded( isset( $completion['title'] ) ? $completion['title'] : '', self::MAX_COPY ),
			'message' => self::bounded( isset( $completion['message'] ) ? $completion['message'] : '', self::MAX_COPY ),
		);

		$off_topic          = isset( $record['off_topic'] ) ? sanitize_key( $record['off_topic'] ) : 'brief';
		$clean['off_topic'] = in_array( $off_topic, self::OFF_TOPIC_MODES, true ) ? $off_topic : 'brief';

		$clean['fields'] = self::sanitize_fields( isset( $record['fields'] ) ? $record['fields'] : array() );

		$clean['instructions'] = self::sanitize_instructions(
			isset( $record['instructions'] ) ? $record['instructions'] : array()
		);

		$clean['look']         = self::sanitize_look( isset( $record['look'] ) ? $record['look'] : array() );
		$clean['notify_email'] = implode( ', ', self::parse_emails( isset( $record['notify_email'] ) ? $record['notify_email'] : '' ) );
		$clean['i18n']         = self::sanitize_i18n( isset( $record['i18n'] ) ? $record['i18n'] : array() );

		return $clean;
	}

	/** The form-level second-language words: supported languages only, each bounded like its twin. */
	private static function sanitize_i18n( $i18n ) {
		$out = array();
		if ( ! is_array( $i18n ) || ! class_exists( 'SiteStaffr_Page_Language' ) ) {
			return $out;
		}
		foreach ( SiteStaffr_Page_Language::SUPPORTED as $lang ) {
			$raw = isset( $i18n[ $lang ] ) && is_array( $i18n[ $lang ] ) ? $i18n[ $lang ] : array();
			$one = array();
			foreach ( self::I18N_COPY as $name => $limit ) {
				$value = self::bounded( isset( $raw[ $name ] ) ? $raw[ $name ] : '', $limit );
				if ( '' !== $value ) {
					$one[ $name ] = $value;
				}
			}
			$completion = isset( $raw['completion'] ) && is_array( $raw['completion'] ) ? $raw['completion'] : array();
			foreach ( array( 'title', 'message' ) as $name ) {
				$value = self::bounded( isset( $completion[ $name ] ) ? $completion[ $name ] : '', self::MAX_COPY );
				if ( '' !== $value ) {
					$one['completion'][ $name ] = $value;
				}
			}
			if ( $one ) {
				$out[ $lang ] = $one;
			}
		}
		return $out;
	}

	/** A field's second-language label and options; options never outnumber the main list. */
	private static function sanitize_field_i18n( $i18n, $type, $main_options ) {
		$out = array();
		if ( ! is_array( $i18n ) || ! class_exists( 'SiteStaffr_Page_Language' ) ) {
			return $out;
		}
		foreach ( SiteStaffr_Page_Language::SUPPORTED as $lang ) {
			$raw = isset( $i18n[ $lang ] ) && is_array( $i18n[ $lang ] ) ? $i18n[ $lang ] : array();
			$one = array();

			$label = self::bounded( isset( $raw['label'] ) ? $raw['label'] : '', 'checkbox' === $type ? self::MAX_CHECKBOX_LABEL : self::MAX_LABEL );
			if ( '' !== $label ) {
				$one['label'] = $label;
			}

			if ( 'choice' === $type && isset( $raw['options'] ) && is_array( $raw['options'] ) && $main_options ) {
				$options = array();
				foreach ( array_slice( array_values( $raw['options'] ), 0, count( $main_options ) ) as $option ) {
					$options[] = self::bounded( is_scalar( $option ) ? $option : '', 80 );
				}
				if ( '' !== implode( '', $options ) ) {
					$one['options'] = $options;
				}
			}

			if ( $one ) {
				$out[ $lang ] = $one;
			}
		}
		return $out;
	}

	private static function sanitize_look( $look ) {
		$look  = is_array( $look ) ? $look : array();
		$clean = self::blank_look();

		$clean['button_text'] = self::bounded( isset( $look['button_text'] ) ? $look['button_text'] : '', self::MAX_BUTTON_TEXT );

		$clean['button_color'] = self::normalize_hex( isset( $look['button_color'] ) ? $look['button_color'] : '' );

		$clean['corners']      = self::look_choice( $look, 'corners', self::CORNERS );
		$clean['labels']       = self::look_choice( $look, 'labels', self::LABEL_MODES );
		$clean['style']        = self::look_choice( $look, 'style', self::FORM_STYLES );
		$clean['background']   = self::look_choice( $look, 'background', self::BACKGROUNDS );
		$clean['fields']       = self::look_choice( $look, 'fields', self::FIELD_MODES );
		$clean['button_shape'] = self::look_choice( $look, 'button_shape', self::BUTTON_SHAPES );
		$clean['button_case']  = self::look_choice( $look, 'button_case', self::BUTTON_CASES );
		$clean['button_size']  = self::look_choice( $look, 'button_size', self::BUTTON_SIZES );
		$clean['spacing']      = self::look_choice( $look, 'spacing', self::SPACINGS );
		$clean['button_wide']  = isset( $look['button_wide'] ) && filter_var( $look['button_wide'], FILTER_VALIDATE_BOOLEAN );

		$colors = isset( $look['colors'] ) && is_array( $look['colors'] ) ? $look['colors'] : array();
		foreach ( self::COLOR_KEYS as $color_key ) {
			$clean['colors'][ $color_key ] = self::normalize_hex( isset( $colors[ $color_key ] ) ? $colors[ $color_key ] : '' );
		}

		$css                 = self::sanitize_css( isset( $look['custom_css'] ) ? $look['custom_css'] : '' );
		$clean['custom_css'] = is_wp_error( $css ) ? '' : $css;

		return $clean;
	}

	/**
	 * Stored fields keep the OWNER's choices only — type, key, label, required and the type's own
	 * settings. Everything else about a field is behavior, and behavior is resolved on read from
	 * {@see SiteStaffr_Form_Fields}. Storing resolved behavior would freeze a form at the library
	 * version it was created against, so improving how a type asks for a value would reach new
	 * forms only.
	 */
	private static function sanitize_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$out  = array();
		$seen = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : SiteStaffr_Form_Fields::DEFAULT_TYPE;
			if ( ! SiteStaffr_Form_Fields::is_type( $type ) ) {
				$type = SiteStaffr_Form_Fields::DEFAULT_TYPE;
			}

			$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			if ( '' === $key ) {
				$key = SiteStaffr_Form_Fields::type( $type )['key'];
			}

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$entry = array(
				'type'     => $type,
				'key'      => $key,
				'label'    => self::bounded( isset( $field['label'] ) ? $field['label'] : '', 'checkbox' === $type ? self::MAX_CHECKBOX_LABEL : self::MAX_LABEL ),
				'required' => ! isset( $field['required'] ) || ! empty( $field['required'] ),
			);

			// Only the settings this type actually declares survive, and each is bounded by
			// SiteStaffr_Form_Fields rather than here — one place decides what a type means.
			$defaults = SiteStaffr_Form_Fields::type( $type )['settings'];
			if ( ! empty( $defaults ) ) {
				$raw               = isset( $field['settings'] ) && is_array( $field['settings'] )
					? $field['settings']
					: array();
				$entry['settings'] = SiteStaffr_Form_Fields::resolve( array_merge( $entry, array( 'settings' => $raw ) ) )['settings'];
			}

			$i18n = self::sanitize_field_i18n(
				isset( $field['i18n'] ) ? $field['i18n'] : array(),
				$type,
				isset( $entry['settings']['options'] ) && 'choice' === $type ? $entry['settings']['options'] : array()
			);
			if ( $i18n ) {
				$entry['i18n'] = $i18n;
			}

			$out[] = $entry;

			if ( count( $out ) >= self::MAX_FIELDS ) {
				break;
			}
		}

		return $out;
	}

	private static function bounded( $value, $limit ) {
		$value = sanitize_text_field( (string) $value );

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
	}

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

			$text = wp_strip_all_tags( (string) $entry['text'] );
			if ( '' === trim( $text ) ) {
				continue;
			}

			// Same limits as a button's instructions: owner prompt text crowds out the base rules.
			$text  = function_exists( 'mb_substr' )
				? mb_substr( $text, 0, SiteStaffr_Buttons::MAX_INSTRUCTION )
				: substr( $text, 0, SiteStaffr_Buttons::MAX_INSTRUCTION );
			$seen += strlen( $text );

			if ( $seen > SiteStaffr_Buttons::MAX_INSTRUCTIONS ) {
				break;
			}

			$out[] = array(
				'id'      => isset( $entry['id'] ) && '' !== $entry['id']
					? sanitize_key( $entry['id'] )
					: 'f' . substr( md5( $text . microtime() . wp_rand() ), 0, 12 ),
				'text'    => $text,
				'enabled' => ! isset( $entry['enabled'] ) || ! empty( $entry['enabled'] ),
			);
		}

		return $out;
	}

	/**
	 * Turn every button's declared `contact_fields` into a form, once.
	 *
	 * ⚠️ **Buttons keep working untouched and no owner action is required** — that is success
	 * criterion 3. A button with no declared fields is unaffected and gets no form. A button that
	 * declares fields gets a form of the same name, keeps its own `contact_fields` exactly as
	 * stored, and gains a `form` pointer; the payload prefers the form, so the two cannot
	 * disagree, and the untouched copy is what makes the migration reversible.
	 *
	 * Idempotent, and guarded by its own option rather than by "are there any forms?" — an owner
	 * who deletes every migrated form must not have them silently recreated on the next load.
	 *
	 * @return int Number of forms created.
	 */
	public static function migrate_from_buttons() {
		if ( get_option( self::MIGRATED_OPTION ) ) {
			return 0;
		}

		// ⚠️ **Claim the flag BEFORE doing the work, not after.** This runs from SiteStaffr::run()
		// on every request, so two concurrent post-upgrade requests both ran the loop, and the loop
		// does not skip a button that already has a form: the second minted a duplicate form and
		// repointed the button at it. A mid-loop fatal did the same. Same order as
		// SiteStaffr_Leads::backfill_existing().
		//
		// The trade: a crash mid-loop leaves the remaining buttons unmigrated, which is safe because
		// they still collect from their own untouched `contact_fields`.
		update_option( self::MIGRATED_OPTION, 1 );

		$created = 0;

		foreach ( SiteStaffr_Buttons::all() as $button_key => $button ) {
			if ( ! empty( $button['form'] ) ) {
				continue;
			}

			$fields = isset( $button['contact_fields'] ) && is_array( $button['contact_fields'] )
				? $button['contact_fields']
				: array();

			if ( empty( $fields ) ) {
				continue;
			}

			$form_key = self::unique_key( $button_key );

			$mapped = array();
			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) || empty( $field['key'] ) ) {
					continue;
				}

				$key = sanitize_key( $field['key'] );

				$mapped[] = array(
					'type'     => SiteStaffr_Form_Fields::type_from_legacy(
						isset( $field['format'] ) ? $field['format'] : '',
						$key
					),
					'key'      => $key,
					'label'    => isset( $field['label'] ) ? (string) $field['label'] : '',
					// Legacy fields could not be marked optional, so all were implicitly required.
					'required' => true,
				);
			}

			if ( empty( $mapped ) ) {
				continue;
			}

			$label = isset( $button['label'] ) && '' !== $button['label'] ? $button['label'] : $button_key;

			$saved = self::save(
				array(
					'key'      => $form_key,
					'name'     => $label,
					'fields'   => $mapped,
					// The button keeps its copy and `resolved_greeting()` prefers it, so nothing changes for a visitor.
					'greeting' => isset( $button['greeting'] ) ? (string) $button['greeting'] : '',
				)
			);

			if ( is_wp_error( $saved ) ) {
				continue;
			}

			SiteStaffr_Buttons::save(
				array(
					'key'  => $button_key,
					'form' => $form_key,
				)
			);

			$created++;
		}

		return $created;
	}

	private static function unique_key( $base ) {
		$base = sanitize_key( (string) $base );
		$base = preg_replace( '/[^a-z0-9-]/', '-', $base );
		$base = trim( (string) $base, '-' );

		if ( '' === $base ) {
			$base = 'form';
		}

		$base   = substr( $base, 0, self::MAX_KEY_LENGTH );
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		if ( ! isset( $stored[ $base ] ) ) {
			return $base;
		}

		for ( $n = 2; $n < 100; $n++ ) {
			$candidate = substr( $base, 0, self::MAX_KEY_LENGTH - 3 ) . '-' . $n;
			if ( ! isset( $stored[ $candidate ] ) ) {
				return $candidate;
			}
		}

		return $base . '-' . wp_rand( 100, 999 );
	}
}
