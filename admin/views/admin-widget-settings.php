<?php
/**
 * Widget Settings admin view
 *
 * Shortcode-only widget placement. Per-section AJAX save (no page reload).
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      0.11.96
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Get current settings
$settings = get_option( 'sitestaffr_widget_settings', array() );

$legacy_fixed_radius  = isset( $settings['fixed_border_radius'] ) ? intval( $settings['fixed_border_radius'] ) : null;
$legacy_button_radius = isset( $settings['button_border_radius'] ) ? intval( $settings['button_border_radius'] ) : null;

$fixed_radius_top = isset( $settings['fixed_border_radius_top'] )
	? intval( $settings['fixed_border_radius_top'] )
	: ( null !== $legacy_fixed_radius ? $legacy_fixed_radius : 20 );
$fixed_radius_right = isset( $settings['fixed_border_radius_right'] )
	? intval( $settings['fixed_border_radius_right'] )
	: ( null !== $legacy_fixed_radius ? $legacy_fixed_radius : 20 );
$fixed_radius_bottom = isset( $settings['fixed_border_radius_bottom'] )
	? intval( $settings['fixed_border_radius_bottom'] )
	: ( null !== $legacy_fixed_radius ? $legacy_fixed_radius : 20 );
$fixed_radius_left = isset( $settings['fixed_border_radius_left'] )
	? intval( $settings['fixed_border_radius_left'] )
	: ( null !== $legacy_fixed_radius ? $legacy_fixed_radius : 0 );
$fixed_radius_locked = isset( $settings['fixed_border_radius_locked'] ) ? (bool) $settings['fixed_border_radius_locked'] : false;

$button_radius_top = isset( $settings['button_border_radius_top'] )
	? intval( $settings['button_border_radius_top'] )
	: ( null !== $legacy_button_radius ? $legacy_button_radius : 80 );
$button_radius_right = isset( $settings['button_border_radius_right'] )
	? intval( $settings['button_border_radius_right'] )
	: ( null !== $legacy_button_radius ? $legacy_button_radius : 80 );
$button_radius_bottom = isset( $settings['button_border_radius_bottom'] )
	? intval( $settings['button_border_radius_bottom'] )
	: ( null !== $legacy_button_radius ? $legacy_button_radius : 80 );
$button_radius_left = isset( $settings['button_border_radius_left'] )
	? intval( $settings['button_border_radius_left'] )
	: ( null !== $legacy_button_radius ? $legacy_button_radius : 80 );
$button_radius_locked = isset( $settings['button_border_radius_locked'] ) ? (bool) $settings['button_border_radius_locked'] : false;
?>

<div class="wrap sitestaffr-wrap sitestaffr-widget-settings-wrap">
	<?php
	$sitestaffr_page_title = __( 'Widget & Button', 'sitestaffr' );
	$sitestaffr_page_intro = __( 'How the chat looks on your site and where visitors find it', 'sitestaffr' );
	include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
	?>

	<?php wp_nonce_field( 'sitestaffr_save_widget_settings', 'sitestaffr_widget_nonce' ); ?>

	<!-- Top-level page tabs: one surface per concern -->
	<div class="sitestaffr-agent-tabs" role="tablist" data-tab-storage="sitestaffr_ws_page_tab" aria-label="<?php esc_attr_e( 'Widget settings sections', 'sitestaffr' ); ?>">
		<button type="button" role="tab" class="sitestaffr-agent-tab is-active" aria-selected="true" aria-controls="ws-tab-fixed" id="ws-tab-btn-fixed"><?php esc_html_e( 'Fixed Widget', 'sitestaffr' ); ?></button>
		<button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="ws-tab-chat" id="ws-tab-btn-chat" tabindex="-1"><?php esc_html_e( 'Chat Window', 'sitestaffr' ); ?><?php // Shown by admin-panel-settings.js while the Chat Window has an unpublished change (#598). ?><span class="sitestaffr-ws-tab-dot" data-panel-tab-dot hidden><span class="screen-reader-text"><?php esc_html_e( '(not published)', 'sitestaffr' ); ?></span></span></button>
		<button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="ws-tab-button" id="ws-tab-btn-button" tabindex="-1"><?php esc_html_e( 'Button', 'sitestaffr' ); ?></button>
		<button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="ws-tab-form" id="ws-tab-btn-form" tabindex="-1"><?php esc_html_e( 'Form', 'sitestaffr' ); ?></button>
		<button type="button" role="tab" class="sitestaffr-agent-tab" aria-selected="false" aria-controls="ws-tab-analytics" id="ws-tab-btn-analytics" tabindex="-1"><?php esc_html_e( 'Analytics', 'sitestaffr' ); ?></button>
	</div>

	<div id="ws-tab-fixed" role="tabpanel" class="sitestaffr-agent-tabpanel" aria-labelledby="ws-tab-btn-fixed">

	<!-- ================================================================
	     Fixed Widget
	     ================================================================ -->
	<div class="sitestaffr-ws-section" data-section="fixed">
		<div class="sitestaffr-ws-section-header">
			<div class="sitestaffr-ws-section-title">
				<h3><?php esc_html_e( 'Fixed Widget', 'sitestaffr' ); ?></h3>
				<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'A floating button fixed to the bottom-right corner of every page. Visitors click it to start a voice conversation. Use the shortcode for manual placement on specific pages.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
			</div>
			<span class="sitestaffr-ws-shortcode-label"><?php esc_html_e( 'Shortcode:', 'sitestaffr' ); ?></span>
			<code class="sitestaffr-ws-shortcode-click" data-shortcode="[sitestaffr_widget]" title="<?php esc_attr_e( 'Click to copy shortcode', 'sitestaffr' ); ?>">[sitestaffr_widget]</code>
		</div>
		<?php
		$auto_display = ! isset( $settings['fixed_auto_display'] ) || $settings['fixed_auto_display'];
		?>
		<div class="sitestaffr-ws-auto-display-row">
			<label class="sitestaffr-ws-toggle-label">
				<input type="checkbox"
					id="fixed_auto_display"
					name="sitestaffr_widget_settings[fixed_auto_display]"
					value="1"
					<?php checked( $auto_display ); ?> />
				<span class="sitestaffr-ws-toggle-switch"></span>
				<span class="sitestaffr-ws-toggle-text"><?php esc_html_e( 'Show on all pages', 'sitestaffr' ); ?></span>
			</label>
			<span class="sitestaffr-ws-toggle-description"><?php esc_html_e( 'Automatically display the floating widget on every page of your site. Turn off to use shortcode placement only.', 'sitestaffr' ); ?></span>
		</div>

		<?php $fixed_mode = isset( $settings['mode'] ) ? sanitize_key( $settings['mode'] ) : 'both'; ?>
		<?php
		// Once the new chat panel is on, its "Visitors can" (Chat Window tab) is the one place the owner
		// sets who can talk or type (#395, decision 3). The Mode group below is hidden, not removed: #fixed_mode
		// still owns the `mode` key and this section's autosave still saves it, so there is one write path.
		if ( ! class_exists( 'SiteStaffr_Panel_Look' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php';
		}
		// A chat style that draws the launcher itself overrides the corner fields on the site (#697): Concierge and Front
		// Desk set the corners, Workshop and Talk Now the whole pill (shape and label). Neon keeps its own skin;
		// admin-widget-settings.js repeats this check live as the owner picks a style.
		$launcher_shape  = SiteStaffr_Panel_Look::launcher_shape( $settings );
		$launcher_shaped = '' !== $launcher_shape['look'] && ! SiteStaffr_Widget_Settings_Provider::is_neon_enabled( $settings, 'fixed' );
		$launcher_name   = '' !== $launcher_shape['look'] ? $launcher_shape['names'][ $launcher_shape['look'] ] : '';
		$launcher_pill   = in_array( $launcher_shape['look'], array( 'workshop', 'talk_now', 'lobby' ), true );
		// The chat window's Main color paints the launcher on the site (#699), so the color fields would save nothing:
		// they are hidden and this note stands in their place. Neon keeps the owner's colors.
		$launcher_colored = null !== $launcher_shape['colors'] && ! SiteStaffr_Widget_Settings_Provider::is_neon_enabled( $settings, 'fixed' );
		$sitestaffr_color_note = static function () use ( $launcher_colored ) {
			?>
			<p class="sitestaffr-ws-launcher-note description" data-launcher-color-note<?php echo $launcher_colored ? '' : ' hidden'; ?>>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the link is escaped as it is built.
				printf(
					/* translators: %s: a link that opens the Chat Window tab. */
					esc_html__( 'Your chat window\'s color, or its blend, is also this button\'s color. To change it, open Color, logo and font on the %s.', 'sitestaffr' ),
					'<button type="button" class="button-link" data-launcher-note-goto>' . esc_html__( 'Chat Window tab', 'sitestaffr' ) . '</button>'
				);
				?>
			</p>
			<?php
		};
		// The chat-style note, drawn twice (above the style presets, where it shows, and above the corner fields in Advanced
		// customization) from this one place. admin-widget-settings.js shows the copy that fits and hides both for Neon.
		$sitestaffr_launcher_notes = static function () use ( $launcher_shaped, $launcher_pill, $launcher_name ) {
			?>
			<p class="sitestaffr-ws-launcher-note description" data-launcher-note="corners"<?php echo $launcher_shaped && ! $launcher_pill ? '' : ' hidden'; ?>>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both pieces are escaped as they are built.
				printf(
					/* translators: 1: name of the chat style, e.g. Concierge. 2: a link that opens the Chat Window tab. */
					esc_html__( 'Your chat style, %1$s, sets this button\'s corners. To change them, pick another style on the %2$s.', 'sitestaffr' ),
					'<strong data-launcher-note-name>' . esc_html( $launcher_name ) . '</strong>',
					'<button type="button" class="button-link" data-launcher-note-goto>' . esc_html__( 'Chat Window tab', 'sitestaffr' ) . '</button>'
				);
				?>
			</p>
			<p class="sitestaffr-ws-launcher-note description" data-launcher-note="pill"<?php echo $launcher_shaped && $launcher_pill ? '' : ' hidden'; ?>>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both pieces are escaped as they are built.
				printf(
					/* translators: 1: name of the chat style, e.g. Concierge. 2: a link that opens the Chat Window tab. */
					esc_html__( 'Your chat style, %1$s, sets this button\'s shape and label. To change them, pick another style on the %2$s.', 'sitestaffr' ),
					'<strong data-launcher-note-name>' . esc_html( $launcher_name ) . '</strong>',
					'<button type="button" class="button-link" data-launcher-note-goto>' . esc_html__( 'Chat Window tab', 'sitestaffr' ) . '</button>'
				);
				?>
			</p>
			<?php
		};
		?>
		<?php
		$fixed_border_style = isset( $settings['fixed_border_style'] ) ? sanitize_key( $settings['fixed_border_style'] ) : 'none';
		$fixed_preset       = isset( $settings['fixed_preset'] ) ? sanitize_key( $settings['fixed_preset'] ) : '';
		?>
		<div class="sitestaffr-ws-section-body sitestaffr-ws-two-col">
			<div class="sitestaffr-ws-preview-col sitestaffr-ws-preview-col--sticky">
				<div class="sitestaffr-ws-preview-toolbar" role="group" aria-label="<?php esc_attr_e( 'Preview background', 'sitestaffr' ); ?>">
					<button type="button" class="sitestaffr-ws-backdrop-btn is-active" data-backdrop="light"><?php esc_html_e( 'Light', 'sitestaffr' ); ?></button>
					<button type="button" class="sitestaffr-ws-backdrop-btn" data-backdrop="dark"><?php esc_html_e( 'Dark', 'sitestaffr' ); ?></button>
					<label class="sitestaffr-ws-backdrop-custom" title="<?php esc_attr_e( 'Custom background — preview the widget on your site\'s color', 'sitestaffr' ); ?>">
						<input type="color" class="sitestaffr-ws-backdrop-color" value="#f5f2ec" />
						<span class="screen-reader-text"><?php esc_html_e( 'Custom preview background color', 'sitestaffr' ); ?></span>
					</label>
				</div>
				<div id="sitestaffr-fixed-widget-preview"></div>
				<?php // With no background the icon is shown on a white and a dark page (#707), filled in by admin-widget-settings.js. ?>
				<div class="sitestaffr-ws-icon-contrast" data-icon-contrast hidden>
					<div class="sitestaffr-ws-icon-contrast-page" data-contrast-page="light"><span class="sitestaffr-ws-icon-contrast-art" aria-hidden="true"></span><span><?php esc_html_e( 'White page', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-icon-contrast-page" data-contrast-page="dark"><span class="sitestaffr-ws-icon-contrast-art" aria-hidden="true"></span><span><?php esc_html_e( 'Dark page', 'sitestaffr' ); ?></span></div>
					<p class="sitestaffr-ws-icon-contrast-warning" data-contrast-warning role="status" hidden></p>
				</div>
			</div>
			<div class="sitestaffr-ws-fields-col">

				<!-- Presets: the default experience — one click + brand color -->
				<div class="sitestaffr-ws-presets" data-preset-section="fixed">
					<h4 class="sitestaffr-ws-presets-title"><?php esc_html_e( 'Style presets', 'sitestaffr' ); ?></h4>
					<?php $sitestaffr_launcher_notes(); ?>
					<div class="sitestaffr-ws-presets-cards" role="group" aria-label="<?php esc_attr_e( 'Visual presets', 'sitestaffr' ); ?>">
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'round' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="round"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--round" aria-hidden="true"></span><?php esc_html_e( 'Round', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'soft' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="soft"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--soft" aria-hidden="true"></span><?php esc_html_e( 'Soft', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'rounded' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="rounded"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--rounded" aria-hidden="true"></span><?php esc_html_e( 'Rounded', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'square' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="square"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--square" aria-hidden="true"></span><?php esc_html_e( 'Square', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'outline' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="outline"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--outline" aria-hidden="true"></span><?php esc_html_e( 'Outline', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'neon' === $fixed_preset ? ' is-active' : ''; ?>" data-preset="neon"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--neon" aria-hidden="true"></span><?php esc_html_e( 'Neon', 'sitestaffr' ); ?></button>
					</div>
					<?php $sitestaffr_color_note(); ?>
					<div class="sitestaffr-ws-presets-side">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-launcher-color-field<?php echo $launcher_colored ? ' hidden' : ''; ?>>
							<label for="fixed_brand_color"><?php esc_html_e( 'Brand color', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_brand_color" class="sitestaffr-color-field sitestaffr-ws-brand-color" data-brand-section="fixed" data-default-color="#1FB6CC" value="<?php echo esc_attr( SiteStaffr_Brand::section_color( $settings, 'fixed' ) ); ?>" />
							<span class="sitestaffr-brand-chip"><span class="sitestaffr-brand-chip-swatch"></span><span class="sitestaffr-brand-chip-hex"></span></span>
							<label class="sitestaffr-ws-brand-follow">
								<input type="checkbox" id="fixed_brand_follow" name="sitestaffr_widget_settings[fixed_brand_follow]" value="1" data-brand-section="fixed" <?php checked( SiteStaffr_Brand::follows( $settings, 'fixed' ) ); ?> />
								<?php esc_html_e( 'Use my brand color', 'sitestaffr' ); ?>
							</label>
							<a class="sitestaffr-ws-brand-follow-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-brand' ) ); ?>"><?php esc_html_e( 'Change it in Settings → Brand', 'sitestaffr' ); ?></a>
						</div>
						<button type="button" class="button sitestaffr-ws-reset-preset" data-preset-section="fixed" title="<?php esc_attr_e( 'Restore this preset\'s stock look — shape, style and the default brand color', 'sitestaffr' ); ?>" <?php disabled( '' === $fixed_preset ); ?>><?php esc_html_e( 'Reset to preset', 'sitestaffr' ); ?></button>
					</div>

					<!-- Essentials: the controls owners actually change, always visible -->
					<div class="sitestaffr-ws-essentials">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_size"><?php esc_html_e( 'Size', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_size" name="sitestaffr_widget_settings[fixed_size]" value="<?php echo esc_attr( isset( $settings['fixed_size'] ) ? intval( $settings['fixed_size'] ) : '60' ); ?>" min="1" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<?php
						// Off shows the icon alone in a halo (#707). A labeled pill (Workshop, Talk Now) keeps its background,
						// so the switch gives way to a note there; admin-widget-settings.js repeats this as the style changes.
						$fixed_icon_bg = ! isset( $settings['fixed_icon_bg'] ) || $settings['fixed_icon_bg'];
						?>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact sitestaffr-ws-icon-bg" data-icon-bg-field<?php echo $launcher_pill ? ' hidden' : ''; ?>>
							<label class="sitestaffr-ws-toggle-label">
								<input type="checkbox" id="fixed_icon_bg" name="sitestaffr_widget_settings[fixed_icon_bg]" value="1" <?php checked( $fixed_icon_bg ); ?> />
								<span class="sitestaffr-ws-toggle-switch"></span>
								<span class="sitestaffr-ws-toggle-text"><?php esc_html_e( 'Background', 'sitestaffr' ); ?></span>
							</label>
							<span class="sitestaffr-ws-toggle-description"><?php esc_html_e( 'Turn off to show only the icon, with a soft halo so it shows on any page.', 'sitestaffr' ); ?></span>
						</div>
						<p class="sitestaffr-ws-launcher-note description" data-icon-bg-pill-note<?php echo $launcher_pill ? '' : ' hidden'; ?>><?php esc_html_e( 'Your chat style shows words on this button, so it keeps its background.', 'sitestaffr' ); ?></p>
					</div>
					<input type="hidden" id="fixed_preset" name="sitestaffr_widget_settings[fixed_preset]" value="<?php echo esc_attr( $fixed_preset ); ?>" />
				</div>

				<details class="sitestaffr-ws-advanced">
					<summary>
						<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
						<?php esc_html_e( 'Advanced customization', 'sitestaffr' ); ?>
						<span class="sitestaffr-ws-advanced-hint"><?php esc_html_e( 'Every control — presets pre-fill these values', 'sitestaffr' ); ?></span>
					</summary>
					<div class="sitestaffr-ws-advanced-body">

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Style', 'sitestaffr' ); ?></h4>

				<!-- Icon -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Icon', 'sitestaffr' ); ?></h4>
					<?php
					// Icons as pictures (#707): filled icons only. A saved older icon stays as a "Current" tile, so an
					// update changes nobody's button; its picture is drawn by admin-widget-settings.js.
					$fixed_icon     = isset( $settings['fixed_icon'] ) ? sanitize_key( $settings['fixed_icon'] ) : 'typing';
					$fixed_own_svg  = isset( $settings['fixed_icon_svg'] ) ? (string) $settings['fixed_icon_svg'] : '';
					$fixed_has_own  = '' !== SiteStaffr_Launcher_Icon::sanitize_svg( $fixed_own_svg );
					$fixed_icon_tile = static function ( $name, $art, $label, $current ) {
						?>
						<button type="button" class="sitestaffr-ws-icon-tile<?php echo $current ? ' is-active' : ''; ?>" data-icon="<?php echo esc_attr( $name ); ?>" aria-pressed="<?php echo $current ? 'true' : 'false'; ?>">
							<span class="sitestaffr-ws-icon-tile-art" aria-hidden="true"><?php echo wp_kses( $art, SiteStaffr_Launcher_Icon::allowed_html() ); ?></span>
							<span class="sitestaffr-ws-icon-tile-label"><?php echo esc_html( $label ); ?></span>
						</button>
						<?php
					};
					?>
					<input type="hidden" id="fixed_icon" name="sitestaffr_widget_settings[fixed_icon]" value="<?php echo esc_attr( $fixed_icon ); ?>" />
					<div class="sitestaffr-ws-icon-picker" data-icon-picker="fixed">
						<div class="sitestaffr-ws-icon-tiles" role="group" aria-label="<?php esc_attr_e( 'Icon', 'sitestaffr' ); ?>">
							<?php
							if ( in_array( $fixed_icon, SiteStaffr_Launcher_Icon::LEGACY, true ) ) {
								/* translators: %s: name of the icon the button shows now, e.g. Typing bubble. */
								$fixed_icon_tile( $fixed_icon, '', sprintf( __( '%s (current)', 'sitestaffr' ), SiteStaffr_Launcher_Icon::label( $fixed_icon ) ), true );
							}
							foreach ( array_merge( array_keys( SiteStaffr_Launcher_Icon::FILLED ), array( 'sitestaffr' ) ) as $fixed_icon_name ) {
								$fixed_icon_tile( $fixed_icon_name, SiteStaffr_Launcher_Icon::svg( $fixed_icon_name ), SiteStaffr_Launcher_Icon::label( $fixed_icon_name ), $fixed_icon_name === $fixed_icon );
							}
							?>
						</div>
						<p class="sitestaffr-ws-icon-own-title"><?php esc_html_e( 'Your own', 'sitestaffr' ); ?></p>
						<div class="sitestaffr-ws-icon-tiles" role="group" aria-label="<?php esc_attr_e( 'Your own icon', 'sitestaffr' ); ?>" data-icon-own-tiles>
							<?php
							if ( $fixed_has_own ) {
								$fixed_icon_tile( 'custom', SiteStaffr_Launcher_Icon::svg( 'custom', $fixed_own_svg ), SiteStaffr_Launcher_Icon::label( 'custom' ), 'custom' === $fixed_icon );
							}
							?>
							<label class="sitestaffr-ws-icon-tile sitestaffr-ws-icon-tile--upload" data-icon-upload-tile<?php echo $fixed_has_own ? ' hidden' : ''; ?>>
								<input type="file" id="fixed_icon_upload" class="screen-reader-text" accept=".svg,image/svg+xml" />
								<span class="sitestaffr-ws-icon-tile-art" aria-hidden="true"><span class="dashicons dashicons-upload"></span></span>
								<span class="sitestaffr-ws-icon-tile-label"><?php esc_html_e( 'Upload SVG', 'sitestaffr' ); ?></span>
							</label>
						</div>
						<div class="sitestaffr-ws-icon-own" data-icon-own<?php echo $fixed_has_own ? '' : ' hidden'; ?>>
							<p><strong><?php esc_html_e( 'Your icon', 'sitestaffr' ); ?></strong> &middot; <?php esc_html_e( 'one color, so it takes your Icon color.', 'sitestaffr' ); ?></p>
							<p class="description"><?php esc_html_e( 'SVG up to 50 KB. Only its shapes are kept, and they are filled solid; anything else in the file is removed on upload.', 'sitestaffr' ); ?></p>
							<p><button type="button" class="button-link" data-icon-upload-replace><?php esc_html_e( 'Replace', 'sitestaffr' ); ?></button> &middot; <button type="button" class="button-link" data-icon-upload-remove><?php esc_html_e( 'Remove', 'sitestaffr' ); ?></button></p>
						</div>
						<p class="sitestaffr-ws-icon-upload-message" data-icon-upload-message role="status" aria-live="polite"></p>
					</div>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_icon_size"><?php esc_html_e( 'Size', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_icon_size" name="sitestaffr_widget_settings[fixed_icon_size]" value="<?php echo esc_attr( isset( $settings['fixed_icon_size'] ) ? intval( $settings['fixed_icon_size'] ) : '24' ); ?>" min="12" max="80" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-launcher-color-field<?php echo $launcher_colored ? ' hidden' : ''; ?>>
							<label for="fixed_icon_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_icon_color" name="sitestaffr_widget_settings[fixed_icon_color]" value="<?php echo esc_attr( isset( $settings['fixed_icon_color'] ) ? $settings['fixed_icon_color'] : '#ffffff' ); ?>" class="sitestaffr-color-field" data-default-color="#ffffff" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-launcher-color-field<?php echo $launcher_colored ? ' hidden' : ''; ?>>
							<label for="fixed_hover_icon_color"><?php esc_html_e( 'Hover Color', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_hover_icon_color" name="sitestaffr_widget_settings[fixed_hover_icon_color]" value="<?php echo esc_attr( isset( $settings['fixed_hover_icon_color'] ) ? $settings['fixed_hover_icon_color'] : '' ); ?>" class="sitestaffr-color-field" data-default-color="" />
						</div>
					</div>
				</div>

				<!-- Colors -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Colors', 'sitestaffr' ); ?></h4>
					<?php $sitestaffr_color_note(); ?>
					<div class="sitestaffr-ws-field-row" data-launcher-color-field<?php echo $launcher_colored ? ' hidden' : ''; ?>>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_background_color"><?php esc_html_e( 'Background', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_background_color" name="sitestaffr_widget_settings[fixed_background_color]" value="<?php echo esc_attr( isset( $settings['fixed_background_color'] ) ? $settings['fixed_background_color'] : '#1FB6CC' ); ?>" class="sitestaffr-color-field" data-default-color="#1FB6CC" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_hover_background_color"><?php esc_html_e( 'Hover', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_hover_background_color" name="sitestaffr_widget_settings[fixed_hover_background_color]" value="<?php echo esc_attr( isset( $settings['fixed_hover_background_color'] ) ? $settings['fixed_hover_background_color'] : '#1AA5BA' ); ?>" class="sitestaffr-color-field" data-default-color="#1AA5BA" />
						</div>
					</div>
				</div>

				<!-- Glow (any style, #377) -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Glow', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label>
								<input type="checkbox" id="fixed_glow" name="sitestaffr_widget_settings[fixed_glow]" value="1" <?php checked( SiteStaffr_Widget_Settings_Provider::is_glow_enabled( $settings, 'fixed' ) ); ?> />
								<?php esc_html_e( 'Glow', 'sitestaffr' ); ?>
							</label>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_glow_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_glow_color" name="sitestaffr_widget_settings[fixed_glow_color]" value="<?php echo esc_attr( isset( $settings['fixed_glow_color'] ) ? $settings['fixed_glow_color'] : '#1FB6CC' ); ?>" class="sitestaffr-color-field" data-default-color="#1FB6CC" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_glow_strength"><?php esc_html_e( 'Outline glow', 'sitestaffr' ); ?></label>
							<input type="range" id="fixed_glow_strength" name="sitestaffr_widget_settings[fixed_glow_strength]" value="<?php echo esc_attr( isset( $settings['fixed_glow_strength'] ) ? intval( $settings['fixed_glow_strength'] ) : 60 ); ?>" min="0" max="100" step="5" class="sitestaffr-ws-range" />
							<output class="sitestaffr-ws-range-value" for="fixed_glow_strength"><?php echo esc_html( isset( $settings['fixed_glow_strength'] ) ? intval( $settings['fixed_glow_strength'] ) : 60 ); ?></output>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<?php $sitestaffr_icon_glow = SiteStaffr_Widget_Settings_Provider::get_icon_glow_strength( $settings, 'fixed' ); ?>
							<label for="fixed_icon_glow_strength"><?php esc_html_e( 'Icon glow', 'sitestaffr' ); ?></label>
							<?php
							// Unset = linked to the outline glow. Left unposted (data-name, not name)
							// until the owner moves it, or the first save of anything would pin it.
							$sitestaffr_icon_glow_named = isset( $settings['fixed_icon_glow_strength'] ) && '' !== $settings['fixed_icon_glow_strength'];
							?>
							<input type="range" id="fixed_icon_glow_strength" data-name="sitestaffr_widget_settings[fixed_icon_glow_strength]"<?php if ( $sitestaffr_icon_glow_named ) : ?> name="<?php echo esc_attr( 'sitestaffr_widget_settings[fixed_icon_glow_strength]' ); ?>"<?php endif; ?> value="<?php echo esc_attr( $sitestaffr_icon_glow ); ?>" min="0" max="100" step="5" class="sitestaffr-ws-range" />
							<output class="sitestaffr-ws-range-value" for="fixed_icon_glow_strength"><?php echo esc_html( $sitestaffr_icon_glow ); ?></output>
						</div>
					</div>
				</div>

				<!-- Border -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Border', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_border_style"><?php esc_html_e( 'Style', 'sitestaffr' ); ?></label>
							<select id="fixed_border_style" name="sitestaffr_widget_settings[fixed_border_style]">
								<option value="none" <?php selected( $fixed_border_style, 'none' ); ?>><?php esc_html_e( 'None', 'sitestaffr' ); ?></option>
								<option value="solid" <?php selected( $fixed_border_style, 'solid' ); ?>><?php esc_html_e( 'Solid', 'sitestaffr' ); ?></option>
								<option value="dashed" <?php selected( $fixed_border_style, 'dashed' ); ?>><?php esc_html_e( 'Dashed', 'sitestaffr' ); ?></option>
								<option value="dotted" <?php selected( $fixed_border_style, 'dotted' ); ?>><?php esc_html_e( 'Dotted', 'sitestaffr' ); ?></option>
								<option value="double" <?php selected( $fixed_border_style, 'double' ); ?>><?php esc_html_e( 'Double', 'sitestaffr' ); ?></option>
							</select>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact sitestaffr-ws-border-dependent" data-border-section="fixed">
							<label for="fixed_border_width"><?php esc_html_e( 'Width', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_border_width" name="sitestaffr_widget_settings[fixed_border_width]" value="<?php echo esc_attr( isset( $settings['fixed_border_width'] ) ? intval( $settings['fixed_border_width'] ) : '0' ); ?>" min="0" max="10" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact sitestaffr-ws-border-dependent" data-border-section="fixed">
							<label for="fixed_border_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_border_color" name="sitestaffr_widget_settings[fixed_border_color]" value="<?php echo esc_attr( isset( $settings['fixed_border_color'] ) ? $settings['fixed_border_color'] : '#cccccc' ); ?>" class="sitestaffr-color-field" data-default-color="#cccccc" />
						</div>
					</div>
				</div>

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Shape', 'sitestaffr' ); ?></h4>

				<!-- Border Radius -->
				<div class="sitestaffr-ws-group">
					<div class="sitestaffr-ws-radius-heading">
						<span class="sitestaffr-ws-radius-heading-label"><?php esc_html_e( 'Border Radius', 'sitestaffr' ); ?></span>
						<label class="sitestaffr-ws-radius-lock-toggle<?php echo $fixed_radius_locked ? ' is-locked' : ''; ?>" data-radius-lock-toggle="fixed" title="<?php esc_attr_e( 'Toggle corner lock', 'sitestaffr' ); ?>">
							<input type="checkbox" id="fixed_border_radius_locked" name="sitestaffr_widget_settings[fixed_border_radius_locked]" value="1" <?php checked( $fixed_radius_locked ); ?> <?php disabled( $launcher_shaped ); ?> />
							<span class="dashicons <?php echo esc_attr( $fixed_radius_locked ? 'dashicons-lock' : 'dashicons-unlock' ); ?>" data-radius-lock-icon="fixed" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php esc_html_e( 'Lock all border radius corners', 'sitestaffr' ); ?></span>
						</label>
					</div>
					<?php $sitestaffr_launcher_notes(); ?>
					<div class="sitestaffr-ws-field-row sitestaffr-ws-radius-group" data-radius-group="fixed">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_border_radius_top"><?php esc_html_e( 'Top', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_border_radius_top" class="sitestaffr-ws-radius-input" data-radius-role="primary" name="sitestaffr_widget_settings[fixed_border_radius_top]" value="<?php echo esc_attr( $fixed_radius_top ); ?>" min="0" max="200" <?php disabled( $launcher_shaped ); ?> />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_border_radius_right"><?php esc_html_e( 'Right', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_border_radius_right" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[fixed_border_radius_right]" value="<?php echo esc_attr( $fixed_radius_right ); ?>" min="0" max="200" <?php disabled( $launcher_shaped ); ?> />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_border_radius_bottom"><?php esc_html_e( 'Bottom', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_border_radius_bottom" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[fixed_border_radius_bottom]" value="<?php echo esc_attr( $fixed_radius_bottom ); ?>" min="0" max="200" <?php disabled( $launcher_shaped ); ?> />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="fixed_border_radius_left"><?php esc_html_e( 'Left', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="fixed_border_radius_left" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[fixed_border_radius_left]" value="<?php echo esc_attr( $fixed_radius_left ); ?>" min="0" max="200" <?php disabled( $launcher_shaped ); ?> />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
					</div>
				</div>

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Placement & Behavior', 'sitestaffr' ); ?></h4>

				<!-- Mode -->
				<div class="sitestaffr-ws-group" <?php echo SiteStaffr_Panel_Look::is_enabled( $settings ) ? 'hidden' : ''; ?>>
					<h4><?php esc_html_e( 'Mode', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field">
						<label for="fixed_mode"><?php esc_html_e( 'Widget Mode', 'sitestaffr' ); ?></label>
						<select id="fixed_mode" name="sitestaffr_widget_settings[mode]">
							<option value="both" <?php selected( $fixed_mode, 'both' ); ?>><?php esc_html_e( 'Text & Voice (visitor chooses)', 'sitestaffr' ); ?></option>
							<option value="voice" <?php selected( $fixed_mode, 'voice' ); ?>><?php esc_html_e( 'Voice Only', 'sitestaffr' ); ?></option>
							<option value="text" <?php selected( $fixed_mode, 'text' ); ?>><?php esc_html_e( 'Text Chat Only', 'sitestaffr' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Choose which conversation modes visitors can use. Override per page with the shortcode mode attribute.', 'sitestaffr' ); ?></p>
					</div>
				</div>

				<!-- Tooltip -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Tooltip', 'sitestaffr' ); ?></h4>
					<?php
					$tooltip_behavior = isset( $settings['fixed_tooltip_behavior'] ) ? sanitize_key( $settings['fixed_tooltip_behavior'] ) : '';
					if ( '' === $tooltip_behavior ) {
						$tooltip_behavior = ! empty( $settings['fixed_tooltip_always_show'] ) ? 'always' : 'auto';
					}
					?>
					<div class="sitestaffr-ws-field">
						<label for="fixed_tooltip_behavior"><?php esc_html_e( 'Tooltip Behavior', 'sitestaffr' ); ?></label>
						<select id="fixed_tooltip_behavior" name="sitestaffr_widget_settings[fixed_tooltip_behavior]">
							<option value="off" <?php selected( $tooltip_behavior, 'off' ); ?>><?php esc_html_e( 'Off', 'sitestaffr' ); ?></option>
							<option value="auto" <?php selected( $tooltip_behavior, 'auto' ); ?>><?php esc_html_e( 'Auto-dismiss', 'sitestaffr' ); ?></option>
							<option value="hover" <?php selected( $tooltip_behavior, 'hover' ); ?>><?php esc_html_e( 'Show on hover only', 'sitestaffr' ); ?></option>
							<option value="always" <?php selected( $tooltip_behavior, 'always' ); ?>><?php esc_html_e( 'Always visible', 'sitestaffr' ); ?></option>
						</select>
					</div>
					<div id="sitestaffr-ws-tooltip-fields" <?php echo 'off' === $tooltip_behavior ? 'style="display:none;"' : ''; ?>>
						<div class="sitestaffr-ws-field" style="margin-top: 8px;">
							<label for="fixed_tooltip_text"><?php esc_html_e( 'Tooltip Text', 'sitestaffr' ); ?></label>
							<input type="text" id="fixed_tooltip_text" name="sitestaffr_widget_settings[fixed_tooltip_text]" value="<?php echo esc_attr( isset( $settings['fixed_tooltip_text'] ) ? $settings['fixed_tooltip_text'] : '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Talk to AI Assistant', 'sitestaffr' ); ?>" />
						</div>
						<?php $tooltip_position = isset( $settings['fixed_tooltip_position'] ) ? sanitize_key( $settings['fixed_tooltip_position'] ) : 'top'; ?>
						<div class="sitestaffr-ws-field" style="margin-top: 8px;">
							<label for="fixed_tooltip_position"><?php esc_html_e( 'Position', 'sitestaffr' ); ?></label>
							<select id="fixed_tooltip_position" name="sitestaffr_widget_settings[fixed_tooltip_position]">
								<option value="top" <?php selected( $tooltip_position, 'top' ); ?>><?php esc_html_e( 'Above widget', 'sitestaffr' ); ?></option>
								<option value="bottom" <?php selected( $tooltip_position, 'bottom' ); ?>><?php esc_html_e( 'Below widget', 'sitestaffr' ); ?></option>
							</select>
						</div>
					</div>
				</div>

					</div><!-- /.sitestaffr-ws-advanced-body -->
				</details>

			</div>
		</div>
		<div class="sitestaffr-ws-section-footer">
			<?php // Autosaves — no Save button. ?>
			<span class="sitestaffr-ws-save-status"></span>
		</div>
	</div>

	</div><!-- /ws-tab-fixed -->

	<div id="ws-tab-chat" role="tabpanel" class="sitestaffr-agent-tabpanel" aria-labelledby="ws-tab-btn-chat" hidden>
		<?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/chat-window-settings.php'; ?>
	</div><!-- /ws-tab-chat -->

	<div id="ws-tab-button" role="tabpanel" class="sitestaffr-agent-tabpanel" aria-labelledby="ws-tab-btn-button" hidden>

	<!-- ================================================================
	     Button Widget
	     ================================================================ -->
	<div class="sitestaffr-ws-section" data-section="button">
		<div class="sitestaffr-ws-section-header">
			<div class="sitestaffr-ws-section-title">
				<h3><?php esc_html_e( 'Button Widget', 'sitestaffr' ); ?></h3>
				<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'An inline button you can place anywhere in your content using the shortcode. Each button keeps its own look and its own instructions to the AI. Anything you set in the shortcode itself still wins.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
			</div>
			<button type="button" class="button button-secondary" id="sitestaffr-button-add">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<?php esc_html_e( 'Add a Button', 'sitestaffr' ); ?>
			</button>
		</div>

		<?php
		// One card per button. Default is simply the first of them, not a separate concept: it
		// reads through to these same widget settings, which is what keeps existing preset-less
		// shortcodes rendering unchanged. Rows are rendered by JS from the localized records so
		// adding a button does not need a page reload; this is the no-JS fallback shape.
		?>
		<div id="sitestaffr-button-list" class="sitestaffr-ws-button-list"></div>
		<div id="sitestaffr-button-editor" class="sitestaffr-ws-section-body sitestaffr-ws-two-col">
			<div class="sitestaffr-ws-preview-col sitestaffr-ws-preview-col--sticky">
				<div class="sitestaffr-ws-preview-toolbar" role="group" aria-label="<?php esc_attr_e( 'Preview background', 'sitestaffr' ); ?>">
					<button type="button" class="sitestaffr-ws-backdrop-btn is-active" data-backdrop="light"><?php esc_html_e( 'Light', 'sitestaffr' ); ?></button>
					<button type="button" class="sitestaffr-ws-backdrop-btn" data-backdrop="dark"><?php esc_html_e( 'Dark', 'sitestaffr' ); ?></button>
					<label class="sitestaffr-ws-backdrop-custom" title="<?php esc_attr_e( 'Custom background — preview the button on your site\'s color', 'sitestaffr' ); ?>">
						<input type="color" class="sitestaffr-ws-backdrop-color" value="#f5f2ec" />
						<span class="screen-reader-text"><?php esc_html_e( 'Custom preview background color', 'sitestaffr' ); ?></span>
					</label>
				</div>
				<div id="sitestaffr-button-widget-preview"></div>
			</div>

			<?php $button_border_style = isset( $settings['button_border_style'] ) ? sanitize_key( $settings['button_border_style'] ) : 'solid'; ?>
			<?php $button_mode = isset( $settings['button_mode'] ) ? sanitize_key( $settings['button_mode'] ) : 'both'; ?>
			<?php $button_preset = isset( $settings['button_preset'] ) ? sanitize_key( $settings['button_preset'] ) : ''; ?>
			<div class="sitestaffr-ws-fields-col">

				<!-- Presets: the default experience — one click + brand color -->
				<div class="sitestaffr-ws-presets" data-preset-section="button">
					<h4 class="sitestaffr-ws-presets-title"><?php esc_html_e( 'Style presets', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-presets-cards" role="group" aria-label="<?php esc_attr_e( 'Visual presets', 'sitestaffr' ); ?>">
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'pill' === $button_preset ? ' is-active' : ''; ?>" data-preset="pill"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--pill" aria-hidden="true"></span><?php esc_html_e( 'Pill', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'gradient' === $button_preset ? ' is-active' : ''; ?>" data-preset="gradient"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--gradient" aria-hidden="true"></span><?php esc_html_e( 'Gradient', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'rounded' === $button_preset ? ' is-active' : ''; ?>" data-preset="rounded"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--rounded" aria-hidden="true"></span><?php esc_html_e( 'Rounded', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'square' === $button_preset ? ' is-active' : ''; ?>" data-preset="square"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--square" aria-hidden="true"></span><?php esc_html_e( 'Square', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'outline' === $button_preset ? ' is-active' : ''; ?>" data-preset="outline"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--outline" aria-hidden="true"></span><?php esc_html_e( 'Outline', 'sitestaffr' ); ?></button>
						<button type="button" class="sitestaffr-ws-preset-card<?php echo 'neon' === $button_preset ? ' is-active' : ''; ?>" data-preset="neon"><span class="sitestaffr-ws-preset-swatch sitestaffr-ws-preset-swatch--neon" aria-hidden="true"></span><?php esc_html_e( 'Neon', 'sitestaffr' ); ?></button>
					</div>
					<div class="sitestaffr-ws-presets-side">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_brand_color"><?php esc_html_e( 'Brand color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_brand_color" class="sitestaffr-color-field sitestaffr-ws-brand-color" data-brand-section="button" data-default-color="#1FB6CC" value="<?php echo esc_attr( SiteStaffr_Brand::section_color( $settings, 'button' ) ); ?>" />
							<span class="sitestaffr-brand-chip"><span class="sitestaffr-brand-chip-swatch"></span><span class="sitestaffr-brand-chip-hex"></span></span>
							<label class="sitestaffr-ws-brand-follow">
								<input type="checkbox" id="button_brand_follow" name="sitestaffr_widget_settings[button_brand_follow]" value="1" data-brand-section="button" <?php checked( SiteStaffr_Brand::follows( $settings, 'button' ) ); ?> />
								<?php esc_html_e( 'Use my brand color', 'sitestaffr' ); ?>
							</label>
							<a class="sitestaffr-ws-brand-follow-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-brand' ) ); ?>"><?php esc_html_e( 'Change it in Settings → Brand', 'sitestaffr' ); ?></a>
						</div>
						<button type="button" class="button sitestaffr-ws-reset-preset" data-preset-section="button" title="<?php esc_attr_e( 'Restore this preset\'s stock look — shape, style and the default brand color', 'sitestaffr' ); ?>" <?php disabled( '' === $button_preset ); ?>><?php esc_html_e( 'Reset to preset', 'sitestaffr' ); ?></button>
					</div>

					<!-- Essentials: the controls owners actually change, always visible -->
					<div class="sitestaffr-ws-essentials">
						<div class="sitestaffr-ws-field sitestaffr-ws-essentials-label">
							<label for="button_text"><?php esc_html_e( 'Label', 'sitestaffr' ); ?></label>
							<input type="text" id="button_text" name="sitestaffr_widget_settings[button_text]" value="<?php echo esc_attr( isset( $settings['button_text'] ) ? $settings['button_text'] : 'Contact Us' ); ?>" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_font_size"><?php esc_html_e( 'Size', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_font_size" name="sitestaffr_widget_settings[button_font_size]" value="<?php echo esc_attr( isset( $settings['button_font_size'] ) ? intval( $settings['button_font_size'] ) : '16' ); ?>" min="1" max="100" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
					</div>
					<input type="hidden" id="button_preset" name="sitestaffr_widget_settings[button_preset]" value="<?php echo esc_attr( $button_preset ); ?>" />
				</div>

				<?php
				// What this button DOES, as opposed to what it tells the AI. Always visible
				// because a normal setup does choose which form a button opens — that is what
				// earns a control its place on screen. The editor itself lives on the Form
				// tab; Edit borrows the single editor node into a dialog so the owner never
				// loses the button they were configuring.
				?>
				<div class="sitestaffr-ws-button-job">
					<?php
					// ⚠️ THIS IS A TOGGLE, NOT A DROPDOWN OPTION. It used to be an entry in the
					// form picker reading "This button does not collect anything" (Mario,
					// 2026-09-02): "someone might think that the button is not working when in
					// reality this is only in reference to the form option". A sentence about
					// the button doing nothing has no business sitting in a list of forms.
					// Off is now the resting state of a switch, and the picker below contains
					// forms and nothing else.
					?>
					<div class="sitestaffr-ws-field sitestaffr-ws-field--check sitestaffr-ws-collect-toggle">
						<label for="sitestaffr_button_collect_enabled">
							<input type="checkbox" id="sitestaffr_button_collect_enabled" />
							<?php esc_html_e( 'Collect details with a form', 'sitestaffr' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'The agent works through a set of questions and sends you the answers. Leave this off and the button just opens a conversation.', 'sitestaffr' ); ?>
						</p>
					</div>

					<div id="sitestaffr-btn-form-fields" hidden>
					<div class="sitestaffr-ws-field">
						<label for="sitestaffr-btn-form"><?php esc_html_e( 'Form', 'sitestaffr' ); ?></label>
						<div class="sitestaffr-ws-button-job-row">
							<select id="sitestaffr-btn-form"></select>
							<span class="sitestaffr-ws-button-job-count" id="sitestaffr-btn-form-count"></span>
							<?php
							// Success criterion 1: an owner attaching an existing form must know
							// which OTHER buttons use it without opening a disclosure. Rendered
							// only when the number is not zero — see updateButtonFormRow().
							?>
							<span class="sitestaffr-ws-button-job-shared" id="sitestaffr-btn-form-shared" hidden></span>
							<button type="button" class="button button-secondary" id="sitestaffr-btn-form-edit" hidden>
								<?php esc_html_e( 'Edit', 'sitestaffr' ); ?>
							</button>
							<?php
							// Creating a form was only reachable as the last entry of the picker
							// ("Build a new form…"), which is a verb hiding in a list of nouns.
							// It is an action, so it is a button.
							?>
							<button type="button" class="button button-secondary" id="sitestaffr-btn-form-new">
								<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
								<?php esc_html_e( 'New form', 'sitestaffr' ); ?>
							</button>
						</div>
					</div>

					<?php
					// ⚠️ There used to be a "Start the conversation with this form" checkbox here.
					// It did nothing (#369): it showed only while a form was attached, and an
					// attached form ALWAYS opens on its first question (see
					// SiteStaffr_Buttons::starts_in_collection(), Mario 2026-09-16). The stored
					// `start_in_collection` still exists for pre-Forms buttons and is round-tripped
					// from the record, never from a control.
					?>
					</div><!-- /#sitestaffr-btn-form-fields -->
				</div>

				<?php
				// Behavior, collapsed and below the styling. Instructions are a LIST of discrete
				// directives rather than one blob — the same shape the business profile's Custom
				// Instructions use, so a single directive can be switched off without deleting it
				// or hunting through a paragraph.
				?>
				<details class="sitestaffr-ws-advanced sitestaffr-ws-behavior">
					<summary>
						<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
						<?php esc_html_e( 'What this button tells the AI', 'sitestaffr' ); ?>
						<span class="sitestaffr-ws-advanced-hint sitestaffr-ws-ci-summary"></span>
					</summary>
					<div class="sitestaffr-ws-advanced-body">

						<?php
						// Inherited first, because the question "what is this button already
						// being told?" comes before "what else should it be told?". Opt-OUT:
						// everything from My AI Agent applies unless switched off here, so a
						// new business instruction reaches every button without being
						// re-approved on each one.
						?>
						<?php
						// Edited here, in a dialog, rather than by sending the owner to My AI Agent
						// and losing the button they were working on. Same editor either way — the
						// partial and its module are shared with that screen.
						// Read once for the whole screen: the two behavior switches further down
						// use the same option, and the dialog at the foot of the file reuses both
						// of these. Named as the partial expects them.
						$sitestaffr_agent_settings = get_option( 'sitestaffr_settings', array() );
						$ci_list                   = isset( $sitestaffr_agent_settings['custom_instructions_list'] ) && is_array( $sitestaffr_agent_settings['custom_instructions_list'] )
							? $sitestaffr_agent_settings['custom_instructions_list']
							: array();
						$ci_limit                  = SiteStaffr_Admin::current_custom_instructions_limit();
						// Nothing to edit yet, or the plan has no instruction allowance: the control
						// is dead rather than opening an empty dialog.
						$sitestaffr_ci_editable = ! empty( $ci_list ) && $ci_limit > 0;
						?>
						<div class="sitestaffr-ws-ci sitestaffr-ws-ci-inherited">
							<div class="sitestaffr-ws-ci-head">
								<h4>
									<?php esc_html_e( 'From your business', 'sitestaffr' ); ?>
									<span class="sitestaffr-ci-count-badge" id="sitestaffr-btn-inherited-count">0</span>
								</h4>
								<button type="button" class="button button-secondary" id="sitestaffr-btn-edit-business-ci"
									<?php disabled( ! $sitestaffr_ci_editable ); ?>>
									<?php esc_html_e( 'Edit these', 'sitestaffr' ); ?>
								</button>
							</div>
							<p class="description" id="sitestaffr-btn-no-business-ci"
								<?php echo $sitestaffr_ci_editable ? ' style="display:none;"' : ''; ?>>
								<em><?php esc_html_e( 'No global instructions yet — add them on My AI Agent and every button inherits them.', 'sitestaffr' ); ?></em>
							</p>
							<p class="description" id="sitestaffr-btn-inherited-hint"
								<?php echo $sitestaffr_ci_editable ? '' : ' style="display:none;"'; ?>>
								<?php esc_html_e( 'Your business-wide instructions. They apply to this button unless you switch one off here — that only affects this button.', 'sitestaffr' ); ?>
							</p>
							<div id="sitestaffr-btn-inherited-list"></div>
						</div>

						<div class="sitestaffr-ws-ci">
							<div class="sitestaffr-ws-ci-head">
								<h4>
									<?php esc_html_e( 'This button only', 'sitestaffr' ); ?>
									<span class="sitestaffr-ci-count-badge" id="sitestaffr-btn-ci-count">0</span>
								</h4>
								<button type="button" class="button button-secondary" id="sitestaffr-btn-ci-add">
									<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
									<?php esc_html_e( 'Add Instruction', 'sitestaffr' ); ?>
								</button>
							</div>
							<p class="description">
								<?php esc_html_e( 'One directive per entry, followed on every conversation opened from this button. Instruction text cannot switch off contact collection or the AI\'s factual rules — use the controls below for that.', 'sitestaffr' ); ?>
							</p>

							<div id="sitestaffr-btn-ci-form" class="sitestaffr-ci-form" style="display:none;">
								<textarea id="sitestaffr-btn-ci-text" class="sitestaffr-ci-textarea" rows="3"
									maxlength="<?php echo esc_attr( class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::MAX_INSTRUCTION : 500 ); ?>"
									placeholder="<?php esc_attr_e( 'e.g. This button is for franchise inquiries. Do not quote prices, and ask which city they are in.', 'sitestaffr' ); ?>"></textarea>
								<div class="sitestaffr-ci-form-footer">
									<span class="sitestaffr-ci-char-count">
										<span class="sitestaffr-ci-char-current">0</span> / <?php echo esc_html( class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::MAX_INSTRUCTION : 500 ); ?>
									</span>
									<div class="sitestaffr-ci-form-actions">
										<button type="button" class="button" id="sitestaffr-btn-ci-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
										<button type="button" class="button button-primary" id="sitestaffr-btn-ci-save" disabled><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
									</div>
								</div>
								<input type="hidden" id="sitestaffr-btn-ci-edit-id" value="" />
							</div>

							<div id="sitestaffr-btn-ci-list"></div>
						</div>

						<?php
						// The two site-wide switches, overridable per button. 'Use site setting'
						// is the default and stays live — change the site and an inheriting
						// button follows, rather than being pinned to whatever it was when the
						// button was made.
						$sitestaffr_site_collect   = ! isset( $sitestaffr_agent_settings['ai_collect_contact'] ) || $sitestaffr_agent_settings['ai_collect_contact'];
						$sitestaffr_site_pii       = ! empty( $sitestaffr_agent_settings['ai_disregard_personal_info'] );
						?>
						<div class="sitestaffr-ws-ci sitestaffr-ws-ci-switches">
							<h4><?php esc_html_e( 'Behavior for this button', 'sitestaffr' ); ?></h4>

							<div class="sitestaffr-ws-field">
								<label for="sitestaffr_button_collect"><?php esc_html_e( 'Collect contact details', 'sitestaffr' ); ?></label>
								<select id="sitestaffr_button_collect">
									<option value="inherit">
										<?php
										echo esc_html(
											$sitestaffr_site_collect
												? __( 'Use site setting (on)', 'sitestaffr' )
												: __( 'Use site setting (off)', 'sitestaffr' )
										);
										?>
									</option>
									<option value="on"><?php esc_html_e( 'On for this button', 'sitestaffr' ); ?></option>
									<option value="off"><?php esc_html_e( 'Off for this button', 'sitestaffr' ); ?></option>
								</select>
							</div>

							<div class="sitestaffr-ws-field">
								<label for="sitestaffr_button_pii"><?php esc_html_e( 'Ignore sensitive info', 'sitestaffr' ); ?></label>
								<select id="sitestaffr_button_pii">
									<option value="inherit">
										<?php
										echo esc_html(
											$sitestaffr_site_pii
												? __( 'Use site setting (on)', 'sitestaffr' )
												: __( 'Use site setting (off)', 'sitestaffr' )
										);
										?>
									</option>
									<option value="on"><?php esc_html_e( 'On for this button', 'sitestaffr' ); ?></option>
									<option value="off"><?php esc_html_e( 'Off for this button', 'sitestaffr' ); ?></option>
								</select>
							</div>

							<?php
							// Per button, because the site-wide greeting is localized once per PAGE
							// and so cannot differ between two buttons sitting on the same page.
							?>
							<div class="sitestaffr-ws-field sitestaffr-ws-field--stacked">
								<span class="sitestaffr-ws-label-row">
									<label for="sitestaffr_button_greeting"><?php esc_html_e( 'Opening message', 'sitestaffr' ); ?></label>
									<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'The first thing visitors read when this button opens. Leave it empty to start with the first question (if this button collects details) or your site greeting.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
								</span>
								<?php // Full width and growing with the text, so the whole message reads at once (#370). ?>
								<textarea id="sitestaffr_button_greeting" rows="2" maxlength="200"
									placeholder="<?php esc_attr_e( 'Leave empty to start with the first question or your site greeting', 'sitestaffr' ); ?>"></textarea>
							</div>
						</div>

					</div>
				</details>

				<details class="sitestaffr-ws-advanced">
					<summary>
						<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
						<?php esc_html_e( 'Advanced customization', 'sitestaffr' ); ?>
						<span class="sitestaffr-ws-advanced-hint"><?php esc_html_e( 'Every control — presets pre-fill these values', 'sitestaffr' ); ?></span>
					</summary>
					<div class="sitestaffr-ws-advanced-body">

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Label', 'sitestaffr' ); ?></h4>

				<!-- Text & Label -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Text & Label', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_font_weight"><?php esc_html_e( 'Weight', 'sitestaffr' ); ?></label>
							<select id="button_font_weight" name="sitestaffr_widget_settings[button_font_weight]">
								<option value="400" <?php selected( isset( $settings['button_font_weight'] ) ? $settings['button_font_weight'] : '600', '400' ); ?>><?php esc_html_e( 'Normal', 'sitestaffr' ); ?></option>
								<option value="600" <?php selected( isset( $settings['button_font_weight'] ) ? $settings['button_font_weight'] : '600', '600' ); ?>><?php esc_html_e( 'Semi-Bold', 'sitestaffr' ); ?></option>
								<option value="700" <?php selected( isset( $settings['button_font_weight'] ) ? $settings['button_font_weight'] : '600', '700' ); ?>><?php esc_html_e( 'Bold', 'sitestaffr' ); ?></option>
							</select>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_text_transform"><?php esc_html_e( 'Transform', 'sitestaffr' ); ?></label>
							<select id="button_text_transform" name="sitestaffr_widget_settings[button_text_transform]">
								<option value="none" <?php selected( isset( $settings['button_text_transform'] ) ? $settings['button_text_transform'] : 'none', 'none' ); ?>><?php esc_html_e( 'None', 'sitestaffr' ); ?></option>
								<option value="uppercase" <?php selected( isset( $settings['button_text_transform'] ) ? $settings['button_text_transform'] : 'none', 'uppercase' ); ?>><?php esc_html_e( 'UPPERCASE', 'sitestaffr' ); ?></option>
								<option value="capitalize" <?php selected( isset( $settings['button_text_transform'] ) ? $settings['button_text_transform'] : 'none', 'capitalize' ); ?>><?php esc_html_e( 'Capitalize', 'sitestaffr' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Style', 'sitestaffr' ); ?></h4>

				<!-- Colors -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Colors', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_text_color"><?php esc_html_e( 'Text', 'sitestaffr' ); ?></label>
							<input type="text" id="button_text_color" name="sitestaffr_widget_settings[button_text_color]" value="<?php echo esc_attr( isset( $settings['button_text_color'] ) ? $settings['button_text_color'] : '#ffffff' ); ?>" class="sitestaffr-color-field" data-default-color="#ffffff" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_background_color"><?php esc_html_e( 'Background', 'sitestaffr' ); ?></label>
							<input type="text" id="button_background_color" name="sitestaffr_widget_settings[button_background_color]" value="<?php echo esc_attr( isset( $settings['button_background_color'] ) ? $settings['button_background_color'] : '#1FB6CC' ); ?>" class="sitestaffr-color-field" data-default-color="#1FB6CC" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_hover_background"><?php esc_html_e( 'Hover', 'sitestaffr' ); ?></label>
							<input type="text" id="button_hover_background" name="sitestaffr_widget_settings[button_hover_background]" value="<?php echo esc_attr( isset( $settings['button_hover_background'] ) ? $settings['button_hover_background'] : '#17A2B8' ); ?>" class="sitestaffr-color-field" data-default-color="#17A2B8" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label>
								<input type="checkbox" id="button_fill" name="sitestaffr_widget_settings[button_fill]" value="1" <?php checked( isset( $settings['button_fill'] ) ? $settings['button_fill'] : true, true ); ?> />
								<?php esc_html_e( 'Fill', 'sitestaffr' ); ?>
							</label>
						</div>
					</div>
				</div>

				<!-- Glow (any style, #377) -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Glow', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label>
								<input type="checkbox" id="button_glow" name="sitestaffr_widget_settings[button_glow]" value="1" <?php checked( SiteStaffr_Widget_Settings_Provider::is_glow_enabled( $settings, 'button' ) ); ?> />
								<?php esc_html_e( 'Glow', 'sitestaffr' ); ?>
							</label>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_glow_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_glow_color" name="sitestaffr_widget_settings[button_glow_color]" value="<?php echo esc_attr( isset( $settings['button_glow_color'] ) ? $settings['button_glow_color'] : '#1FB6CC' ); ?>" class="sitestaffr-color-field" data-default-color="#1FB6CC" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_glow_strength"><?php esc_html_e( 'Outline glow', 'sitestaffr' ); ?></label>
							<input type="range" id="button_glow_strength" name="sitestaffr_widget_settings[button_glow_strength]" value="<?php echo esc_attr( isset( $settings['button_glow_strength'] ) ? intval( $settings['button_glow_strength'] ) : 60 ); ?>" min="0" max="100" step="5" class="sitestaffr-ws-range" />
							<output class="sitestaffr-ws-range-value" for="button_glow_strength"><?php echo esc_html( isset( $settings['button_glow_strength'] ) ? intval( $settings['button_glow_strength'] ) : 60 ); ?></output>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<?php $sitestaffr_icon_glow = SiteStaffr_Widget_Settings_Provider::get_icon_glow_strength( $settings, 'button' ); ?>
							<label for="button_icon_glow_strength"><?php esc_html_e( 'Icon glow', 'sitestaffr' ); ?></label>
							<?php
							// Unset = linked to the outline glow. Left unposted (data-name, not name)
							// until the owner moves it, or the first save of anything would pin it.
							$sitestaffr_icon_glow_named = isset( $settings['button_icon_glow_strength'] ) && '' !== $settings['button_icon_glow_strength'];
							?>
							<input type="range" id="button_icon_glow_strength" data-name="sitestaffr_widget_settings[button_icon_glow_strength]"<?php if ( $sitestaffr_icon_glow_named ) : ?> name="<?php echo esc_attr( 'sitestaffr_widget_settings[button_icon_glow_strength]' ); ?>"<?php endif; ?> value="<?php echo esc_attr( $sitestaffr_icon_glow ); ?>" min="0" max="100" step="5" class="sitestaffr-ws-range" />
							<output class="sitestaffr-ws-range-value" for="button_icon_glow_strength"><?php echo esc_html( $sitestaffr_icon_glow ); ?></output>
						</div>
					</div>
				</div>

				<!-- Icon -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Icon', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_icon"><?php esc_html_e( 'Type', 'sitestaffr' ); ?></label>
							<select id="button_icon" name="sitestaffr_widget_settings[button_icon]">
								<option value="typing" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'typing' ); ?>><?php esc_html_e( 'Typing bubble', 'sitestaffr' ); ?></option>
								<option value="bubble" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'bubble' ); ?>><?php esc_html_e( 'Speech bubble', 'sitestaffr' ); ?></option>
								<option value="chat" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'chat' ); ?>><?php esc_html_e( 'Chat', 'sitestaffr' ); ?></option>
								<option value="sparkle" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'sparkle' ); ?>><?php esc_html_e( 'AI sparkle', 'sitestaffr' ); ?></option>
								<option value="waveform" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'waveform' ); ?>><?php esc_html_e( 'Voice waveform', 'sitestaffr' ); ?></option>
								<option value="microphone" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'microphone' ); ?>><?php esc_html_e( 'Microphone', 'sitestaffr' ); ?></option>
								<option value="sitestaffr" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'sitestaffr' ); ?>><?php esc_html_e( 'SiteStaffr', 'sitestaffr' ); ?></option>
								<option value="none" <?php selected( isset( $settings['button_icon'] ) ? $settings['button_icon'] : 'typing', 'none' ); ?>><?php esc_html_e( 'None', 'sitestaffr' ); ?></option>
								<?php // Kept renderable but not offered — see $valid_fixed_icons in
								// sanitize_widget_settings(). Shown only to the site already using it, so
								// nobody's saved choice silently changes underneath them. ?>
								<?php if ( isset( $settings['button_icon'] ) && 'headset' === $settings['button_icon'] ) : ?>
								<option value="headset" selected><?php esc_html_e( 'Headset (retired)', 'sitestaffr' ); ?></option>
								<?php endif; ?>
								<?php if ( isset( $settings['button_icon'] ) && 'phone' === $settings['button_icon'] ) : ?>
								<option value="phone" selected><?php esc_html_e( 'Phone (retired)', 'sitestaffr' ); ?></option>
								<?php endif; ?>
							</select>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_icon_position"><?php esc_html_e( 'Position', 'sitestaffr' ); ?></label>
							<select id="button_icon_position" name="sitestaffr_widget_settings[button_icon_position]">
								<option value="left" <?php selected( isset( $settings['button_icon_position'] ) ? $settings['button_icon_position'] : 'left', 'left' ); ?>><?php esc_html_e( 'Left', 'sitestaffr' ); ?></option>
								<option value="right" <?php selected( isset( $settings['button_icon_position'] ) ? $settings['button_icon_position'] : 'left', 'right' ); ?>><?php esc_html_e( 'Right', 'sitestaffr' ); ?></option>
							</select>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_icon_size"><?php esc_html_e( 'Size', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
							<input type="number" id="button_icon_size" name="sitestaffr_widget_settings[button_icon_size]" value="<?php echo esc_attr( isset( $settings['button_icon_size'] ) ? intval( $settings['button_icon_size'] ) : '18' ); ?>" min="1" max="100" />
							<span class="sitestaffr-ws-px-suffix">px</span>
						</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_icon_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_icon_color" name="sitestaffr_widget_settings[button_icon_color]" value="<?php echo esc_attr( isset( $settings['button_icon_color'] ) ? $settings['button_icon_color'] : '#ffffff' ); ?>" class="sitestaffr-color-field" data-default-color="#ffffff" />
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_hover_icon_color"><?php esc_html_e( 'Hover Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_hover_icon_color" name="sitestaffr_widget_settings[button_hover_icon_color]" value="<?php echo esc_attr( isset( $settings['button_hover_icon_color'] ) ? $settings['button_hover_icon_color'] : '' ); ?>" class="sitestaffr-color-field" data-default-color="" />
						</div>
					</div>
				</div>

				<!-- Gradient -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Gradient', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label>
								<input type="checkbox" id="button_gradient" name="sitestaffr_widget_settings[button_gradient]" value="1" <?php checked( isset( $settings['button_gradient'] ) ? $settings['button_gradient'] : true, true ); ?> />
								<?php esc_html_e( 'Enable', 'sitestaffr' ); ?>
							</label>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_gradient_end"><?php esc_html_e( 'End Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_gradient_end" name="sitestaffr_widget_settings[button_gradient_end]" value="<?php echo esc_attr( isset( $settings['button_gradient_end'] ) ? $settings['button_gradient_end'] : '#10b981' ); ?>" class="sitestaffr-color-field" data-default-color="#10b981" />
						</div>
					</div>
				</div>

				<!-- Border -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Border', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_border_style"><?php esc_html_e( 'Style', 'sitestaffr' ); ?></label>
							<select id="button_border_style" name="sitestaffr_widget_settings[button_border_style]">
								<option value="none" <?php selected( $button_border_style, 'none' ); ?>><?php esc_html_e( 'None', 'sitestaffr' ); ?></option>
								<option value="solid" <?php selected( $button_border_style, 'solid' ); ?>><?php esc_html_e( 'Solid', 'sitestaffr' ); ?></option>
								<option value="dashed" <?php selected( $button_border_style, 'dashed' ); ?>><?php esc_html_e( 'Dashed', 'sitestaffr' ); ?></option>
								<option value="dotted" <?php selected( $button_border_style, 'dotted' ); ?>><?php esc_html_e( 'Dotted', 'sitestaffr' ); ?></option>
								<option value="double" <?php selected( $button_border_style, 'double' ); ?>><?php esc_html_e( 'Double', 'sitestaffr' ); ?></option>
							</select>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact sitestaffr-ws-border-dependent" data-border-section="button">
							<label for="button_border_width"><?php esc_html_e( 'Width', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_border_width" name="sitestaffr_widget_settings[button_border_width]" value="<?php echo esc_attr( isset( $settings['button_border_width'] ) ? intval( $settings['button_border_width'] ) : '0' ); ?>" min="0" max="10" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact sitestaffr-ws-border-dependent" data-border-section="button">
							<label for="button_border_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_border_color" name="sitestaffr_widget_settings[button_border_color]" value="<?php echo esc_attr( isset( $settings['button_border_color'] ) ? $settings['button_border_color'] : '#1FB6CC' ); ?>" class="sitestaffr-color-field" data-default-color="#1FB6CC" />
						</div>
					</div>
				</div>

				<!-- Shadow -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Shadow', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label>
								<input type="checkbox" id="button_box_shadow" name="sitestaffr_widget_settings[button_box_shadow]" value="1" <?php checked( isset( $settings['button_box_shadow'] ) ? $settings['button_box_shadow'] : true, true ); ?> />
								<?php esc_html_e( 'Enable', 'sitestaffr' ); ?>
							</label>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_shadow_color"><?php esc_html_e( 'Color', 'sitestaffr' ); ?></label>
							<input type="text" id="button_shadow_color" name="sitestaffr_widget_settings[button_shadow_color]" value="<?php echo esc_attr( isset( $settings['button_shadow_color'] ) ? $settings['button_shadow_color'] : 'rgba(0,0,0,0.2)' ); ?>" class="sitestaffr-color-field" data-default-color="rgba(0,0,0,0.2)" />
						</div>
					</div>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_shadow_blur"><?php esc_html_e( 'Blur', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_shadow_blur" name="sitestaffr_widget_settings[button_shadow_blur]" value="<?php echo esc_attr( isset( $settings['button_shadow_blur'] ) ? intval( $settings['button_shadow_blur'] ) : '10' ); ?>" min="0" max="100" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_shadow_offset"><?php esc_html_e( 'Offset', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_shadow_offset" name="sitestaffr_widget_settings[button_shadow_offset]" value="<?php echo esc_attr( isset( $settings['button_shadow_offset'] ) ? intval( $settings['button_shadow_offset'] ) : '4' ); ?>" min="0" max="50" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
					</div>
				</div>

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Shape', 'sitestaffr' ); ?></h4>

				<!-- Border Radius -->
				<div class="sitestaffr-ws-group">
					<div class="sitestaffr-ws-radius-heading">
						<span class="sitestaffr-ws-radius-heading-label"><?php esc_html_e( 'Border Radius', 'sitestaffr' ); ?></span>
						<label class="sitestaffr-ws-radius-lock-toggle<?php echo $button_radius_locked ? ' is-locked' : ''; ?>" data-radius-lock-toggle="button" title="<?php esc_attr_e( 'Toggle corner lock', 'sitestaffr' ); ?>">
							<input type="checkbox" id="button_border_radius_locked" name="sitestaffr_widget_settings[button_border_radius_locked]" value="1" <?php checked( $button_radius_locked ); ?> />
							<span class="dashicons <?php echo esc_attr( $button_radius_locked ? 'dashicons-lock' : 'dashicons-unlock' ); ?>" data-radius-lock-icon="button" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php esc_html_e( 'Lock all border radius corners', 'sitestaffr' ); ?></span>
						</label>
					</div>
					<div class="sitestaffr-ws-field-row sitestaffr-ws-radius-group" data-radius-group="button">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_border_radius_top"><?php esc_html_e( 'Top', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_border_radius_top" class="sitestaffr-ws-radius-input" data-radius-role="primary" name="sitestaffr_widget_settings[button_border_radius_top]" value="<?php echo esc_attr( $button_radius_top ); ?>" min="0" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_border_radius_right"><?php esc_html_e( 'Right', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_border_radius_right" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[button_border_radius_right]" value="<?php echo esc_attr( $button_radius_right ); ?>" min="0" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_border_radius_bottom"><?php esc_html_e( 'Bottom', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_border_radius_bottom" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[button_border_radius_bottom]" value="<?php echo esc_attr( $button_radius_bottom ); ?>" min="0" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_border_radius_left"><?php esc_html_e( 'Left', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_border_radius_left" class="sitestaffr-ws-radius-input" data-radius-role="linked" name="sitestaffr_widget_settings[button_border_radius_left]" value="<?php echo esc_attr( $button_radius_left ); ?>" min="0" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
					</div>
				</div>

				<!-- Padding -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Padding', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field-row">
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_padding_x"><?php esc_html_e( 'Horizontal', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_padding_x" name="sitestaffr_widget_settings[button_padding_x]" value="<?php echo esc_attr( isset( $settings['button_padding_x'] ) ? intval( $settings['button_padding_x'] ) : '24' ); ?>" min="0" max="200" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
							<label for="button_padding_y"><?php esc_html_e( 'Vertical', 'sitestaffr' ); ?></label>
							<div class="sitestaffr-ws-input-px">
								<input type="number" id="button_padding_y" name="sitestaffr_widget_settings[button_padding_y]" value="<?php echo esc_attr( isset( $settings['button_padding_y'] ) ? intval( $settings['button_padding_y'] ) : '12' ); ?>" min="0" max="100" />
								<span class="sitestaffr-ws-px-suffix">px</span>
							</div>
						</div>
					</div>
				</div>

				<!-- Display -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Display', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field">
						<label>
							<input type="checkbox" id="button_full_width" name="sitestaffr_widget_settings[button_full_width]" value="1" <?php checked( isset( $settings['button_full_width'] ) ? $settings['button_full_width'] : false, true ); ?> />
							<?php esc_html_e( 'Full Width', 'sitestaffr' ); ?>
						</label>
					</div>
				</div>

				<h4 class="sitestaffr-ws-intent-title"><?php esc_html_e( 'Behavior', 'sitestaffr' ); ?></h4>

				<!-- Mode -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Mode', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field">
						<label for="button_mode"><?php esc_html_e( 'Button Mode', 'sitestaffr' ); ?></label>
						<select id="button_mode" name="sitestaffr_widget_settings[button_mode]">
							<option value="both" <?php selected( $button_mode, 'both' ); ?>><?php esc_html_e( 'Text & Voice (visitor chooses)', 'sitestaffr' ); ?></option>
							<option value="voice" <?php selected( $button_mode, 'voice' ); ?>><?php esc_html_e( 'Voice Only', 'sitestaffr' ); ?></option>
							<option value="text" <?php selected( $button_mode, 'text' ); ?>><?php esc_html_e( 'Text Chat Only', 'sitestaffr' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Choose which conversation modes visitors can use. Override per instance with the shortcode mode attribute.', 'sitestaffr' ); ?></p>
					</div>
				</div>

				<!-- Hover Animation -->
				<div class="sitestaffr-ws-group">
					<h4><?php esc_html_e( 'Hover Animation', 'sitestaffr' ); ?></h4>
					<div class="sitestaffr-ws-field">
						<label for="button_hover_animation"><?php esc_html_e( 'Animation', 'sitestaffr' ); ?></label>
						<select id="button_hover_animation" name="sitestaffr_widget_settings[button_hover_animation]">
							<option value="none" <?php selected( isset( $settings['button_hover_animation'] ) ? $settings['button_hover_animation'] : 'none', 'none' ); ?>><?php esc_html_e( 'None', 'sitestaffr' ); ?></option>
							<option value="scale" <?php selected( isset( $settings['button_hover_animation'] ) ? $settings['button_hover_animation'] : 'none', 'scale' ); ?>><?php esc_html_e( 'Scale', 'sitestaffr' ); ?></option>
							<option value="glow" <?php selected( isset( $settings['button_hover_animation'] ) ? $settings['button_hover_animation'] : 'none', 'glow' ); ?>><?php esc_html_e( 'Glow', 'sitestaffr' ); ?></option>
							<option value="pulse" <?php selected( isset( $settings['button_hover_animation'] ) ? $settings['button_hover_animation'] : 'none', 'pulse' ); ?>><?php esc_html_e( 'Pulse', 'sitestaffr' ); ?></option>
						</select>
					</div>
				</div>

					</div><!-- /.sitestaffr-ws-advanced-body -->
				</details>

			</div>
		</div>
		<div class="sitestaffr-ws-section-footer">
			<?php // Autosaves — no Save button. ?>
			<span class="sitestaffr-ws-save-status"></span>
		</div>
	</div>

	</div><!-- /ws-tab-button -->

	<div id="ws-tab-form" role="tabpanel" class="sitestaffr-agent-tabpanel" aria-labelledby="ws-tab-btn-form" hidden>

	<!-- ================================================================
	     Forms — a form is its own object. Any number of buttons point at
	     one, which is why it is a peer of the Button tab and not a panel
	     inside a button.
	     ================================================================ -->
	<div class="sitestaffr-ws-section" data-section="form">
		<div class="sitestaffr-ws-section-header">
			<div class="sitestaffr-ws-section-title">
				<h3><?php esc_html_e( 'Forms', 'sitestaffr' ); ?></h3>
				<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'A form is a set of questions your agent asks. Pick the questions and it handles how to ask them, on both chat and voice. Point any button at a form to use it.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
			</div>
			<button type="button" class="button button-secondary" id="sitestaffr-form-add">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<?php esc_html_e( 'Create a form', 'sitestaffr' ); ?>
			</button>
		</div>

		<div id="sitestaffr-form-list" class="sitestaffr-ws-button-list"></div>

		<?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/form-editor.php'; ?>

		<div class="sitestaffr-ws-section-footer">
			<?php // Autosaves — no Save button. ?>
			<span class="sitestaffr-ws-save-status"></span>
		</div>
	</div>

	</div><!-- /ws-tab-form -->

	<div id="ws-tab-analytics" role="tabpanel" class="sitestaffr-agent-tabpanel" aria-labelledby="ws-tab-btn-analytics" hidden>

	<!-- Analytics Integration (Google Tag Manager) -->
	<div class="sitestaffr-ws-section sitestaffr-ws-gtm-section" data-section="analytics">
		<div class="sitestaffr-ws-section-header">
			<div class="sitestaffr-ws-section-title">
				<h3><?php esc_html_e( 'Analytics Integration', 'sitestaffr' ); ?></h3>
				<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'SiteStaffr automatically pushes two conversion events to the Google Tag Manager dataLayer as visitors use your widget — nothing to configure on our end. Use Google Tag Manager to forward them to Google Analytics 4, Google Ads, Meta, or any other platform.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
			</div>
			<span class="sitestaffr-ws-gtm-badge"><?php esc_html_e( 'Google Tag Manager', 'sitestaffr' ); ?></span>
		</div>
		<div class="sitestaffr-ws-section-body">

			<table class="sitestaffr-ws-gtm-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Event', 'sitestaffr' ); ?></th>
						<th><?php esc_html_e( 'Fires when', 'sitestaffr' ); ?></th>
						<th><?php esc_html_e( 'Data included', 'sitestaffr' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td>
							<code class="sitestaffr-ws-gtm-event-name">sitestaffr_widget_open</code>
							<span class="sitestaffr-ws-gtm-tag"><?php esc_html_e( 'Engagement', 'sitestaffr' ); ?></span>
						</td>
						<td><?php esc_html_e( 'A visitor clicks the chat widget button to start.', 'sitestaffr' ); ?></td>
						<td class="sitestaffr-ws-gtm-data"><code>sitestaffr_mode</code><code>sitestaffr_widget_type</code><code>sitestaffr_page_title</code></td>
					</tr>
					<tr>
						<td>
							<code class="sitestaffr-ws-gtm-event-name">sitestaffr_qualified_lead</code>
							<span class="sitestaffr-ws-gtm-tag sitestaffr-ws-gtm-tag--conversion"><?php esc_html_e( 'Conversion', 'sitestaffr' ); ?></span>
						</td>
						<td><?php esc_html_e( 'A visitor shares their name plus a phone number or email. Fires once per conversation.', 'sitestaffr' ); ?></td>
						<td class="sitestaffr-ws-gtm-data"><code>sitestaffr_mode</code><code>sitestaffr_service_interest</code></td>
					</tr>
				</tbody>
			</table>

			<details class="sitestaffr-ws-gtm-setup">
				<summary class="sitestaffr-ws-gtm-setup-summary">
					<span class="sitestaffr-ws-gtm-setup-summary-text"><?php esc_html_e( 'Connect to Google Analytics 4 with Google Tag Manager', 'sitestaffr' ); ?></span>
					<span class="sitestaffr-ws-gtm-setup-summary-hint"><?php esc_html_e( 'Step-by-step guide', 'sitestaffr' ); ?></span>
					<span class="dashicons dashicons-arrow-down-alt2 sitestaffr-ws-gtm-chevron" aria-hidden="true"></span>
				</summary>
				<div class="sitestaffr-ws-gtm-setup-content">

				<p class="sitestaffr-ws-gtm-prereq-label"><?php esc_html_e( 'Before you start', 'sitestaffr' ); ?></p>
				<ul class="sitestaffr-ws-gtm-prereq">
					<li><?php
						printf(
							/* translators: %s: GA4 Measurement ID prefix, wrapped in a code tag. */
							esc_html__( 'A Google Analytics 4 property — you will need its Measurement ID (it starts with %s).', 'sitestaffr' ),
							'<code>G-</code>'
						);
					?></li>
					<li><?php
						printf(
							/* translators: %1$s: the <head> tag, %2$s: the <body> tag, both wrapped in code tags. */
							esc_html__( 'Google Tag Manager installed on your site — both snippets, one in %1$s and one immediately after the opening %2$s tag.', 'sitestaffr' ),
							'<code>&lt;head&gt;</code>',
							'<code>&lt;body&gt;</code>'
						);
					?></li>
				</ul>

				<ol class="sitestaffr-ws-gtm-steps">
					<li class="sitestaffr-ws-gtm-step">
						<h5 class="sitestaffr-ws-gtm-step-title"><?php esc_html_e( 'Create Data Layer Variables', 'sitestaffr' ); ?></h5>
						<p><?php
							printf(
								/* translators: %1$s: GTM menu path, %2$s: variable type name, both wrapped in styled markup. */
								esc_html__( 'In GTM, open %1$s and add these four, each of type %2$s (Version 2):', 'sitestaffr' ),
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'Variables → User-Defined → New', 'sitestaffr' ) . '</span>',
								'<strong>' . esc_html__( 'Data Layer Variable', 'sitestaffr' ) . '</strong>'
							);
						?></p>
						<table class="sitestaffr-ws-gtm-subtable">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Variable name (suggested)', 'sitestaffr' ); ?></th>
									<th><?php esc_html_e( 'Data Layer Variable Name', 'sitestaffr' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<tr><td>DLV - sitestaffr_mode</td><td><code>sitestaffr_mode</code></td></tr>
								<tr><td>DLV - sitestaffr_widget_type</td><td><code>sitestaffr_widget_type</code></td></tr>
								<tr><td>DLV - sitestaffr_page_title</td><td><code>sitestaffr_page_title</code></td></tr>
								<tr><td>DLV - sitestaffr_service_interest</td><td><code>sitestaffr_service_interest</code></td></tr>
							</tbody>
						</table>
					</li>
					<li class="sitestaffr-ws-gtm-step">
						<h5 class="sitestaffr-ws-gtm-step-title"><?php esc_html_e( 'Create Triggers', 'sitestaffr' ); ?></h5>
						<p><?php
							printf(
								/* translators: %1$s: GTM menu path, %2$s: trigger type name, both wrapped in styled markup. */
								esc_html__( 'Open %1$s and create two %2$s triggers (choose “Some Custom Events”, then set Event equals the value below):', 'sitestaffr' ),
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'Triggers → New', 'sitestaffr' ) . '</span>',
								'<strong>' . esc_html__( 'Custom Event', 'sitestaffr' ) . '</strong>'
							);
						?></p>
						<table class="sitestaffr-ws-gtm-subtable">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Trigger name (suggested)', 'sitestaffr' ); ?></th>
									<th><?php esc_html_e( 'Event name', 'sitestaffr' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<tr><td>SiteStaffr - Widget Opened</td><td><code>sitestaffr_widget_open</code></td></tr>
								<tr><td>SiteStaffr - Qualified Lead</td><td><code>sitestaffr_qualified_lead</code></td></tr>
							</tbody>
						</table>
					</li>
					<li class="sitestaffr-ws-gtm-step">
						<h5 class="sitestaffr-ws-gtm-step-title"><?php esc_html_e( 'Create Tags', 'sitestaffr' ); ?></h5>
						<p><?php
							printf(
								/* translators: %s: GTM menu path, wrapped in styled markup. */
								esc_html__( 'Open %s and create three tags:', 'sitestaffr' ),
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'Tags → New', 'sitestaffr' ) . '</span>'
							);
						?></p>
						<div class="sitestaffr-ws-gtm-tagcard">
							<span class="sitestaffr-ws-gtm-tagcard-title"><?php esc_html_e( 'Tag 1 — GA4 Configuration', 'sitestaffr' ); ?></span>
							<ul>
								<li><strong><?php esc_html_e( 'Type', 'sitestaffr' ); ?>:</strong> <?php esc_html_e( 'Google Tag', 'sitestaffr' ); ?></li>
								<li><strong><?php esc_html_e( 'Tag ID', 'sitestaffr' ); ?>:</strong> <code>G-XXXXXXX</code></li>
								<li><strong><?php esc_html_e( 'Trigger', 'sitestaffr' ); ?>:</strong> <?php esc_html_e( 'All Pages', 'sitestaffr' ); ?></li>
							</ul>
						</div>
						<div class="sitestaffr-ws-gtm-tagcard">
							<span class="sitestaffr-ws-gtm-tagcard-title"><?php esc_html_e( 'Tag 2 — Widget Opened', 'sitestaffr' ); ?></span>
							<ul>
								<li><strong><?php esc_html_e( 'Type', 'sitestaffr' ); ?>:</strong> <?php esc_html_e( 'Google Analytics: GA4 Event', 'sitestaffr' ); ?></li>
								<li><strong><?php esc_html_e( 'Measurement ID', 'sitestaffr' ); ?>:</strong> <code>G-XXXXXXX</code></li>
								<li><strong><?php esc_html_e( 'Event name', 'sitestaffr' ); ?>:</strong> <code>sitestaffr_widget_open</code></li>
								<li><strong><?php esc_html_e( 'Event parameters', 'sitestaffr' ); ?>:</strong>
									<span class="sitestaffr-ws-gtm-params"><code>mode</code> = <code>{{DLV - sitestaffr_mode}}</code>, <code>widget_type</code> = <code>{{DLV - sitestaffr_widget_type}}</code>, <code>page_title</code> = <code>{{DLV - sitestaffr_page_title}}</code></span>
								</li>
								<li><strong><?php esc_html_e( 'Trigger', 'sitestaffr' ); ?>:</strong> SiteStaffr - Widget Opened</li>
							</ul>
						</div>
						<div class="sitestaffr-ws-gtm-tagcard">
							<span class="sitestaffr-ws-gtm-tagcard-title"><?php esc_html_e( 'Tag 3 — Qualified Lead (the conversion)', 'sitestaffr' ); ?></span>
							<ul>
								<li><strong><?php esc_html_e( 'Type', 'sitestaffr' ); ?>:</strong> <?php esc_html_e( 'Google Analytics: GA4 Event', 'sitestaffr' ); ?></li>
								<li><strong><?php esc_html_e( 'Measurement ID', 'sitestaffr' ); ?>:</strong> <code>G-XXXXXXX</code></li>
								<li><strong><?php esc_html_e( 'Event name', 'sitestaffr' ); ?>:</strong> <code>sitestaffr_qualified_lead</code></li>
								<li><strong><?php esc_html_e( 'Event parameters', 'sitestaffr' ); ?>:</strong>
									<span class="sitestaffr-ws-gtm-params"><code>mode</code> = <code>{{DLV - sitestaffr_mode}}</code>, <code>service_interest</code> = <code>{{DLV - sitestaffr_service_interest}}</code></span>
								</li>
								<li><strong><?php esc_html_e( 'Trigger', 'sitestaffr' ); ?>:</strong> SiteStaffr - Qualified Lead</li>
							</ul>
						</div>
					</li>
					<li class="sitestaffr-ws-gtm-step">
						<h5 class="sitestaffr-ws-gtm-step-title"><?php esc_html_e( 'Publish & verify', 'sitestaffr' ); ?></h5>
						<p><?php
							printf(
								/* translators: %1$s: GTM Submit button label, %2$s: GA4 realtime report path, both wrapped in styled markup. */
								esc_html__( 'Click %1$s to publish, then open your site, interact with the widget, and check %2$s to confirm the events appear.', 'sitestaffr' ),
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'Submit', 'sitestaffr' ) . '</span>',
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'GA4 → Reports → Realtime', 'sitestaffr' ) . '</span>'
							);
						?></p>
					</li>
					<li class="sitestaffr-ws-gtm-step">
						<h5 class="sitestaffr-ws-gtm-step-title"><?php esc_html_e( 'Mark the conversion in GA4', 'sitestaffr' ); ?></h5>
						<p><?php
							printf(
								/* translators: %1$s: GA4 menu path, %2$s: event name code, %3$s: Key Event label, all wrapped in markup. */
								esc_html__( 'In GA4, open %1$s. Once %2$s appears (it can take up to 24 hours), toggle it as a %3$s to count it as a conversion.', 'sitestaffr' ),
								'<span class="sitestaffr-ws-gtm-path">' . esc_html__( 'Admin → Events', 'sitestaffr' ) . '</span>',
								'<code>sitestaffr_qualified_lead</code>',
								'<strong>' . esc_html__( 'Key Event', 'sitestaffr' ) . '</strong>'
							);
						?></p>
					</li>
				</ol>

				<p class="sitestaffr-ws-gtm-note">
					<span class="dashicons dashicons-info-outline"></span>
					<?php esc_html_e( 'The data fields above are passed as event parameters, so you can segment conversions in GA4 by mode (voice or text) and service interest.', 'sitestaffr' ); ?>
				</p>
				</div><!-- /.sitestaffr-ws-gtm-setup-content -->
			</details>
		</div>
	</div>

	</div><!-- /ws-tab-analytics -->
</div>

<?php
// The form editor, in a dialog. It is BOTH the create surface (named, not a browser prompt) and
// the way a button edits its form without the owner leaving the button they were configuring.
//
// ⚠️ The editor is NOT rendered in here. It is a single node that lives on the Form tab and is
// moved in on open and back out on close — two copies would put a duplicate id on every control
// it contains.
?>
<div class="sitestaffr-modal-overlay" id="sitestaffr-form-modal" style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--ci" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-form-modal-title">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-form-modal-title"></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<div id="sitestaffr-form-new" hidden>
				<div class="sitestaffr-ws-field">
					<label for="sitestaffr-form-new-name"><?php esc_html_e( 'What is this form for?', 'sitestaffr' ); ?></label>
					<input type="text" id="sitestaffr-form-new-name" maxlength="80"
						placeholder="<?php esc_attr_e( 'Book a consultation', 'sitestaffr' ); ?>" />
					<p class="description">
						<?php esc_html_e( 'The agent is told this is the job. You do not need to describe it anywhere else.', 'sitestaffr' ); ?>
					</p>
				</div>
			</div>
			<p class="description" id="sitestaffr-form-modal-shared" hidden>
				<?php esc_html_e( 'This form is shared. Changing it changes every button that points at it.', 'sitestaffr' ); ?>
			</p>
			<div id="sitestaffr-form-modal-host"></div>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button button-primary" id="sitestaffr-form-create-save" hidden disabled><?php esc_html_e( 'Create', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary" id="sitestaffr-form-modal-done" hidden data-sitestaffr-dismiss><?php esc_html_e( 'Done', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>

<?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/form-look-dialog.php'; ?>

<?php
// The business-wide instruction editor, in a dialog. Opened from a button's "From your
// business" list so the owner never leaves the button they are configuring. Its contents are
// the same partial the My AI Agent screen renders inline.
if ( isset( $ci_limit ) && $ci_limit > 0 ) :
?>
<div class="sitestaffr-modal-overlay" id="sitestaffr-business-ci-modal" style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--ci" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-business-ci-title">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-business-ci-title">
				<?php esc_html_e( 'Business instructions', 'sitestaffr' ); ?>
				<span class="sitestaffr-ci-count-badge"><?php echo count( $ci_list ); ?> / <?php echo (int) $ci_limit; ?></span>
			</h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<p class="description">
				<?php esc_html_e( 'These apply to every conversation on the site, including every button — a button can switch one off for itself, but not for everyone.', 'sitestaffr' ); ?>
			</p>
			<?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/custom-instructions-editor.php'; ?>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button button-secondary sitestaffr-ci-add-btn"
				<?php disabled( count( $ci_list ) >= $ci_limit ); ?>>
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<?php esc_html_e( 'Add Instruction', 'sitestaffr' ); ?>
			</button>
			<button type="button" class="button button-primary" data-sitestaffr-dismiss><?php esc_html_e( 'Done', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>
<?php endif; ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
