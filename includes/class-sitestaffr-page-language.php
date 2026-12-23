<?php
/**
 * The language of the page a visitor is on, and SiteStaffr's own words in it (#701, #703, #766).
 *
 * Mario, 2026-11-19: the chat window and forms follow the language of the page. English and
 * Spanish came first (#701, #703); the 20 most common website languages followed (#766, round 2
 * mockup 6). A page in any other language keeps today's behavior exactly: the plugin's words go
 * through __() and the site locale, as they always have.
 *
 * The words live one file per language in includes/page-words/, en.php being the key list.
 * tests/unit/page-words-766-test.php fails the build when any file misses a word.
 *
 * ⚠️ English is a dictionary language here, not "whatever __() returns". On a Spanish-locale
 * site __() answers in Spanish from WordPress.org's translations, which is the very bug on an
 * English page of a bilingual site.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Page_Language {

	/**
	 * The languages SiteStaffr carries its own words in: English and Spanish first, then the most
	 * common languages of website content (W3Techs, 2026). Portuguese is Brazilian, Chinese is Simplified.
	 */
	const SUPPORTED = array( 'en', 'es', 'de', 'ja', 'fr', 'ru', 'pt', 'it', 'nl', 'pl', 'tr', 'zh', 'fa', 'vi', 'id', 'ko', 'cs', 'ar', 'uk', 'hu' );

	/** Each language in its own words, as the owner's switch shows it (the files' `name`, checked by the test). */
	const NAMES = array(
		'en' => 'English',
		'es' => 'Español',
		'de' => 'Deutsch',
		'ja' => '日本語',
		'fr' => 'Français',
		'ru' => 'Русский',
		'pt' => 'Português',
		'it' => 'Italiano',
		'nl' => 'Nederlands',
		'pl' => 'Polski',
		'tr' => 'Türkçe',
		'zh' => '中文',
		'fa' => 'فارسی',
		'vi' => 'Tiếng Việt',
		'id' => 'Bahasa Indonesia',
		'ko' => '한국어',
		'cs' => 'Čeština',
		'ar' => 'العربية',
		'uk' => 'Українська',
		'hu' => 'Magyar',
	);

	/**
	 * Codes a first path folder does not decide, because the folder is as often an English word or a
	 * region: /it/ (IT services), /id/, /uk/ (a UK section), /cs/ (customer service), /ar/. Polylang,
	 * WPML and `<html lang>` still set them.
	 */
	const AMBIGUOUS_FOLDERS = array( 'it', 'id', 'uk', 'cs', 'ar' );

	/** POST field the chat and form scripts send the page's language in. */
	const REQUEST_FIELD = 'page_lang';

	/** Cached for the request: every renderer on the page asks. */
	private static $current = null;

	/** How many pages are in each language, for the owner's switch; counted once per request. */
	private static $counts = array();

	/** Each language file once per request. */
	private static $files = array();

	/** others() per main language, once per request: without Polylang or WPML it looks up a page per language. */
	private static $others = array();

	/** 'es-MX', 'es_ES', 'ES' and 'es' are all 'es'; anything unreadable is ''. */
	public static function normalize( $tag ) {
		$tag = strtolower( trim( is_scalar( $tag ) ? (string) $tag : '' ) );
		if ( ! preg_match( '/^([a-z]{2,3})(?:[-_][a-z0-9]+)*$/', $tag, $m ) ) {
			return '';
		}
		return $m[1];
	}

	public static function is_supported( $lang ) {
		return in_array( (string) $lang, self::SUPPORTED, true );
	}

	/** 'rtl' for Arabic and Persian, else 'ltr'. */
	public static function dir( $lang ) {
		$file = self::file( (string) $lang );
		return isset( $file['dir'] ) && 'rtl' === $file['dir'] ? 'rtl' : 'ltr';
	}

	/**
	 * The language of the page being rendered, as a primary subtag ('en', 'es', 'pt'...), or ''.
	 *
	 * In order: Polylang, WPML, a language folder at the start of the path (/es/contacto/), the
	 * page's `<html lang>` as WordPress will print it (the `language_attributes` filter included),
	 * then the site locale; a theme's `sitestaffr_page_language` filter has the last word. The path
	 * comes before `<html lang>` because a bilingual site without a multilingual plugin usually
	 * prints the site's one language on both halves.
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}

		$lang = '';
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = self::normalize( pll_current_language( 'slug' ) );
		}
		if ( '' === $lang && function_exists( 'apply_filters' ) ) {
			$lang = self::normalize( apply_filters( 'wpml_current_language', null ) );
		}
		if ( '' === $lang ) {
			$lang = self::from_path( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched against two-letter codes.
		}
		if ( '' === $lang && function_exists( 'get_language_attributes' ) ) {
			if ( preg_match( '/\blang="([^"]+)"/', (string) get_language_attributes( 'html' ), $m ) ) {
				$lang = self::normalize( $m[1] );
			}
		}
		if ( '' === $lang ) {
			$lang = self::normalize( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
		}

		$filtered = function_exists( 'apply_filters' ) ? apply_filters( 'sitestaffr_page_language', $lang ) : $lang;

		self::$current = self::normalize( $filtered );
		return self::$current;
	}

	/** Forget the cached answer (tests, and a REST request that sets the language itself). */
	public static function reset() {
		self::$current = null;
		self::$counts  = array();
		self::$others  = array();
	}

	/**
	 * Set the language for the rest of this request: the chat and form REST calls carry the
	 * page's language, since their own URL is not the page's. Only a supported language is
	 * taken; anything else leaves today's behavior.
	 */
	public static function use_language( $lang ) {
		$lang          = self::normalize( $lang );
		self::$current = self::is_supported( $lang ) ? $lang : '';
	}

	/**
	 * The owner's site greeting for a chat or voice session (#701). It is written in the main language,
	 * so a page in another language gets none and the agent opens in the page's language.
	 */
	public static function owner_greeting( $settings, $lang ) {
		if ( '' !== self::owner_slot( (string) $lang ) || ! is_array( $settings ) || ! isset( $settings['custom_greeting'] ) ) {
			return '';
		}
		return sanitize_text_field( (string) $settings['custom_greeting'] );
	}

	/** The language a chat or form request said its page was in, or '' (a key, never free text). */
	public static function from_request() {
		$raw  = isset( $_POST[ self::REQUEST_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::REQUEST_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller verifies the request's nonce first.
		$lang = self::normalize( $raw );
		return self::is_supported( $lang ) ? $lang : '';
	}

	/**
	 * Polylang's own code for the language of the page this request came from, or '' without Polylang.
	 *
	 * The page's language comes first: Polylang goes by a cookie or the browser on an admin-ajax call,
	 * which can differ from the page. Always one of the site's languages, never what the request sent.
	 */
	public static function polylang_slug() {
		if ( ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_languages_list' ) ) {
			return '';
		}
		$current = (string) pll_current_language( 'slug' );
		$page    = self::from_request();
		if ( '' === $page || self::normalize( $current ) === $page ) {
			return $current;
		}
		foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
			if ( self::normalize( $slug ) === $page ) {
				return (string) $slug;
			}
		}
		return $current;
	}

	/** A supported two-letter folder at the start of the path, past the site's own folder. */
	public static function from_path( $uri ) {
		$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
		$home = function_exists( 'home_url' ) ? (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) : '/';
		if ( '' !== $home && '/' !== $home && 0 === strpos( $path, rtrim( $home, '/' ) . '/' ) ) {
			$path = substr( $path, strlen( rtrim( $home, '/' ) ) );
		}
		if ( preg_match( '#^/([a-z]{2})(?:/|$)#i', $path, $m ) ) {
			$lang = strtolower( $m[1] );
			return self::is_supported( $lang ) && ! in_array( $lang, self::AMBIGUOUS_FOLDERS, true ) ? $lang : '';
		}
		return '';
	}

	/** The site's main language: the one the owner writes their own words in. */
	public static function main() {
		$lang = '';
		if ( function_exists( 'pll_default_language' ) ) {
			$lang = self::normalize( pll_default_language( 'slug' ) );
		}
		if ( '' === $lang && function_exists( 'apply_filters' ) ) {
			$lang = self::normalize( apply_filters( 'wpml_default_language', null ) );
		}
		if ( '' === $lang ) {
			$locale = function_exists( 'get_option' ) ? (string) get_option( 'WPLANG', '' ) : '';
			$lang   = '' === $locale ? 'en' : self::normalize( $locale );
		}
		return '' === $lang ? 'en' : $lang;
	}

	/** The first other language the owner's switch offers: Spanish, or English on a Spanish site. */
	public static function second() {
		return 'es' === self::main() ? 'en' : 'es';
	}

	/**
	 * Every language beside the main one that the owner's switches offer (#766, mockup 6): the second
	 * language always, as before, then each other language the site has pages in, in SUPPORTED's order.
	 * The site's languages come from Polylang, else WPML, else top-level pages named by a language code.
	 */
	public static function others() {
		$main = self::main();
		if ( isset( self::$others[ $main ] ) ) {
			return self::$others[ $main ];
		}
		$found = array( self::second() );
		foreach ( self::site_languages() as $lang ) {
			if ( $lang !== $main ) {
				$found[] = $lang;
			}
		}
		$out = array();
		foreach ( self::SUPPORTED as $lang ) {
			if ( $lang !== $main && in_array( $lang, $found, true ) ) {
				$out[] = $lang;
			}
		}
		self::$others[ $main ] = $out;
		return $out;
	}

	/** The supported languages the site has pages in, as far as can be known. */
	private static function site_languages() {
		$langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$langs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		} elseif ( function_exists( 'apply_filters' ) && is_array( $wpml = apply_filters( 'wpml_active_languages', null ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found
			$langs = array_keys( $wpml );
		} else {
			foreach ( self::SUPPORTED as $lang ) {
				if ( ! in_array( $lang, self::AMBIGUOUS_FOLDERS, true ) && self::page_count( $lang ) > 0 ) {
					$langs[] = $lang;
				}
			}
		}
		$out = array();
		foreach ( $langs as $lang ) {
			$lang = self::normalize( $lang );
			if ( self::is_supported( $lang ) ) {
				$out[] = $lang;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * How many published pages are in a language, for the Chat Window tab's "Español 12 pages". Polylang
	 * counts them; without it, the published pages under a top-level page whose slug is the language
	 * code (/es/...). 0 when it cannot be known, and the tab then shows no number.
	 */
	public static function page_count( $lang ) {
		$lang = self::normalize( $lang );
		if ( ! self::is_supported( $lang ) ) {
			return 0;
		}
		if ( isset( self::$counts[ $lang ] ) ) {
			return self::$counts[ $lang ];
		}

		$count = 0;
		if ( function_exists( 'pll_count_posts' ) ) {
			$count = (int) pll_count_posts( $lang, array( 'post_type' => 'page' ) );
		} elseif ( function_exists( 'get_page_by_path' ) && function_exists( 'get_pages' ) ) {
			$parent = get_page_by_path( $lang, OBJECT, 'page' );
			if ( $parent ) {
				$count = count( get_pages( array( 'child_of' => (int) $parent->ID, 'post_status' => 'publish', 'number' => 0 ) ) );
			}
		}

		self::$counts[ $lang ] = max( 0, $count );
		return self::$counts[ $lang ];
	}

	/**
	 * What the Chat Window tab needs for its "Words for English | Español | Português" switch (#703
	 * mockup 2, #766 mockup 6): the languages, SiteStaffr's own words in each (English text -> that
	 * language, which the boxes show as gray hints and the preview draws with), and each one's page
	 * count. `second`, `count` and `secondWords` are the first other language, as 1.78 sent them.
	 * Empty when the site's main language is not one SiteStaffr carries, so the tab stays as it was.
	 */
	public static function panel_editor_data() {
		$main = self::main();
		if ( ! self::is_supported( $main ) ) {
			return array();
		}
		$others = self::others();
		$counts = array();
		$words  = array();
		$dirs   = array();
		foreach ( $others as $lang ) {
			$counts[ $lang ] = self::page_count( $lang );
			$words[ $lang ]  = self::panel_words( $lang );
			$dirs[ $lang ]   = self::dir( $lang );
		}
		return array(
			'main'        => $main,
			'second'      => $others[0],
			'others'      => $others,
			'names'       => self::names( array_merge( array( $main ), $others ) ),
			'count'       => $counts[ $others[0] ],
			'counts'      => $counts,
			'mainWords'   => self::panel_words( $main ),
			'secondWords' => $words[ $others[0] ],
			'words'       => $words,
			'dirs'        => $dirs,
		);
	}

	/** Each language's name in the owner's admin language ("Portuguese"), for sentences on the owner screens. */
	public static function labels() {
		return array(
			'en' => __( 'English', 'sitestaffr' ),
			'es' => __( 'Spanish', 'sitestaffr' ),
			'de' => __( 'German', 'sitestaffr' ),
			'ja' => __( 'Japanese', 'sitestaffr' ),
			'fr' => __( 'French', 'sitestaffr' ),
			'ru' => __( 'Russian', 'sitestaffr' ),
			'pt' => __( 'Portuguese', 'sitestaffr' ),
			'it' => __( 'Italian', 'sitestaffr' ),
			'nl' => __( 'Dutch', 'sitestaffr' ),
			'pl' => __( 'Polish', 'sitestaffr' ),
			'tr' => __( 'Turkish', 'sitestaffr' ),
			'zh' => __( 'Chinese', 'sitestaffr' ),
			'fa' => __( 'Persian', 'sitestaffr' ),
			'vi' => __( 'Vietnamese', 'sitestaffr' ),
			'id' => __( 'Indonesian', 'sitestaffr' ),
			'ko' => __( 'Korean', 'sitestaffr' ),
			'cs' => __( 'Czech', 'sitestaffr' ),
			'ar' => __( 'Arabic', 'sitestaffr' ),
			'uk' => __( 'Ukrainian', 'sitestaffr' ),
			'hu' => __( 'Hungarian', 'sitestaffr' ),
		);
	}

	/** NAMES for these languages only. */
	private static function names( array $langs ) {
		$out = array();
		foreach ( $langs as $lang ) {
			$out[ $lang ] = self::NAMES[ $lang ];
		}
		return $out;
	}

	/**
	 * The language the Chat Window preview draws in: the language whose view is selected (its code, or
	 * 'second' for the first other one, as 1.78 asked), the main one otherwise. Null (draw as the page
	 * language says) when the main language is not one SiteStaffr carries.
	 *
	 * @param mixed $view A language code, or 'second'.
	 */
	public static function preview_language( $view ) {
		$main = self::main();
		if ( ! self::is_supported( $main ) ) {
			return null;
		}
		if ( 'second' === $view ) {
			return self::second();
		}
		return is_string( $view ) && in_array( $view, self::others(), true ) ? $view : $main;
	}

	/**
	 * What the Form tab needs to offer the other languages (#701 mockup 4, #766): the languages, their
	 * names, and SiteStaffr's own words in each, which the editor shows as gray hints and uses to build
	 * that language's rows as the owner types. `second`, `types`, `words` and `card_heading` are the
	 * first other language, as 1.78 sent them; `langs` holds the same for every one. Empty when the
	 * site's main language is not one SiteStaffr carries, so the tab stays exactly as it was.
	 */
	public static function form_editor_data() {
		$main = self::main();
		if ( ! self::is_supported( $main ) ) {
			return array();
		}
		$others = self::others();
		$langs  = array();
		foreach ( $others as $lang ) {
			$panel = self::panel_words( $lang );
			$words = array();
			foreach ( array( 'send', 'thanks_title', 'thanks_message', 'opener', 'to_start', 'first_detail', 'or', 'answer_question' ) as $key ) {
				$words[ $key ] = self::text( $key, $lang, '' );
			}
			$langs[ $lang ] = array(
				'types'        => self::field_types( $lang ),
				'words'        => $words,
				'card_heading' => isset( $panel['Your details'] ) ? $panel['Your details'] : 'Your details',
				'dir'          => self::dir( $lang ),
			);
		}
		$first = $langs[ $others[0] ];
		return array(
			'main'         => $main,
			'second'       => $others[0],
			'others'       => $others,
			'names'        => self::names( array_merge( array( $main ), $others ) ),
			'labels'       => array_intersect_key( self::labels(), array_flip( array_merge( array( $main ), $others ) ) ),
			'types'        => $first['types'],
			'words'        => $first['words'],
			'card_heading' => $first['card_heading'],
			'langs'        => $langs,
		);
	}

	/**
	 * Which of the owner's language slots a page reads: that language's words on a page in any
	 * supported language other than the main one, '' (the owner's main words) everywhere else.
	 */
	public static function owner_slot( $lang ) {
		$lang = (string) $lang;
		return ( self::is_supported( $lang ) && $lang !== self::main() ) ? $lang : '';
	}

	/**
	 * One of SiteStaffr's own words in a page language.
	 *
	 * @param string $key      A key of words().
	 * @param string $lang     The page language.
	 * @param string $fallback What __() gives today; returned for an unsupported language.
	 */
	public static function text( $key, $lang, $fallback ) {
		if ( ! self::is_supported( $lang ) ) {
			return $fallback;
		}
		$words = self::words( $lang );
		return isset( $words[ $key ] ) ? $words[ $key ] : $fallback;
	}

	/** Every built-in word in one language, or array() for an unsupported one. */
	public static function words( $lang ) {
		$file = self::file( (string) $lang );
		return isset( $file['words'] ) && is_array( $file['words'] ) ? $file['words'] : array();
	}

	/**
	 * The field types' own words in a page language: label, phrase (what the `add` error completes)
	 * and question. Empty for English, whose source is SiteStaffr_Form_Fields::types().
	 */
	public static function field_types( $lang ) {
		if ( 'en' === $lang ) {
			return array();
		}
		$file = self::file( (string) $lang );
		return isset( $file['field_types'] ) && is_array( $file['field_types'] ) ? $file['field_types'] : array();
	}

	/**
	 * The chat window's own words in a page language, keyed by the English text the script holds
	 * (public/js/sitestaffr-panel.js, its t()). Empty for English and for unsupported languages, so
	 * those pages run the script exactly as before. Day keys: "day:mon" after "opens", "dd:mon" in
	 * the hours summary; "clock:hour" and "clock:hourmin", when present, draw a 24-hour clock.
	 */
	public static function panel_words( $lang ) {
		if ( 'en' === $lang ) {
			return array();
		}
		$file = self::file( (string) $lang );
		return isset( $file['panel'] ) && is_array( $file['panel'] ) ? $file['panel'] : array();
	}

	/** A language's file, or array() for an unsupported code (the code is checked before it names a file). */
	private static function file( $lang ) {
		if ( ! self::is_supported( $lang ) ) {
			return array();
		}
		if ( ! isset( self::$files[ $lang ] ) ) {
			$path                 = dirname( __FILE__ ) . '/page-words/' . $lang . '.php';
			$file                 = is_readable( $path ) ? include $path : array();
			self::$files[ $lang ] = is_array( $file ) ? $file : array();
		}
		return self::$files[ $lang ];
	}
}
