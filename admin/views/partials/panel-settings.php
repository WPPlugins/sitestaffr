<?php
/**
 * Widget Settings → Chat Window: the chat panel's looks and controls (#395).
 *
 * Five looks over one set of controls. A look fills only what the owner has not touched; a
 * control the owner changed is "yours" (`panel_overrides`) and survives a look switch. The
 * logic is SiteStaffrPanel.model (public/js/sitestaffr-panel.js), driven by
 * admin/js/admin-panel-settings.js; the looks table is handed over as data, never copied.
 *
 * Phase 7 (owner screen 2) decorates the grid: a control the owner changed shows a "yours" tag and
 * its own Reset (`[data-panel-yours]`, `[data-panel-reset]`, shown from `panel_overrides`), a
 * banner offers "Reset to <look>" (`[data-panel-reset-all]`), and a look switch raises an undo toast
 * (`[data-panel-toast]`, a live region). Its DOM contract: `.sitestaffr-ws-panel[data-panel-looks]`,
 * one `[data-panel-control="<key>"]` per control inside a `[data-panel-field="<key>"]`, hidden
 * `#panel_look`, `#panel_overrides`, `#panel_version`, and `.sitestaffr-ws-panel-look[data-panel-look]`
 * buttons.
 *
 * Expects `$settings` (the sitestaffr_widget_settings option) from the including view. Lives
 * inside the Chat Window section, so its fields autosave with section `chat`.
 *
 * @package SiteStaffr
 * @since   1.60.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'SiteStaffr_Panel_Look' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php';
}

$sitestaffr_panel_resolved = SiteStaffr_Panel_Look::resolve( $settings );
$sitestaffr_panel_yours    = SiteStaffr_Panel_Look::overrides( $settings );
$sitestaffr_panel_sheet_ok = SiteStaffr_Panel_Look::sheet_verified();
$sitestaffr_panel_mode     = isset( $settings['mode'] ) && in_array( $settings['mode'], array( 'both', 'text', 'voice' ), true ) ? $settings['mode'] : 'both';
$sitestaffr_panel_brand    = SiteStaffr_Panel_Look::site_brand();
$sitestaffr_panel_color    = $sitestaffr_panel_resolved['panel_color'];
$sitestaffr_panel_forms    = class_exists( 'SiteStaffr_Forms' ) ? SiteStaffr_Forms::all() : array();

// Quick Sheet is selectable only after its real-iPhone check (spec decision 6).
$sitestaffr_panel_looks = array(
	'front_desk'  => __( 'Front Desk', 'sitestaffr' ),
	'concierge'   => __( 'Concierge', 'sitestaffr' ),
	'workshop'    => __( 'Workshop', 'sitestaffr' ),
	'quick_sheet' => __( 'Quick Sheet', 'sitestaffr' ),
	'talk_now'    => __( 'Talk Now', 'sitestaffr' ),
);
if ( ! $sitestaffr_panel_sheet_ok ) {
	unset( $sitestaffr_panel_looks['quick_sheet'] );
}

// Once this site renders the new panel, the Fixed Widget tab no longer shows its Widget Mode row,
// so "Visitors can" must not tell the owner to look there (decision 3, Task 7.4).
$sitestaffr_panel_owns_mode = SiteStaffr_Panel_Look::is_enabled( $settings );
$sitestaffr_panel_look_name = isset( $sitestaffr_panel_looks[ $sitestaffr_panel_resolved['panel_look'] ] ) ? $sitestaffr_panel_looks[ $sitestaffr_panel_resolved['panel_look'] ] : $sitestaffr_panel_looks['front_desk'];

/**
 * A control's label row: the label, then its "yours" tag and Reset, shown only while the owner
 * has changed that control (the browser keeps them true; this is the first paint).
 *
 * @param string $key   The panel_* key.
 * @param string $for   The id the label points at.
 * @param string $text  The visible label.
 * @param array  $yours Keys currently tagged yours.
 */
$sitestaffr_panel_label = static function ( $key, $for, $text, array $yours ) {
	$is_yours = in_array( $key, $yours, true );
	?>
	<div class="sitestaffr-ws-panel-label">
		<label for="<?php echo esc_attr( $for ); ?>"><?php echo esc_html( $text ); ?></label>
		<span class="sitestaffr-ws-panel-yours" data-panel-yours <?php echo $is_yours ? '' : 'hidden'; ?>><?php esc_html_e( 'yours', 'sitestaffr' ); ?></span>
		<button type="button" class="button-link sitestaffr-ws-panel-reset" data-panel-reset="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: control name, e.g. Corners */ __( 'Reset %s to the look', 'sitestaffr' ), $text ) ); ?>" <?php echo $is_yours ? '' : 'hidden'; ?>><?php esc_html_e( 'Reset', 'sitestaffr' ); ?></button>
	</div>
	<?php
};

$sitestaffr_panel_selects = array(
	'panel_background' => array(
		__( 'Background', 'sitestaffr' ),
		array(
			'light'  => __( 'Light', 'sitestaffr' ),
			'tinted' => __( 'Tinted', 'sitestaffr' ),
			'dark'   => __( 'Dark', 'sitestaffr' ),
		),
	),
	'panel_corners'    => array(
		__( 'Corners', 'sitestaffr' ),
		array(
			'site'   => __( 'Like my site', 'sitestaffr' ),
			'square' => __( 'Square', 'sitestaffr' ),
			'soft'   => __( 'Soft', 'sitestaffr' ),
			'round'  => __( 'Round', 'sitestaffr' ),
		),
	),
	'panel_font'       => array(
		__( 'Font', 'sitestaffr' ),
		array(
			'site'  => __( 'Like my site', 'sitestaffr' ),
			'clean' => __( 'Clean', 'sitestaffr' ),
		),
	),
	'panel_mark'       => array(
		__( 'Next to the name', 'sitestaffr' ),
		array(
			'logo'    => __( 'Logo', 'sitestaffr' ),
			'initial' => __( 'Initial', 'sitestaffr' ),
			'none'    => __( 'Nothing', 'sitestaffr' ),
		),
	),
	'panel_start'      => array(
		__( 'First screen', 'sitestaffr' ),
		array(
			'talk_type'    => __( 'Talk and type', 'sitestaffr' ),
			'voice_first'  => __( 'Voice first', 'sitestaffr' ),
			'main_actions' => __( 'Main actions', 'sitestaffr' ),
		),
	),
	'panel_phone'      => array(
		__( 'On phones', 'sitestaffr' ),
		array_merge(
			array( 'full' => __( 'Full screen', 'sitestaffr' ) ),
			$sitestaffr_panel_sheet_ok ? array( 'sheet' => __( 'Half sheet', 'sitestaffr' ) ) : array()
		),
	),
	'panel_hours'      => array(
		__( 'Show hours', 'sitestaffr' ),
		array(
			'on'  => __( 'On', 'sitestaffr' ),
			'off' => __( 'Off', 'sitestaffr' ),
		),
	),
);

$sitestaffr_panel_questions = SiteStaffr_Panel_Look::SUGGESTED === $sitestaffr_panel_resolved['panel_questions'] ? '' : (string) $sitestaffr_panel_resolved['panel_questions'];
?>
<div class="sitestaffr-ws-panel"
	data-panel-looks="<?php echo esc_attr( wp_json_encode( SiteStaffr_Panel_Look::LOOKS ) ); ?>"
	data-panel-brand="<?php echo esc_attr( $sitestaffr_panel_brand ); ?>">
	<h4 class="sitestaffr-ws-presets-title"><?php esc_html_e( 'Starting look', 'sitestaffr' ); ?></h4>
	<div class="sitestaffr-ws-panel-looks" role="group" aria-label="<?php esc_attr_e( 'Chat panel looks', 'sitestaffr' ); ?>">
		<?php foreach ( $sitestaffr_panel_looks as $sitestaffr_key => $sitestaffr_label ) : ?>
			<button type="button" class="button sitestaffr-ws-panel-look<?php echo $sitestaffr_key === $sitestaffr_panel_resolved['panel_look'] ? ' is-active' : ''; ?>" data-panel-look="<?php echo esc_attr( $sitestaffr_key ); ?>" aria-pressed="<?php echo $sitestaffr_key === $sitestaffr_panel_resolved['panel_look'] ? 'true' : 'false'; ?>"><?php echo esc_html( $sitestaffr_label ); ?></button>
		<?php endforeach; ?>
	</div>
	<?php // The undo offer after a look switch. Always in the page and empty (never display:none), so screen readers announce it when it fills. ?>
	<div class="sitestaffr-ws-panel-toast" data-panel-toast role="status" aria-live="polite" aria-atomic="true"
		data-panel-toast-text="<?php echo esc_attr( /* translators: %s: name of the look the owner switched to, e.g. Workshop */ __( 'Switched to %s.', 'sitestaffr' ) ); ?>"
		data-panel-toast-undo="<?php echo esc_attr( __( 'Undo', 'sitestaffr' ) ); ?>"></div>
	<p class="description"><?php esc_html_e( 'A look fills in the settings below. Anything you change yourself stays yours when you switch looks.', 'sitestaffr' ); ?></p>
	<?php // Which look this started from and what is the owner's own; "Reset to <look>" clears every tag. ?>
	<p class="sitestaffr-ws-panel-banner" data-panel-banner
		data-panel-banner-clean="<?php echo esc_attr( /* translators: %s: name of the look in use, e.g. Front Desk */ __( 'Using %s as it comes. Change anything below and it stays yours.', 'sitestaffr' ) ); ?>"
		data-panel-banner-changed="<?php echo esc_attr( /* translators: 1: name of the look the screen started from, 2: comma-separated names of the controls the owner changed */ __( 'Started from %1$s. Your changes: %2$s.', 'sitestaffr' ) ); ?>"
		data-panel-banner-reset="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Workshop */ __( 'Reset to %s', 'sitestaffr' ) ); ?>">
		<span data-panel-banner-text><?php echo esc_html( sprintf( /* translators: %s: look name */ __( 'Using %s as it comes. Change anything below and it stays yours.', 'sitestaffr' ), $sitestaffr_panel_look_name ) ); ?></span>
		<button type="button" class="button-link" data-panel-reset-all hidden></button>
	</p>

	<?php // Text inputs kept out of sight, not type="hidden": the section autosave listens for typing in text inputs, and a hidden input would be saved only with the next unrelated change. ?>
	<input type="text" hidden id="panel_look" name="sitestaffr_widget_settings[panel_look]" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_look'] ); ?>" />
	<input type="text" hidden id="panel_overrides" name="sitestaffr_widget_settings[panel_overrides]" value="<?php echo esc_attr( implode( ',', $sitestaffr_panel_yours ) ); ?>" />
	<input type="text" hidden id="panel_version" name="sitestaffr_widget_settings[panel_version]" value="<?php echo esc_attr( SiteStaffr_Panel_Look::is_enabled( $settings ) ? (string) SiteStaffr_Panel_Look::VERSION : '0' ); ?>" />

	<div class="sitestaffr-ws-field-row">
		<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-panel-field="panel_color">
			<?php $sitestaffr_panel_label( 'panel_color', 'panel_color_mode', __( 'Main color', 'sitestaffr' ), $sitestaffr_panel_yours ); ?>
			<select id="panel_color_mode" data-panel-color-mode>
				<option value="site" <?php selected( 'site', $sitestaffr_panel_color ); ?>><?php esc_html_e( 'From my site', 'sitestaffr' ); ?></option>
				<option value="custom" <?php selected( 'site' !== $sitestaffr_panel_color, true ); ?>><?php esc_html_e( 'Pick a color', 'sitestaffr' ); ?></option>
			</select>
			<span class="sitestaffr-ws-panel-color" data-panel-color-picker-wrap <?php echo 'site' === $sitestaffr_panel_color ? 'hidden' : ''; ?>>
				<input type="text" id="panel_color_picker" class="sitestaffr-color-field" data-panel-color-picker value="<?php echo esc_attr( 'site' === $sitestaffr_panel_color ? $sitestaffr_panel_brand : $sitestaffr_panel_color ); ?>" />
			</span>
			<input type="text" hidden id="panel_color" name="sitestaffr_widget_settings[panel_color]" data-panel-control="panel_color" value="<?php echo esc_attr( $sitestaffr_panel_color ); ?>" />
		</div>

		<?php foreach ( $sitestaffr_panel_selects as $sitestaffr_key => $sitestaffr_select ) : ?>
			<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-panel-field="<?php echo esc_attr( $sitestaffr_key ); ?>">
				<?php $sitestaffr_panel_label( $sitestaffr_key, $sitestaffr_key, $sitestaffr_select[0], $sitestaffr_panel_yours ); ?>
				<select id="<?php echo esc_attr( $sitestaffr_key ); ?>" name="sitestaffr_widget_settings[<?php echo esc_attr( $sitestaffr_key ); ?>]" data-panel-control="<?php echo esc_attr( $sitestaffr_key ); ?>">
					<?php foreach ( $sitestaffr_select[1] as $sitestaffr_value => $sitestaffr_option ) : ?>
						<option value="<?php echo esc_attr( $sitestaffr_value ); ?>" <?php selected( $sitestaffr_panel_resolved[ $sitestaffr_key ], $sitestaffr_value ); ?>><?php echo esc_html( $sitestaffr_option ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endforeach; ?>

		<?php // "Visitors can" is a view onto #fixed_mode (Fixed Widget), which owns the site's mode: this select has no name, so a Chat Window save never posts mode, and a change here is written to #fixed_mode and saved by that section's own autosave (decision 3). Once the new panel is on, the Fixed Widget row is hidden (Task 7.4), so this is the only visible control for it. A site on Voice Only shows it as it is. ?>
		<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-panel-field="mode">
			<label for="panel_mode"><?php esc_html_e( 'Visitors can', 'sitestaffr' ); ?></label>
			<select id="panel_mode" data-panel-mode <?php echo $sitestaffr_panel_owns_mode ? 'data-panel-owns-mode="1"' : ''; ?> data-panel-voice-label="<?php echo esc_attr( $sitestaffr_panel_owns_mode ? __( 'Voice only', 'sitestaffr' ) : __( 'Voice only (set in Fixed Widget)', 'sitestaffr' ) ); ?>">
				<option value="both" <?php selected( 'both' === $sitestaffr_panel_mode, true ); ?>><?php esc_html_e( 'Talk or type', 'sitestaffr' ); ?></option>
				<option value="text" <?php selected( 'text', $sitestaffr_panel_mode ); ?>><?php esc_html_e( 'Type only', 'sitestaffr' ); ?></option>
				<?php // Voice only stays a choice once the Fixed Widget row is hidden; before that it is shown only while it is the site's mode. ?>
				<?php if ( $sitestaffr_panel_owns_mode || 'voice' === $sitestaffr_panel_mode ) : ?>
					<option value="voice" <?php selected( 'voice', $sitestaffr_panel_mode ); ?>><?php echo esc_html( $sitestaffr_panel_owns_mode ? __( 'Voice only', 'sitestaffr' ) : __( 'Voice only (set in Fixed Widget)', 'sitestaffr' ) ); ?></option>
				<?php endif; ?>
			</select>
		</div>

		<div class="sitestaffr-ws-field sitestaffr-ws-field--compact" data-panel-field="panel_main_action" hidden>
			<?php $sitestaffr_panel_label( 'panel_main_action', 'panel_main_action', __( 'Main action', 'sitestaffr' ), $sitestaffr_panel_yours ); ?>
			<select id="panel_main_action" name="sitestaffr_widget_settings[panel_main_action]" data-panel-control="panel_main_action">
				<option value="auto" <?php selected( 'auto', $sitestaffr_panel_resolved['panel_main_action'] ); ?>><?php esc_html_e( 'Automatic', 'sitestaffr' ); ?></option>
				<option value="call" <?php selected( 'call', $sitestaffr_panel_resolved['panel_main_action'] ); ?>><?php esc_html_e( 'Call us', 'sitestaffr' ); ?></option>
				<?php foreach ( $sitestaffr_panel_forms as $sitestaffr_form_key => $sitestaffr_form ) : ?>
					<option value="<?php echo esc_attr( 'form:' . $sitestaffr_form_key ); ?>" <?php selected( 'form:' . $sitestaffr_form_key, $sitestaffr_panel_resolved['panel_main_action'] ); ?>><?php echo esc_html( isset( $sitestaffr_form['name'] ) && '' !== $sitestaffr_form['name'] ? $sitestaffr_form['name'] : $sitestaffr_form_key ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<?php
	// Match my site: what "From my site" and "Like my site" use (#395). A block theme is read on
	// the server. A classic or page-builder theme is read from the home page by the owner's
	// browser, on request, and used once the owner says it looks right.
	$sitestaffr_site_style   = SiteStaffr_Site_Style::effective();
	// A sample the owner has not confirmed yet (taken before this page loaded): offer it again.
	$sitestaffr_site_pending = SiteStaffr_Site_Style::has_pending()
		? array_intersect_key( SiteStaffr_Site_Style::pending(), array_flip( array( 'color', 'font', 'radius' ) ) )
		: array();
	$sitestaffr_site_parts  = array_filter(
		array(
			'' !== $sitestaffr_site_style['color'] ? sprintf( /* translators: %s: hex color */ __( 'color %s', 'sitestaffr' ), $sitestaffr_site_style['color'] ) : '',
			'' !== $sitestaffr_site_style['font'] ? sprintf( /* translators: %s: font name */ __( 'font %s', 'sitestaffr' ), $sitestaffr_site_style['font'] ) : '',
			null !== $sitestaffr_site_style['radius'] ? sprintf( /* translators: %d: pixels */ __( 'corners %dpx', 'sitestaffr' ), $sitestaffr_site_style['radius'] ) : '',
		)
	);
	?>
	<div class="sitestaffr-ws-field" data-site-style>
		<label><?php esc_html_e( 'Match my site', 'sitestaffr' ); ?></label>
		<p class="description" data-site-style-status>
			<?php
			if ( $sitestaffr_site_parts && 'block' === $sitestaffr_site_style['source'] ) {
				echo esc_html( sprintf( /* translators: %s: what was read */ __( 'Read from your theme: %s.', 'sitestaffr' ), implode( ', ', $sitestaffr_site_parts ) ) );
			} elseif ( $sitestaffr_site_parts ) {
				echo esc_html( sprintf( /* translators: %s: what was read */ __( 'Using your site: %s.', 'sitestaffr' ), implode( ', ', $sitestaffr_site_parts ) ) );
			} elseif ( $sitestaffr_site_pending ) {
				$sitestaffr_site_found = array_filter(
					array(
						'' !== $sitestaffr_site_pending['color'] ? $sitestaffr_site_pending['color'] : '',
						'' !== $sitestaffr_site_pending['font'] ? $sitestaffr_site_pending['font'] : '',
						null !== $sitestaffr_site_pending['radius'] ? $sitestaffr_site_pending['radius'] . 'px' : '',
					)
				);
				echo esc_html( sprintf( /* translators: %s: what was read */ __( 'We read your home page earlier: %s. Use it?', 'sitestaffr' ), implode( ', ', $sitestaffr_site_found ) ) );
			} elseif ( wp_is_block_theme() ) {
				esc_html_e( 'Your theme does not set a brand color, so your Brand color is used.', 'sitestaffr' );
			} else {
				esc_html_e( 'Your theme is read from your home page, only when you ask. Until then your Brand color is used.', 'sitestaffr' );
			}
			?>
		</p>
		<?php if ( ! wp_is_block_theme() ) : ?>
			<button type="button" class="button" data-site-style-sample><?php esc_html_e( 'Read my home page', 'sitestaffr' ); ?></button>
			<button type="button" class="button" data-site-style-cancel <?php echo $sitestaffr_site_pending ? '' : 'hidden'; ?>><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary" data-site-style-confirm <?php echo $sitestaffr_site_pending ? 'data-site-style-pending="' . esc_attr( wp_json_encode( $sitestaffr_site_pending ) ) . '"' : 'hidden'; ?>><?php esc_html_e( 'Looks right', 'sitestaffr' ); ?></button>
		<?php endif; ?>
	</div>

	<div class="sitestaffr-ws-field" data-panel-field="panel_questions">
		<?php $sitestaffr_panel_label( 'panel_questions', 'panel_questions', __( 'Common questions', 'sitestaffr' ), $sitestaffr_panel_yours ); ?>
		<textarea id="panel_questions" rows="3" maxlength="260" name="sitestaffr_widget_settings[panel_questions]" data-panel-control="panel_questions" placeholder="<?php esc_attr_e( 'One question per line. Leave empty to hide.', 'sitestaffr' ); ?>"><?php echo esc_textarea( $sitestaffr_panel_questions ); ?></textarea>
		<p class="description"><?php esc_html_e( 'Up to three. Until you write your own, visitors see questions suggested from your pages.', 'sitestaffr' ); ?></p>
	</div>
	<p class="description"><?php esc_html_e( 'The chat always shows your business name with "AI assistant" beside it, so visitors know they are talking to an AI. That line cannot be turned off.', 'sitestaffr' ); ?></p>

	<?php // Live preview (Task 7.3): the owner's own home page in preview mode (administrator + nonce, see SiteStaffr_Panel_Look::preview_mode()). The frame is a picture: it takes no clicks, and the page inside starts no chat or call. ?>
	<div class="sitestaffr-ws-panel-preview" data-panel-preview data-panel-preview-url="<?php echo esc_url( SiteStaffr_Panel_Look::preview_url() ); ?>">
		<h4 class="sitestaffr-ws-presets-title"><?php esc_html_e( 'Preview on your home page', 'sitestaffr' ); ?></h4>
		<div class="sitestaffr-ws-panel-preview-bar">
			<div class="sitestaffr-ws-panel-preview-group" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'sitestaffr' ); ?>">
				<button type="button" class="button is-active" data-panel-preview-device="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'sitestaffr' ); ?></button>
				<button type="button" class="button" data-panel-preview-device="phone" aria-pressed="false"><?php esc_html_e( 'Phone', 'sitestaffr' ); ?></button>
			</div>
			<div class="sitestaffr-ws-panel-preview-group" role="group" aria-label="<?php esc_attr_e( 'What the visitor is doing', 'sitestaffr' ); ?>">
				<button type="button" class="button is-active" data-panel-preview-state="start" aria-pressed="true"><?php esc_html_e( 'Start', 'sitestaffr' ); ?></button>
				<button type="button" class="button" data-panel-preview-state="text" aria-pressed="false"><?php esc_html_e( 'Typing', 'sitestaffr' ); ?></button>
				<button type="button" class="button" data-panel-preview-state="contact" aria-pressed="false"><?php esc_html_e( 'Details', 'sitestaffr' ); ?></button>
				<button type="button" class="button" data-panel-preview-state="call" aria-pressed="false"><?php esc_html_e( 'On a call', 'sitestaffr' ); ?></button>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Shows your changes on your own home page as you make them, before visitors see them, at real size. On Desktop, scroll left to see more of the page. The conversation in it is a made-up example.', 'sitestaffr' ); ?></p>
		<div class="sitestaffr-ws-panel-preview-stage" data-panel-preview-stage>
			<iframe class="sitestaffr-ws-panel-preview-frame" data-panel-preview-frame title="<?php esc_attr_e( 'Chat panel preview on your home page', 'sitestaffr' ); ?>" tabindex="-1" aria-hidden="true"></iframe>
		</div>
	</div>
</div>
