<?php
/**
 * The chat panel's five looks over one set of controls (#395).
 *
 * A look is a bundle of starting values. The owner's own changes are listed in
 * `panel_overrides` ("yours") and win over any look; switching looks only changes
 * `panel_look`. Header style, message shapes and labels are not controls: the
 * stylesheet derives them from `data-ssp-look`.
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
	 * The look value of Common questions: build them from the site's pages. Starts with a NUL
	 * byte, which an owner cannot type and sanitize() strips from anything they write, so a question the owner
	 * writes as "suggested" is never mistaken for it.
	 */
	const SUGGESTED = "\0suggested";

	const LOOK_NAMES = array( 'front_desk', 'concierge', 'workshop', 'quick_sheet', 'talk_now' );

	/** Order matters: the admin grid and the "every look defines every control" test use it. */
	const CONTROL_KEYS = array( 'panel_color', 'panel_background', 'panel_corners', 'panel_font', 'panel_mark', 'panel_start', 'panel_phone', 'panel_questions', 'panel_hours', 'panel_main_action' );

	const ENUMS = array(
		'panel_background' => array( 'light', 'tinted', 'dark' ),
		'panel_corners'    => array( 'site', 'square', 'soft', 'round' ),
		'panel_font'       => array( 'site', 'clean' ),
		'panel_mark'       => array( 'logo', 'initial', 'none' ),
		'panel_start'      => array( 'talk_type', 'voice_first', 'main_actions' ),
		'panel_phone'      => array( 'full', 'sheet' ),
		'panel_hours'      => array( 'on', 'off' ),
	);

	/** From the approved gallery (assets/data.js window.CONCEPTS) and spec decision 1. */
	const LOOKS = array(
		'front_desk'  => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'site', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => self::SUGGESTED, 'panel_hours' => 'on', 'panel_main_action' => 'auto' ),
		'concierge'   => array( 'panel_color' => 'site', 'panel_background' => 'tinted', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'initial', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => self::SUGGESTED, 'panel_hours' => 'on', 'panel_main_action' => 'auto' ),
		'workshop'    => array( 'panel_color' => 'site', 'panel_background' => 'dark', 'panel_corners' => 'square', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'talk_type', 'panel_phone' => 'full', 'panel_questions' => self::SUGGESTED, 'panel_hours' => 'on', 'panel_main_action' => 'auto' ),
		'quick_sheet' => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'main_actions', 'panel_phone' => 'sheet', 'panel_questions' => self::SUGGESTED, 'panel_hours' => 'on', 'panel_main_action' => 'auto' ),
		'talk_now'    => array( 'panel_color' => 'site', 'panel_background' => 'light', 'panel_corners' => 'round', 'panel_font' => 'site', 'panel_mark' => 'logo', 'panel_start' => 'voice_first', 'panel_phone' => 'full', 'panel_questions' => self::SUGGESTED, 'panel_hours' => 'on', 'panel_main_action' => 'auto' ),
	);

	/**
	 * Has the half sheet passed Mario's real-iPhone check? Until it has, Quick Sheet and
	 * the Half sheet choice do not exist for owners (spec decision 6). The sandbox flips it
	 * with a mu-plugin: add_filter( 'sitestaffr_panel_sheet_verified', '__return_true' );
	 */
	public static function sheet_verified() {
		return (bool) apply_filters( 'sitestaffr_panel_sheet_verified', false );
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
			$value       = sanitize_key( (string) $input[ $key ] );
			$ok          = in_array( $value, $allowed, true ) && ( 'sheet' !== $value || self::sheet_verified() );
			$out[ $key ] = $ok ? $value : $defaults[ $key ];
		}

		if ( isset( $input['panel_color'] ) ) {
			$hex                = sanitize_hex_color( strtolower( trim( (string) $input['panel_color'] ) ) );
			$out['panel_color'] = $hex ? $hex : 'site';
		}

		if ( isset( $input['panel_questions'] ) ) {
			$raw = (string) $input['panel_questions'];
			if ( self::SUGGESTED === $raw ) {
				$out['panel_questions'] = self::SUGGESTED;
			} else {
				$lines = array();
				foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
					$line = sanitize_text_field( str_replace( chr( 0 ), '', $line ) );
					if ( '' !== $line ) {
						$lines[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 80 ) : substr( $line, 0, 80 );
					}
				}
				$out['panel_questions'] = implode( "\n", array_slice( $lines, 0, 3 ) );
			}
		}

		if ( isset( $input['panel_main_action'] ) ) {
			$raw = (string) $input['panel_main_action'];
			if ( in_array( $raw, array( 'auto', 'call' ), true ) ) {
				$out['panel_main_action'] = $raw;
			} elseif ( 0 === strpos( $raw, 'form:' ) && '' !== sanitize_key( substr( $raw, 5 ) ) ) {
				$out['panel_main_action'] = 'form:' . sanitize_key( substr( $raw, 5 ) );
			} else {
				$out['panel_main_action'] = 'auto';
			}
		}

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
		$mark = ( 'logo' === $r['panel_mark'] && '' === SiteStaffr_Widget_Settings_Provider::chat_logo_url() ) ? 'initial' : $r['panel_mark'];
		return array(
			'data-ssp-look'    => $r['panel_look'],
			'data-ssp-bg'      => $r['panel_background'],
			'data-ssp-corners' => $r['panel_corners'],
			'data-ssp-font'    => $r['panel_font'],
			'data-ssp-mark'    => $mark,
			'data-ssp-start'   => $r['panel_start'],
			'data-ssp-phone'   => $r['panel_phone'],
		);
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
		$fill = SiteStaffr_Widget_Settings_Provider::text_safe_fill( self::brand( $settings ) );

		return array( 'fill' => $fill, 'ink' => SiteStaffr_Widget_Settings_Provider::wcag_ink( $fill ) );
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

		$radii  = array( 'square' => 2, 'soft' => 10, 'round' => 20 );
		$radius = isset( $radii[ $r['panel_corners'] ] ) ? $radii[ $r['panel_corners'] ] : self::site_radius( $site );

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

		$logo = 'logo' === $r['panel_mark'] ? SiteStaffr_Widget_Settings_Provider::chat_logo_url() : '';
		if ( '' !== $logo ) {
			$out .= ' --ss-logo: url("' . esc_url_raw( $logo ) . '");';
		}

		return $out;
	}

	/**
	 * The launcher's welcome line when the owner has not written one (Front Desk wording).
	 *
	 * @param string $mode voice | text | both, as the renderer resolved it.
	 */
	public static function default_tooltip( $mode ) {
		$how = array( 'voice' => 'by voice', 'text' => 'by text', 'both' => 'by voice or text' );
		$how = isset( $how[ $mode ] ) ? $how[ $mode ] : $how['both'];
		/* translators: 1: business name, 2: "by voice or text" and its variants */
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
	public static function client_config( array $settings, $mode = null ) {
		$r = self::resolve( $settings );

		if ( null === $mode ) {
			$mode = isset( $settings['mode'] ) ? sanitize_key( (string) $settings['mode'] ) : 'both';
		}
		if ( ! in_array( $mode, array( 'voice', 'text', 'both' ), true ) ) {
			$mode = 'both';
		}

		// Compare against the constant: an owner cannot type the sentinel (it starts with a NUL byte).
		if ( self::SUGGESTED === $r['panel_questions'] ) {
			$questions = class_exists( 'SiteStaffr_Panel_Questions' ) ? SiteStaffr_Panel_Questions::suggest() : array();
		} else {
			$questions = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $r['panel_questions'] ) ), 'strlen' ) );
		}

		$hours = null;
		if ( 'on' === $r['panel_hours'] && class_exists( 'SiteStaffr_Business_Hours' ) && 'configured' === SiteStaffr_Business_Hours::get_state() ) {
			$hours = array(
				'schedule' => SiteStaffr_Business_Hours::get_schedule(),
				'tz'       => wp_timezone_string(),
				'offset'   => (int) round( (float) get_option( 'gmt_offset' ) * 60 ),
			);
		}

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
			'mainAction' => self::main_action( (string) $r['panel_main_action'], $phone ),
			'name'       => $name,
			'short'      => $short,
			'logo'       => SiteStaffr_Widget_Settings_Provider::chat_logo_url(),
			'mode'       => $mode,
		);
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
	}

	/**
	 * What the preview draws for settings the owner has not saved: the same attributes, custom
	 * properties and panel config the live page would print for them. `$raw` passes through
	 * sanitize() and is laid over the stored settings; nothing is written.
	 *
	 * @param array  $stored The stored widget settings.
	 * @param array  $raw    The owner screen's unsaved panel_* values.
	 * @param string $mode   voice | text | both ("Visitors can", which may be unsaved too).
	 * @return array{attrs:array<string,string>,vars:array<string,string>,config:array}
	 */
	public static function preview_render( array $stored, array $raw, $mode ) {
		$settings                  = array_merge( $stored, self::sanitize( $raw ) );
		$settings['panel_version'] = self::VERSION;

		$vars = array();
		preg_match_all( '/(--[a-z0-9-]+):\s*([^;]+);/', self::vars( $settings ), $pairs, PREG_SET_ORDER );
		foreach ( $pairs as $pair ) {
			$vars[ $pair[1] ] = trim( $pair[2] );
		}

		return array(
			'attrs'  => self::attr_map( $settings ),
			'vars'   => $vars,
			'config' => self::client_config( $settings, $mode ),
		);
	}

	/**
	 * The one action the owner wants visitors to take (Workshop's first jump-to, Quick Sheet's third).
	 *
	 * Only Call is offered. A Guided Form is not: it runs as its own button's conversation (that
	 * button's persona, declared fields, greeting, card and finish screen), none of which the
	 * floating panel carries, and sending the form's title as a chat message would start a plain
	 * chat lead while looking like the form. So `auto`, `call` and any `form:<key>` all resolve to
	 * Call when the business has a phone, and to nothing when it does not.
	 *
	 * @param string $value Unused today: panel_main_action (`auto`, `call` or `form:<key>`).
	 * @param string $phone The Business Profile phone ('' when none).
	 * @return array|null {type:'call'} or null.
	 */
	public static function main_action( $value, $phone ) {
		return '' !== $phone ? array( 'type' => 'call' ) : null;
	}

	/** Bumped when stored panel settings need a one-time rewrite. */
	const MIGRATION_VERSION = 1;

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
	 * Run migrate_from_presets() once per MIGRATION_VERSION. Hooked to `init`.
	 *
	 * Claims MIGRATION_LOCK first (add_option fails when it exists, so one request wins; a claim
	 * older than 60 seconds is a crashed request and is taken over). Then writes only the
	 * panel_* keys it computed onto a fresh read of the option, so a save that lands between
	 * the read and the write is kept rather than overwritten with a stale copy.
	 */
	public static function maybe_migrate() {
		if ( (int) get_option( 'sitestaffr_panel_migration', 0 ) >= self::MIGRATION_VERSION ) {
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
		if ( is_array( $settings ) && $settings ) {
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
