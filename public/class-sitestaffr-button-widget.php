<?php
/**
 * SiteStaffr Button Widget
 *
 * Handles the [sitestaffr_button] shortcode for inline button widget.
 * Renders a customizable button with full Elementor-style styling options.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      0.11.75
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

/**
 * SiteStaffr Button Widget class.
 *
 * Provides an inline button widget that can be placed anywhere on the site.
 * Supports extensive styling customization via shortcode attributes.
 *
 * @since      0.11.75
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @author     SiteStaffr
 */
class SiteStaffr_Button_Widget {

	/**
	 * Initialize the button widget.
	 *
	 * Registers the shortcode and enqueues assets.
	 *
	 * @since    0.11.75
	 */
	public function __construct() {
		// Register shortcode
		add_shortcode( 'sitestaffr_button', array( $this, 'render_button' ) );

		// Shared handlers are registered once by router (first owner wins).
		SiteStaffr_Public_Ajax_Router::register_shared_handlers( $this );

		// Explicit button-only aliases route to button handler ownership.
		SiteStaffr_Public_Ajax_Router::register_button_alias_handlers( $this );
	}

	/**
	 * Get API secret for HMAC signing.
	 *
	 * Prefers per-site secret (registered sites), falls back to global secret.
	 * This supports gradual migration from global to per-site secrets.
	 *
	 * @since    0.13.72
	 * @return   string    API secret for HMAC signing.
	 */
	private function get_api_secret() {
		// Try per-site secret first (v0.13.72+)
		$site_api_secret = get_option( 'sitestaffr_site_api_secret' );
		if ( ! empty( $site_api_secret ) ) {
			return $site_api_secret;
		}

		// Fall back to global secret (backward compatibility)
		$global_api_secret = get_option( 'sitestaffr_api_secret' );
		if ( ! empty( $global_api_secret ) ) {
			return $global_api_secret;
		}

		// No secret available (should not happen after activation)
		return '';
	}

	/**
	 * Build runtime custom instructions passed to middleware for Realtime sessions.
	 *
	 * Adds non-negotiable caller-name handling rules while preserving business-provided
	 * custom instructions from plugin settings.
	 *
	 * @since 0.13.85
	 * @param array $saved_settings Plugin settings array.
	 * @return string Combined instruction text.
	 */
	private function get_realtime_custom_instructions( $saved_settings ) {
		return isset( $saved_settings['custom_instructions'] ) ? sanitize_textarea_field( $saved_settings['custom_instructions'] ) : '';
	}


	/**
	 * Render the button widget.
	 *
	 * Shortcode: [sitestaffr_button]
	 *
	 * Full styling options available (see implementation plan Section 4).
	 *
	 * @since    0.11.75
	 * @param    array    $atts    Shortcode attributes.
	 * @return   string            Button HTML.
	 */
	public function render_button( $atts ) {
		// Get saved widget settings
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();
		$default_button_border_radius = $this->get_button_border_radius_default( $widget_settings );

		// Resolve the named preset BEFORE shortcode_atts, so its styling becomes the defaults
		// array and any inline attribute still overrides it — inline attributes are the second
		// argument to shortcode_atts and keep winning exactly as they always have. That is what
		// keeps the marketing site's fifteen-attribute call sites working untouched.
		//
		// A preset-less shortcode resolves to Default, whose style is computed live from the
		// same widget settings with the same fallbacks this array used to inline, so its output
		// is unchanged. An unknown or disabled key also resolves to Default rather than erroring.
		// ⚠️ `persona` is the older spelling of `preset` and still has to name the same record.
		// sitestaffr.com's own homepage calls this shortcode with persona="onboarding" and no
		// preset, which resolved the preset to DEFAULT while still emitting
		// data-persona="onboarding". The split is invisible and it half-works, which is why it
		// survived: the middleware resolves the button from the posted persona, so the model got
		// the right instructions and field list, while the browser got Default — no declared
		// fields to accept an update_contact_field for, and no per-button greeting. That is the
		// production symptom the whole thread started from, and no amount of configuring the
		// button on the site could have fixed it.
		$preset_key = isset( $atts['preset'] ) ? sanitize_key( $atts['preset'] ) : '';
		if ( '' === $preset_key && isset( $atts['persona'] ) ) {
			$preset_key = sanitize_key( $atts['persona'] );
		}
		$preset        = SiteStaffr_Buttons::resolve( $preset_key );
		$preset_style  = isset( $preset['style'] ) && is_array( $preset['style'] ) ? $preset['style'] : array();

		/**
		 * A preset's value for one presentation attribute, or the shortcode's own fallback.
		 *
		 * @param string $att      Attribute name.
		 * @param string $fallback Value to use when the preset does not carry one.
		 * @return string
		 */
		$from_preset = function ( $att, $fallback ) use ( $preset_style ) {
			return isset( $preset_style[ $att ] ) && '' !== $preset_style[ $att ]
				? $preset_style[ $att ]
				: $fallback;
		};

		// Kept for the fill rule below: an inline background is the author's and still wins.
		$inline_atts = is_array( $atts ) ? $atts : array();

		// Parse attributes with defaults (preset styling, else saved settings)
		$atts = shortcode_atts(
			array(
				// Preset
				'preset'           => '',

				// Text
				'text'             => $from_preset( 'text', 'Contact Us' ),
				'font_size'        => $from_preset( 'font_size', '16px' ),
				'font_weight'      => $from_preset( 'font_weight', '600' ),
				'text_color'       => $from_preset( 'text_color', '#ffffff' ),
				'text_transform'   => $from_preset( 'text_transform', 'none' ),

				// Background
				'fill'             => $from_preset( 'fill', 'on' ),
				'background_color' => $from_preset( 'background_color', '#1FB6CC' ),
				'hover_background' => $from_preset( 'hover_background', '#17A2B8' ),
				'gradient'         => $from_preset( 'gradient', 'on' ),
				'gradient_end'     => $from_preset( 'gradient_end', '#10b981' ),

				// Border
				'border_radius'    => $from_preset( 'border_radius', $default_button_border_radius ),
				'border_width'     => $from_preset( 'border_width', '0' ),
				'border_color'     => $from_preset( 'border_color', '#1FB6CC' ),
				'border_style'     => $from_preset( 'border_style', 'solid' ),

				// Shadow
				'box_shadow'       => $from_preset( 'box_shadow', 'on' ),
				'shadow_color'     => $from_preset( 'shadow_color', 'rgba(0,0,0,0.2)' ),
				'shadow_blur'      => $from_preset( 'shadow_blur', '10px' ),
				'shadow_offset'    => $from_preset( 'shadow_offset', '4px' ),

				// Size
				'padding_x'        => $from_preset( 'padding_x', '24px' ),
				'padding_y'        => $from_preset( 'padding_y', '12px' ),
				'full_width'       => $from_preset( 'full_width', 'off' ),

				// Icon
				'icon'             => $from_preset( 'icon', 'sitestaffr' ),
				'icon_position'    => $from_preset( 'icon_position', 'left' ),
				'icon_size'        => $from_preset( 'icon_size', '18px' ),
				'icon_color'       => $from_preset( 'icon_color', '#ffffff' ),
				'hover_icon_color' => $from_preset( 'hover_icon_color', '' ),

				// Animation
				'hover_animation'  => $from_preset( 'hover_animation', 'none' ),

				// States
				'listening_text'   => $from_preset( 'listening_text', 'Listening...' ),
				'listening_color'  => $from_preset( 'listening_color', '#e74c3c' ),

				// Persona
				//
				// Defaults to the preset's own key, which is what makes per-button analytics and
				// per-button instructions work without the author naming the persona twice. An
				// explicit persona= still wins, so persona="onboarding" keeps working unchanged.
				'persona'          => '' !== $preset_key ? $preset['key'] : '',

				// Variant
				'variant'          => '',

				// Mode
				'mode'             => '',
				'sounds'           => 'on',
			),
			$atts,
			'sitestaffr_button'
		);

		// Sanitize all attributes
		$text             = sanitize_text_field( $atts['text'] );
		$font_size        = sanitize_text_field( $atts['font_size'] );
		$font_weight      = sanitize_text_field( $atts['font_weight'] );
		$text_color       = sanitize_hex_color( $atts['text_color'] );
		$text_transform   = sanitize_text_field( $atts['text_transform'] );
		$background_color = sanitize_hex_color( $atts['background_color'] );
		$hover_background = sanitize_hex_color( $atts['hover_background'] );
		$gradient         = sanitize_text_field( $atts['gradient'] );
		// Fill off is a border-only button (#367); picking Outline turns it off once and the owner
		// can turn it back on. A background passed on the shortcode itself still paints, unless
		// the shortcode also says fill="off".
		$fill             = ( 'off' === sanitize_key( $atts['fill'] ) && ( ! isset( $inline_atts['background_color'] ) || isset( $inline_atts['fill'] ) ) ) ? 'off' : 'on';
		$gradient_end     = sanitize_hex_color( $atts['gradient_end'] );
		$border_radius    = $this->normalize_border_radius_shorthand( sanitize_text_field( $atts['border_radius'] ), $default_button_border_radius );
		$border_width     = $this->normalize_css_length( sanitize_text_field( $atts['border_width'] ) );
		$border_color     = sanitize_hex_color( $atts['border_color'] );
		$border_style = sanitize_key( $atts['border_style'] );
		$valid_border_styles = array( 'none', 'solid', 'dashed', 'dotted', 'double' );
		if ( ! in_array( $border_style, $valid_border_styles, true ) ) {
			$border_style = 'solid';
		}
		$box_shadow       = sanitize_text_field( $atts['box_shadow'] );
		$shadow_color     = sanitize_text_field( $atts['shadow_color'] );
		$shadow_blur      = sanitize_text_field( $atts['shadow_blur'] );
		$shadow_offset    = sanitize_text_field( $atts['shadow_offset'] );
		$padding_x        = sanitize_text_field( $atts['padding_x'] );
		$padding_y        = sanitize_text_field( $atts['padding_y'] );
		$full_width       = sanitize_text_field( $atts['full_width'] );
		$icon             = sanitize_text_field( $atts['icon'] );
		$icon_position    = sanitize_text_field( $atts['icon_position'] );
		$icon_size        = sanitize_text_field( $atts['icon_size'] );
		$icon_color       = sanitize_hex_color( $atts['icon_color'] );
		$hover_icon_color = ! empty( $atts['hover_icon_color'] ) ? sanitize_hex_color( $atts['hover_icon_color'] ) : '';
		$hover_animation  = sanitize_text_field( $atts['hover_animation'] );
		$listening_text   = sanitize_text_field( $atts['listening_text'] );
		$listening_color  = sanitize_hex_color( $atts['listening_color'] );
		$persona          = sanitize_text_field( $atts['persona'] );
		$variant          = sanitize_key( $atts['variant'] );

		// Resolve button mode (voice, text, or both). The preset supplies the default; Default's
		// own mode reads through to button_mode, so a preset-less shortcode is unchanged.
		$mode_default = sanitize_key( $preset['mode'] );
		$mode = ! empty( $atts['mode'] ) ? sanitize_key( $atts['mode'] ) : $mode_default;
		if ( ! in_array( $mode, array( 'voice', 'text', 'both' ), true ) ) {
			$mode = 'voice';
		}

		// Override to text-only when voice minutes are exhausted (never for an exempt site), or
		// on the Free plan, where voice is a paid feature whatever the balance says.
		if ( 'text' !== $mode && class_exists( 'SiteStaffr_Billing_State' ) && ( SiteStaffr_Billing_State::voice_exhausted() || SiteStaffr_Billing_State::is_free_plan() ) ) {
			$mode = 'text';
		}

		$sounds_enabled = ( 'off' !== sanitize_key( $atts['sounds'] ) );

		if ( empty( $icon_color ) ) {
			$icon_color = $text_color;
		}

		// Validate enums
		$valid_transforms = array( 'none', 'uppercase', 'lowercase', 'capitalize' );
		if ( ! in_array( $text_transform, $valid_transforms, true ) ) {
			$text_transform = 'none';
		}

		$valid_icons = array( 'microphone', 'phone', 'chat', 'headset', 'sitestaffr', 'none' );
		if ( ! in_array( $icon, $valid_icons, true ) ) {
			$icon = 'microphone';
		}

		$valid_icon_positions = array( 'left', 'right' );
		if ( ! in_array( $icon_position, $valid_icon_positions, true ) ) {
			$icon_position = 'left';
		}

		$valid_animations = array( 'none', 'scale', 'glow', 'pulse' );
		if ( ! in_array( $hover_animation, $valid_animations, true ) ) {
			$hover_animation = 'none';
		}

		// Enqueue button assets
		$this->enqueue_assets( $mode, $sounds_enabled );

		// Pro-only features: variant="hero".
		$billing_cache = SiteStaffr_Billing_State::get_cache();
		$plan_name = isset( $billing_cache['plan_name'] ) ? sanitize_key( $billing_cache['plan_name'] ) : 'trial';
		$is_pro = ( 'pro' === $plan_name );

		if ( ! $is_pro ) {
			if ( 'hero' === $variant ) {
				$variant = '';
			}
		}

		// Get site ID (WordPress site URL)
		$site_id = sitestaffr_canonical_site_url();

		// NOTE: Auth token is NOT embedded in HTML to prevent caching issues
		// Token will be fetched dynamically via AJAX when button is clicked
		// This ensures guests on cached pages get fresh, valid tokens

		// Build CSS custom properties
		$style_vars = array(
			'--btn-text-color: ' . esc_attr( $text_color ),
			'--btn-font-size: ' . esc_attr( $font_size ),
			'--btn-font-weight: ' . esc_attr( $font_weight ),
			'--btn-text-transform: ' . esc_attr( $text_transform ),
			'--btn-padding-x: ' . esc_attr( $padding_x ),
			'--btn-padding-y: ' . esc_attr( $padding_y ),
			'--btn-border-radius: ' . esc_attr( $border_radius ),
			'--btn-bdw: ' . esc_attr( $border_width ),
			'--btn-bds: ' . esc_attr( $border_style ),
			'--btn-icon-size: ' . esc_attr( $icon_size ),
			'--btn-icon-color: ' . esc_attr( $icon_color ),
		);

		if ( ! empty( $hover_icon_color ) ) {
			$style_vars[] = '--btn-hover-icon-color: ' . esc_attr( $hover_icon_color );
		}

		// Background color or gradient. No fill paints nothing at rest; hover still uses the
		// owner's Hover color.
		if ( 'off' === $fill ) {
			$style_vars[] = '--btn-background: transparent';
			$style_vars[] = '--btn-hover-background: ' . esc_attr( $hover_background );
		} elseif ( 'on' === $gradient && ! empty( $gradient_end ) ) {
			$style_vars[] = '--btn-background: linear-gradient(135deg, ' . esc_attr( $background_color ) . ' 0%, ' . esc_attr( $gradient_end ) . ' 100%)';
			$style_vars[] = '--btn-hover-background: linear-gradient(135deg, ' . esc_attr( $hover_background ) . ' 0%, ' . esc_attr( $gradient_end ) . ' 100%)';
		} else {
			$style_vars[] = '--btn-background: ' . esc_attr( $background_color );
			$style_vars[] = '--btn-hover-background: ' . esc_attr( $hover_background );
		}

		// Border color
		if ( ! empty( $border_color ) && $border_width !== '0' && $border_style !== 'none' ) {
			$style_vars[] = '--btn-bdc: ' . esc_attr( $border_color );
		}

		// Box shadow
		if ( 'on' === $box_shadow ) {
			$style_vars[] = '--btn-box-shadow: 0 ' . esc_attr( $shadow_offset ) . ' ' . esc_attr( $shadow_blur ) . ' ' . esc_attr( $shadow_color );
		}

		// Neon skin — selected as a style preset; surface, ink and glow all come
		// from the owner's own settings rather than from constants in the stylesheet.
		// The skin is decided by THIS BUTTON's own preset, not by the site's. Reading the global
		// widget settings here meant one button set to Neon skinned every button on the page,
		// and a named button set to Neon rendered without its skin at all.
		$neon_settings = SiteStaffr_Buttons::widget_settings_shape( $preset );
		$neon_enabled  = SiteStaffr_Widget_Settings_Provider::is_neon_enabled( $neon_settings, 'button' );
		$neon_class    = ( $neon_enabled ? ' sitestaffr-theme-neon' : '' ) . SiteStaffr_Widget_Settings_Provider::get_glow_class( $neon_settings, 'button' );
		$neon_vars     = SiteStaffr_Widget_Settings_Provider::get_neon_style_vars( $neon_settings, 'button', $background_color );

		// Chat window: unlike the skin above, this is NOT per-button — the chat
		// panel and chooser are the same element regardless of which button opened
		// them, so they read the global widget settings ($widget_settings, from
		// line ~100 of this method), not this button's own style record.
		$chat_style_attrs = SiteStaffr_Widget_Settings_Provider::chat_style_attrs( $widget_settings );
		$chat_title       = SiteStaffr_Widget_Settings_Provider::chat_title();
		$chat_accent_vars = SiteStaffr_Widget_Settings_Provider::accent_style_vars( $background_color, $text_color, $widget_settings, 'button' );
		$chat_style_vars = SiteStaffr_Widget_Settings_Provider::chat_style_vars( $widget_settings );

		// Build CSS class list
		$classes = array( 'sitestaffr-button-widget' );
		$classes[] = 'icon-position-' . $icon_position;
		$classes[] = 'hover-animation-' . $hover_animation;
		if ( 'on' === $full_width ) {
			$classes[] = 'full-width';
		}
		if ( 'hero' === $variant ) {
			$classes[] = 'sitestaffr-button--hero';
		}
		if ( 'off' === $fill ) {
			$classes[] = 'sitestaffr-button--no-fill';
		}

		// ⚠️ Resolved through the ONE resolver, not read off the record. A button may be on a
		// Guided Form or still on its pre-Forms `contact_fields` list, and nothing downstream —
		// the card, the browser's contact memory, the signed payload — should have to know which.
		$preset_contact_fields = SiteStaffr_Buttons::collected_fields( $preset );

		// Build button HTML
		ob_start();
		?>
		<div class="sitestaffr-button-container<?php echo esc_attr( $neon_class ); ?>"
		     data-sitestaffr-widget="button"
		     data-site-id="<?php echo esc_attr( $site_id ); ?>"
		     data-listening-text="<?php echo esc_attr( $listening_text ); ?>"
		     data-idle-text="<?php echo esc_attr( $text ); ?>"
		     data-persona="<?php echo esc_attr( $persona ); ?>"
		     <?php
		     // The fields THIS button declared. The client needs them for two things the AI
		     // cannot do for it: accept an update_contact_field call for a key outside the
		     // standard four, and show the captured value on screen. Without them a declared
		     // field is asked for, answered, and dropped by the browser.
		     ?>
		     data-contact-fields="<?php echo esc_attr( wp_json_encode( SiteStaffr_Form_Fields::wire( $preset_contact_fields ) ) ); ?>"
		     <?php
		     // Per-button greeting. `sitestaffr_button_data` is localized once per PAGE, so the
		     // site-wide greeting there cannot differ between two buttons on the same page —
		     // which is why a button built to start a specific flow still opened with the site's
		     // "How can I help you today?" (staging, 2026-08-30). Empty means inherit.
		     ?>
		     data-greeting="<?php echo esc_attr( SiteStaffr_Buttons::resolved_greeting( $preset ) ); ?>"
		     data-mode="<?php echo esc_attr( $mode ); ?>"
		     data-ss-title="<?php echo esc_attr( $chat_title ); ?>"
		     <?php echo $chat_style_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chat_style_attrs() already escapes each value with esc_attr(). ?>
		     <?php
		     // ⚠️ An EMPTY custom property is not the same as an absent one, and the difference
		     // is invisible until something consumes it with a fallback. `sanitize_hex_color()`
		     // returns '' for a malformed value, and `--widget-bg-color: ;` makes every
		     // `var(--widget-bg-color, #1FB6CC)` invalid at computed-value time — the fallback
		     // does NOT apply, because the property IS set, just to nothing. The modal's border
		     // and heading would silently vanish rather than fall back. Omit instead of emitting
		     // empty, so the fallback is reachable.
		     $sitestaffr_style_vars = array();
		     if ( ! empty( $background_color ) ) {
		         $sitestaffr_style_vars[] = '--widget-bg-color: ' . $background_color;
		     }
		     if ( ! empty( $hover_background ) ) {
		         $sitestaffr_style_vars[] = '--widget-hover-bg-color: ' . $hover_background;
		     }
		     if ( ! empty( $text_color ) ) {
		         $sitestaffr_style_vars[] = '--widget-icon-color: ' . $text_color;
		     }
		     $sitestaffr_style_attr = implode( '; ', $sitestaffr_style_vars );
		     if ( '' !== $sitestaffr_style_attr ) {
		         $sitestaffr_style_attr .= ';';
		     }
		     $sitestaffr_style_attr .= $neon_vars;

		     // Same "omit, don't emit empty" rule as above: accent_style_vars() already
		     // returns '' when the background is empty, so only append what it and
		     // chat_style_vars() actually produced.
		     if ( '' !== $chat_accent_vars ) {
		         $sitestaffr_style_attr .= $chat_accent_vars;
		     }
		     if ( '' !== $chat_style_vars ) {
		         $sitestaffr_style_attr .= $chat_style_vars;
		     }
		     ?>
		     style="<?php echo esc_attr( $sitestaffr_style_attr ); ?>">

			<button type="button"
			        class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			        style="<?php echo esc_attr( implode( '; ', $style_vars ) ); ?>"
			        aria-label="<?php echo esc_attr( $text ); ?>">

				<?php if ( 'none' !== $icon && 'left' === $icon_position ) : ?>
				<span class="sitestaffr-button-icon">
					<?php echo wp_kses( $this->get_icon_svg( $icon ), self::get_svg_allowed_html() ); ?>
				</span>
				<?php endif; ?>

				<!-- Microphone Icon (listening state only — shared behavior with widget) -->
				<span class="sitestaffr-button-mic">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
						<path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
						<line x1="12" y1="19" x2="12" y2="23"></line>
						<line x1="8" y1="23" x2="16" y2="23"></line>
					</svg>
				</span>

				<!-- Loading Spinner (hidden by default, shown BEFORE text when active) -->
				<span class="sitestaffr-button-spinner">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<line x1="12" y1="2" x2="12" y2="6"></line>
						<line x1="12" y1="18" x2="12" y2="22"></line>
						<line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line>
						<line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line>
						<line x1="2" y1="12" x2="6" y2="12"></line>
						<line x1="18" y1="12" x2="22" y2="12"></line>
						<line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line>
						<line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>
					</svg>
				</span>

				<!-- Sound Wave (speaking state) -->
				<span class="sitestaffr-button-soundwave">
					<span></span>
					<span></span>
					<span></span>
				</span>

				<span class="sitestaffr-button-text"><?php echo esc_html( $text ); ?></span>

				<?php if ( 'none' !== $icon && 'right' === $icon_position ) : ?>
				<span class="sitestaffr-button-icon">
					<?php echo wp_kses( $this->get_icon_svg( $icon ), self::get_svg_allowed_html() ); ?>
				</span>
				<?php endif; ?>
			</button>

			<!-- Audio Element (hidden) -->
			<audio class="sitestaffr-button-audio" style="display: none;"></audio>

		<?php
		// ⚠️ The card is driven by what the button DECLARED, not by the key `onboarding`. It used
		// to render five fixed rows for that one key, so a button collecting anything else showed
		// the visitor nothing, and the onboarding rows were right only by coincidence.
		//
		// ⚠️ It renders INSIDE `.sitestaffr-button-container`, and that is load-bearing, not
		// tidiness. The container is the only element carrying the button's resolved style as
		// inline custom properties (`--widget-bg-color` and the `--neon-*` set) and the
		// `sitestaffr-theme-neon` class. Custom properties and descendant selectors both work
		// down the DOM only, so as a SIBLING — which is what it was until #249 — the card could
		// never read either: its accent silently fell back to the old hardcoded teal and the
		// whole neon block was dead CSS. Both failures are invisible on a site whose button
		// happens to be teal, which is ours.
		//
		// Moving it does not change where it appears, because it is `position: fixed`. The JS
		// still finds it: `container.parentElement.querySelector()` searches that subtree, which
		// contains the container.
		if ( ! empty( $preset_contact_fields ) ) :
			$card_copy       = self::card_copy( $preset );
			$card_heading    = $card_copy['heading'];
			$success_title   = $card_copy['title'];
			$success_message = $card_copy['message'];
			?>
		<div class="sitestaffr-onboarding-backdrop" hidden></div>
		<?php
		// ⚠️ `role="dialog"` and deliberately no modality attribute. It would tell a screen reader to
		// hide the rest of the page, which is only honest if focus is actually moved into the
		// dialog and trapped there. We move focus in and restore it on close, but we do not
		// trap it — so claiming modality would leave a screen-reader user with the page hidden
		// and their focus outside it, which is worse than not claiming it at all.
		?>
		<div class="sitestaffr-onboarding-card" role="dialog"
		     aria-label="<?php echo esc_attr( $card_heading ); ?>" hidden>
			<?php
			// ⚠️ The card had no dismiss control at all, because until #249 it was an inline
			// panel under the button rather than something covering it. As a modal it hid the
			// only control that could end the conversation — and on a COMPLETED flow it stays
			// up to show the success state, so the visitor was sealed in with no way out.
			?>
			<button type="button" class="sitestaffr-onboarding-close"
			        aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">&times;</button>
			<h3><?php echo esc_html( $card_heading ); ?></h3>
			<?php
			// ⚠️ The live conversation state renders HERE while this card is open, and the button
			// stops rendering it — see `_applyButtonState()` in the widget JS. Every signal that
			// the agent is listening, thinking, searching or speaking used to live on the button
			// alone, which was correct while the card was an inline panel sitting under it. Once
			// the card became a viewport-sized modal (#249) the button went behind a backdrop, so
			// a visitor answering questions got no signal at all that anything was happening.
			// Mario, #287, after his first real run: "we should probably deactivate the buttons
			// states whenever a form goes into modal view and we should make an animation above
			// the form itself with those states."
			//
			// Hidden until a conversation is actually running — the card can be opened by a
			// recovered field with nothing in flight, and a strip claiming "Listening..." then
			// would be a lie told in an animation.
			//
			// ⚠️ NOT a live region, deliberately. This is a VOICE conversation: a screen reader
			// announcing "Speaking…" every turn talks over the agent that is speaking, which is
			// the one thing a blind visitor cannot afford here. The label is real text and
			// reachable; it just is not shouted. The graphic beside it is a picture of that same
			// label, so it is aria-hidden.
			?>
			<div class="sitestaffr-onboarding-status" hidden>
				<span class="sitestaffr-onboarding-status__viz" aria-hidden="true">
					<span class="sitestaffr-onboarding-status__wave"><span></span><span></span><span></span><span></span><span></span></span>
					<span class="sitestaffr-onboarding-status__dots"><span></span><span></span><span></span></span>
				</span>
				<span class="sitestaffr-onboarding-status__label"></span>
			</div>
			<?php foreach ( $preset_contact_fields as $preset_field ) : ?>
				<?php
				$field_key = $preset_field['key'];
				// ⚠️ The label comes from the RESOLVED descriptor, which already carries either
				// the type's own wording or the owner's. It used to be re-derived here by
				// stripping a leading possessive off prose written for the AI to say — one more
				// place that had to guess at a field's presentation, and one more place to keep
				// in step. The type decides now, in a single library.
				$field_label = $preset_field['label'];
				?>
				<div class="sitestaffr-onboarding-field"
				     data-field="<?php echo esc_attr( $field_key ); ?>"
				     data-render="<?php echo esc_attr( $preset_field['card_render'] ); ?>">
					<span class="sitestaffr-onboarding-label"><?php echo esc_html( $field_label ); ?></span>
					<span class="sitestaffr-onboarding-value"></span>
					<?php
					// A Choice shows its options on the card (Mario, 2026-09-26: "it didn't display the
					// options for like a selection"). Shown, not clickable: see _markChosenOption().
					$field_options = ( 'choice' === $preset_field['type'] && ! empty( $preset_field['settings']['options'] ) && is_array( $preset_field['settings']['options'] ) )
						? $preset_field['settings']['options']
						: array();
					// A long list (fifty states) shows only the answer, not fifty pills.
					if ( count( $field_options ) > SiteStaffr_Form_Fields::LIST_ALOUD_MAX ) {
						$field_options = array();
					}
					if ( ! empty( $field_options ) ) :
						?>
						<div class="sitestaffr-onboarding-options" aria-label="<?php echo esc_attr( $field_label ); ?>">
							<?php foreach ( $field_options as $field_option ) : ?>
								<span class="sitestaffr-onboarding-option" data-value="<?php echo esc_attr( $field_option ); ?>"><?php echo esc_html( $field_option ); ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<div class="sitestaffr-onboarding-success" hidden>
				<div class="sitestaffr-onboarding-success__icon">
					<svg width="48" height="48" viewBox="0 0 48 48" fill="none">
						<circle cx="24" cy="24" r="22" stroke="#10b981" stroke-width="3" fill="none" class="sitestaffr-checkmark-circle"/>
						<path d="M14 24l7 7 13-13" stroke="#10b981" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round" class="sitestaffr-checkmark-check"/>
					</svg>
				</div>
				<h3 class="sitestaffr-onboarding-success__title"><?php echo esc_html( $success_title ); ?></h3>
				<?php
				// ⚠️ This copy ships in EVERY customer's widget, so it cannot describe OUR
				// product. It used to read "Our team will reach out soon to get your voice
				// agent live" — a dental patient finishing an appointment request was told
				// about their voice agent going live. It is the same defect as the "thanks
				// for your interest in SiteStaffr!" line fixed in the chat panel in 1.50.1;
				// it survived here because this panel renders from the shortcode.
				//
				// The default now says only what is true of any form on any site. A form's
				// own completion copy overrides it.
				?>
				<p class="sitestaffr-onboarding-success__text"><?php echo esc_html( $success_message ); ?></p>
			</div>
		</div>
		<?php endif; ?>
		</div>

		<?php
		return ob_get_clean();
	}

	/**
	 * The card heading and the completion panel's title and message.
	 *
	 * ⚠️ **Every string here ships in every customer's widget, so none of them may describe
	 * SiteStaffr.** The completion message used to read *"Our team will reach out soon to get
	 * your voice agent live"* — a dental practice's patient finishing an appointment request
	 * was told about their voice agent going live. It is the same defect class as the
	 * *"thanks for your interest in SiteStaffr!"* line found in the chat panel and fixed in
	 * 1.50.1; this panel renders from the shortcode instead, so that fix never reached it.
	 *
	 * Defaults say only what is true of any form on any site. A Guided Form overrides them per
	 * slot, so an owner writes their own completion copy in a text box rather than in an
	 * instruction — which is the difference between a control and a prompt.
	 *
	 * @since 1.54.2
	 * @param array $preset Resolved button record.
	 * @return array{heading:string,title:string,message:string}
	 */
	public static function card_copy( $preset ) {
		$defaults = array(
			'heading' => __( 'Your details', 'sitestaffr' ),
			'title'   => __( "You're all set", 'sitestaffr' ),
			'message' => __( "Thanks — we've got your details and someone will be in touch soon.", 'sitestaffr' ),
		);

		$form   = SiteStaffr_Buttons::resolve_form( $preset );
		$stored = null !== $form ? SiteStaffr_Forms::card_copy( $form ) : array();

		$out = array();

		foreach ( $defaults as $slot => $fallback ) {
			$value       = isset( $stored[ $slot ] ) ? trim( (string) $stored[ $slot ] ) : '';
			$out[ $slot ] = '' !== $value ? $value : $fallback;
		}

		return $out;
	}

	/**
	 * Build button border-radius shorthand from new per-side settings.
	 *
	 * Falls back to legacy single radius setting if present.
	 *
	 * @since 0.15.0
	 * @param array $widget_settings Saved widget settings.
	 * @return string
	 */
	/**
	 * Give a bare number a unit, so it cannot invalidate the declaration it lands in.
	 *
	 * `border_width="1"` emitted `--btn-bdw: 1`, and because that custom property is composed
	 * into the `border:` shorthand, the WHOLE shorthand became invalid and the browser dropped
	 * it — the button rendered with no border at all and errored nowhere. It looked like a
	 * perfectly normal button, which is why it survived a review (2026-08-25 retro).
	 *
	 * `0` is left alone: it is valid unitless in CSS, and appending px to it would be noise.
	 *
	 * @since 1.48.0
	 * @param string $value Raw length.
	 * @return string
	 */
	private function normalize_css_length( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value || ! is_numeric( $value ) ) {
			return $value;
		}

		if ( 0.0 === (float) $value ) {
			return $value;
		}

		return $value . 'px';
	}

	private function get_button_border_radius_default( $widget_settings ) {
		$legacy_value = isset( $widget_settings['button_border_radius'] ) ? sanitize_text_field( $widget_settings['button_border_radius'] ) : '';

		$top = isset( $widget_settings['button_border_radius_top'] )
			? sanitize_text_field( $widget_settings['button_border_radius_top'] )
			: ( '' !== $legacy_value ? $legacy_value : '80px' );
		$right = isset( $widget_settings['button_border_radius_right'] )
			? sanitize_text_field( $widget_settings['button_border_radius_right'] )
			: ( '' !== $legacy_value ? $legacy_value : '80px' );
		$bottom = isset( $widget_settings['button_border_radius_bottom'] )
			? sanitize_text_field( $widget_settings['button_border_radius_bottom'] )
			: ( '' !== $legacy_value ? $legacy_value : '80px' );
		$left = isset( $widget_settings['button_border_radius_left'] )
			? sanitize_text_field( $widget_settings['button_border_radius_left'] )
			: ( '' !== $legacy_value ? $legacy_value : '80px' );

		return $this->normalize_border_radius_shorthand( trim( $top . ' ' . $right . ' ' . $bottom . ' ' . $left ), '80px 80px 80px 80px' );
	}

	/**
	 * Normalize border-radius shorthand to a safe four-value px string.
	 *
	 * @since 0.15.0
	 * @param string $value Raw border radius value.
	 * @param string $fallback Default fallback shorthand.
	 * @return string
	 */
	private function normalize_border_radius_shorthand( $value, $fallback ) {
		$parts = preg_split( '/\s+/', trim( $value ) );
		$parts = array_values( array_filter( $parts ) );

		if ( empty( $parts ) ) {
			return $fallback;
		}

		if ( 1 === count( $parts ) ) {
			$normalized = $this->normalize_radius_part( $parts[0], '0px' );
			return trim( $normalized . ' ' . $normalized . ' ' . $normalized . ' ' . $normalized );
		}

		if ( 4 === count( $parts ) ) {
			$normalized_parts = array();
			foreach ( $parts as $part ) {
				$normalized_parts[] = $this->normalize_radius_part( $part, '0px' );
			}
			return implode( ' ', $normalized_parts );
		}

		return $fallback;
	}

	/**
	 * Normalize a single radius part to px.
	 *
	 * @since 0.15.0
	 * @param string $value Raw radius part.
	 * @param string $default_px Default px fallback.
	 * @return string
	 */
	private function normalize_radius_part( $value, $default_px ) {
		if ( preg_match( '/^(\d{1,3})px$/', $value, $matches ) ) {
			return intval( $matches[1] ) . 'px';
		}
		if ( preg_match( '/^\d{1,3}$/', $value ) ) {
			return intval( $value ) . 'px';
		}
		return $default_px;
	}

	/**
	 * Return allowed HTML tags and attributes for SVG output escaping.
	 *
	 * @since 1.3.4
	 * @return array
	 */
	public static function get_svg_allowed_html() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array(
			'svg'     => array(
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'class'           => true,
			),
			'path'    => array( 'd' => true ),
			'line'    => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'circle'  => array(
				'cx'           => true,
				'cy'           => true,
				'r'            => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'rect'    => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
				'fill'   => true,
			),
			'polygon' => array( 'points' => true, 'fill' => true ),
			'g'       => array( 'transform' => true, 'fill' => true ),
		);
		return $cache;
	}

	/**
	 * Get icon SVG markup.
	 *
	 * Returns the SVG code for the specified icon type.
	 *
	 * @since    0.11.75
	 * @param    string    $icon    Icon type (microphone, phone, chat).
	 * @return   string             SVG markup (safe HTML).
	 */
	private function get_icon_svg( $icon ) {
		if ( 'sitestaffr' === $icon ) {
			$svg_file = SITESTAFFR_PLUGIN_DIR . 'assets/images/sitestaffr-icon.svg';
			if ( file_exists( $svg_file ) ) {
				$svg_content = file_get_contents( $svg_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file
				return preg_replace(
					'/<svg[^>]*>/',
					'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="74 104 412 412" fill="currentColor" stroke="none" aria-hidden="true">',
					$svg_content,
					1
				);
			}
			return '';
		}

		$svgs = array(
			'typing'     => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path><circle cx="8.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="12" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="15.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle></svg>',
			'bubble'     => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path></svg>',
			'sparkle'    => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.6l2.1 5.3 5.3 2.1-5.3 2.1L12 17.4l-2.1-5.3-5.3-2.1 5.3-2.1z"></path><path d="M18.5 15.5l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"></path><path d="M5 3l.6 1.5L7.1 5l-1.5.6L5 7.1l-.6-1.5L2.9 5l1.5-.6z"></path></svg>',
			'waveform'   => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="2.5" y1="10" x2="2.5" y2="14"></line><line x1="6.5" y1="6.5" x2="6.5" y2="17.5"></line><line x1="10.5" y1="3" x2="10.5" y2="21"></line><line x1="14.5" y1="8.5" x2="14.5" y2="15.5"></line><line x1="18" y1="5.5" x2="18" y2="18.5"></line><line x1="21.5" y1="10" x2="21.5" y2="14"></line></svg>',
			'microphone' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line></svg>',
			'phone'      => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>',
			'chat'       => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
			'headset'    => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>',
		);

		// Return SVG if exists, empty string otherwise
		// SVG is hardcoded and safe (no user input)
		return isset( $svgs[ $icon ] ) ? $svgs[ $icon ] : '';
	}

	/**
	 * Enqueue button widget assets (CSS and JavaScript).
	 *
	 * Enqueues styles and scripts required for button functionality.
	 *
	 * @since    0.11.75
	 */
	private function enqueue_assets( $mode = 'voice', $sounds_enabled = true ) {
		if ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_cutover_enabled() ) {
			SiteStaffr_Billing_State::maybe_refresh_cache( false );
		}

		// Enqueue button CSS
		wp_enqueue_style(
			'sitestaffr-button-widget',
			SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-button-widget.css',
			array(),
			SITESTAFFR_VERSION,
			'all'
		);

		// Enqueue SiteStaffr Core (shared logic)
		wp_enqueue_script(
			'sitestaffr-core',
			SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-core.js',
			array(),
			SITESTAFFR_VERSION,
			true
		);

		// Enqueue knowledge search module (voice RAG relay).
		wp_enqueue_script(
			'sitestaffr-knowledge-search',
			SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-knowledge-search.js',
			array(),
			SITESTAFFR_VERSION,
			true
		);

		// Enqueue button JavaScript (UI wrapper)
		wp_enqueue_script(
			'sitestaffr-button-widget',
			SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-button-widget.js',
			array( 'sitestaffr-core' ),
			SITESTAFFR_VERSION,
			true
		);

		// Pass PHP data to JavaScript
		wp_localize_script(
			'sitestaffr-button-widget',
			'sitestaffr_button_data',
			array(
				'middleware_url' => esc_url_raw( SITESTAFFR_MIDDLEWARE_URL ),
				'ajax_url'       => admin_url( 'admin-ajax.php' ),
				'plugin_url'     => SITESTAFFR_PLUGIN_URL,
				'token_nonce'    => wp_create_nonce( 'sitestaffr_widget_token' ),
				'save_nonce'     => wp_create_nonce( 'sitestaffr_save_conversation' ),
				'finalize_nonce' => wp_create_nonce( 'sitestaffr_finalize_usage' ),
				'realtime_nonce' => wp_create_nonce( 'sitestaffr_realtime_session' ),
				'webrtc_nonce'   => wp_create_nonce( 'sitestaffr_webrtc_session' ),
				'chat_nonce'              => wp_create_nonce( 'sitestaffr_chat_message' ),
				'knowledge_search_nonce' => wp_create_nonce( 'sitestaffr_knowledge_search' ),
				'chat_greeting'          => SiteStaffr_Widget::get_chat_greeting(),
				'mode'           => $mode,
				'sounds_enabled' => $sounds_enabled,
				'entitlement'    => ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_subscription_inactive() ) ? 'inactive' : 'active',
				'strings'        => array(
					'error'      => __( 'Error - Please try again', 'sitestaffr' ),
					'permission' => __( 'Microphone permission required', 'sitestaffr' ),
				),
			)
		);

		// Enqueue chat panel assets for text/both modes, or when plan is inactive (contact form fallback needs them)
		$needs_chat_assets = in_array( $mode, array( 'text', 'both' ), true )
			|| ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_subscription_inactive() );
		if ( $needs_chat_assets ) {
			wp_enqueue_style( 'sitestaffr-chat-panel', SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-chat-panel.css', array(), SITESTAFFR_VERSION );
			// Depends on core: the chat module reads `window._sitestaffrGTM` on every
			// dataLayer push, and core is what defines it.
			wp_enqueue_script( 'sitestaffr-text-chat', SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-text-chat.js', array( 'sitestaffr-core' ), SITESTAFFR_VERSION, true );
		}

		// Neon skin last — it overrides tokens declared in both stylesheets above,
		// so it has to load after whichever of them are present.
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();
		// Any neon button on the site needs the stylesheet, not just a neon GLOBAL setting.
		if ( SiteStaffr_Buttons::any_neon() ) {
			$neon_deps = array( 'sitestaffr-button-widget' );
			if ( $needs_chat_assets ) {
				$neon_deps[] = 'sitestaffr-chat-panel';
			}
			wp_enqueue_style( 'sitestaffr-theme-neon', SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-theme-neon.css', $neon_deps, SITESTAFFR_VERSION );
		}
	}

	/**
	 * AJAX handler for token generation.
	 *
	 * Generates a fresh JWT token for WebSocket authentication.
	 * Uses admin-ajax.php instead of REST API for better compatibility
	 * with caching plugins and security plugins.
	 *
	 * Protected with multiple security layers: nonce verification, honeypot,
	 * rate limiting, and pattern detection to prevent bot attacks.
	 *
	 * @since    0.12.15
	 * @since    0.13.55 Added nonce verification, honeypot, global rate limit, and pattern detection.
	 */
	public function ajax_get_token() {
		$ip_address = $this->get_client_ip();

		// Security guards: nonce, honeypot, ban (rate limits stay below admin bypass).
		SiteStaffr_Public_Request_Guards::enforce_public_guards( array(
			'nonce_action' => 'sitestaffr_widget_token',
			'ip'           => $ip_address,
			'honeypot'     => true,
			'ban_check'    => true,
		) );

		// 3. Skip rate limiting for logged-in administrators (allows testing)
		if ( current_user_can( 'manage_options' ) ) {
			// Admin user - skip directly to token generation
			if ( ! class_exists( 'SiteStaffr_Auth_Token' ) ) {
				require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-auth-token.php';
			}
			$site_id = sitestaffr_canonical_site_url();
			$user_id = get_current_user_id();
			$token = SiteStaffr_Auth_Token::generate_token( $site_id, $user_id, 600 );

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				SiteStaffr_Logger::legacy( sprintf(
					'SiteStaffr Widget Token (AJAX): Admin bypass - generated token for user_id=%d, IP=%s',
					$user_id,
					$ip_address
				) );
			}

			wp_send_json_success( array(
				'token'      => $token,
				'site_id'    => $site_id,
				'expires_in' => 600,
			) );
			return;
		}

		// 4. Global rate limiting (distributed attack protection)
		$global_limit_key = 'sitestaffr_token_global_limit';
		if ( ! SiteStaffr_Public_Request_Guards::allow_rate_limited_request( $global_limit_key, 100, 60 ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Widget Token (AJAX): Global rate limit exceeded (100/minute)' );
			SiteStaffr_Public_Request_Guards::send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_service_temporarily_unavailable_try_again_later(),
				'retry_after' => 60,
				'code'        => 'rate_limited',
			), 503 );
			return;
		}

		// 5. Per-IP rate limiting (10 per minute)
		$ip_hash = hash( 'sha256', $ip_address );
		$rate_limit_key = 'sitestaffr_token_ip_v2_' . $ip_hash;
		if ( ! SiteStaffr_Public_Request_Guards::allow_rate_limited_request( $rate_limit_key, 10, 60 ) ) {
			// Rate limit exceeded
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				SiteStaffr_Logger::legacy( sprintf(
					'SiteStaffr Widget Token (AJAX): Per-IP rate limit exceeded for IP %s',
					$ip_address
				) );
			}
			SiteStaffr_Public_Request_Guards::send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_too_many_requests_try_again_minute(),
				'retry_after' => 60,
				'code'        => 'rate_limited',
			), 429 );
			return;
		}

		// 6. Suspicious pattern detection (8+ requests in 10 seconds)
		$pattern_key = 'sitestaffr_token_pattern_v2_' . $ip_hash;
		$timestamps = get_transient( $pattern_key );

		if ( $timestamps === false ) {
			$timestamps = array();
		}

		// Remove timestamps older than 10 seconds
		$current_time = time();
		$timestamps = array_filter( $timestamps, function( $ts ) use ( $current_time ) {
			return ( $current_time - $ts ) < 10;
		} );

		// Add current timestamp
		$timestamps[] = $current_time;

		// Check if suspicious pattern detected
		if ( count( $timestamps ) >= 8 ) {
			// Block IP for 2 minutes
			set_transient( 'sitestaffr_token_blocked_v2_' . $ip_hash, true, 120 );
			SiteStaffr_Logger::legacy( sprintf(
				'SiteStaffr Widget Token (AJAX): Suspicious pattern detected - blocking IP %s for 2 minutes',
				$ip_address
			) );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_too_many_requests_try_again_minute(),
				'retry_after' => 120,
				'code'        => 'rate_limited',
			), 429 );
			return;
		}

		// Save timestamps
		set_transient( $pattern_key, $timestamps, 10 );

		// Check if IP is blocked
		if ( get_transient( 'sitestaffr_token_blocked_v2_' . $ip_hash ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				SiteStaffr_Logger::legacy( sprintf(
					'SiteStaffr Widget Token (AJAX): Request from blocked IP %s',
					$ip_address
				) );
			}
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_too_many_requests_try_again_minute(),
				'retry_after' => 120,
				'code'        => 'rate_limited',
			), 429 );
			return;
		}

		// Load auth token class if not already loaded
		if ( ! class_exists( 'SiteStaffr_Auth_Token' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-auth-token.php';
		}

		// Generate fresh JWT token (10-minute expiry for security)
		$site_id = sitestaffr_canonical_site_url();
		$user_id = get_current_user_id(); // 0 for guests
		$token = SiteStaffr_Auth_Token::generate_token( $site_id, $user_id, 600 ); // 10 minutes

		// Log token generation (only in development)
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			SiteStaffr_Logger::legacy( sprintf(
				'SiteStaffr Widget Token (AJAX): Generated token for site_id=%s, user_id=%d (guest=%s), IP=%s',
				$site_id,
				$user_id,
				$user_id === 0 ? 'yes' : 'no',
				$ip_address
			) );
		}

		wp_send_json_success( array(
			'token'      => $token,
			'site_id'    => $site_id,
			'expires_in' => 600, // 10 minutes
		) );
	}

	/**
	 * AJAX handler for getting Realtime API session with HMAC authentication.
	 *
	 * This endpoint proxies the request to middleware with proper HMAC signature
	 * to avoid exposing the API secret to the browser.
	 *
	 * Includes business info in request to eliminate middleware → WordPress callback.
	 *
	 * @since    0.13.2
	 * @return   void
	 */
	public function ajax_get_realtime_session() {
		$ip_address = $this->get_client_ip();

		// Security guards: nonce, honeypot, ban, per-IP rate limit.
		SiteStaffr_Public_Request_Guards::enforce_public_guards( array(
			'nonce_action' => 'sitestaffr_realtime_session',
			'ip'           => $ip_address,
			'honeypot'     => true,
			'ban_check'    => true,
			'rate_limit'   => 20,
		) );

		// Get API secret for HMAC signature (per-site or global)
		$preflight_config = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $this->get_api_secret() );
		$api_secret = $preflight_config['api_secret'];
		if ( $preflight_config['missing_api_secret'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_api_secret() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		// Get site token
		$site_token = get_option( 'sitestaffr_site_token' );
		if ( empty( $site_token ) ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_site_token() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_site_token(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}
		$account_id = get_option( 'sitestaffr_account_id', '' );
		$installation_id = get_option( 'sitestaffr_installation_id', '' );

		// Fetch business info locally (avoid middleware → WordPress callback)
		$saved_settings = get_option( 'sitestaffr_settings', array() );
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();

		$business_info = array(
			'business_name'        => isset( $saved_settings['business_name'] ) ? $saved_settings['business_name'] : '',
			'business_description' => isset( $saved_settings['business_context'] ) ? $saved_settings['business_context'] : '',
			'business_hours'       => isset( $saved_settings['business_hours'] ) ? $saved_settings['business_hours'] : '',
			'business_phone'       => isset( $saved_settings['business_phone'] ) ? $saved_settings['business_phone'] : '',
			'custom_greeting'      => isset( $saved_settings['custom_greeting'] ) ? sanitize_text_field( $saved_settings['custom_greeting'] ) : '',
			'custom_greeting_tone' => isset( $saved_settings['custom_greeting_tone'] ) ? sanitize_key( $saved_settings['custom_greeting_tone'] ) : 'warm_neutral',
			'custom_instructions'       => $this->get_realtime_custom_instructions( $saved_settings ),
			'custom_instructions_user'  => SiteStaffr_Business_Enrichment::get_user_custom_instructions(),
			'ai_voice'             => isset( $widget_settings['ai_voice'] ) ? $widget_settings['ai_voice'] : 'marin',
			'notification_email'   => ! empty( $saved_settings['notification_email'] ) ? $saved_settings['notification_email'] : get_option( 'admin_email' ),
		);
		// Button instructions, resolved server-side from the key the browser sent. Without this
		// the button's own voice path would drop per-button instructions entirely — it is the
		// one route that never read `persona` at all.
		$business_info = array_merge(
			$business_info,
			SiteStaffr_Buttons::request_payload( SiteStaffr_Public_Request_Guards::get_post_text_field( 'persona' ) )
		);

		$business_info = SiteStaffr_Business_Enrichment::enrich_business_info( $business_info );
		$business_info = SiteStaffr_Business_Enrichment::attach_hot_chunks( $business_info, 'voice' );

		// Build request body with business info included
		$request_body = SiteStaffr_Public_Middleware_Client::build_realtime_session_request_body(
			$site_token,
			sitestaffr_canonical_site_url(),
			$business_info,
			sanitize_text_field( $account_id ),
			sanitize_text_field( $installation_id )
		);

		// Build signed request payload
		$payload = wp_json_encode( $request_body );

		// Make authenticated request to middleware
		$middleware_url = $preflight_config['middleware_url'];
		if ( $preflight_config['missing_middleware_url'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_middleware_url() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		$realtime_operation = SiteStaffr_Public_Middleware_Client::realtime_session_request(
			$middleware_url,
			$payload,
			$api_secret
		);

		if ( 'request_error' === $realtime_operation['result'] ) {
			SiteStaffr_Logger::legacy(
				SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() .
				SiteStaffr_Public_Middleware_Client::log_suffix_request_failed() .
				$realtime_operation['error_message']
			);
			wp_send_json_error( $realtime_operation['error_payload'], $realtime_operation['status_code'] );
			return;
		}

		if ( 'middleware_error' === $realtime_operation['result'] ) {
			SiteStaffr_Logger::legacy( sprintf(
				SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . SiteStaffr_Public_Middleware_Client::log_fmt_middleware_returned_status_body(),
				$realtime_operation['status_body_for_log']
			) );
			wp_send_json_error( $realtime_operation['error_payload'], $realtime_operation['status_code'] );
			return;
		}

		if ( 'invalid_json' === $realtime_operation['result'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_invalid_json_response_from_middleware() );
			wp_send_json_error( $realtime_operation['error_payload'], $realtime_operation['status_code'] );
			return;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			SiteStaffr_Logger::legacy( sprintf(
				SiteStaffr_Public_Middleware_Client::log_prefix_realtime_session_ajax() . 'Session created successfully for IP %s',
				$ip_address
			) );
		}

		wp_send_json_success( $realtime_operation['success_payload'], $realtime_operation['status_code'] );
	}

	/**
	 * AJAX handler for WebRTC SDP exchange.
	 *
	 * Proxies SDP offer/answer to middleware with HMAC authentication.
	 * Browser cannot call middleware directly due to HMAC signature requirement.
	 *
	 * @since 0.13.22
	 * @return void
	 */
	public function ajax_webrtc_session() {
		$ip_address = $this->get_client_ip();

		// Security guards: nonce, honeypot, ban, per-IP rate limit.
		SiteStaffr_Public_Request_Guards::enforce_public_guards( array(
			'nonce_action' => 'sitestaffr_webrtc_session',
			'ip'           => $ip_address,
			'honeypot'     => true,
			'ban_check'    => true,
			'rate_limit'   => 20,
		) );

		// Get API secret for HMAC signature (per-site or global)
		$preflight_config = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $this->get_api_secret() );
		$api_secret = $preflight_config['api_secret'];
		if ( $preflight_config['missing_api_secret'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_api_secret() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		// Get site token from POST
		$site_token = SiteStaffr_Public_Request_Guards::get_post_text_field( 'site_token' );
		if ( empty( $site_token ) ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_site_token_in_request() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_missing_site_token(),
			), 400 );
			return;
		}
		$account_id = sanitize_text_field( get_option( 'sitestaffr_account_id', '' ) );
		$installation_id = sanitize_text_field( get_option( 'sitestaffr_installation_id', '' ) );

		// Get SDP offer from POST (sanitized via sanitize_textarea_field in request guards).
		$sdp_offer = SiteStaffr_Public_Request_Guards::get_post_raw_field( 'sdp' );
		if ( empty( $sdp_offer ) ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . 'Missing SDP offer in request' );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_missing_sdp_offer(),
			), 400 );
			return;
		}

		// Basic SDP format validation (all SDP starts with "v=0")
		if ( strpos( $sdp_offer, 'v=0' ) !== 0 ) {
			wp_send_json_error( array( 'message' => SiteStaffr_Public_Middleware_Client::msg_invalid_sdp_format() ), 400 );
			return;
		}

		// Size limit (prevent DoS)
		if ( strlen( $sdp_offer ) > 50000 ) {
			wp_send_json_error( array( 'message' => SiteStaffr_Public_Middleware_Client::msg_sdp_offer_too_large() ), 413 );
			return;
		}

		// Fetch business info to include in middleware request (eliminates callback)
		// This prevents the middleware from needing to call back to WordPress REST API
		$saved_settings = get_option( 'sitestaffr_settings', array() );
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();

		$business_info = array(
			'business_name'        => isset( $saved_settings['business_name'] ) ? $saved_settings['business_name'] : '',
			'business_description' => isset( $saved_settings['business_context'] ) ? $saved_settings['business_context'] : '',
			'business_hours'       => isset( $saved_settings['business_hours'] ) ? $saved_settings['business_hours'] : '',
			'business_phone'       => isset( $saved_settings['business_phone'] ) ? $saved_settings['business_phone'] : '',
			'custom_greeting'      => isset( $saved_settings['custom_greeting'] ) ? sanitize_text_field( $saved_settings['custom_greeting'] ) : '',
			'custom_greeting_tone' => isset( $saved_settings['custom_greeting_tone'] ) ? sanitize_key( $saved_settings['custom_greeting_tone'] ) : 'warm_neutral',
			'custom_instructions'       => $this->get_realtime_custom_instructions( $saved_settings ),
			'custom_instructions_user'  => SiteStaffr_Business_Enrichment::get_user_custom_instructions(),
			'ai_voice'             => isset( $widget_settings['ai_voice'] ) ? $widget_settings['ai_voice'] : 'marin',
			'notification_email'   => ! empty( $saved_settings['notification_email'] ) ? $saved_settings['notification_email'] : get_option( 'admin_email' ),
		);
		// Button instructions, resolved server-side from the key the browser sent. Without this
		// the button's own voice path would drop per-button instructions entirely — it is the
		// one route that never read `persona` at all.
		$business_info = array_merge(
			$business_info,
			SiteStaffr_Buttons::request_payload( SiteStaffr_Public_Request_Guards::get_post_text_field( 'persona' ) )
		);

		$business_info = SiteStaffr_Business_Enrichment::enrich_business_info( $business_info );
		$business_info = SiteStaffr_Business_Enrichment::attach_hot_chunks( $business_info, 'voice' );

		// Get middleware URL
		$middleware_url = $preflight_config['middleware_url'];
		if ( $preflight_config['missing_middleware_url'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_middleware_url() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		$webrtc_operation = SiteStaffr_Public_Middleware_Client::webrtc_session_request(
			$middleware_url,
			$site_token,
			sitestaffr_canonical_site_url(),
			$sdp_offer,
			$api_secret,
			$business_info,
			$ip_address,
			$account_id,
			$installation_id
		);

		if ( 'request_error' === $webrtc_operation['result'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_request_failed() . $webrtc_operation['error_message'] );
			wp_send_json_error( $webrtc_operation['error_payload'], $webrtc_operation['status_code'] );
			return;
		}

		if ( 'middleware_error' === $webrtc_operation['result'] ) {
			if ( '' !== $webrtc_operation['status_body_for_log'] ) {
				SiteStaffr_Logger::legacy( sprintf(
					SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_fmt_middleware_returned_status_body(),
					$webrtc_operation['status_body_for_log']
				) );
			}
			wp_send_json_error( $webrtc_operation['error_payload'], $webrtc_operation['status_code'] );
			return;
		}

		if ( 'invalid_json' === $webrtc_operation['result'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . SiteStaffr_Public_Middleware_Client::log_suffix_invalid_json_response_from_middleware() );
			wp_send_json_error( $webrtc_operation['error_payload'], $webrtc_operation['status_code'] );
			return;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			SiteStaffr_Logger::legacy( sprintf(
				SiteStaffr_Public_Middleware_Client::log_prefix_webrtc_sdp_ajax() . 'Response received successfully for IP %s',
				$ip_address
			) );
		}

		// Return JSON with SDP and session configuration to browser
		wp_send_json_success( $webrtc_operation['success_payload'] );
	}

	/**
	 * Get client IP address.
	 *
	 * Checks common headers for real IP when behind proxy/CDN.
	 *
	 * @since    0.12.15
	 * @return   string    Client IP address.
	 */
	private function get_client_ip() {
		// Check common headers for real IP (when behind proxy/CDN)
		$headers = array(
			'HTTP_CF_CONNECTING_IP', // Cloudflare
			'HTTP_X_FORWARDED_FOR',  // Standard proxy header
			'HTTP_X_REAL_IP',        // Nginx proxy
			'REMOTE_ADDR',           // Direct connection
		);

		foreach ( $headers as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
				// If X-Forwarded-For contains multiple IPs, use the first one
				if ( strpos( $ip, ',' ) !== false ) {
					$ips = explode( ',', $ip );
					$ip = trim( $ips[0] );
				}
				return $ip;
			}
		}

		return '0.0.0.0'; // Fallback
	}

	/**
	 * AJAX handler for saving conversation transcript.
	 *
	 * Delegates to the shared handler so the button widget gets the same
	 * resume-safe idempotency and text/voice service_type mapping as the main
	 * widget (this used to be a drifted copy with neither).
	 *
	 * @since 0.13.69
	 * @return void
	 */
	public function ajax_save_conversation() {
		return SiteStaffr_Public_Conversation_Usage::ajax_save_conversation( $this->get_client_ip() );
	}

	/**
	 * AJAX handler for usage finalization.
	 *
	 * Sends finalized conversation duration to middleware billing endpoint.
	 *
	 * @since 0.14.2
	 * @return void
	 */
	public function ajax_finalize_usage() {
		// Security guard: nonce only.
		SiteStaffr_Public_Request_Guards::enforce_public_guards( array(
			'nonce_action' => 'sitestaffr_finalize_usage',
		) );

		$session_id = SiteStaffr_Public_Request_Guards::get_post_text_field( 'session_id' );
		$duration = SiteStaffr_Public_Request_Guards::get_post_absint( 'duration' );
		$contact_email = SiteStaffr_Public_Request_Guards::get_post_text_field( 'contact_email' );
		$contact_phone = SiteStaffr_Public_Request_Guards::get_post_text_field( 'contact_phone' );

		if ( empty( $session_id ) ) {
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_missing_required_field_session_id(),
			), 400 );
			return;
		}

		$account_id = get_option( 'sitestaffr_account_id', '' );
		$installation_id = get_option( 'sitestaffr_installation_id', '' );

		if ( empty( $account_id ) || empty( $installation_id ) ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Missing account_id or installation_id' );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_billing_not_initialized_for_site(),
			), 412 );
			return;
		}

		$preflight_config = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $this->get_api_secret() );
		$api_secret = $preflight_config['api_secret'];
		if ( $preflight_config['missing_api_secret'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_api_secret() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		$middleware_url = $preflight_config['middleware_url'];
		if ( $preflight_config['missing_middleware_url'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . SiteStaffr_Public_Middleware_Client::log_suffix_missing_middleware_url() );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url(),
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		$payload_array = SiteStaffr_Public_Middleware_Client::build_finalize_usage_payload(
			$account_id,
			$installation_id,
			$session_id,
			$duration,
			sitestaffr_canonical_site_url()
		);

		$payload_json = wp_json_encode( $payload_array );

		$finalize_operation = SiteStaffr_Public_Middleware_Client::finalize_usage_request(
			$middleware_url,
			$payload_json,
			$api_secret
		);

		if ( 'request_error' === $finalize_operation['result'] ) {
			SiteStaffr_Logger::legacy( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . SiteStaffr_Public_Middleware_Client::log_suffix_request_failed() . $finalize_operation['error_message'] );
			wp_send_json_error( $finalize_operation['error_payload'], $finalize_operation['status_code'] );
			return;
		}

		if ( ! $finalize_operation['ok'] ) {
			SiteStaffr_Logger::legacy(
				sprintf(
					SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . SiteStaffr_Public_Middleware_Client::log_fmt_middleware_returned_status_body(),
					$finalize_operation['status_body_for_log']
				)
			);
			wp_send_json_error( $finalize_operation['error_payload'], $finalize_operation['status_code'] );
			return;
		}

		$conversation_success = SiteStaffr_Public_Middleware_Client::build_conversation_success_payload(
			$account_id,
			$installation_id,
			$session_id,
			sitestaffr_canonical_site_url(),
			$contact_email,
			$contact_phone
		);

		if ( ! $conversation_success['success'] ) {
			SiteStaffr_Logger::warning( '[ConversationSuccess] not firing: no valid contact' );
			wp_send_json_success( $finalize_operation['success_payload'] );
			return;
		}

		$conversation_success_payload_json = wp_json_encode( $conversation_success['payload'] );
		if ( false !== $conversation_success_payload_json ) {
			$conversation_success_operation = SiteStaffr_Public_Middleware_Client::conversation_success_request(
				$middleware_url,
				$conversation_success_payload_json,
				$api_secret
			);

			if ( ! $conversation_success_operation['ok'] ) {
				if ( 'request_error' === $conversation_success_operation['result'] ) {
					SiteStaffr_Logger::warning(
						SiteStaffr_Public_Middleware_Client::log_prefix_conversation_success()
						. SiteStaffr_Public_Middleware_Client::log_suffix_request_failed()
						. $conversation_success_operation['error_message']
					);
				} else {
					SiteStaffr_Logger::warning(
						sprintf(
							SiteStaffr_Public_Middleware_Client::log_prefix_conversation_success() . SiteStaffr_Public_Middleware_Client::log_fmt_middleware_returned_status_body(),
							$conversation_success_operation['status_body_for_log']
						)
					);
				}
			}
		}

		wp_send_json_success( $finalize_operation['success_payload'] );
	}

}
