<?php
/**
 * Render handler module for SiteStaffr widget.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Widget_Render_Handler {

	/**
	 * #836: visitors get no chat until setup is finished and the site is registered, because
	 * before then every chat call fails. The owner's own framed preview still draws it.
	 */
	public static function chat_is_ready() {
		if ( SiteStaffr_Admin::is_setup_complete() && SiteStaffr_Site_Registration::is_registered() ) {
			return true;
		}

		return class_exists( 'SiteStaffr_Panel_Look' ) && SiteStaffr_Panel_Look::preview_mode();
	}

	/**
	 * Render the fixed position widget.
	 *
	 * Shortcode: [sitestaffr_widget]
	 *
	 * Attributes:
	 *  - position: bottom-right (default), bottom-left
	 *  - background_color: hex color (default: #10b981)
	 *  - icon_color: hex color (default: #ffffff)
	 *  - size: button diameter in px (default: 60px)
	 *
	 * @since 0.11.75
	 * @param SiteStaffr_Widget $widget Widget instance.
	 * @param array            $atts Shortcode attributes.
	 * @param callable         $mark_rendered Callback to mark widget as rendered.
	 * @param callable         $enqueue_assets Callback to enqueue widget assets.
	 * @param callable         $get_fixed_icon_svg Callback to fetch icon SVG.
	 * @return string Widget HTML.
	 */
	public static function render_widget( SiteStaffr_Widget $widget, $atts, callable $mark_rendered, callable $enqueue_assets, callable $get_fixed_icon_svg ) {
		if ( ! self::chat_is_ready() ) {
			return '';
		}

		// Mark as rendered to prevent double-rendering via wp_footer
		$mark_rendered();

		// Get saved widget settings
		$widget_settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();
		$default_border_radius = self::build_border_radius_from_settings(
			$widget_settings,
			'fixed',
			array(
				'top'    => '20px',
				'right'  => '20px',
				'bottom' => '20px',
				'left'   => '0px',
			),
			'fixed_border_radius'
		);

		// Parse attributes with defaults (use saved settings if available)
		$atts = shortcode_atts(
			array(
				'position'               => isset( $widget_settings['fixed_position'] ) ? $widget_settings['fixed_position'] : 'bottom-right',
				'background_color'       => isset( $widget_settings['fixed_background_color'] ) ? $widget_settings['fixed_background_color'] : '#10b981',
				'icon_color'             => isset( $widget_settings['fixed_icon_color'] ) ? $widget_settings['fixed_icon_color'] : '#ffffff',
				'size'                   => isset( $widget_settings['fixed_size'] ) ? $widget_settings['fixed_size'] : '60px',
				'hover_background_color' => isset( $widget_settings['fixed_hover_background_color'] ) ? $widget_settings['fixed_hover_background_color'] : '',
				'hover_icon_color'       => isset( $widget_settings['fixed_hover_icon_color'] ) ? $widget_settings['fixed_hover_icon_color'] : '',
				'border_radius'          => $default_border_radius,
				'border_style'           => isset( $widget_settings['fixed_border_style'] ) ? $widget_settings['fixed_border_style'] : 'none',
				'border_width'           => isset( $widget_settings['fixed_border_width'] ) ? $widget_settings['fixed_border_width'] : '0',
				'border_color'           => isset( $widget_settings['fixed_border_color'] ) ? $widget_settings['fixed_border_color'] : '#cccccc',
				'persona'                => '',
				'mode'                   => '',
				'sounds'                 => 'on',
			),
			$atts,
			'sitestaffr_widget'
		);

		// Sanitize attributes
		$position               = sanitize_text_field( $atts['position'] );
		// Never empty: `--widget-bg-color: ;` is SET, so no var() fallback applies, and the
		// launcher and the brand-colored tooltip (#318) render transparent.
		$background_color       = sanitize_hex_color( $atts['background_color'] );
		$background_color       = $background_color ? $background_color : SiteStaffr_Brand::DEFAULT_COLOR;
		$hover_background_color = ! empty( $atts['hover_background_color'] ) ? sanitize_hex_color( $atts['hover_background_color'] ) : $background_color;
		$icon_color             = sanitize_hex_color( $atts['icon_color'] );
		$hover_icon_color       = ! empty( $atts['hover_icon_color'] ) ? sanitize_hex_color( $atts['hover_icon_color'] ) : '';
		$size                   = sanitize_text_field( $atts['size'] );
		$border_radius          = self::normalize_border_radius_shorthand( sanitize_text_field( $atts['border_radius'] ), $default_border_radius );
		$border_style = sanitize_key( $atts['border_style'] );
		$border_width = sanitize_text_field( $atts['border_width'] );
		$border_color = ! empty( $atts['border_color'] ) ? sanitize_hex_color( $atts['border_color'] ) : '#cccccc';
		$valid_border_styles = array( 'none', 'solid', 'dashed', 'dotted', 'double' );
		if ( ! in_array( $border_style, $valid_border_styles, true ) ) {
			$border_style = 'none';
		}
		$persona               = sanitize_text_field( $atts['persona'] );

		// Resolve widget mode (voice, text, or both)
		$mode_default = isset( $widget_settings['mode'] ) ? sanitize_key( $widget_settings['mode'] ) : 'both';
		$mode = ! empty( $atts['mode'] ) ? sanitize_key( $atts['mode'] ) : $mode_default;
		if ( ! in_array( $mode, array( 'voice', 'text', 'both' ), true ) ) {
			$mode = 'voice';
		}

		// Override to text-only when voice minutes are exhausted (never for an exempt site), or
		// on the Free plan, where voice is a paid feature whatever the balance says, or on a past-due
		// site answering by Free text once its grace is used (#714).
		if ( 'text' !== $mode && class_exists( 'SiteStaffr_Billing_State' ) && ( SiteStaffr_Billing_State::voice_exhausted() || SiteStaffr_Billing_State::is_free_plan() || SiteStaffr_Billing_State::past_due_on_free_text() ) ) {
			$mode = 'text';
		}

		$sounds_enabled = ( 'off' !== sanitize_key( $atts['sounds'] ) );

		// Validate position
		$valid_positions = array( 'bottom-right', 'bottom-left' );
		if ( ! in_array( $position, $valid_positions, true ) ) {
			$position = 'bottom-right';
		}

		// Validate size (must be numeric value with px)
		if ( ! preg_match( '/^\d+px$/', $size ) ) {
			$size = '60px';
		}

		// Enqueue widget assets
		$enqueue_assets( $mode, $sounds_enabled );

		// Get site ID (WordPress site URL)
		$site_id = sitestaffr_canonical_site_url();

		// NOTE: Auth token is NOT embedded in HTML to prevent caching issues
		// Token will be fetched dynamically via AJAX when widget is clicked
		// This ensures guests on cached pages get fresh, valid tokens

		// Get fixed icon settings
		// Text-forward by default. The icon's job is to tell a stranger what happens
		// when they click; a vendor mark they have never seen says nothing, and the
		// voice glyphs describe the smaller half of the product.
		$fixed_icon      = isset( $widget_settings['fixed_icon'] ) ? sanitize_key( $widget_settings['fixed_icon'] ) : 'typing';
		$fixed_icon_size = isset( $widget_settings['fixed_icon_size'] ) ? sanitize_text_field( $widget_settings['fixed_icon_size'] ) : '24px';

		// Tooltip settings
		$tooltip_text     = ! empty( $widget_settings['fixed_tooltip_text'] ) ? sanitize_text_field( $widget_settings['fixed_tooltip_text'] ) : __( 'Talk to AI Assistant', 'sitestaffr' );
		$tooltip_position = isset( $widget_settings['fixed_tooltip_position'] ) && 'bottom' === $widget_settings['fixed_tooltip_position'] ? 'bottom' : 'top';

		// Tooltip behavior with legacy fallback.
		if ( isset( $widget_settings['fixed_tooltip_behavior'] ) ) {
			$tooltip_behavior = sanitize_key( $widget_settings['fixed_tooltip_behavior'] );
		} elseif ( ! empty( $widget_settings['fixed_tooltip_always_show'] ) ) {
			$tooltip_behavior = 'always';
		} else {
			$tooltip_behavior = 'auto';
		}
		$valid_behaviors = array( 'off', 'auto', 'hover', 'always' );
		if ( ! in_array( $tooltip_behavior, $valid_behaviors, true ) ) {
			$tooltip_behavior = 'auto';
		}

		// Neon skin — selected as a style preset. Everything it used to hardcode
		// (surface, ink, glow color, glow strength) is resolved from the owner's own
		// settings and emitted here, so the stylesheet holds the design and the
		// settings hold the palette.
		$neon_enabled = SiteStaffr_Widget_Settings_Provider::is_neon_enabled( $widget_settings, 'fixed' );
		$neon_class   = ( $neon_enabled ? ' sitestaffr-theme-neon' : '' ) . SiteStaffr_Widget_Settings_Provider::get_glow_class( $widget_settings, 'fixed' );
		$neon_vars    = SiteStaffr_Widget_Settings_Provider::get_neon_style_vars( $widget_settings, 'fixed', $background_color );

		// Chat window: one set of controls for the whole widget (panel + chooser),
		// read from the global widget settings and emitted as data-ss-* attributes
		// plus two custom properties, so the stylesheet keys off the attributes
		// instead of a style-specific CSS file per preset.
		// The #395 panel's data-ssp-* attributes and vars are ADDED to the legacy ones, never
		// swapped for them, so no state exists in which the live chat window has no styling.
		// Until the owner saves the new controls (panel_version, behind the redesign filter)
		// the 1.59 output is byte-for-byte unchanged.
		$widget_settings  = SiteStaffr_Panel_Look::for_render( $widget_settings );
		$panel_on         = SiteStaffr_Panel_Look::is_enabled( $widget_settings );
		$panel_look       = $panel_on ? SiteStaffr_Panel_Look::resolve( $widget_settings )['panel_look'] : '';
		$launcher_pill    = $panel_on ? SiteStaffr_Panel_Look::launcher_pill( $panel_look, $mode ) : null;
		$blend            = null;
		if ( $panel_on && ! $neon_enabled ) {
			// Main color reaches the launcher too, not only the panel: fill, hover fill and the ink on them.
			// A button-level CSS override would beat the proposal builder, which sets --widget-bg-color on this element.
			$launcher               = SiteStaffr_Panel_Look::launcher_colors( $widget_settings );
			$background_color       = $launcher['fill'];
			$hover_background_color = $launcher['fill'];
			$icon_color             = $launcher['ink'];
			$hover_icon_color       = $launcher['ink'];
			// The blend (#808): drawn over the solid fill, which stays for the tooltip and the voice states.
			$blend = $launcher['blend'];
			// The glow falls back to the button's fill, so it follows the new fill.
			$neon_vars = SiteStaffr_Widget_Settings_Provider::get_neon_style_vars( $widget_settings, 'fixed', $background_color );
		}
		// Icon only (#707): no fill, border or shadow, the icon in a halo that contrasts with it. A
		// labeled pill (Workshop, Talk Now) keeps its background: its words need something to sit on.
		// An icon on its own must be filled, so an older stroke icon shows as its filled match, and
		// under the chat window's Main color (#699) the icon takes that color instead of the ink on it.
		$icon_only = isset( $widget_settings['fixed_icon_bg'] ) && ! $widget_settings['fixed_icon_bg'] && ! $launcher_pill;
		$icon_name = $icon_only ? SiteStaffr_Launcher_Icon::filled_for( $fixed_icon ) : $fixed_icon;
		if ( $icon_only && $panel_on && ! $neon_enabled ) {
			$icon_color       = $background_color;
			$hover_icon_color = $background_color;
		}
		$icon_svg = SiteStaffr_Launcher_Icon::draws( $icon_name )
			? SiteStaffr_Launcher_Icon::svg( $icon_name, isset( $widget_settings['fixed_icon_svg'] ) ? (string) $widget_settings['fixed_icon_svg'] : '' )
			: $get_fixed_icon_svg( $icon_name );
		$icon_only_vars = $icon_only
			? ' --widget-halo: ' . SiteStaffr_Launcher_Icon::halo( $icon_color ) . '; --widget-hover-halo: ' . SiteStaffr_Launcher_Icon::halo( $hover_icon_color ? $hover_icon_color : $icon_color ) . ';'
			: '';
		$blend_vars = '';
		$blend_defs = '';
		if ( $blend ) {
			$blend_vars = ' --widget-blend-from: ' . $blend['from'] . '; --widget-blend-to: ' . $blend['to'] . '; --widget-blend-mid: ' . $blend['mid'] . ';';
			if ( $icon_only ) {
				// The icon takes the blend, so its halo is chosen for the whole blend, not one end of it.
				$icon_only_vars = ' --widget-halo: ' . $blend['halo'] . '; --widget-hover-halo: ' . $blend['halo'] . ';';
				$blend_defs     = SiteStaffr_Launcher_Icon::blend_defs( $icon_svg, $blend['from'], $blend['to'] );
			}
		}

		$chat_style_attrs = SiteStaffr_Widget_Settings_Provider::chat_style_attr_map( $widget_settings ) + ( $panel_on ? SiteStaffr_Panel_Look::attr_map( $widget_settings ) : array() );
		if ( $panel_on && empty( $widget_settings['fixed_tooltip_text'] ) ) {
			// The look's own welcome line, only while the owner has not written one.
			$tooltip_text = SiteStaffr_Panel_Look::default_tooltip( $mode );
		}
		$chat_title       = SiteStaffr_Widget_Settings_Provider::chat_title();
		$chat_accent_vars = SiteStaffr_Widget_Settings_Provider::accent_style_vars( $background_color, $icon_color, $widget_settings, 'fixed' );
		$chat_style_vars  = SiteStaffr_Widget_Settings_Provider::chat_style_vars( $widget_settings ) . ( $panel_on ? SiteStaffr_Panel_Look::vars( $widget_settings ) : '' );

		$tooltip_behavior_class = '';
		if ( 'off' === $tooltip_behavior ) {
			$tooltip_behavior_class = ' sitestaffr-tooltip--off';
		} elseif ( 'always' === $tooltip_behavior ) {
			$tooltip_behavior_class = ' sitestaffr-tooltip--persistent';
		} elseif ( 'auto' === $tooltip_behavior ) {
			$tooltip_behavior_class = ' sitestaffr-tooltip--auto-dismiss';
		}

		// Build widget HTML
		ob_start();
		?>
		<div id="sitestaffr-widget"
		     class="sitestaffr-widget <?php echo esc_attr( 'position-' . $position ); ?><?php echo esc_attr( $tooltip_behavior_class ); ?><?php echo 'bottom' === $tooltip_position ? ' sitestaffr-tooltip--bottom' : ''; ?><?php echo esc_attr( $neon_class ); ?><?php echo $icon_only ? ' sitestaffr-widget--icon-only' : ''; ?><?php echo $blend ? ' sitestaffr-widget--blend' : ''; ?>"
		     data-position="<?php echo esc_attr( $position ); ?>"
		     data-background-color="<?php echo esc_attr( $background_color ); ?>"
		     data-icon-color="<?php echo esc_attr( $icon_color ); ?>"
		     data-size="<?php echo esc_attr( $size ); ?>"
		     data-site-id="<?php echo esc_attr( $site_id ); ?>"
		     data-idle-text="<?php echo esc_attr( $tooltip_text ); ?>"
		     data-persona="<?php echo esc_attr( $persona ); ?>"
		     data-mode="<?php echo esc_attr( $mode ); ?>"
		     data-ss-title="<?php echo esc_attr( $chat_title ); ?>"
		     <?php foreach ( $chat_style_attrs as $attr_name => $attr_value ) : ?> <?php echo esc_attr( $attr_name ); ?>="<?php echo esc_attr( $attr_value ); ?>"<?php endforeach; ?>
		     style="opacity: 0; --widget-bg-color: <?php echo esc_attr( $background_color ); ?>;<?php echo esc_attr( $neon_vars ); ?> --widget-hover-bg-color: <?php echo esc_attr( $hover_background_color ); ?>; --widget-icon-color: <?php echo esc_attr( $icon_color ); ?>;<?php if ( ! empty( $hover_icon_color ) ) : ?> --widget-hover-icon-color: <?php echo esc_attr( $hover_icon_color ); ?>;<?php endif; ?> --widget-size: <?php echo esc_attr( $size ); ?>; --widget-icon-size: <?php echo esc_attr( $fixed_icon_size ); ?>; --widget-border-radius: <?php echo esc_attr( $border_radius ); ?>;<?php if ( 'none' !== $border_style ) : ?> --widget-bdw: <?php echo esc_attr( $border_width ); ?>; --widget-bds: <?php echo esc_attr( $border_style ); ?>; --widget-bdc: <?php echo esc_attr( $border_color ); ?>;<?php endif; ?><?php echo esc_attr( $chat_accent_vars . $chat_style_vars . $icon_only_vars . $blend_vars ); ?>">

			<!-- Widget Button -->
			<?php // A pill ("Talk or text", "Talk to us") is the button's visible name; the accessible name has to say the same. ?>
			<button type="button" class="sitestaffr-widget-button" aria-label="<?php echo esc_attr( $launcher_pill ? $launcher_pill['label'] : __( 'Talk to AI Assistant', 'sitestaffr' ) ); ?>">
				<!-- Pulse Animation (listening state) - INSIDE button for proper centering -->
				<div class="sitestaffr-pulse-ring"></div>

				<!-- Idle State Icon (selected by widget settings) -->
				<?php echo wp_kses( $blend_defs, SiteStaffr_Launcher_Icon::blend_allowed_html() ); ?>
				<?php echo wp_kses( $icon_svg, SiteStaffr_Launcher_Icon::allowed_html() ); ?>

				<!-- Microphone Icon (listening state only); filled when the icon stands alone -->
				<?php if ( $icon_only ) : ?>
				<?php echo wp_kses( str_replace( 'sitestaffr-icon-phone', 'sitestaffr-icon-microphone', SiteStaffr_Launcher_Icon::svg( 'fill-voice' ) ), SiteStaffr_Launcher_Icon::allowed_html() ); ?>
				<?php else : ?>
				<svg class="sitestaffr-icon sitestaffr-icon-microphone" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
					<path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
					<line x1="12" y1="19" x2="12" y2="23"></line>
					<line x1="8" y1="23" x2="16" y2="23"></line>
				</svg>
				<?php endif; ?>

				<!-- Loading Spinner (thinking state) -->
				<svg class="sitestaffr-icon sitestaffr-icon-spinner" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="12" y1="2" x2="12" y2="6"></line>
					<line x1="12" y1="18" x2="12" y2="22"></line>
					<line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line>
					<line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line>
					<line x1="2" y1="12" x2="6" y2="12"></line>
					<line x1="18" y1="12" x2="22" y2="12"></line>
					<line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line>
					<line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>
				</svg>

				<!-- Sound Wave (speaking state) -->
				<div class="sitestaffr-icon sitestaffr-icon-soundwave">
					<span></span>
					<span></span>
					<span></span>
				</div>

				<?php if ( $launcher_pill ) : ?>
				<!-- Workshop, Talk Now and Lobby launch from a pill: what to do, and a second line when there is one (Workshop's is filled in by the browser from the hours) -->
				<span class="sitestaffr-widget-pill">
					<b><?php echo esc_html( $launcher_pill['label'] ); ?></b>
					<?php if ( '' !== $launcher_pill['note'] || 'workshop' === $panel_look ) : ?>
					<small><?php echo esc_html( $launcher_pill['note'] ); ?></small>
					<?php endif; ?>
				</span>
				<?php endif; ?>
			</button>

			<!-- Status Tooltip -->
			<div class="sitestaffr-widget-tooltip">
				<span class="sitestaffr-tooltip-text"><?php echo esc_html( $tooltip_text ); ?></span>
			</div>

			<!-- Audio Element (hidden) -->
			<audio id="sitestaffr-audio-player" style="display: none;"></audio>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build border-radius shorthand from per-side settings with legacy fallback.
	 *
	 * @param array  $settings      Widget settings.
	 * @param string $prefix        Setting prefix (e.g., fixed or button).
	 * @param array  $defaults      Default px values by side.
	 * @param string $legacy_option Legacy single-value option key.
	 * @return string
	 */
	private static function build_border_radius_from_settings( $settings, $prefix, $defaults, $legacy_option ) {
		$legacy_value = isset( $settings[ $legacy_option ] ) ? sanitize_text_field( $settings[ $legacy_option ] ) : '';

		$top = isset( $settings[ $prefix . '_border_radius_top' ] )
			? sanitize_text_field( $settings[ $prefix . '_border_radius_top' ] )
			: ( '' !== $legacy_value ? $legacy_value : $defaults['top'] );
		$right = isset( $settings[ $prefix . '_border_radius_right' ] )
			? sanitize_text_field( $settings[ $prefix . '_border_radius_right' ] )
			: ( '' !== $legacy_value ? $legacy_value : $defaults['right'] );
		$bottom = isset( $settings[ $prefix . '_border_radius_bottom' ] )
			? sanitize_text_field( $settings[ $prefix . '_border_radius_bottom' ] )
			: ( '' !== $legacy_value ? $legacy_value : $defaults['bottom'] );
		$left = isset( $settings[ $prefix . '_border_radius_left' ] )
			? sanitize_text_field( $settings[ $prefix . '_border_radius_left' ] )
			: ( '' !== $legacy_value ? $legacy_value : $defaults['left'] );

		return self::normalize_border_radius_shorthand(
			trim( $top . ' ' . $right . ' ' . $bottom . ' ' . $left ),
			trim( $defaults['top'] . ' ' . $defaults['right'] . ' ' . $defaults['bottom'] . ' ' . $defaults['left'] )
		);
	}

	/**
	 * Normalize border-radius shorthand to a safe four-value px string.
	 *
	 * @param string $value    Raw border-radius input.
	 * @param string $fallback Fallback shorthand.
	 * @return string
	 */
	private static function normalize_border_radius_shorthand( $value, $fallback ) {
		$parts = preg_split( '/\s+/', trim( $value ) );
		$parts = array_values( array_filter( $parts ) );

		if ( empty( $parts ) ) {
			return $fallback;
		}

		if ( 1 === count( $parts ) ) {
			$normalized = self::normalize_radius_part( $parts[0], '0px' );
			return trim( $normalized . ' ' . $normalized . ' ' . $normalized . ' ' . $normalized );
		}

		if ( 4 === count( $parts ) ) {
			$normalized_parts = array();
			foreach ( $parts as $part ) {
				$normalized_parts[] = self::normalize_radius_part( $part, '0px' );
			}
			return implode( ' ', $normalized_parts );
		}

		return $fallback;
	}

	/**
	 * Normalize a single radius part to px.
	 *
	 * @param string $value      Raw value.
	 * @param string $default_px Default px value.
	 * @return string
	 */
	private static function normalize_radius_part( $value, $default_px ) {
		if ( preg_match( '/^(\d{1,3})px$/', $value, $matches ) ) {
			return intval( $matches[1] ) . 'px';
		}
		if ( preg_match( '/^\d{1,3}$/', $value ) ) {
			return intval( $value ) . 'px';
		}
		return $default_px;
	}
}
