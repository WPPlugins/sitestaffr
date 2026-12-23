<?php
/**
 * The chat panel's five looks over one set of controls (#395).
 *
 * A look is a bundle of starting values. The owner's own changes are listed in
 * `panel_overrides` and win over the look. A look sets the style (STYLE_KEYS): switching
 * looks replaces the owner's style changes, after the screen asks (#598, replacing the
 * 1.60 rule that they survived a switch). Color, logo, font and common questions
 * (KEPT_KEYS) never change with a look. Header style, message shapes and labels are not
 * controls: the stylesheet derives them from `data-ssp-look`.
 *
 * New keys rather than the 1.56 `chat_*` ones, because the legacy panel still reads
 * those until the owner saves the new controls (see is_enabled()).
 *
 * @package SiteStaffr
 * @since   1.60.0
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'SITESTAFFR_PANEL_TEST' ) ) {
	exit;
}

class SiteStaffr_Panel_Look {

	/** `panel_version` at or above this renders the new panel. */
	const VERSION = 1;

	/**
	 * Common questions' look value until 1.69: build them from the site's pages. Since #598 the
	 * questions start empty and the pages only offer ideas the owner adds by hand, so a stored
	 * sentinel now means none. Starts with a NUL byte, which an owner cannot type and sanitize()
	 * strips from anything they write, so a question the owner writes as "suggested" is never
	 * mistaken for it.
	 */
	const SUGGESTED = "\0suggested";

	/** The named corner sizes, in px (the stylesheet's --ss-radius). */
	const CORNER_PX = array( 'square' => 2, 'soft' => 10, 'round' => 20 );

	const LOOK_NAMES = array( 'front_desk', 'concierge', 'workshop', 'quick_sheet', 'talk_now', 'poster', 'blueprint', 'sketch', 'lobby', 'atrium' );

	/** Order matters: the admin grid and the "every look defines every control" test use it. */
	const CONTROL_KEYS = array( 'panel_color', 'panel_background', 'panel_corners', 'panel_font', 'panel_mark', 'panel_start', 'panel_phone', 'panel_questions', 'panel_hours', 'panel_beside',
		'panel_bg_color', 'panel_header', 'panel_buttons', 'panel_visitor', 'panel_assistant', 'panel_text',
		'panel_greeting', 'panel_talk', 'panel_talk_note', 'panel_type', 'panel_type_note', 'panel_phone_line',
		'panel_questions_fill', 'panel_questions_hidden', 'panel_questions_kept', 'panel_desktop', 'panel_blend', 'panel_heading', 'panel_picture' );

	/** What a look sets: "N changes from <look>" counts these, and Back to <look> or another look replaces them. */
	const STYLE_KEYS = array( 'panel_background', 'panel_corners', 'panel_start', 'panel_phone', 'panel_hours', 'panel_beside', 'panel_bg_color', 'panel_header', 'panel_buttons', 'panel_visitor', 'panel_assistant', 'panel_text' );

	/**
	 * What never changes with a look (#598): the brand window's color, logo and font, and the owner's questions.
	 * On computers (#626) too: Side panel works with every look, so choosing another look keeps it.
	 */
	const KEPT_KEYS = array( 'panel_color', 'panel_font', 'panel_mark', 'panel_questions', 'panel_greeting', 'panel_talk', 'panel_talk_note', 'panel_type', 'panel_type_note', 'panel_phone_line', 'panel_questions_fill', 'panel_questions_hidden', 'panel_questions_kept', 'panel_desktop', 'panel_blend', 'panel_heading', 'panel_picture' );

	/**
	 * The owner's own colors (#609, round 3 mockup 1): '' leaves the look's (or the main color), a hex is
	 * the owner's. The header also takes 'main', the main color. A look sets each, so each counts as a change.
	 */
	const COLOR_KEYS = array( 'panel_bg_color', 'panel_header', 'panel_buttons', 'panel_visitor', 'panel_assistant', 'panel_text' );

	/** The owner's words on the first screen (#609, mockup 4), with their longest length. '' keeps the look's own. */
	const WORD_LIMITS = array( 'panel_greeting' => 40, 'panel_talk' => 24, 'panel_talk_note' => 40, 'panel_type' => 24, 'panel_type_note' => 40 );

	/**
	 * The owner's words for the site's second language (#703, mockup 2), stored beside the main ones as
	 * panel_<lang>_<word> ("panel_es_greeting") and panel_<lang>_questions. '' shows SiteStaffr's own.
	 */
	public static function second_key( $lang, $key ) {
		return 'panel_' . $lang . '_' . substr( $key, strlen( 'panel_' ) );
	}

	/** Every key the second-language words are stored under, for each language SiteStaffr carries. */
	public static function language_keys() {
		$keys = array();
		$langs = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::SUPPORTED : array();
		foreach ( $langs as $lang ) {
			foreach ( array_merge( array_keys( self::WORD_LIMITS ), array( 'panel_questions' ) ) as $key ) {
				$keys[] = self::second_key( $lang, $key );
			}
		}
		return $keys;
	}

	/** The owner's words for one language as stored, '' where there are none: what the Chat Window tab starts from. */
	public static function language_values( array $settings, $lang ) {
		$out = array();
		foreach ( array_merge( array_keys( self::WORD_LIMITS ), array( 'panel_questions' ) ) as $key ) {
			$name         = self::second_key( $lang, $key );
			$out[ $name ] = isset( $settings[ $name ] ) && is_string( $settings[ $name ] ) ? $settings[ $name ] : '';
		}
		return $out;
	}

	/** The font list beyond the theme's own (#609): system stacks only, nothing is downloaded. */
	const FONT_STACKS = array(
		'serif' => 'Georgia, "Times New Roman", serif',
		'mono'  => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
	);

	/** Most asked questions an owner can hide at once (#622). */
	const MAX_HIDDEN = 12;

	/** Text must reach this contrast on the owner's colors (WCAG AA for body text). */
	const MIN_CONTRAST = 4.5;

	const ENUMS = array(
		'panel_background' => array( 'light', 'tinted', 'dark' ),
		'panel_corners'    => array( 'site', 'square', 'soft', 'round' ),
		// 'site' is the font Match my site read from the headings (#395); 'text' its body text font (#820).
		'panel_font'       => array( 'site', 'text', 'clean', 'serif', 'mono' ),
		// The business name and the greeting: in the window's font, or in the site's heading font (#820).
		'panel_heading'    => array( 'same', 'site' ),
		'panel_mark'       => array( 'logo', 'initial', 'none' ),
		'panel_start'      => array( 'talk_type', 'voice_first', 'main_actions' ),
		'panel_phone'      => array( 'full', 'sheet' ),
		'panel_hours'      => array( 'on', 'off' ),
		// Beside the assistant's replies (#609): the Brand logo, the initial, or nothing. Never a photo (2026-09-27).
		'panel_beside'     => array( 'none', 'logo', 'initial' ),
		'panel_phone_line' => array( 'on', 'off' ),
		// Open spots in Common questions fill with what visitors ask most (#622, round 1 mockup 9).
		'panel_questions_fill' => array( 'on', 'off' ),
		// On computers (#626, round 2 mockup 6): the floating window, or full height at the side of the chat button.
		'panel_desktop'    => array( 'float', 'side' ),
	);

	/**
	 * From the approved gallery (assets/data.js window.CONCEPTS) and spec decision 1. Common questions start empty (#598).
	 * Poster, Blueprint and Sketch (#626) are Front Desk's settings with their own corners; Lobby and Atrium (#817) add a background, header or beside; the stylesheet draws the rest.
	 */
	const LOOKS = array(
		'front_desk'  => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'site', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'concierge'   => array( 'panel_color' => 'site', 'panel_background' => 'tinted', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'initial', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'workshop'    => array( 'panel_color' => 'site', 'panel_background' => 'dark', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'quick_sheet' => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'main_actions', 'panel_phone' => 'sheet', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'talk_now'    => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'voice_first', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'poster'      => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'blueprint'   => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'sketch'      => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'lobby'       => array( 'panel_color' => 'site', 'panel_background' => 'tinted', 'panel_corners' => 'soft', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'none', 'panel_bg_color' => '', 'panel_header' => 'main', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
		'atrium'      => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => '', 'panel_hours' => 'on', 'panel_beside' => 'logo', 'panel_bg_color' => '', 'panel_header' => '', 'panel_buttons' => '', 'panel_visitor' => '', 'panel_assistant' => '', 'panel_text' => '', 'panel_greeting' => '', 'panel_talk' => '', 'panel_talk_note' => '', 'panel_type' => '', 'panel_type_note' => '', 'panel_phone_line' => 'on', 'panel_questions_fill' => 'on', 'panel_questions_hidden' => '', 'panel_questions_kept' => '', 'panel_desktop' => 'float', 'panel_blend' => '', 'panel_heading' => 'same', 'panel_picture' => '' ),
	);

	/**
	 * Are Quick Sheet and the Half sheet choice offered to owners? On since 1.69.11 (#619): Mario
	 * checks every look on his own phone in one pass, so the iPhone gate of spec decision 6 is gone.
	 * A site can still hide them: add_filter( 'sitestaffr_panel_sheet_verified', '__return_false' );
	 */
	public static function sheet_verified() {
		return (bool) apply_filters( 'sitestaffr_panel_sheet_verified', true );
	}

	/**
	 * The look the setup wizard suggests for a kind of business (spec decision 1, "Suggested for").
	 * Keyword families are tried in this order and the first to match wins, so a "salon suite" is
	 * Concierge before "salon" can make it Quick Sheet. Quick Sheet is suggested only once the half
	 * sheet has passed the iPhone check (sheet_verified()); until then those businesses get Front Desk.
	 *
	 * Concierge and Talk Now read the business NAME only: a description is full of words that
	 * describe a service, not the business ("same-day emergency visits", "financial plans
	 * available" on a clinic page). Workshop and Quick Sheet may also read the description.
	 *
	 * @param string $name        Business name, in any case.
	 * @param string $description Optional description and profile text. It never makes a Concierge or a Talk Now.
	 * @return string A LOOK_NAMES value.
	 */
	public static function suggest_look( $name, $description = '' ) {
		$lower = static function ( $text ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		};
		$name  = $lower( $name );
		$both  = trim( $name . ' ' . $lower( $description ) );

		// Each family: its pattern, and whether it may read the description too. The /u flag makes
		// "café" one word, so a trailing accent does not defeat \b.
		$families = array(
			'concierge'   => array( '/\b(?:law|lawyers?|attorneys?|legal|cpa|accounting|accountants?|financial|wealth|architect(?:s|ure|ural)?|spa|salon suites?|fine dining)\b/u', false ),
			'workshop'    => array( '/\b(?:auto(?:motive|mobile)?|repair|roof\w*|hvac|plumb\w*|electric\w*|towing|contractors?|garage)\b/u', true ),
			'talk_now'    => array( '/\b(?:locksmith\w*|emergency|after.hours|storm)\b/u', false ),
			'quick_sheet' => array( '/\b(?:bakery|bakeries|restaurants?|cafes?|café|salons?|barber\w*|boutiques?|shops?|stores?)\b/u', true ),
		);

		foreach ( $families as $look => $family ) {
			if ( 1 === preg_match( $family[0], $family[1] ? $both : $name ) ) {
				return ( 'quick_sheet' !== $look || self::sheet_verified() ) ? $look : 'front_desk';
			}
		}

		return 'front_desk';
	}

	/**
	 * suggest_look() for this site: the business name first, because it is the strongest signal (a
	 * roofer whose profile mentions legal paperwork is still a roofer), then the name, description
	 * and Business Profile together (Concierge and Talk Now still read the name alone).
	 */
	public static function suggest_for_site() {
		$business = get_option( 'sitestaffr_settings', array() );
		$business = is_array( $business ) ? $business : array();
		$part     = static function ( $key ) use ( $business ) {
			return isset( $business[ $key ] ) && is_string( $business[ $key ] ) ? $business[ $key ] : '';
		};

		$by_name = self::suggest_look( $part( 'business_name' ) );
		if ( 'front_desk' !== $by_name ) {
			return $by_name;
		}

		// The Summary lives in its own option (the settings copy can lag behind it).
		$summary = get_option( 'sitestaffr_business_description', '' );
		$summary = is_string( $summary ) && '' !== $summary ? $summary : $part( 'business_context' );

		return self::suggest_look( $part( 'business_name' ), $summary . ' ' . $part( 'business_profile' ) );
	}

	/** The keys the owner changed by hand. */
	public static function overrides( array $settings ) {
		if ( empty( $settings['panel_overrides'] ) ) {
			return array();
		}
		$keys = array_map( 'trim', explode( ',', (string) $settings['panel_overrides'] ) );
		return array_values( array_intersect( self::CONTROL_KEYS, $keys ) );
	}

	/**
	 * The effective controls: the look's values, with every "yours" value on top.
	 *
	 * @return array panel_look plus every CONTROL_KEYS value.
	 */
	public static function resolve( array $settings ) {
		$look = isset( $settings['panel_look'] ) ? (string) $settings['panel_look'] : '';
		if ( ! in_array( $look, self::LOOK_NAMES, true ) || ( 'quick_sheet' === $look && ! self::sheet_verified() ) ) {
			$look = 'front_desk';
		}

		$values = self::LOOKS[ $look ];
		foreach ( self::overrides( $settings ) as $key ) {
			if ( array_key_exists( $key, $settings ) ) {
				$values[ $key ] = $settings[ $key ];
			}
		}

		if ( 'sheet' === $values['panel_phone'] && ! self::sheet_verified() ) {
			$values['panel_phone'] = 'full';
		}

		return array( 'panel_look' => $look ) + $values;
	}

	/**
	 * The owner's changes from the look, as STYLE_KEYS in order: what "N changes from <look>"
	 * counts and what choosing another look would replace. The same arithmetic as
	 * SiteStaffrPanel.model.changes(); tests/fixtures/panel-switch-cases.json holds both to it.
	 *
	 * @return string[]
	 */
	public static function changes( array $settings ) {
		$r    = self::resolve( $settings );
		$look = self::LOOKS[ $r['panel_look'] ];
		$out  = array();
		foreach ( self::STYLE_KEYS as $key ) {
			if ( (string) $r[ $key ] !== (string) $look[ $key ] ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Choose a look: its style replaces the owner's, and the KEPT_KEYS stay as they resolve now
	 * (SiteStaffrPanel.model.switchLook()). Each kept value is written down, and tagged the owner's
	 * where the new look would say otherwise, so no look can change it.
	 *
	 * @param array  $settings The settings as they stand.
	 * @param string $look     A LOOK_NAMES value.
	 * @return array The settings with the new look.
	 */
	public static function switch_look( array $settings, $look ) {
		$before = self::resolve( $settings );
		$next   = self::resolve( array_merge( $settings, array( 'panel_look' => $look, 'panel_overrides' => '' ) ) );
		$target = self::LOOKS[ $next['panel_look'] ];
		$yours  = array();

		$settings['panel_look'] = $next['panel_look'];
		foreach ( self::STYLE_KEYS as $key ) {
			$settings[ $key ] = $target[ $key ];
		}
		foreach ( self::KEPT_KEYS as $key ) {
			$settings[ $key ] = $before[ $key ];
			if ( 'panel_color' === $key ? 'site' !== $before[ $key ] : (string) $before[ $key ] !== (string) $target[ $key ] ) {
				$yours[] = $key;
			}
		}
		$settings['panel_overrides'] = implode( ',', array_values( array_intersect( self::CONTROL_KEYS, $yours ) ) );

		return $settings;
	}

	/** Back to <look>: the look's style again; color, logo, font and questions stay the owner's. */
	public static function back_to_look( array $settings ) {
		return self::switch_look( $settings, self::resolve( $settings )['panel_look'] );
	}

	/**
	 * Validate posted panel fields, keeping only what was posted (merge-safe over a stored
	 * option, like sanitize_chat_style()). A bad value falls back to Front Desk's.
	 */
	public static function sanitize( array $input ) {
		$out      = array();
		$defaults = self::LOOKS['front_desk'];

		if ( isset( $input['panel_look'] ) ) {
			$look              = sanitize_key( (string) $input['panel_look'] );
			$ok                = in_array( $look, self::LOOK_NAMES, true ) && ( 'quick_sheet' !== $look || self::sheet_verified() );
			$out['panel_look'] = $ok ? $look : 'front_desk';
		}

		foreach ( self::ENUMS as $key => $allowed ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$value = sanitize_key( (string) $input[ $key ] );
			// Corners in pixels from the slider, 0 to 24 (#609); a site font by its theme slug ("f-fraunces").
			if ( 'panel_corners' === $key && preg_match( '/^\d{1,2}$/', $value ) && (int) $value <= 24 ) {
				$out[ $key ] = (string) (int) $value;
				continue;
			}
			if ( 'panel_font' === $key && preg_match( '/^f-[a-z0-9-]{1,40}$/', $value ) ) {
				$out[ $key ] = $value;
				continue;
			}
			$ok          = in_array( $value, $allowed, true ) && ( 'sheet' !== $value || self::sheet_verified() );
			$out[ $key ] = $ok ? $value : $defaults[ $key ];
		}

		// The owner's colors (#609): a hex, or '' for the look's own; the header also takes the main color.
		foreach ( self::COLOR_KEYS as $key ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$raw = strtolower( trim( (string) $input[ $key ] ) );
			$hex = sanitize_hex_color( $raw );
			if ( 'panel_header' === $key && 'main' === $raw ) {
				$out[ $key ] = 'main';
			} else {
				$out[ $key ] = $hex ? self::long_hex( $hex ) : '';
			}
		}

		// The owner's words (#609): plain text, one line, no longer than the first screen has room for.
		foreach ( self::WORD_LIMITS as $key => $limit ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$text        = sanitize_text_field( str_replace( chr( 0 ), '', (string) $input[ $key ] ) );
			$out[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
		}

		$languages = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::SUPPORTED : array();
		foreach ( $languages as $lang ) {
			foreach ( self::WORD_LIMITS as $key => $limit ) {
				$name = self::second_key( $lang, $key );
				if ( isset( $input[ $name ] ) ) {
					$text         = sanitize_text_field( str_replace( chr( 0 ), '', (string) $input[ $name ] ) );
					$out[ $name ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
				}
			}
			$name = self::second_key( $lang, 'panel_questions' );
			if ( isset( $input[ $name ] ) ) {
				$out[ $name ] = self::question_lines( (string) $input[ $name ] );
			}
		}

		if ( isset( $input['panel_color'] ) ) {
			$hex                = sanitize_hex_color( strtolower( trim( (string) $input['panel_color'] ) ) );
			$out['panel_color'] = $hex ? $hex : 'site';
		}

		// The blend's second color (#808): a hex, 'deep' for Your color, deeper, or '' for one color.
		// The welcome picture (#820): a Media Library attachment ID, or '' for none.
		if ( isset( $input['panel_picture'] ) ) {
			$raw                  = trim( (string) $input['panel_picture'] );
			$out['panel_picture'] = preg_match( '/^[1-9]\d{0,9}$/', $raw ) ? $raw : '';
		}

		if ( isset( $input['panel_blend'] ) ) {
			$raw                = strtolower( trim( (string) $input['panel_blend'] ) );
			$hex                = sanitize_hex_color( $raw );
			$out['panel_blend'] = 'deep' === $raw ? 'deep' : ( $hex ? self::long_hex( $hex ) : '' );
		}

		if ( isset( $input['panel_questions'] ) ) {
			$raw = (string) $input['panel_questions'];
			if ( self::SUGGESTED === $raw ) {
				// The 1.60-1.68 "suggest from my pages" value: questions are only ever the owner's now (#598).
				$out['panel_questions'] = '';
			} else {
				$out['panel_questions'] = self::question_lines( $raw );
			}
		}

		// Most asked questions the owner hid (#622), and ones they kept and reworded: one per line, the newest kept when there are too many.
		foreach ( array( 'panel_questions_hidden', 'panel_questions_kept' ) as $list_key ) {
			if ( isset( $input[ $list_key ] ) ) {
				$lines = array();
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $input[ $list_key ] ) as $line ) {
					$line = sanitize_text_field( str_replace( chr( 0 ), '', $line ) );
					if ( '' !== $line && ! in_array( $line, $lines, true ) ) {
						$lines[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 80 ) : substr( $line, 0, 80 );
					}
				}
				$out[ $list_key ] = implode( "\n", array_slice( $lines, -self::MAX_HIDDEN ) );
			}
		}

		// panel_main_action is gone (#598): every value drew Call. A stored one stays where it is, unread.

		if ( isset( $input['panel_overrides'] ) ) {
			$keys                   = array_map( 'trim', explode( ',', (string) $input['panel_overrides'] ) );
			$out['panel_overrides'] = implode( ',', array_values( array_intersect( self::CONTROL_KEYS, array_unique( $keys ) ) ) );
		}

		if ( isset( $input['panel_version'] ) ) {
			// Refused while the redesign is off, so no save can switch a site over early.
			$out['panel_version'] = ( (int) $input['panel_version'] > 0 && self::redesign_enabled() ) ? self::VERSION : 0;
		}

		return $out;
	}

	/** The owner's common questions: plain text, three lines at most, 80 characters each. */
	private static function question_lines( $raw ) {
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = sanitize_text_field( str_replace( chr( 0 ), '', $line ) );
			if ( '' !== $line ) {
				$lines[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 80 ) : substr( $line, 0, 80 );
			}
		}
		return implode( "\n", array_slice( $lines, 0, 3 ) );
	}

	/**
	 * The redesign's master switch, on by default since Phase 8 (#395). On, the owner screen and the
	 * setup wizard offer the new panel; a site still renders the 1.59 chat window until its owner
	 * saves the new controls (is_enabled() needs panel_version). The filter turns the whole redesign
	 * off again: no new controls, the sanitizer refuses panel_version, the panel never renders.
	 */
	public static function redesign_enabled() {
		return (bool) apply_filters( 'sitestaffr_panel_redesign_enabled', true );
	}

	/**
	 * Does this site render the new panel? Only when the redesign is switched on AND the owner
	 * has saved the new controls (panel_version). In Phase 1 nothing else sets panel_version:
	 * the migration writes panel_* keys but never it, so until the owner's first save of the
	 * new controls the 1.59 panel renders untouched. Only two things set it: that save, and the
	 * setup wizard's "Use this look" (Task 6.4). Fresh installs do not: the activator seeds the
	 * look (Front Desk) but never panel_version, so a new site changes nothing until its owner saves.
	 */
	public static function is_enabled( array $settings ) {
		return self::redesign_enabled() && isset( $settings['panel_version'] ) && (int) $settings['panel_version'] >= self::VERSION;
	}

	/**
	 * The look as `data-ssp-*` attribute => value pairs (the new panel's counterpart to
	 * chat_style_attr_map(); a different prefix, so the two never meet on one element).
	 * Templates print the map, escaping at output.
	 *
	 * @return array<string,string>
	 */
	public static function attr_map( array $settings ) {
		$r    = self::resolve( $settings );
		$no_logo = '' === SiteStaffr_Widget_Settings_Provider::chat_logo_url();
		$mark    = ( 'logo' === $r['panel_mark'] && $no_logo ) ? 'initial' : $r['panel_mark'];
		$own     = self::own_colors( $settings );
		// An owner background reads as Light or Dark by its ink, so every look's dark-surface rules follow it.
		$bg = null === $own['dark'] ? $r['panel_background'] : ( $own['dark'] ? 'dark' : 'light' );
		$heading = '' !== self::heading_font( $r ) ? array( 'data-ssp-heading' => 'site' ) : array();
		return self::blend_attr( $settings, $r ) + $heading + array(
			'data-ssp-look'    => $r['panel_look'],
			'data-ssp-bg'      => $bg,
			'data-ssp-corners' => $r['panel_corners'],
			'data-ssp-font'    => in_array( $r['panel_font'], array( 'site', 'clean' ), true ) ? $r['panel_font'] : ( '' !== self::font_stack( $r['panel_font'] ) ? 'own' : 'site' ),
			'data-ssp-mark'    => $mark,
			'data-ssp-start'   => $r['panel_start'],
			'data-ssp-phone'   => $r['panel_phone'],
			// Without a logo, Logo beside the replies is the initial, as it is beside the name.
			'data-ssp-beside'  => ( 'logo' === $r['panel_beside'] && $no_logo ) ? 'initial' : $r['panel_beside'],
			'data-ssp-own'     => implode( ' ', $own['flags'] ),
			// Floating window or Side panel on computers (#626); phones ignore it.
			'data-ssp-place'   => $r['panel_desktop'],
		);
	}

	/**
	 * data-ssp-blend (#808): `on`, plus `header` when Header is Main color (the whole header blends) and
	 * `buttons` unless the owner gave the buttons a color of their own, which stays theirs.
	 *
	 * @param array $settings The settings.
	 * @param array $r        resolve() output.
	 * @return array<string,string> Empty for one color.
	 */
	private static function blend_attr( array $settings, array $r ) {
		if ( ! self::blend( $settings ) ) {
			return array();
		}
		$tokens = array( 'on' );
		if ( 'main' === $r['panel_header'] ) {
			$tokens[] = 'header';
		}
		if ( '' === (string) $r['panel_buttons'] ) {
			$tokens[] = 'buttons';
		}
		return array( 'data-ssp-blend' => implode( ' ', $tokens ) );
	}

	/**
	 * attr_map() as one escaped attribute string, for tests.
	 *
	 * @return string Leading-space-separated, each value escaped.
	 */
	public static function attrs( array $settings ) {
		$out = '';
		foreach ( self::attr_map( $settings ) as $name => $value ) {
			$out .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $out;
	}

	/**
	 * What Match my site knows about the owner's theme: the confirmed or block-theme color,
	 * font and corner radius, each empty/null when the theme does not say. An unconfirmed
	 * sample is never in it (SiteStaffr_Site_Style::effective()).
	 *
	 * @return array{color:string,font:string,radius:int|null}
	 */
	private static function site_style() {
		if ( ! class_exists( 'SiteStaffr_Site_Style' ) ) {
			return array( 'color' => '', 'font' => '', 'radius' => null );
		}

		return SiteStaffr_Site_Style::effective();
	}

	/**
	 * The brand "From my site" means: the theme's own color when Match my site has one, else
	 * Settings -> Brand. The black and salmon bugs were this choice made from the wrong place.
	 *
	 * @return string Hex color.
	 */
	public static function site_brand( $site = null ) {
		$site = null === $site ? self::site_style() : $site;

		return '' !== $site['color'] ? $site['color'] : SiteStaffr_Widget_Settings_Provider::chat_brand();
	}

	/**
	 * Corner radius for "Like my site": the theme's button radius, else the 1.59 panel's
	 * middle ground of 12px. Capped at 20px, the largest corner the owner can pick on purpose
	 * (Round): a pill-shaped button (48px) would otherwise round the whole panel into its text.
	 */
	public static function site_radius( $site = null ) {
		$site = null === $site ? self::site_style() : $site;

		return null === $site['radius'] ? 12 : min( 20, (int) $site['radius'] );
	}

	/**
	 * The name of the theme's font for "Like my site (DM Sans)": the first family of the stack Match my
	 * site read, unquoted. '' when the theme does not say.
	 */
	public static function site_font_name( $site = null ) {
		$site  = null === $site ? self::site_style() : $site;
		return self::first_family( $site['font'] );
	}

	/** The name of the site's body text font for "My site's text (Inter)" (#820). '' when it was not read. */
	public static function site_text_font_name( $site = null ) {
		$site = null === $site ? self::site_style() : $site;

		return self::first_family( isset( $site['text_font'] ) ? $site['text_font'] : '' );
	}

	/** The first family of a font stack, unquoted. */
	private static function first_family( $stack ) {
		return trim( trim( (string) strtok( (string) $stack, ',' ) ), " \t\"'" );
	}

	/** The site's heading font for the name and greeting when Headings is Like my site (#820), else ''. */
	private static function heading_font( array $r ) {
		return 'site' === $r['panel_heading'] ? self::site_style()['font'] : '';
	}

	/**
	 * The chat logo a Settings -> Brand icon would give (the brand window's unpublished Replace or "Use my
	 * WordPress logo", #598): that image, else the WordPress site icon, as SiteStaffr_Brand::icon_id()
	 * picks them. '' when there is none.
	 *
	 * @param int $icon_id An attachment ID, or 0 for the site icon.
	 */
	public static function icon_url( $icon_id ) {
		foreach ( array( absint( $icon_id ), (int) get_option( 'site_icon' ) ) as $id ) {
			if ( $id > 0 && wp_attachment_is_image( $id ) ) {
				return (string) wp_get_attachment_image_url( $id, 'thumbnail' );
			}
		}

		return '';
	}

	/**
	 * The panel's main color: the owner's pick, else "From my site".
	 *
	 * @param array      $settings The stored widget settings.
	 * @param array|null $site     Match my site's read, when the caller already has it.
	 * @return string Hex color.
	 */
	public static function brand( array $settings, $site = null ) {
		$r   = self::resolve( $settings );
		$hex = 'site' === $r['panel_color'] ? '' : sanitize_hex_color( (string) $r['panel_color'] );

		return $hex ? strtolower( $hex ) : self::site_brand( $site );
	}

	/**
	 * The launcher's fill and the ink on it, so Main color reaches the button as well as the panel.
	 * The fill is deepened when it is a mid-tone, as the panel's own brand is (text_safe_fill()).
	 *
	 * @return array{fill:string,ink:string}
	 */
	public static function launcher_colors( array $settings ) {
		$fill  = SiteStaffr_Widget_Settings_Provider::text_safe_fill( self::brand( $settings ) );
		$blend = self::blend( $settings );
		if ( $blend ) {
			// The details cut out of a filled icon sit near the button's middle.
			$blend['mid'] = self::mix( $blend['from'], $blend['to'], 0.5 );
		}

		return array(
			'fill'  => $fill,
			'ink'   => $blend ? $blend['ink'] : SiteStaffr_Widget_Settings_Provider::wcag_ink( $fill ),
			'blend' => $blend,
		);
	}

	/* ---------- The two-color blend (#808, round 2026-11-21 mockups 2, 5 and 6) ---------- */

	/**
	 * The ready-made blends, in the order the Color row shows them. `deep` has no fixed colors: it is
	 * the Main color into a deeper shade of itself (deep_pair()). SiteStaffrPanel.BLENDS is the same list.
	 */
	const BLENDS = array(
		'deep'   => array( '', '' ),
		'sunset' => array( '#ff3d12', '#ffb020' ),
		'berry'  => array( '#c2185b', '#7b1fa2' ),
		'ocean'  => array( '#0b4a9e', '#007a85' ),
		'forest' => array( '#1b5e20', '#2e7d6b' ),
		'dusk'   => array( '#3a1c71', '#b0306a' ),
		'night'  => array( '#1d2327', '#3c4a57' ),
	);

	/** An icon with no background must stand out from its halo at least this much (WCAG for graphics). */
	const MIN_HALO = 3.0;

	/** The blend as 21 colors from one end to the other, as CSS draws it in sRGB. */
	private static function blend_points( $from, $to ) {
		$out = array();
		for ( $i = 0; $i <= 20; $i++ ) {
			$out[] = self::mix( $from, $to, 1 - $i / 20 );
		}
		return $out;
	}

	/** The lowest contrast a color reaches anywhere on the blend. */
	private static function weakest( $color, $from, $to ) {
		$min = INF;
		foreach ( self::blend_points( $from, $to ) as $point ) {
			$min = min( $min, self::contrast( $color, $point ) );
		}
		return $min;
	}

	/** $hex with each channel scaled by $k (below 1 darkens). */
	private static function scale( $hex, $k ) {
		$out = '#';
		foreach ( str_split( substr( self::long_hex( $hex ), 1 ), 2 ) as $c ) {
			$out .= sprintf( '%02x', min( 255, (int) round( hexdec( $c ) * $k ) ) );
		}
		return $out;
	}

	/**
	 * How text and an icon read on a blend. `ink` is black or white, whichever reaches 4.5:1 at every point
	 * (the better worst case when both do), or '' when neither does; `fix` then darkens the first color, or
	 * else the second, in 2% steps until white reads. `halo` is the ring around an icon-only button's icon:
	 * black or white, the better worst case over the blend. SiteStaffrPanel.blendColors() is the same.
	 *
	 * @return array{from:string,to:string,ink:string,weakest:float,halo:string,halo_weakest:float,fix:array|null}
	 */
	public static function blend_colors( $from, $to ) {
		$from  = self::long_hex( $from );
		$to    = self::long_hex( $to );
		$white = self::weakest( '#ffffff', $from, $to );
		$black = self::weakest( '#000000', $from, $to );
		$best  = max( $white, $black );
		$ink   = $best >= self::MIN_CONTRAST ? ( $white >= $black ? '#ffffff' : '#000000' ) : '';

		$fix = null;
		if ( '' === $ink ) {
			foreach ( array( 'from', 'to' ) as $which ) {
				// Integer steps: 0.98 - 0.02 * n drifts in floating point and would skip a step.
				for ( $n = 1; $n <= 25 && null === $fix; $n++ ) {
					$try = self::scale( 'from' === $which ? $from : $to, 1 - 0.02 * $n );
					if ( self::weakest( '#ffffff', 'from' === $which ? $try : $from, 'from' === $which ? $to : $try ) >= self::MIN_CONTRAST ) {
						$fix = array( 'which' => $which, 'hex' => $try );
					}
				}
			}
		}

		return array(
			'from'         => $from,
			'to'           => $to,
			'ink'          => $ink,
			'weakest'      => '' === $ink ? $best : ( '#ffffff' === $ink ? $white : $black ),
			'halo'         => $white >= $black ? '#ffffff' : '#000000',
			'halo_weakest' => $best,
			'fix'          => $fix,
		);
	}

	/**
	 * Your color, deeper: the chat button's own solid fill (text_safe_fill()) into a deeper shade of it, so
	 * it reads with the text color the button has today. A white-ink fill is scaled to 77%; a black-ink one
	 * only as far as black still reads (luminance 0.19).
	 *
	 * @return string[] [from, to]
	 */
	public static function deep_pair( $main ) {
		$from = SiteStaffr_Widget_Settings_Provider::text_safe_fill( $main );
		$lum  = SiteStaffr_Widget_Settings_Provider::luminance( $from );
		$k    = $lum <= 0.179 ? 0.77 : pow( max( 0.19, $lum * 0.6 ) / $lum, 1 / 2.2 );
		return array( $from, self::scale( $from, $k ) );
	}

	/**
	 * The blend visitors see, or null for one color: when the owner chose one color, or chose a pair no
	 * text reads on (visitors keep the solid Main color until the owner fixes it).
	 *
	 * @return array|null blend_colors() output.
	 */
	public static function blend( array $settings ) {
		$r    = self::resolve( $settings );
		$spec = isset( $r['panel_blend'] ) ? (string) $r['panel_blend'] : '';
		if ( '' === $spec ) {
			return null;
		}
		$brand = self::brand( $settings );
		if ( 'deep' === $spec ) {
			list( $from, $to ) = self::deep_pair( $brand );
		} else {
			$to = sanitize_hex_color( $spec );
			if ( ! $to ) {
				return null;
			}
			$from = $brand;
		}
		$out = self::blend_colors( $from, $to );
		return '' === $out['ink'] ? null : $out;
	}

	/**
	 * The label above the assistant's turns (Concierge): the business's first meaningful word.
	 * "The Ashgrove Group" is Ashgrove, "Dr. Ortiz Dental" is Ortiz. A word of three characters or
	 * fewer, or one ending in a period, says too little alone ("J & R Auto" is not "J"), so the
	 * whole name stands.
	 */
	public static function short_name( $name ) {
		$name  = trim( (string) $name );
		$words = preg_split( '/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $words ) {
			return $name;
		}
		while ( count( $words ) > 1 && preg_match( '/^(the|a|an|dr\.?|st\.?)$/i', $words[0] ) ) {
			array_shift( $words );
		}
		$first = $words[0];
		if ( strlen( $first ) <= 3 || '.' === substr( $first, -1 ) ) {
			return $name;
		}

		return $first;
	}

	/* ---------- The owner's colors and fonts (#609, round 3 mockup 1) ---------- */

	/** '#abc' as '#aabbcc', lowercase. */
	public static function long_hex( $hex ) {
		$hex = strtolower( ltrim( (string) $hex, '#' ) );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return '#' . $hex;
	}

	/**
	 * `$t` of color $a over $b, channel by channel in sRGB, as CSS color-mix(in srgb) draws it.
	 * The same arithmetic as SiteStaffrPanel.mixHex() (tests/fixtures/panel-color-cases.json).
	 */
	public static function mix( $a, $b, $t ) {
		$a   = array_map( 'hexdec', str_split( substr( self::long_hex( $a ), 1 ), 2 ) );
		$b   = array_map( 'hexdec', str_split( substr( self::long_hex( $b ), 1 ), 2 ) );
		$out = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$out .= sprintf( '%02x', (int) round( $a[ $i ] * $t + $b[ $i ] * ( 1 - $t ) ) );
		}
		return $out;
	}

	/** WCAG contrast of two colors, from the stylesheet's own luminance (SiteStaffrPanel.contrast()). */
	public static function contrast( $a, $b ) {
		$la = SiteStaffr_Widget_Settings_Provider::luminance( self::long_hex( $a ) );
		$lb = SiteStaffr_Widget_Settings_Provider::luminance( self::long_hex( $b ) );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * The window's background as visitors see it: the owner's color, or the look's Light, Tinted or
	 * Dark mixed from the main color as sitestaffr-panel-looks.css mixes it. A text color is judged on it.
	 *
	 * @param array  $r     Resolved settings.
	 * @param string $brand The main color (hex).
	 */
	public static function surface_hex( array $r, $brand ) {
		if ( isset( $r['panel_bg_color'] ) && '' !== $r['panel_bg_color'] && 'main' !== $r['panel_bg_color'] ) {
			return self::long_hex( $r['panel_bg_color'] );
		}
		$presets = array( 'light' => array( '#ffffff', 0.035 ), 'tinted' => array( '#fbfaf8', 0.05 ), 'dark' => array( '#10161c', 0.14 ) );
		$p       = isset( $presets[ $r['panel_background'] ] ) ? $presets[ $r['panel_background'] ] : $presets['light'];
		return self::mix( $brand, $p[0], $p[1] );
	}

	/**
	 * The fonts the owner's theme declares (theme.json), beyond the one "Like my site" already uses: slug
	 * => [name, stack]. At most three. Empty on a classic theme or outside WordPress.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function site_fonts() {
		static $fonts = null;
		if ( null !== $fonts ) {
			return $fonts;
		}
		$fonts = array();
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return $fonts;
		}
		$families = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$listed   = array_filter( array( strtolower( self::site_font_name() ), strtolower( self::site_text_font_name() ) ), 'strlen' );
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			foreach ( ( isset( $families[ $origin ] ) && is_array( $families[ $origin ] ) ? $families[ $origin ] : array() ) as $family ) {
				$slug  = isset( $family['slug'] ) ? sanitize_key( (string) $family['slug'] ) : '';
				$stack = isset( $family['fontFamily'] ) ? (string) $family['fontFamily'] : '';
				$name  = isset( $family['name'] ) ? (string) $family['name'] : $slug;
				// A stack goes into a style attribute: letters, digits, spaces, commas, hyphens and quotes only.
				if ( '' === $slug || '' === $stack || ! preg_match( '/^[\w\s,\'"-]+$/u', $stack ) || isset( $fonts[ $slug ] ) ) {
					continue;
				}
				if ( in_array( strtolower( self::first_family( $stack ) ), $listed, true ) ) {
					continue;
				}
				$fonts[ $slug ] = array( $name, $stack );
				if ( count( $fonts ) >= 3 ) {
					break 2;
				}
			}
		}
		return $fonts;
	}

	/** The font stack a non-site font choice draws ('' for Like my site and Clean, which the stylesheet has). */
	public static function font_stack( $font ) {
		$font = (string) $font;
		if ( isset( self::FONT_STACKS[ $font ] ) ) {
			return self::FONT_STACKS[ $font ];
		}
		if ( 'text' === $font ) {
			$site = self::site_style();
			return isset( $site['text_font'] ) ? (string) $site['text_font'] : '';
		}
		if ( 0 === strpos( $font, 'f-' ) ) {
			$fonts = self::site_fonts();
			$slug  = substr( $font, 2 );
			return isset( $fonts[ $slug ] ) ? $fonts[ $slug ][1] : '';
		}
		return '';
	}

	/**
	 * The owner's colors as the stylesheet reads them: `flags` (data-ssp-own: bg header buttons visitor
	 * assistant text) and `vars` (--ssp-own-*), each color with its ink, black or white by WCAG luminance
	 * (one of the two always reaches 4.5:1). On an owner background the cards, the muted text and the
	 * lines are derived to keep 4.5:1. A text color under 4.5:1 on the background is refused: it is
	 * left out, and visitors see the automatic ink.
	 *
	 * @param array       $settings The settings.
	 * @param string|null $brand    The main color, when the caller has it.
	 * @return array{flags:string[],vars:array<string,string>,dark:bool|null}
	 */
	public static function own_colors( array $settings, $brand = null ) {
		$r     = self::resolve( $settings );
		$brand = null === $brand ? self::brand( $settings ) : $brand;
		$ink   = array( 'SiteStaffr_Widget_Settings_Provider', 'wcag_ink' );
		$out   = array( 'flags' => array(), 'vars' => array(), 'dark' => null );

		$bg = (string) $r['panel_bg_color'];
		if ( '' !== $bg ) {
			$bg_ink = call_user_func( $ink, $bg );
			$card   = self::mix( $bg_ink, $bg, 0.05 );
			if ( self::contrast( $bg_ink, $card ) < self::MIN_CONTRAST ) {
				$card = $bg;
			}
			// Muted text: as far toward the background as still reads at 4.5:1 on it and on the cards.
			$muted = $bg_ink;
			foreach ( array( 0.62, 0.7, 0.78, 0.86, 0.94 ) as $t ) {
				$try = self::mix( $bg_ink, $bg, $t );
				if ( self::contrast( $try, $bg ) >= self::MIN_CONTRAST && self::contrast( $try, $card ) >= self::MIN_CONTRAST ) {
					$muted = $try;
					break;
				}
			}
			$out['flags'][] = 'bg';
			$out['dark']    = '#ffffff' === $bg_ink;
			$out['vars']   += array(
				'--ssp-own-bg'    => $bg,
				'--ssp-own-ink'   => $bg_ink,
				'--ssp-own-card'  => $card,
				'--ssp-own-muted' => $muted,
				'--ssp-own-line'  => self::mix( $bg_ink, $bg, 0.16 ),
			);
		}

		foreach ( array( 'panel_header' => 'header', 'panel_buttons' => 'buttons', 'panel_visitor' => 'visitor', 'panel_assistant' => 'assistant' ) as $key => $name ) {
			$value = (string) $r[ $key ];
			$hex   = 'main' === $value ? $brand : $value;
			if ( '' === $hex ) {
				continue;
			}
			$out['flags'][]                             = $name;
			$out['vars'][ '--ssp-own-' . $name ]        = self::long_hex( $hex );
			$out['vars'][ '--ssp-own-' . $name . '-ink' ] = call_user_func( $ink, $hex );
		}

		$text = (string) $r['panel_text'];
		if ( '' !== $text ) {
			$on = array( self::surface_hex( $r, $brand ) );
			if ( isset( $out['vars']['--ssp-own-card'] ) ) {
				$on[] = $out['vars']['--ssp-own-card'];
			}
			$reads = true;
			foreach ( $on as $under ) {
				$reads = $reads && self::contrast( $text, $under ) >= self::MIN_CONTRAST;
			}
			if ( $reads ) {
				$out['flags'][]                = 'text';
				$out['vars']['--ssp-own-text'] = self::long_hex( $text );
			}
		}

		$stack = self::font_stack( $r['panel_font'] );
		if ( '' !== $stack ) {
			$out['vars']['--ssp-own-font'] = $stack;
		}

		$blend = self::blend( $settings );
		if ( $blend ) {
			$out['vars'] += array(
				'--ssp-blend-from' => $blend['from'],
				'--ssp-blend-to'   => $blend['to'],
				'--ssp-blend-ink'  => $blend['ink'],
			);
		}

		return $out;
	}

	/**
	 * The look's custom properties: the brand (with its RGB triplet and, for a light brand,
	 * a darker text step), the corner radius and the logo. `--ss-brand` is copied onto
	 * `--widget-bg-color` by SiteStaffrChatStyle.apply(), which keeps the proposal builder
	 * working.
	 *
	 * @return string e.g. ` --ss-brand: #1fb6cc; --ss-brand-rgb: 31, 182, 204; --ss-radius: 12px;`.
	 */
	public static function vars( array $settings ) {
		$r     = self::resolve( $settings );
		$site  = self::site_style(); // Read once; every "from my site" value below comes from it.
		$brand = self::brand( $settings, $site );

		$radius = self::corner_px( $r, $site );

		$out = SiteStaffr_Widget_Settings_Provider::brand_vars( $brand );
		// These vars follow the legacy chat's own in the same style attribute, and a light Settings -> Brand
		// leaves a darker text step there that a dark Main color would otherwise inherit for lines and icons.
		// `initial` clears it: the panel then reads its text color from the brand itself (--widget-bg-color),
		// which is also what the proposal builder repaints.
		if ( false === strpos( $out, '--ss-brand-text:' ) ) {
			$out .= ' --ss-brand-text: initial;';
		}

		$out .= ' --ss-radius: ' . (int) $radius . 'px;';

		// "Like my site" font: the theme's own stack. data-ssp-font="site" reads it; Clean never does.
		$font = 'site' === $r['panel_font'] ? $site['font'] : '';
		if ( '' !== $font ) {
			$out .= ' --ss-site-font: ' . $font . ';';
		}
		$heading = self::heading_font( $r );
		if ( '' !== $heading ) {
			$out .= ' --ss-site-heading-font: ' . $heading . ';';
		}

		// The owner's colors and font (#609), each with its ink.
		foreach ( self::own_colors( $settings, $brand )['vars'] as $prop => $value ) {
			$out .= ' ' . $prop . ': ' . $value . ';';
		}

		$logo = ( 'logo' === $r['panel_mark'] || 'logo' === $r['panel_beside'] ) ? SiteStaffr_Widget_Settings_Provider::chat_logo_url() : '';
		if ( '' !== $logo ) {
			$out .= ' --ss-logo: url("' . esc_url_raw( $logo ) . '");';
		}

		return $out;
	}

	/**
	 * The chat window's corner radius in px for resolved controls: a named corner, a slider size
	 * (0 to 24 px, #609) or "Like my site".
	 *
	 * @param array      $r    resolve() output.
	 * @param array|null $site Match my site's read, when the caller already has it.
	 */
	public static function corner_px( array $r, $site = null ) {
		if ( preg_match( '/^\d{1,2}$/', (string) $r['panel_corners'] ) ) {
			return min( 24, (int) $r['panel_corners'] );
		}

		return isset( self::CORNER_PX[ $r['panel_corners'] ] ) ? self::CORNER_PX[ $r['panel_corners'] ] : self::site_radius( $site );
	}

	/**
	 * The business hours the browser reads to say who is in (the schedule, its time zone and offset), or
	 * null when the owner has not set any.
	 *
	 * `clock` is false while the site never set its time zone (#696): the hours are still listed, but
	 * hoursLine() says nothing about open or closed, because on UTC it said "Closed" mid-afternoon.
	 *
	 * @return array{schedule:array,tz:string,offset:int,clock:bool}|null
	 */
	private static function hours_config() {
		if ( ! class_exists( 'SiteStaffr_Business_Hours' ) || 'configured' !== SiteStaffr_Business_Hours::get_state() ) {
			return null;
		}

		return array(
			'schedule' => SiteStaffr_Business_Hours::get_schedule(),
			'tz'       => wp_timezone_string(),
			'offset'   => (int) round( (float) get_option( 'gmt_offset' ) * 60 ),
			'clock'    => ! SiteStaffr_Business_Hours::timezone_unset(),
		);
	}

	/**
	 * What the Fixed Widget tab needs to show that the chat style, not the owner's fields, shapes the
	 * launcher (#697). On the site Concierge draws it with min(look radius, 10px) and Front Desk round;
	 * Workshop, Talk Now and Lobby turn it into a labeled pill (Workshop with min(radius, 10px) corners, Talk Now
	 * fully round); Atrium keeps the round button. All of them skip the Neon skin, which the screen checks live. `look` is '' when the new chat
	 * window is not in effect or the look leaves the launcher to the owner.
	 *
	 * `pills` are the words the renderer prints for each mode (launcher_pill()), so the screen shows the
	 * live launcher's own text; `hours` and `show_hours` let it fill Workshop's second line as the browser does.
	 *
	 * @return array{look:string,px:int,names:array<string,string>,radii:array<string,int>,site_radius:int,pills:array,hours:array|null,show_hours:bool}
	 */
	public static function launcher_shape( array $settings ) {
		$look  = '';
		$px    = 0;
		$hours = false;
		if ( self::is_enabled( $settings ) ) {
			$r     = self::resolve( $settings );
			$px    = self::corner_px( $r );
			$hours = 'on' === $r['panel_hours'];
			if ( in_array( $r['panel_look'], array( 'concierge', 'front_desk', 'workshop', 'talk_now', 'lobby', 'atrium' ), true ) ) {
				$look = $r['panel_look'];
			}
		}

		$pills = array();
		foreach ( array( 'workshop', 'talk_now', 'lobby' ) as $pill_look ) {
			foreach ( array( 'both', 'voice', 'text' ) as $mode ) {
				$pills[ $pill_look ][ $mode ] = self::launcher_pill( $pill_look, $mode );
			}
		}

		return array(
			'look'        => $look,
			'px'          => $px,
			'names'       => array(
				'concierge'  => __( 'Concierge', 'sitestaffr' ),
				'front_desk' => __( 'Front Desk', 'sitestaffr' ),
				'workshop'   => __( 'Workshop', 'sitestaffr' ),
				'talk_now'   => __( 'Talk Now', 'sitestaffr' ),
				'lobby'      => __( 'Lobby', 'sitestaffr' ),
				'atrium'     => __( 'Atrium', 'sitestaffr' ),
			),
			'radii'       => self::CORNER_PX,
			'site_radius' => self::site_radius(),
			'pills'       => $pills,
			'hours'       => self::hours_config(),
			'show_hours'  => $hours,
			// Main color paints the launcher whenever the chat window is on (#699), whatever the look.
			'colors'      => self::is_enabled( $settings ) ? self::launcher_colors( $settings ) : null,
			'site_brand'  => self::site_brand(),
		);
	}

	/**
	 * The launcher's welcome line when the owner has not written one (Front Desk wording).
	 *
	 * @param string $mode voice | text | both, as the renderer resolved it.
	 */
	public static function default_tooltip( $mode ) {
		// Text first, voice second (2026-08-11, #820).
		$how = array( 'voice' => 'by voice', 'text' => 'by text', 'both' => 'by text or voice' );
		$how = isset( $how[ $mode ] ) ? $how[ $mode ] : $how['both'];
		/* translators: 1: business name, 2: "by text or voice" and its variants */
		return sprintf( __( 'Questions about %1$s? Ask %2$s.', 'sitestaffr' ), SiteStaffr_Widget_Settings_Provider::chat_title(), $how );
	}

	/**
	 * The words on Workshop's pill launcher.
	 *
	 * @param string $mode voice | text | both, as the renderer resolved it.
	 */
	public static function launcher_label( $mode ) {
		if ( 'text' === $mode ) {
			return __( 'Text us', 'sitestaffr' );
		}
		if ( 'voice' === $mode ) {
			return __( 'Talk to us', 'sitestaffr' );
		}
		return __( 'Talk or text', 'sitestaffr' );
	}

	/**
	 * The pill on the launcher button, for the looks that have one.
	 *
	 * Workshop's second line is the live hours, which the browser writes (the page may be cached), so its
	 * note is empty here. Talk Now's is a fixed line. A Type only site has nothing to talk to, so Talk Now
	 * keeps the plain round button there.
	 *
	 * @param string $look Resolved look name.
	 * @param string $mode voice | text | both, as the renderer resolved it.
	 * @return array{label:string,note:string}|null
	 */
	public static function launcher_pill( $look, $mode ) {
		if ( 'workshop' === $look ) {
			return array( 'label' => self::launcher_label( $mode ), 'note' => '' );
		}
		if ( 'lobby' === $look ) {
			return array( 'label' => __( 'Ask us', 'sitestaffr' ), 'note' => '' );
		}
		if ( 'talk_now' === $look && 'text' !== $mode ) {
			return array( 'label' => __( 'Talk to us', 'sitestaffr' ), 'note' => __( 'Answering now', 'sitestaffr' ) );
		}

		return null;
	}

	/**
	 * What the browser panel reads (`sitestaffr_widget_data.panel` / `sitestaffr_button_data.panel`).
	 *
	 * @param array       $settings The stored widget settings.
	 * @param string|null $mode     The mode the renderer resolved (it can force `text`); the stored one when null.
	 * @return array {look, start, questions, hours, phone, mainAction, name, short, logo, mode}. `phone` is the
	 *               Business Profile phone, not the On phones layout (that is the data-ssp-phone attribute).
	 */
	public static function client_config( array $settings, $mode = null, $lang = null ) {
		$r = self::resolve( $settings );

		// The page's language (#703): SiteStaffr's own words in it, and on a page in the site's second
		// language the owner's words for that language instead of their main ones.
		$has_language = class_exists( 'SiteStaffr_Page_Language' );
		$lang         = null === $lang ? ( $has_language ? SiteStaffr_Page_Language::current() : '' ) : (string) $lang;
		$slot         = $has_language ? SiteStaffr_Page_Language::owner_slot( $lang ) : '';
		$words        = $has_language ? SiteStaffr_Page_Language::panel_words( $lang ) : array();
		if ( '' !== $slot ) {
			foreach ( array_merge( array_keys( self::WORD_LIMITS ), array( 'panel_questions' ) ) as $key ) {
				$own       = self::second_key( $slot, $key );
				$r[ $key ] = isset( $settings[ $own ] ) && is_string( $settings[ $own ] ) ? $settings[ $own ] : '';
			}
			// What visitors ask most is in whatever language they asked it: the open spots stay empty.
			$r['panel_questions_fill'] = 'off';
		}

		if ( null === $mode ) {
			$mode = isset( $settings['mode'] ) ? sanitize_key( (string) $settings['mode'] ) : 'both';
		}
		if ( ! in_array( $mode, array( 'voice', 'text', 'both' ), true ) ) {
			$mode = 'both';
		}

		// Only the owner's own questions (#598). A stored 1.60-1.68 sentinel (it starts with a NUL byte,
		// so no owner typed it) meant "suggest from my pages", which now seeds nothing.
		$questions = self::SUGGESTED === $r['panel_questions']
			? array()
			: array_values( array_filter( array_map( 'trim', explode( "\n", (string) $r['panel_questions'] ) ), 'strlen' ) );
		// Open spots fill with what visitors ask most (#622): the owner's lines first, then those, three in all.
		if ( 'off' !== $r['panel_questions_fill'] && count( $questions ) < 3 && class_exists( 'SiteStaffr_Panel_Questions' ) ) {
			// Hidden ones, and the originals of ones the owner kept and reworded, stay out of the open spots.
			$hidden = array_filter( array_map( 'trim', explode( "\n", (string) $r['panel_questions_hidden'] . "\n" . (string) $r['panel_questions_kept'] ) ), 'strlen' );
			foreach ( SiteStaffr_Panel_Questions::fill( $questions, SiteStaffr_Panel_Questions::candidates(), $hidden ) as $auto ) {
				$questions[] = $auto['question'];
			}
		}

		$hours = 'on' === $r['panel_hours'] ? self::hours_config() : null;

		// get_bloginfo() hands back an entity-encoded title ("Joe&#039;s"); the browser escapes what it renders, so decode once here.
		$name  = html_entity_decode( SiteStaffr_Widget_Settings_Provider::chat_title(), ENT_QUOTES, 'UTF-8' );
		$short = self::short_name( $name );

		$business = get_option( 'sitestaffr_settings', array() );
		$phone    = ( is_array( $business ) && isset( $business['business_phone'] ) && is_string( $business['business_phone'] ) ) ? trim( $business['business_phone'] ) : '';

		return array(
			'look'       => $r['panel_look'],
			'start'      => $r['panel_start'],
			'questions'  => $questions,
			'hours'      => $hours,
			'phone'      => $phone,
			'mainAction' => self::main_action( $phone ),
			'name'       => $name,
			'short'      => $short,
			'logo'       => SiteStaffr_Widget_Settings_Provider::chat_logo_url(),
			'mode'       => $mode,
			// The owner's words (#609, mockup 4): '' keeps the look's own. The phone line can be hidden.
			'greeting'   => (string) $r['panel_greeting'],
			'talk'       => (string) $r['panel_talk'],
			'talkNote'   => (string) $r['panel_talk_note'],
			'type'       => (string) $r['panel_type'],
			'typeNote'   => (string) $r['panel_type_note'],
			'phoneLine'  => 'off' !== $r['panel_phone_line'],
			'picture'    => self::picture_url( $r ),
		) + ( $words ? array(
			'lang'  => $lang,
			'words' => $words,
			'dir'   => SiteStaffr_Page_Language::dir( $lang ),
		) : array() );
	}

	/** Atrium's welcome picture (#820): the chosen Media Library image at a width the window fills, else ''. */
	private static function picture_url( array $r ) {
		$id = (int) $r['panel_picture'];
		if ( 'atrium' !== $r['panel_look'] || $id <= 0 || ! function_exists( 'wp_attachment_is_image' ) || ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $id, 'medium_large' );

		return is_string( $url ) ? esc_url_raw( $url ) : '';
	}

	/** Nonce action of the owner's live preview link (Task 7.3). */
	const PREVIEW_NONCE = 'sitestaffr_panel_preview';

	/**
	 * Is this request the owner's live preview of their own home page (Task 7.3)? Only on the front
	 * end, only while the redesign is on, and only for an administrator whose link carries a valid
	 * preview nonce. A visitor, a logged-out request or a stale link gets the ordinary page.
	 */
	public static function preview_mode() {
		if ( is_admin() || wp_doing_ajax() || ! self::redesign_enabled() ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- this IS the nonce check.
		if ( ! isset( $_GET['sitestaffr_panel_preview'], $_GET['_sspnonce'] ) || ! is_string( $_GET['_sspnonce'] ) ) {
			return false;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_sspnonce'] ) ), self::PREVIEW_NONCE );
		// phpcs:enable
	}

	/** The home page link the owner screen frames: preview mode for this administrator only. */
	public static function preview_url() {
		return add_query_arg(
			array(
				'sitestaffr_panel_preview' => '1',
				'_sspnonce'                => wp_create_nonce( self::PREVIEW_NONCE ),
			),
			home_url( '/' )
		);
	}

	/**
	 * The settings a front-end render uses. In the owner's preview the new panel renders even before
	 * the owner's first save (panel_version is set in memory, never written); everywhere else the
	 * stored settings are returned untouched.
	 */
	public static function for_render( array $settings ) {
		if ( ! self::is_enabled( $settings ) && self::preview_mode() ) {
			$settings['panel_version'] = self::VERSION;
		}

		return $settings;
	}

	/**
	 * A preview page is the owner's alone: never cached, no admin bar over the panel. Hooked on `wp`,
	 * before the admin bar initializes.
	 */
	public static function preview_headers() {
		if ( ! self::preview_mode() ) {
			return;
		}
		nocache_headers();
		// The link carries the owner's preview nonce; keep it out of Referer headers to other sites.
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: same-origin' );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_filter( 'show_admin_bar', '__return_false' );
		// The owner sees the chat window alone: the page behind it is hidden (sitestaffr-panel-looks.css).
		add_filter( 'body_class', array( __CLASS__, 'preview_body_class' ) );
	}

	/** Marks the preview page so its stylesheet shows only the chat window (2026-10-27). */
	public static function preview_body_class( $classes ) {
		$classes[] = 'sitestaffr-panel-preview-only';
		return $classes;
	}

	/**
	 * What the preview draws for settings the owner has not saved: the same attributes, custom
	 * properties and panel config the live page would print for them. `$raw` passes through
	 * sanitize() and is laid over the stored settings; nothing is written.
	 *
	 * @param array       $stored The stored widget settings.
	 * @param array       $raw    The owner screen's unsaved panel_* values.
	 * @param string      $mode   voice | text | both ("Visitors can", which may be unsaved too).
	 * @param string|null $logo   An unpublished logo from the brand window (#598): its URL, '' for none; null keeps Settings -> Brand's.
	 * @param string|null $lang   The language to draw in (#703): the main or the second language's, as the owner screen asks; null follows the request.
	 * @return array{attrs:array<string,string>,vars:array<string,string>,config:array}
	 */
	public static function preview_render( array $stored, array $raw, $mode, $logo = null, $lang = null ) {
		$settings                  = array_merge( $stored, self::sanitize( $raw ) );
		$settings['panel_version'] = self::VERSION;

		$vars = array();
		preg_match_all( '/(--[a-z0-9-]+):\s*([^;]+);/', self::vars( $settings ), $pairs, PREG_SET_ORDER );
		foreach ( $pairs as $pair ) {
			$vars[ $pair[1] ] = trim( $pair[2] );
		}

		$attrs  = self::attr_map( $settings );
		$config = self::client_config( $settings, $mode, $lang );

		// The draft logo stands in for the stored one wherever the stored one would show.
		if ( null !== $logo ) {
			$r    = self::resolve( $settings );
			$mark = $r['panel_mark'];
			unset( $vars['--ss-logo'] );
			if ( ( 'logo' === $mark || 'logo' === $r['panel_beside'] ) && '' !== $logo ) {
				$vars['--ss-logo'] = 'url("' . esc_url_raw( $logo ) . '")';
			}
			$attrs['data-ssp-mark']   = ( 'logo' === $mark && '' === $logo ) ? 'initial' : $mark;
			$attrs['data-ssp-beside'] = ( 'logo' === $r['panel_beside'] && '' === $logo ) ? 'initial' : $r['panel_beside'];
			$config['logo']         = $logo;
		}

		return array(
			'attrs'  => $attrs,
			'vars'   => $vars,
			'config' => $config,
		);
	}

	/**
	 * Workshop's first jump-to and Quick Sheet's third action: Call, when the business has a phone.
	 *
	 * Not a setting since #598. The Main action choice offered Automatic, Phone number and each Guided
	 * Form, and every one drew Call: a form runs as its own button's conversation (persona, fields,
	 * greeting, card, finish screen), none of which the floating panel carries. The owner screen now
	 * shows the number and where to change it instead.
	 *
	 * @param string $phone The Business Profile phone ('' when none).
	 * @return array|null {type:'call'} or null.
	 */
	public static function main_action( $phone ) {
		return '' !== $phone ? array( 'type' => 'call' ) : null;
	}

	/** Bumped when stored panel settings need a one-time rewrite. 1: the 1.56-1.59 presets. 2: suggested questions kept (#606). */
	const MIGRATION_VERSION = 2;

	/**
	 * Common questions stopped coming from the pages in 1.69 (#598), so a live site that never wrote its
	 * own would lose the ones its visitors see. Such a site gets those questions as its own, and nothing
	 * visibly changes. Only a site showing the new panel (panel_version) whose questions are still the
	 * 1.60-1.68 suggestion: left to the look, or the stored sentinel. A site still on the old chat window
	 * showed no questions, and starts empty like a new one.
	 *
	 * @param array    $settings  The stored widget settings.
	 * @param string[] $suggested What the pages suggest today (SiteStaffr_Panel_Questions::suggest()).
	 * @return array The settings, unchanged when the questions are already the owner's.
	 */
	public static function keep_suggested_questions( array $settings, array $suggested ) {
		if ( empty( $settings['panel_version'] ) ) {
			return $settings;
		}
		$yours = self::overrides( $settings );
		if ( in_array( 'panel_questions', $yours, true ) && ( ! isset( $settings['panel_questions'] ) || self::SUGGESTED !== $settings['panel_questions'] ) ) {
			return $settings;
		}

		$questions = self::sanitize( array( 'panel_questions' => implode( "\n", $suggested ) ) )['panel_questions'];
		$yours     = array_diff( $yours, array( 'panel_questions' ) );
		if ( '' !== $questions ) {
			$yours[] = 'panel_questions';
		}
		$settings['panel_questions'] = $questions;
		$settings['panel_overrides'] = implode( ',', array_values( array_intersect( self::CONTROL_KEYS, $yours ) ) );

		return $settings;
	}

	/**
	 * Map a 1.56–1.59 chat preset onto the nearest look (spec decision 7). The owner's own
	 * changes stay theirs. Writes panel_* keys only; panel_version stays unset, so nothing a
	 * visitor sees changes until the owner saves the new screen.
	 */
	public static function migrate_from_presets( array $settings ) {
		if ( isset( $settings['panel_look'] ) ) {
			return $settings;
		}

		$state = SiteStaffr_Widget_Settings_Provider::chat_preset_state( $settings );
		$style = SiteStaffr_Widget_Settings_Provider::chat_style( $settings );
		$owner = $state['overrides'];
		$map   = array( 'refined' => 'concierge', 'signature' => 'front_desk', 'airy' => 'front_desk', 'bold' => 'front_desk', 'wash' => 'front_desk' );
		$yours = array();

		$settings['panel_look'] = $map[ $state['preset'] ];

		if ( in_array( $state['preset'], array( 'bold', 'wash' ), true ) ) {
			$settings['panel_background'] = 'tinted';
			$yours[]                      = 'panel_background';
		}

		foreach ( array( 'chat_header_color' => 'chat_header_custom', 'chat_visitor_color' => 'chat_visitor_custom', 'chat_assistant_color' => 'chat_assistant_custom' ) as $choice => $hex ) {
			if ( 'custom' === $style[ $choice ] && '' !== $style[ $hex ] ) {
				$settings['panel_color'] = $style[ $hex ];
				$yours[]                 = 'panel_color';
				break;
			}
		}

		if ( in_array( 'chat_background', $owner, true ) || in_array( 'chat_background_custom', $owner, true ) ) {
			if ( SiteStaffr_Widget_Settings_Provider::chat_surface_is_dark( $style ) ) {
				$settings['panel_background'] = 'dark';
			} elseif ( in_array( $style['chat_background'], array( 'tint', 'wash' ), true ) ) {
				$settings['panel_background'] = 'tinted';
			} else {
				$settings['panel_background'] = 'light';
			}
			$yours[] = 'panel_background';
		}

		if ( in_array( 'chat_corners', $owner, true ) ) {
			$c                         = (int) $style['chat_corners'];
			$settings['panel_corners'] = $c <= 3 ? 'square' : ( $c <= 14 ? 'soft' : 'round' );
			$yours[]                   = 'panel_corners';
		}

		if ( in_array( 'chat_font', $owner, true ) ) {
			$settings['panel_font'] = 'site' === $style['chat_font'] ? 'site' : 'clean';
			$yours[]                = 'panel_font';
		}

		if ( in_array( 'chat_avatar', $owner, true ) ) {
			$marks                  = array( 'on' => 'initial', 'off' => 'none', 'logo' => 'logo' );
			$settings['panel_mark'] = $marks[ $style['chat_avatar'] ];
			$yours[]                = 'panel_mark';
		}

		$settings['panel_overrides'] = implode( ',', array_values( array_intersect( self::CONTROL_KEYS, array_unique( $yours ) ) ) );

		return $settings;
	}

	/** Option holding the migration's claim; see maybe_migrate(). */
	const MIGRATION_LOCK = 'sitestaffr_panel_migration_lock';

	/**
	 * Run each step once: migrate_from_presets() (1), then keep_suggested_questions() (2). Hooked to `init`.
	 *
	 * Claims MIGRATION_LOCK first (add_option fails when it exists, so one request wins; a claim
	 * older than 60 seconds is a crashed request and is taken over). Then writes only the
	 * panel_* keys it computed onto a fresh read of the option, so a save that lands between
	 * the read and the write is kept rather than overwritten with a stale copy.
	 *
	 * Step 2 runs only on a site that already had step 1 (it ran 1.60-1.69.2, where the questions
	 * were suggested); a site arriving from before 1.60 or a new install never showed them.
	 */
	public static function maybe_migrate() {
		$done = (int) get_option( 'sitestaffr_panel_migration', 0 );
		if ( $done >= self::MIGRATION_VERSION ) {
			return;
		}

		$claimed = get_option( self::MIGRATION_LOCK, 0 );
		if ( $claimed && ( time() - (int) $claimed ) > 60 ) {
			delete_option( self::MIGRATION_LOCK );
		}
		if ( ! add_option( self::MIGRATION_LOCK, time(), '', false ) ) {
			return;
		}

		$settings = get_option( 'sitestaffr_widget_settings', array() );
		if ( $done >= 1 ) {
			if ( is_array( $settings ) && ! empty( $settings['panel_version'] ) && class_exists( 'SiteStaffr_Panel_Questions' ) ) {
				// Suggest first (it may query the pages), then write onto a fresh read.
				$suggested = SiteStaffr_Panel_Questions::suggest();
				$fresh     = get_option( 'sitestaffr_widget_settings', array() );
				$kept      = is_array( $fresh ) ? self::keep_suggested_questions( $fresh, $suggested ) : $fresh;
				if ( $kept !== $fresh ) {
					update_option( 'sitestaffr_widget_settings', $kept );
				}
			}
		} elseif ( is_array( $settings ) && $settings ) {
			$migrated = self::migrate_from_presets( $settings );
			$added    = array();
			foreach ( $migrated as $key => $value ) {
				if ( 0 === strpos( (string) $key, 'panel_' ) ) {
					$added[ $key ] = $value;
				}
			}

			$fresh = get_option( 'sitestaffr_widget_settings', array() );
			if ( $added && is_array( $fresh ) && ! isset( $fresh['panel_look'] ) ) {
				update_option( 'sitestaffr_widget_settings', array_merge( $fresh, $added ) );
			}
		}

		update_option( 'sitestaffr_panel_migration', self::MIGRATION_VERSION );
		delete_option( self::MIGRATION_LOCK );
	}
}
