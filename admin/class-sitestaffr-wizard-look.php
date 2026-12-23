<?php
/**
 * The setup wizard's "Your chat window" screen (#395, Task 6.4): what it reads, what it loads.
 *
 * The screen shows the Match my site result once, suggests a look from the business info and
 * lets the owner pick one. Reading is here; SAVING goes through the existing nonce- and
 * capability-checked handlers (`sitestaffr_save_site_style` and the widget settings `chat`
 * section), so no new write path exists. Everything is behind the redesign filter: with it off
 * the wizard is exactly the 3-step wizard it was.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 * @since      1.60.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Wizard_Look {

	/** Wizard steps with the chat window screen: 1 Business Info, 2 Plan, 3 Train Your AI Agent, 4 Your chat window. */
	const STEPS = 4;

	/** Is the fourth step part of the wizard? Only when the redesign is switched on. */
	public static function enabled() {
		return class_exists( 'SiteStaffr_Panel_Look' ) && SiteStaffr_Panel_Look::redesign_enabled();
	}

	/** How many steps the wizard has right now. */
	public static function total_steps() {
		return self::enabled() ? self::STEPS : 3;
	}

	/**
	 * The looks the owner can pick from, in the order they are shown. Quick Sheet is absent only
	 * when a site hides it with the filter behind SiteStaffr_Panel_Look::sheet_verified() (#619).
	 *
	 * @return array<int,array{name:string,label:string,blurb:string}>
	 */
	public static function looks() {
		$all = array(
			'front_desk'  => array( __( 'Front Desk', 'sitestaffr' ), __( 'Friendly and clear. Good for clinics, dental offices, insurance and home services.', 'sitestaffr' ) ),
			'concierge'   => array( __( 'Concierge', 'sitestaffr' ), __( 'Quiet and polished. Good for law, finance, architects, spas and fine dining.', 'sitestaffr' ) ),
			'workshop'    => array( __( 'Workshop', 'sitestaffr' ), __( 'Dark, bold and easy to tap. Good for auto, roofing, HVAC, plumbing and towing.', 'sitestaffr' ) ),
			'quick_sheet' => array( __( 'Quick Sheet', 'sitestaffr' ), __( 'Three big actions on a half sheet. Good for bakeries, restaurants, salons and shops.', 'sitestaffr' ) ),
			'talk_now'    => array( __( 'Talk Now', 'sitestaffr' ), __( 'One big Talk button. Good for after hours help and emergencies.', 'sitestaffr' ) ),
			'poster'      => array( __( 'Poster', 'sitestaffr' ), __( 'Bold black outlines and hard shadows. Good for gyms, food trucks, tattoo shops and event venues.', 'sitestaffr' ) ),
			'blueprint'   => array( __( 'Blueprint', 'sitestaffr' ), __( 'Grid paper and a title block. Good for architects, home builders, remodelers and landscapers.', 'sitestaffr' ) ),
			'sketch'      => array( __( 'Sketch', 'sitestaffr' ), __( 'Lines drawn by hand and a highlighter. Good for preschools, tutors, music and art lessons and pet sitters.', 'sitestaffr' ) ),
			'lobby'       => array( __( 'Lobby', 'sitestaffr' ), __( 'A wide window with a side in your color for the name, hours and phone. Good for hotels, inns, law firms and boutique offices.', 'sitestaffr' ) ),
			'atrium'      => array( __( 'Atrium', 'sitestaffr' ), __( 'Centered and calm: open now first, then Type, Talk or Phone. Good for clinics, dentists, vets and care providers.', 'sitestaffr' ) ),
		);

		$out = array();
		foreach ( SiteStaffr_Panel_Look::LOOK_NAMES as $name ) {
			if ( 'quick_sheet' === $name && ! SiteStaffr_Panel_Look::sheet_verified() ) {
				continue;
			}
			$out[] = array(
				'name'  => $name,
				'label' => $all[ $name ][0],
				'blurb' => $all[ $name ][1],
			);
		}

		return $out;
	}

	/**
	 * The first family of a CSS font stack, for people: `"Inter", Cardo, serif` is Inter.
	 *
	 * @param string $stack A sanitized font stack ('' when the theme names none).
	 * @return string
	 */
	public static function font_name( $stack ) {
		$first = trim( (string) strtok( (string) $stack, ',' ) );

		return trim( $first, " \t\"'" );
	}

	/**
	 * What the screen shows: the Match my site result, the suggested look, the facts the previews
	 * need. The style is the confirmed or block theme reading; failing that, a sample the owner
	 * took earlier and has not confirmed (offered, never used until confirmed).
	 *
	 * @return array
	 */
	public static function data() {
		$style   = SiteStaffr_Site_Style::effective();
		$pending = false;
		if ( SiteStaffr_Site_Style::is_empty( $style ) && SiteStaffr_Site_Style::has_pending() ) {
			$style   = SiteStaffr_Site_Style::pending();
			$pending = true;
		}

		$business = get_option( 'sitestaffr_settings', array() );
		$phone    = ( is_array( $business ) && isset( $business['business_phone'] ) && is_string( $business['business_phone'] ) ) ? trim( $business['business_phone'] ) : '';
		// get_bloginfo() hands back an entity-encoded title; the browser escapes what it renders, so decode once here.
		$name = html_entity_decode( SiteStaffr_Widget_Settings_Provider::chat_title(), ENT_QUOTES, 'UTF-8' );

		return array(
			'suggested' => SiteStaffr_Panel_Look::suggest_for_site(),
			'looks'     => self::looks(),
			'table'     => SiteStaffr_Panel_Look::LOOKS,
			'style'     => array(
				'color'   => (string) $style['color'],
				'font'    => (string) $style['font'],
				'name'    => self::font_name( $style['font'] ),
				'radius'  => $style['radius'],
				'source'  => isset( $style['source'] ) && 'block' === $style['source'] ? 'block' : 'sampled',
				'found'   => ! SiteStaffr_Site_Style::is_empty( $style ),
				'pending' => $pending,
			),
			'logo'      => SiteStaffr_Widget_Settings_Provider::chat_logo_url(),
			'brand'     => SiteStaffr_Widget_Settings_Provider::chat_brand(),
			'name'      => $name,
			'short'     => SiteStaffr_Panel_Look::short_name( $name ),
			'phone'     => $phone,
			'questions' => array(
				__( 'What do you offer?', 'sitestaffr' ),
				__( 'How much does it cost?', 'sitestaffr' ),
				__( 'When are you open?', 'sitestaffr' ),
			),
			'radii'     => array(
				'square' => 2,
				'soft'   => 10,
				'round'  => 20,
				'site'   => SiteStaffr_Panel_Look::site_radius( array( 'radius' => $style['radius'] ) ),
			),
		);
	}

	/**
	 * AJAX: the screen's data, read when the owner reaches it (the business description is only
	 * saved at the end of step 3, so the suggestion cannot be made when the page loads).
	 * Read only: nothing is written here.
	 *
	 * @return void
	 */
	public static function ajax_data() {
		check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ), 403 );
			return;
		}

		if ( ! self::enabled() ) {
			wp_send_json_error( array( 'message' => __( 'This screen is not available yet.', 'sitestaffr' ) ), 404 );
			return;
		}

		wp_send_json_success( self::data() );
	}

	/** Cache-bust version for an asset: plugin version plus the file's mtime (as SiteStaffr_Admin does). */
	private static function version( $relative_path ) {
		$full  = SITESTAFFR_PLUGIN_DIR . ltrim( $relative_path, '/' );
		$mtime = file_exists( $full ) ? filemtime( $full ) : 0;

		return $mtime ? SITESTAFFR_VERSION . '.' . $mtime : SITESTAFFR_VERSION;
	}

	/**
	 * Load the screen's script and styles, and the pieces it reuses: the panel's own CSS and markup
	 * builders (so the previews are the real panel, not screenshots) and, on a classic or page
	 * builder theme, the home page sampler.
	 *
	 * @param string $plugin_name Handle prefix.
	 * @return array The data the wizard script needs from the page (merged into sitestaffrWizardData).
	 */
	public static function enqueue( $plugin_name ) {
		if ( ! self::enabled() ) {
			return array();
		}

		wp_enqueue_style( $plugin_name . '-panel-base', SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-chat-panel.css', array(), self::version( 'public/css/sitestaffr-chat-panel.css' ) );
		wp_enqueue_style( $plugin_name . '-panel-looks', SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-panel-looks.css', array( $plugin_name . '-panel-base' ), self::version( 'public/css/sitestaffr-panel-looks.css' ) );
		wp_enqueue_style( $plugin_name . '-wizard-look', SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-wizard-look.css', array( $plugin_name . '-panel-looks' ), self::version( 'admin/css/sitestaffr-wizard-look.css' ) );

		wp_enqueue_script( 'sitestaffr-panel-model', SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-panel.js', array(), self::version( 'public/js/sitestaffr-panel.js' ), true );

		$deps = array( 'sitestaffr-panel-model' );
		if ( ! wp_is_block_theme() ) {
			wp_enqueue_script( $plugin_name . '-site-style-sampler', SITESTAFFR_PLUGIN_URL . 'admin/js/admin-site-style-sampler.js', array(), self::version( 'admin/js/admin-site-style-sampler.js' ), true );
			$deps[] = $plugin_name . '-site-style-sampler';
		}
		wp_enqueue_script( $plugin_name . '-wizard-look', SITESTAFFR_PLUGIN_URL . 'admin/js/setup-wizard-look.js', $deps, self::version( 'admin/js/setup-wizard-look.js' ), true );

		return array(
			'lookNonce' => wp_create_nonce( 'sitestaffr_save_widget_settings' ),
			'look'      => array(
				'canSample'  => ! wp_is_block_theme(),
				'sampleUrl'  => add_query_arg( 'sitestaffr_sample', '1', home_url( '/' ) ),
				// A frame can be read only on the same origin as this screen; otherwise the server reads the page.
				'sameOrigin' => SiteStaffr_Site_Style::same_origin( home_url( '/' ), admin_url() ),
			),
		);
	}
}
