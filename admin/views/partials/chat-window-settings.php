<?php
/**
 * Widget Settings → Chat Window tab (#236).
 *
 * The look of what a visitor opens: the Voice/Text chooser, the chat panel, the contact form and
 * the form modal. One set for the whole site — the chooser and panel are the same element whether
 * the floating launcher or an in-page button opened them — so these keys carry no section prefix
 * and the tab autosaves as its own `chat` section.
 *
 * Presets follow the launcher presets' contract: a click writes every control, and from then
 * on the controls are the truth. The owner's own colors (#314) are not in any preset: a preset
 * switches each color back to the brand and leaves the picked color in its picker. `chat_preset` is UI state only (which card is highlighted).
 *
 * Expects `$settings` (the sitestaffr_widget_settings option) from the including view.
 *
 * @package SiteStaffr
 * @since   1.56.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'SiteStaffr_Widget_Settings_Provider' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-settings-provider.php';
}
if ( ! class_exists( 'SiteStaffr_Panel_Look' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php';
}

$sitestaffr_chat        = SiteStaffr_Widget_Settings_Provider::chat_style( $settings );
// The preset the owner started from and what they changed since (#332).
$sitestaffr_chat_state  = SiteStaffr_Widget_Settings_Provider::chat_preset_state( $settings );
$sitestaffr_chat_preset = $sitestaffr_chat_state['preset'];
$sitestaffr_chat_title  = SiteStaffr_Widget_Settings_Provider::chat_title();
$sitestaffr_chat_brand  = SiteStaffr_Widget_Settings_Provider::chat_brand();

$sitestaffr_chat_presets = array(
	// Each line says what the preset looks like, never who it suits (Mario, 2026-10-10, #367).
	'refined'   => array( __( 'Refined', 'sitestaffr' ), __( 'Light header, square corners, your site\'s font.', 'sitestaffr' ) ),
	'signature' => array( __( 'Signature', 'sitestaffr' ), __( 'Brand-colored header.', 'sitestaffr' ) ),
	'wash'      => array( __( 'Brand wash', 'sitestaffr' ), __( 'Your brand color throughout.', 'sitestaffr' ) ),
	'airy'      => array( __( 'Airy', 'sitestaffr' ), __( 'White, with extra-round corners.', 'sitestaffr' ) ),
	'bold'      => array( __( 'Bold', 'sitestaffr' ), __( 'Large brand header.', 'sitestaffr' ) ),
);

$sitestaffr_chat_selects = array(
	// In pairs: each shape beside its color, so the grid reads as one row per part.
	'chat_header'     => array(
		__( 'Header', 'sitestaffr' ),
		array(
			// Shapes only: the color is its own control beside it (#332).
			'brand' => __( 'Colored band', 'sitestaffr' ),
			'light' => __( 'Light', 'sitestaffr' ),
			'hero'  => __( 'Large colored header', 'sitestaffr' ),
		),
	),
	'chat_header_color' => array(
		__( 'Header color', 'sitestaffr' ),
		array(
			'brand'  => __( 'Brand color', 'sitestaffr' ),
			'custom' => __( 'Custom color', 'sitestaffr' ),
		),
	),
	'chat_visitor'    => array(
		__( 'Visitor messages', 'sitestaffr' ),
		array(
			'filled'   => __( 'Filled', 'sitestaffr' ),
			'outlined' => __( 'Outlined', 'sitestaffr' ),
		),
	),
	'chat_visitor_color' => array(
		__( 'Visitor message color', 'sitestaffr' ),
		array(
			'brand'  => __( 'Brand color', 'sitestaffr' ),
			'custom' => __( 'Custom color', 'sitestaffr' ),
		),
	),
	'chat_assistant'  => array(
		__( 'AI messages', 'sitestaffr' ),
		array(
			'card'  => __( 'Card', 'sitestaffr' ),
			'soft'  => __( 'Soft, no edge', 'sitestaffr' ),
			'plain' => __( 'Plain, with a line', 'sitestaffr' ),
		),
	),
	'chat_assistant_color' => array(
		__( 'AI message color', 'sitestaffr' ),
		array(
			'neutral' => __( 'Neutral', 'sitestaffr' ),
			'brand'   => __( 'Tint of the brand', 'sitestaffr' ),
			'custom'  => __( 'Custom color', 'sitestaffr' ),
		),
	),
	'chat_background' => array(
		__( 'Background', 'sitestaffr' ),
		array(
			'gray'  => __( 'Soft gray', 'sitestaffr' ),
			'white' => __( 'White', 'sitestaffr' ),
			'tint'  => __( 'Warm tint of the brand', 'sitestaffr' ),
			'wash'  => __( 'Brand wash', 'sitestaffr' ),
			'deep'  => __( 'Deep brand (dark)', 'sitestaffr' ),
			'custom' => __( 'Custom color', 'sitestaffr' ),
		),
	),
	'chat_avatar'     => array(
		__( 'Beside the name', 'sitestaffr' ),
		array(
			'on'   => __( 'Business initial', 'sitestaffr' ),
			'logo' => __( 'Icon (Settings → Brand)', 'sitestaffr' ),
			'off'  => __( 'Nothing', 'sitestaffr' ),
		),
	),
	'chat_font'       => array(
		__( 'Font', 'sitestaffr' ),
		array(
			'standard' => __( 'Standard', 'sitestaffr' ),
			'site'     => __( 'Match my website', 'sitestaffr' ),
		),
	),
	'chat_labels'     => array(
		__( 'Labels', 'sitestaffr' ),
		array(
			'regular' => __( 'Regular', 'sitestaffr' ),
			'caps'    => __( 'Spaced capitals', 'sitestaffr' ),
		),
	),
);

// Which "Custom color" choice each picker belongs to, so it shows only while chosen.
$sitestaffr_chat_customs = wp_list_pluck( SiteStaffr_Widget_Settings_Provider::CHAT_CUSTOM_COLORS, 0 );

$sitestaffr_chat_attrs = SiteStaffr_Widget_Settings_Provider::chat_style_attr_map( (array) $settings );
// The preview is not body-appended, so it is handed the brand the way SiteStaffrChatStyle.apply()
// hands it to the live chat: as the --widget-* variables the stylesheet reads.
$sitestaffr_chat_vars  = '--widget-bg-color: ' . $sitestaffr_chat_brand . '; --widget-bg-rgb: ' . SiteStaffr_Widget_Settings_Provider::hex_to_rgb_triplet( $sitestaffr_chat_brand ) . ';'
	. ( SiteStaffr_Widget_Settings_Provider::is_light_color( $sitestaffr_chat_brand ) ? ' --widget-accent-text: ' . SiteStaffr_Widget_Settings_Provider::shade_hex( $sitestaffr_chat_brand, 0.5 ) . ';' : '' )
	. SiteStaffr_Widget_Settings_Provider::chat_style_vars( $settings );
?>
<div class="sitestaffr-ws-section" data-section="chat"
	data-chat-presets="<?php echo esc_attr( wp_json_encode( SiteStaffr_Widget_Settings_Provider::CHAT_PRESETS ) ); ?>"
	data-chat-customs="<?php echo esc_attr( wp_json_encode( SiteStaffr_Widget_Settings_Provider::CHAT_CUSTOM_COLORS ) ); ?>"
	data-chat-logo="<?php echo esc_url( SiteStaffr_Widget_Settings_Provider::chat_logo_url() ); ?>"
	data-chat-brand="<?php echo esc_attr( $sitestaffr_chat_brand ); ?>">
	<div class="sitestaffr-ws-section-header">
		<div class="sitestaffr-ws-section-title">
			<h3><?php esc_html_e( 'Chat Window', 'sitestaffr' ); ?></h3>
			<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'How the chat looks once a visitor opens it: the Voice/Text choice, the conversation, and the contact form. Applies to the floating widget and every button.', 'sitestaffr' ); ?>"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
		</div>
	</div>

	<?php
	// The new controls exist only while the redesign is switched on (default off until
	// Phase 8); with it off this tab is exactly the 1.59 tab.
	$sitestaffr_panel_ui = SiteStaffr_Panel_Look::redesign_enabled();
	?>
	<?php if ( $sitestaffr_panel_ui ) : ?>
		<?php
		// Changes wait here until the owner publishes them (#584, mockup 2): the panel controls are a
		// draft (panel-settings.php), and this bar is the only thing that writes them. Hidden while
		// there is nothing to publish; admin/js/admin-panel-settings.js shows and fills it.
		?>
		<div class="sitestaffr-ws-publish" data-panel-publish role="status" hidden
			data-panel-publish-pending="<?php echo esc_attr( /* translators: %s: name of the look visitors see now, e.g. Front Desk */ __( 'Visitors still see %s.', 'sitestaffr' ) ); ?>"
			data-panel-publish-old="<?php esc_attr_e( 'Visitors still see the old chat window.', 'sitestaffr' ); ?>"
			data-panel-publish-busy="<?php esc_attr_e( 'Publishing...', 'sitestaffr' ); ?>"
			data-panel-publish-done="<?php echo esc_attr( /* translators: %s: name of the look visitors see now, e.g. Workshop */ __( 'Published. Visitors now see %s.', 'sitestaffr' ) ); ?>"
			data-panel-publish-error="<?php esc_attr_e( 'Could not publish. Check your connection and try again.', 'sitestaffr' ); ?>">
			<span class="sitestaffr-ws-publish-msg"><b data-panel-publish-lead><?php esc_html_e( 'Not live yet.', 'sitestaffr' ); ?></b> <span data-panel-publish-text></span></span>
			<span class="sitestaffr-ws-publish-actions">
				<button type="button" class="button" data-panel-discard><?php esc_html_e( 'Discard', 'sitestaffr' ); ?></button>
				<button type="button" class="button button-primary" data-panel-publish-go><?php esc_html_e( 'Publish', 'sitestaffr' ); ?></button>
			</span>
		</div>
	<?php endif; ?>
	<div class="sitestaffr-ws-section-body <?php echo $sitestaffr_panel_ui ? 'sitestaffr-ws-cw' : 'sitestaffr-ws-two-col'; ?>">
		<?php
		if ( $sitestaffr_panel_ui ) :
			// The looks, their live preview on the owner's home page (#578) and Fine-tune, in one grid.
			require SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/panel-settings.php';
			// The 1.56-1.59 presets and controls, kept until the owner moves to the new panel (#395):
			// folded while that has not happened, and hidden (not removed, so a Chat Window save posts
			// exactly what it did before) once it has: one screen, one set of controls. They are what
			// visitors see until the first Publish, so they keep saving as they change.
			?>
		<details class="sitestaffr-ws-legacy-chat"<?php echo SiteStaffr_Panel_Look::is_enabled( $settings ) ? ' hidden' : ''; ?>>
		<summary><?php esc_html_e( 'Old chat window (what visitors see until you publish)', 'sitestaffr' ); ?></summary>
		<?php else : ?>
		<div class="sitestaffr-ws-preview-col sitestaffr-ws-preview-col--sticky">
			<div class="sitestaffr-ws-chat-preview" id="sitestaffr-chat-window-preview">
				<div class="sitestaffr-landing-card is-open"<?php foreach ( $sitestaffr_chat_attrs as $sitestaffr_attr_name => $sitestaffr_attr_value ) : ?> <?php echo esc_attr( $sitestaffr_attr_name ); ?>="<?php echo esc_attr( $sitestaffr_attr_value ); ?>"<?php endforeach; ?> style="<?php echo esc_attr( $sitestaffr_chat_vars ); ?>">
					<span class="sitestaffr-landing-card-close" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></span>
					<div class="sitestaffr-landing-card-header">
						<span class="sitestaffr-landing-card-eyebrow"><?php echo esc_html( $sitestaffr_chat_title ); ?></span>
						<h3><?php esc_html_e( 'How would you like to connect?', 'sitestaffr' ); ?></h3>
						<p><?php esc_html_e( 'Choose your preferred way to chat', 'sitestaffr' ); ?></p>
					</div>
					<div class="sitestaffr-landing-card-tiles">
						<div class="sitestaffr-landing-tile">
							<div class="sitestaffr-landing-tile-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line></svg></div>
							<span class="sitestaffr-landing-tile-text"><span class="sitestaffr-landing-tile-label"><?php esc_html_e( 'Voice', 'sitestaffr' ); ?></span><span class="sitestaffr-landing-tile-desc"><?php esc_html_e( 'Talk with our AI assistant', 'sitestaffr' ); ?></span></span>
							<svg class="sitestaffr-landing-tile-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</div>
						<div class="sitestaffr-landing-tile">
							<div class="sitestaffr-landing-tile-icon"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg></div>
							<span class="sitestaffr-landing-tile-text"><span class="sitestaffr-landing-tile-label"><?php esc_html_e( 'Text', 'sitestaffr' ); ?></span><span class="sitestaffr-landing-tile-desc"><?php esc_html_e( 'Type your questions', 'sitestaffr' ); ?></span></span>
							<svg class="sitestaffr-landing-tile-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</div>
					</div>
				</div>

				<div class="sitestaffr-chat-panel is-open"<?php foreach ( $sitestaffr_chat_attrs as $sitestaffr_attr_name => $sitestaffr_attr_value ) : ?> <?php echo esc_attr( $sitestaffr_attr_name ); ?>="<?php echo esc_attr( $sitestaffr_attr_value ); ?>"<?php endforeach; ?> style="<?php echo esc_attr( $sitestaffr_chat_vars ); ?>">
					<div class="sitestaffr-chat-header">
						<span class="sitestaffr-chat-avatar" aria-hidden="true"><?php echo esc_html( strtoupper( substr( $sitestaffr_chat_title, 0, 1 ) ) ); ?></span>
						<div class="sitestaffr-chat-header-identity">
							<span class="sitestaffr-chat-header-title"><?php echo esc_html( $sitestaffr_chat_title ); ?></span>
							<span class="sitestaffr-chat-header-subtitle"><?php esc_html_e( 'AI assistant', 'sitestaffr' ); ?></span>
						</div>
						<div class="sitestaffr-chat-header-actions">
							<span class="sitestaffr-chat-header-btn" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></span>
						</div>
					</div>
					<div class="sitestaffr-chat-messages">
						<div class="sitestaffr-chat-message sitestaffr-chat-message--assistant"><p><?php esc_html_e( 'Hi! How can I help you today?', 'sitestaffr' ); ?></p></div>
						<div class="sitestaffr-chat-message sitestaffr-chat-message--visitor"><?php esc_html_e( 'Are you open on weekends?', 'sitestaffr' ); ?></div>
						<div class="sitestaffr-chat-message sitestaffr-chat-message--assistant"><p><?php esc_html_e( 'Yes, we are open Saturdays. Would you like our team to reach out and set up a time?', 'sitestaffr' ); ?></p></div>
						<div class="sitestaffr-chat-typing is-visible"><span class="sitestaffr-chat-typing-dot"></span><span class="sitestaffr-chat-typing-dot"></span><span class="sitestaffr-chat-typing-dot"></span></div>
					</div>
					<div class="sitestaffr-chat-input-area">
						<div class="sitestaffr-chat-input-wrapper"><span class="sitestaffr-ws-chat-preview-placeholder"><?php esc_html_e( 'Type a message...', 'sitestaffr' ); ?></span></div>
						<span class="sitestaffr-chat-send-btn" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg></span>
					</div>
				</div>
			</div>
		</div>

		<div class="sitestaffr-ws-fields-col">
		<?php endif; ?>
			<div class="sitestaffr-ws-presets sitestaffr-ws-chat-presets">
				<h4 class="sitestaffr-ws-presets-title"><?php esc_html_e( 'Style presets', 'sitestaffr' ); ?></h4>
				<div class="sitestaffr-ws-chat-preset-cards" style="--ws-preset-brand: <?php echo esc_attr( $sitestaffr_chat_brand ); ?>;" role="group" aria-label="<?php esc_attr_e( 'Chat window presets', 'sitestaffr' ); ?>">
					<?php foreach ( $sitestaffr_chat_presets as $sitestaffr_key => $sitestaffr_label ) : ?>
						<button type="button" class="sitestaffr-ws-chat-preset<?php echo $sitestaffr_key === $sitestaffr_chat_preset ? ' is-active' : ''; ?>" data-chat-preset="<?php echo esc_attr( $sitestaffr_key ); ?>" aria-pressed="<?php echo $sitestaffr_key === $sitestaffr_chat_preset ? 'true' : 'false'; ?>">
							<span class="sitestaffr-ws-chat-preset-swatch sitestaffr-ws-chat-preset-swatch--<?php echo esc_attr( $sitestaffr_key ); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
							<span class="sitestaffr-ws-chat-preset-name"><?php echo esc_html( $sitestaffr_label[0] ); ?></span>
							<span class="sitestaffr-ws-chat-preset-desc"><?php echo esc_html( $sitestaffr_label[1] ); ?></span>
							<span class="sitestaffr-ws-chat-preset-customized" <?php echo $sitestaffr_key === $sitestaffr_chat_preset && $sitestaffr_chat_state['overrides'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Customized', 'sitestaffr' ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
				<p class="description">
					<?php esc_html_e( 'A preset fills in the settings below. Your own changes stay yours when you switch presets. Brand colors come from Settings → Brand.', 'sitestaffr' ); ?>
					<button type="button" class="button-link sitestaffr-ws-chat-reset" <?php disabled( ! $sitestaffr_chat_state['overrides'] ); ?>><?php esc_html_e( 'Reset to preset', 'sitestaffr' ); ?></button>
				</p>
				<input type="hidden" id="chat_preset" name="sitestaffr_widget_settings[chat_preset]" value="<?php echo esc_attr( $sitestaffr_chat_preset ); ?>" />
				<input type="hidden" id="chat_overrides" name="sitestaffr_widget_settings[chat_overrides]" value="<?php echo esc_attr( implode( ',', $sitestaffr_chat_state['overrides'] ) ); ?>" />
			</div>

			<div class="sitestaffr-ws-group sitestaffr-ws-chat-controls">
				<h4><?php esc_html_e( 'Customize', 'sitestaffr' ); ?></h4>
				<div class="sitestaffr-ws-field-row">
					<?php foreach ( $sitestaffr_chat_selects as $sitestaffr_key => $sitestaffr_select ) : ?>
						<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-chat-field="<?php echo esc_attr( $sitestaffr_key ); ?>">
							<label for="<?php echo esc_attr( $sitestaffr_key ); ?>"><?php echo esc_html( $sitestaffr_select[0] ); ?></label>
							<select id="<?php echo esc_attr( $sitestaffr_key ); ?>" name="sitestaffr_widget_settings[<?php echo esc_attr( $sitestaffr_key ); ?>]" data-chat-control="<?php echo esc_attr( $sitestaffr_key ); ?>">
								<?php foreach ( $sitestaffr_select[1] as $sitestaffr_value => $sitestaffr_option ) : ?>
									<option value="<?php echo esc_attr( $sitestaffr_value ); ?>" <?php selected( $sitestaffr_chat[ $sitestaffr_key ], $sitestaffr_value ); ?>><?php echo esc_html( $sitestaffr_option ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php $sitestaffr_custom_key = array_search( $sitestaffr_key, $sitestaffr_chat_customs, true ); ?>
							<?php if ( $sitestaffr_custom_key ) : ?>
								<?php // Brand colors appear as quick picks (initColorPickers()). ?>
								<span class="sitestaffr-ws-chat-custom" data-chat-custom-for="<?php echo esc_attr( $sitestaffr_key ); ?>" <?php echo 'custom' === $sitestaffr_chat[ $sitestaffr_key ] ? '' : 'hidden'; ?>>
									<input type="text" id="<?php echo esc_attr( $sitestaffr_custom_key ); ?>" class="sitestaffr-color-field" name="sitestaffr_widget_settings[<?php echo esc_attr( $sitestaffr_custom_key ); ?>]" data-chat-control="<?php echo esc_attr( $sitestaffr_custom_key ); ?>" value="<?php echo esc_attr( $sitestaffr_chat[ $sitestaffr_custom_key ] ? $sitestaffr_chat[ $sitestaffr_custom_key ] : $sitestaffr_chat_brand ); ?>" />
								</span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>

					<div class="sitestaffr-ws-field sitestaffr-ws-field--compact">
						<label for="chat_corners"><?php esc_html_e( 'Corners', 'sitestaffr' ); ?></label>
						<input type="range" id="chat_corners" name="sitestaffr_widget_settings[chat_corners]" data-chat-control="chat_corners" value="<?php echo esc_attr( intval( $sitestaffr_chat['chat_corners'] ) ); ?>" min="0" max="24" step="1" class="sitestaffr-ws-range" />
						<output class="sitestaffr-ws-range-value" for="chat_corners"><?php echo esc_html( intval( $sitestaffr_chat['chat_corners'] ) ); ?>px</output>
					</div>

				</div>
				<p class="description"><?php esc_html_e( 'The chat always shows your business name with "AI assistant" beside it, so visitors know they are talking to an AI. That line cannot be turned off.', 'sitestaffr' ); ?></p>
			</div>
		<?php if ( $sitestaffr_panel_ui ) : ?>
		</details>
		<?php else : ?>
		</div>
		<?php endif; ?>
	</div>
	<div class="sitestaffr-ws-section-footer">
		<?php // Autosaves — no Save button. ?>
		<span class="sitestaffr-ws-save-status"></span>
	</div>
</div>
