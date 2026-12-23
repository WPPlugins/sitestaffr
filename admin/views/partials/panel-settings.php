<?php
/**
 * Widget Settings → Chat Window: the chat panel's looks, its live preview and its settings (#395, #584, #598).
 *
 * Mockup 3 of the 2026-10-26 round with round 2's five changes (approved 2026-10-27): the looks are
 * cards, each a small picture of the real chat in the owner's colors. Under them one row says where
 * the color, logo and font come from, and Edit opens them in a window ("Color, logo and font") that
 * also updates Settings → Brand on Publish. Fine-tune is closed and opens to three short groups of
 * buttons. A look sets the style: Fine-tune counts the owner's changes from it ("2 changes from
 * Workshop") with one Back to <look>, and choosing another look asks before it replaces them. Color,
 * logo, font and common questions never change with a look (SiteStaffrPanel.model,
 * public/js/sitestaffr-panel.js; SiteStaffr_Panel_Look::switch_look()).
 *
 * Nothing here saves on its own (mockup 2): the wrapper carries `data-autosave-skip`, so the Chat
 * Window section's autosave (which still saves the Old chat window controls) never sees these
 * controls. A change only redraws the preview; the Publish bar in chat-window-settings.php writes
 * them through the section save. Leaving the page or the tab with an unpublished change asks first.
 * Driven by admin/js/admin-panel-settings.js.
 *
 * DOM contract: `.sitestaffr-ws-panel[data-panel-looks][data-panel-settings]`, one
 * `button.sitestaffr-ws-panel-look[data-panel-look]` per look, one hidden
 * `[data-panel-control="<key>"]` per control inside a `[data-panel-field="<key>"]`, each enum
 * control drawn as `.sitestaffr-ws-seg[data-panel-seg="<key>"]` buttons.
 *
 * Expects `$settings` (the sitestaffr_widget_settings option) from the including view.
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

if ( ! class_exists( 'SiteStaffr_Page_Language' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-page-language.php';
}

// Words per language (#703 mockup 2, #766 mockup 6): the switch shows only when the site's main language is one SiteStaffr carries.
$sitestaffr_panel_lang = SiteStaffr_Page_Language::panel_editor_data();

$sitestaffr_panel_resolved = SiteStaffr_Panel_Look::resolve( $settings );
$sitestaffr_panel_yours    = SiteStaffr_Panel_Look::overrides( $settings );
$sitestaffr_panel_sheet_ok = SiteStaffr_Panel_Look::sheet_verified();
$sitestaffr_panel_mode     = isset( $settings['mode'] ) && in_array( $settings['mode'], array( 'both', 'text', 'voice' ), true ) ? $settings['mode'] : 'both';
$sitestaffr_panel_brand    = SiteStaffr_Panel_Look::site_brand();
$sitestaffr_panel_color    = $sitestaffr_panel_resolved['panel_color'];
// What the server would draw for the stored settings: the look pictures start from it.
$sitestaffr_panel_render   = SiteStaffr_Panel_Look::preview_render( $settings, array(), $sitestaffr_panel_mode, null, SiteStaffr_Page_Language::preview_language( 'main' ) );
$sitestaffr_panel_logo     = SiteStaffr_Widget_Settings_Provider::chat_logo_url();
$sitestaffr_panel_font     = SiteStaffr_Panel_Look::site_font_name();
$sitestaffr_panel_text     = SiteStaffr_Panel_Look::site_text_font_name();
$sitestaffr_panel_picture  = (int) $sitestaffr_panel_resolved['panel_picture'];
$sitestaffr_panel_pic_url  = $sitestaffr_panel_picture > 0 && wp_attachment_is_image( $sitestaffr_panel_picture ) ? (string) wp_get_attachment_image_url( $sitestaffr_panel_picture, 'medium' ) : '';
$sitestaffr_panel_stored   = class_exists( 'SiteStaffr_Brand' ) ? SiteStaffr_Brand::get() : array( 'colors' => array(), 'icon_id' => 0 );

// Each line says what the look looks like, never who it suits (Mario, 2026-10-10, #367).
// Quick Sheet shows unless a site hides it with the sitestaffr_panel_sheet_verified filter (#619).
$sitestaffr_panel_looks = array(
	'front_desk'  => array( __( 'Front Desk', 'sitestaffr' ), __( 'Talk and Type side by side', 'sitestaffr' ) ),
	'concierge'   => array( __( 'Concierge', 'sitestaffr' ), __( 'Quiet, no bubbles', 'sitestaffr' ) ),
	'workshop'    => array( __( 'Workshop', 'sitestaffr' ), __( 'Dark, big buttons', 'sitestaffr' ) ),
	'quick_sheet' => array( __( 'Quick Sheet', 'sitestaffr' ), __( 'Three big actions', 'sitestaffr' ) ),
	'talk_now'    => array( __( 'Talk Now', 'sitestaffr' ), __( 'Opens on voice', 'sitestaffr' ) ),
	'poster'      => array( __( 'Poster', 'sitestaffr' ), __( 'Black outlines, hard shadows', 'sitestaffr' ) ),
	'blueprint'   => array( __( 'Blueprint', 'sitestaffr' ), __( 'Grid paper, a title block', 'sitestaffr' ) ),
	'sketch'      => array( __( 'Sketch', 'sitestaffr' ), __( 'Hand-drawn lines, highlighter', 'sitestaffr' ) ),
	'lobby'       => array( __( 'Lobby', 'sitestaffr' ), __( 'A side in your color, big greeting', 'sitestaffr' ) ),
	'atrium'      => array( __( 'Atrium', 'sitestaffr' ), __( 'Centered, open now, three ways in', 'sitestaffr' ) ),
);
if ( ! $sitestaffr_panel_sheet_ok ) {
	unset( $sitestaffr_panel_looks['quick_sheet'] );
}

// Is the new panel what visitors see? Until the first Publish they see the old chat window, and no look is "Live".
$sitestaffr_panel_enabled   = SiteStaffr_Panel_Look::is_enabled( $settings );
// Once this site renders the new panel, the Fixed Widget tab no longer shows its Widget Mode row,
// so "Visitors can" must not tell the owner to look there (decision 3, Task 7.4).
$sitestaffr_panel_owns_mode = $sitestaffr_panel_enabled;
// A stored look with no card (Quick Sheet while unverified) reads as the look the screen really uses.
$sitestaffr_panel_live_look = isset( $sitestaffr_panel_looks[ $sitestaffr_panel_resolved['panel_look'] ] ) ? $sitestaffr_panel_resolved['panel_look'] : 'front_desk';
$sitestaffr_panel_look_name = $sitestaffr_panel_looks[ $sitestaffr_panel_live_look ][0];

/**
 * A control's label: its name, which the row of buttons is labelled by.
 *
 * @param string $key  The panel_* key.
 * @param string $text The visible label.
 */
$sitestaffr_panel_label = static function ( $key, $text ) {
	?>
	<div class="sitestaffr-ws-panel-label">
		<span class="sitestaffr-ws-panel-name" id="<?php echo esc_attr( 'sitestaffr-label-' . $key ); ?>"><?php echo esc_html( $text ); ?></span>
	</div>
	<?php
};

/**
 * Where a row sits (#609, round 3 mockups 2 and 3): its group (window, first, convo, phones) and the
 * parts of the preview it changes (panel, header, greeting, modes, questions, messages, phones).
 * A group shows its rows; a part shows its rows from any group.
 *
 * @param string $in    The group.
 * @param string $parts Space-separated parts.
 */
$sitestaffr_panel_where = static function ( $in, $parts ) {
	echo ' data-panel-in="' . esc_attr( $in ) . '" data-panel-parts="' . esc_attr( $parts ) . '"';
};

/**
 * One setting as a row of buttons that shows every choice (mockup 4), over a hidden input holding
 * the value. The input has no name: Publish posts the draft, never a form.
 *
 * @param string $key     The panel_* key.
 * @param string $text    The visible label.
 * @param array  $options value => label.
 * @param string $value   The value in use.
 * @param string $in      Its group (see $sitestaffr_panel_where).
 * @param string $parts   The parts it changes.
 */
$sitestaffr_panel_seg = static function ( $key, $text, array $options, $value, $in = 'window', $parts = 'panel' ) use ( $sitestaffr_panel_label, $sitestaffr_panel_where ) {
	?>
	<div class="sitestaffr-ws-panel-row" data-panel-field="<?php echo esc_attr( $key ); ?>"<?php $sitestaffr_panel_where( $in, $parts ); ?>>
		<?php $sitestaffr_panel_label( $key, $text ); ?>
		<div class="sitestaffr-ws-seg" role="group" data-panel-seg="<?php echo esc_attr( $key ); ?>" aria-labelledby="<?php echo esc_attr( 'sitestaffr-label-' . $key ); ?>">
			<?php foreach ( $options as $sitestaffr_value => $sitestaffr_option ) : ?>
				<button type="button" data-value="<?php echo esc_attr( $sitestaffr_value ); ?>" aria-pressed="<?php echo (string) $sitestaffr_value === (string) $value ? 'true' : 'false'; ?>"><?php echo esc_html( $sitestaffr_option ); ?></button>
			<?php endforeach; ?>
		</div>
		<input type="hidden" data-panel-control="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
	</div>
	<?php
};

/**
 * One color as the owner picks it (#609, round 3 mockup 1): the look's own choices as pills, the main
 * and Brand colors as swatches (the script adds them), Any color with a picker and a hex field that
 * open in place under the row, and "Aa": the text visitors will read on that color, black or white.
 *
 * @param string $key     The panel_* key.
 * @param string $text    The visible label.
 * @param array  $presets value => array( label, dot ). The background's value is a Background preset (data-panel-bg).
 * @param string $in      Its group.
 * @param string $parts   The parts it changes.
 * @param string $label   The label's id key, when it is not the key (the background row is panel_background's).
 */
$sitestaffr_panel_color_row = static function ( $key, $text, array $presets, $in, $parts, $label = '' ) use ( $sitestaffr_panel_where ) {
	$label = '' !== $label ? $label : $key;
	?>
	<div class="sitestaffr-ws-panel-row sitestaffr-ws-panel-row--top" data-panel-field="<?php echo esc_attr( $key ); ?>"<?php $sitestaffr_panel_where( $in, $parts ); ?>>
		<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="<?php echo esc_attr( 'sitestaffr-label-' . $label ); ?>"><?php echo esc_html( $text ); ?></span>
			<?php if ( $label !== $key ) : // The switch window names each change by its key. ?>
				<span id="<?php echo esc_attr( 'sitestaffr-label-' . $key ); ?>" hidden><?php echo esc_html( $text ); ?></span>
			<?php endif; ?>
		</div>
		<div class="sitestaffr-ws-panel-colors" role="group" aria-labelledby="<?php echo esc_attr( 'sitestaffr-label-' . $label ); ?>" data-panel-color="<?php echo esc_attr( $key ); ?>">
			<?php foreach ( $presets as $sitestaffr_value => $sitestaffr_preset ) : ?>
				<?php if ( 'panel_bg_color' === $key ) : ?>
					<button type="button" class="sitestaffr-ws-panel-pill" data-panel-bg="<?php echo esc_attr( $sitestaffr_value ); ?>" data-panel-dot="<?php echo esc_attr( $sitestaffr_preset[1] ); ?>" aria-pressed="false"><i aria-hidden="true"></i><?php echo esc_html( $sitestaffr_preset[0] ); ?></button>
				<?php else : ?>
					<button type="button" class="sitestaffr-ws-panel-pill" data-panel-color-value="<?php echo esc_attr( $sitestaffr_value ); ?>" data-panel-dot="<?php echo esc_attr( $sitestaffr_preset[1] ); ?>" aria-pressed="false"><i aria-hidden="true"></i><?php echo esc_html( $sitestaffr_preset[0] ); ?></button>
				<?php endif; ?>
			<?php endforeach; ?>
			<span class="sitestaffr-ws-panel-swatches" data-panel-color-swatches></span>
			<button type="button" class="sitestaffr-ws-panel-pill is-add" data-panel-color-any aria-expanded="false"><span aria-hidden="true">+</span> <?php esc_html_e( 'Any color', 'sitestaffr' ); ?></button>
			<span class="sitestaffr-ws-panel-aa" data-panel-aa><i aria-hidden="true">Aa</i><span data-panel-aa-text></span></span>
			<div class="sitestaffr-ws-panel-pop" data-panel-pop hidden>
				<div class="sitestaffr-ws-panel-pop-picker" data-panel-pop-picker></div>
				<label class="sitestaffr-ws-panel-pop-hex"><span><?php esc_html_e( 'Hex', 'sitestaffr' ); ?></span> <input type="text" maxlength="7" spellcheck="false" data-panel-pop-hex placeholder="#b4461a" /></label>
			</div>
			<p class="sitestaffr-ws-panel-warn" data-panel-color-warn role="status" hidden></p>
		</div>
		<input type="hidden" data-panel-control="<?php echo esc_attr( $key ); ?>" value="" />
	</div>
	<?php
};

/**
 * The owner's words for one place on the first screen (#609, mockup 4): one box, or a button's two
 * (its name and the line under it). Empty keeps the look's own, shown as the placeholder.
 *
 * @param string $text  The visible label.
 * @param array  $keys  The panel_* keys, one or two.
 * @param string $parts The parts it changes.
 */
$sitestaffr_panel_word_row = static function ( $text, array $keys, $parts ) use ( $sitestaffr_panel_where, $sitestaffr_panel_lang ) {
	$id = 'sitestaffr-label-' . $keys[0];
	?>
	<div class="sitestaffr-ws-panel-row" data-panel-field="<?php echo esc_attr( $keys[0] ); ?>"<?php $sitestaffr_panel_where( 'first', $parts ); ?>>
		<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $text ); ?></span></div>
		<div class="sitestaffr-ws-panel-wordcell">
			<div class="sitestaffr-ws-panel-words<?php echo count( $keys ) > 1 ? ' is-pair' : ''; ?>">
				<?php foreach ( $keys as $sitestaffr_i => $sitestaffr_key ) : ?>
					<input type="text" class="sitestaffr-ws-panel-word<?php echo 0 === $sitestaffr_i ? ' is-main' : ''; ?>" data-panel-word="<?php echo esc_attr( $sitestaffr_key ); ?>" maxlength="<?php echo (int) SiteStaffr_Panel_Look::WORD_LIMITS[ $sitestaffr_key ]; ?>" aria-label="<?php echo esc_attr( 0 === $sitestaffr_i ? $text : sprintf( /* translators: %s: the button's name, e.g. Talk button */ __( '%s, second line', 'sitestaffr' ), $text ) ); ?>" />
				<?php endforeach; ?>
			</div>
			<?php if ( $sitestaffr_panel_lang ) : // The main language's word, under the box while the second language is edited. ?>
				<span class="sitestaffr-ws-panel-was" data-panel-was="<?php echo esc_attr( implode( ' ', $keys ) ); ?>" hidden></span>
			<?php endif; ?>
		</div>
	</div>
	<?php
};

/**
 * "Words for English (main) | Español 12 pages | Português 4 pages" (#703 mockup 2, #766 mockup 6): one
 * switch for the greeting, the Talk and Type buttons and the common questions. Each other language's words
 * are hidden controls beside it, which the script publishes with the rest; the hint says what an empty box
 * does, for the language shown.
 */
$sitestaffr_panel_language_row = static function () use ( $sitestaffr_panel_lang, $settings, $sitestaffr_panel_where ) {
	$english = SiteStaffr_Page_Language::labels();
	$names  = $sitestaffr_panel_lang['names'];
	$main   = $sitestaffr_panel_lang['main'];
	$others = $sitestaffr_panel_lang['others'];
	$counts = $sitestaffr_panel_lang['counts'];
	$listed = array();
	foreach ( $others as $sitestaffr_lang ) {
		$listed[] = $english[ $sitestaffr_lang ];
	}
	$last = array_pop( $listed );
	$main_hint = sprintf(
		/* translators: 1: the site's main language, e.g. English, 2: its other languages, e.g. Spanish or Spanish, French, 3: the last other language, e.g. Portuguese */
		$listed ? __( 'Your site has pages in %1$s, %2$s and %3$s. Visitors see the words for the page they are on. A box left empty shows SiteStaffr’s own words in that language, in gray.', 'sitestaffr' ) : __( 'Your site has pages in %1$s and %3$s. Visitors see the words for the page they are on. A box left empty shows SiteStaffr’s own %3$s, in gray.', 'sitestaffr' ),
		$english[ $main ],
		implode( ', ', $listed ),
		$last
	);
	?>
	<div class="sitestaffr-ws-panel-row sitestaffr-ws-panel-row--top sitestaffr-ws-panel-langrow" data-panel-field="panel_language"<?php $sitestaffr_panel_where( 'first', 'greeting modes questions' ); ?>
		data-panel-lang-was="<?php echo esc_attr( /* translators: 1: a language's name, e.g. English, 2: its words, e.g. Talk · Speak, hands-free */ __( '%1$s: %2$s', 'sitestaffr' ) ); ?>"
		data-panel-lang-showing="<?php echo esc_attr( /* translators: %s: a language's name, e.g. Español */ __( 'Showing: %s', 'sitestaffr' ) ); ?>">
		<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_lang"><?php esc_html_e( 'Words for', 'sitestaffr' ); ?></span></div>
		<div>
			<div class="sitestaffr-ws-seg" role="group" aria-labelledby="sitestaffr-label-panel_lang" data-panel-lang-seg>
				<button type="button" data-panel-lang-hint="<?php echo esc_attr( $main_hint ); ?>" data-panel-lang="" aria-pressed="true"><?php echo esc_html( $names[ $main ] ); ?> <small><?php esc_html_e( '(main)', 'sitestaffr' ); ?></small></button>
				<?php
				foreach ( $others as $sitestaffr_lang ) :
					$count = isset( $counts[ $sitestaffr_lang ] ) ? (int) $counts[ $sitestaffr_lang ] : 0;
					$hint  = 1 === count( $others ) ? $main_hint : sprintf(
						/* translators: 1: a language, e.g. Portuguese (twice), 2: another language whose words work the same way, e.g. Spanish */
						__( 'Visitors on your %1$s pages see SiteStaffr’s own %1$s. Type your own words here to replace it, the same as %2$s.', 'sitestaffr' ),
						$english[ $sitestaffr_lang ],
						$english[ $sitestaffr_lang === $others[0] ? $others[1] : $others[0] ]
					);
					?>
					<button type="button" lang="<?php echo esc_attr( $sitestaffr_lang ); ?>" data-panel-lang-hint="<?php echo esc_attr( $hint ); ?>" data-panel-lang="<?php echo esc_attr( $sitestaffr_lang ); ?>" aria-pressed="false"><?php echo esc_html( $names[ $sitestaffr_lang ] ); ?><?php if ( $count > 0 ) : ?> <small><?php echo esc_html( sprintf( /* translators: %d: how many pages */ _n( '%d page', '%d pages', $count, 'sitestaffr' ), $count ) ); ?></small><?php endif; ?></button>
				<?php endforeach; ?>
			</div>
			<p class="sitestaffr-ws-panel-langhint"><?php echo esc_html( $main_hint ); ?></p>
		</div>
		<?php foreach ( $others as $sitestaffr_lang ) : ?>
			<?php foreach ( SiteStaffr_Panel_Look::language_values( $settings, $sitestaffr_lang ) as $sitestaffr_key => $sitestaffr_value ) : ?>
				<input type="hidden" data-panel-control="<?php echo esc_attr( $sitestaffr_key ); ?>" value="<?php echo esc_attr( $sitestaffr_value ); ?>" />
			<?php endforeach; ?>
		<?php endforeach; ?>
	</div>
	<?php
};

$sitestaffr_panel_start_options = array(
	'talk_type'   => __( 'Talk and type', 'sitestaffr' ),
	'voice_first' => __( 'Voice first', 'sitestaffr' ),
);
// Main actions is Quick Sheet's first screen: offered with Quick Sheet, or while it is the setting.
if ( $sitestaffr_panel_sheet_ok || 'main_actions' === $sitestaffr_panel_resolved['panel_start'] ) {
	$sitestaffr_panel_start_options['main_actions'] = __( 'Main actions', 'sitestaffr' );
}

// Common questions (#598): the owner's own, up to three, first.
$sitestaffr_panel_q_lines = SiteStaffr_Panel_Look::SUGGESTED === $sitestaffr_panel_resolved['panel_questions']
	? array()
	: array_values( array_filter( array_map( 'trim', explode( "\n", (string) $sitestaffr_panel_resolved['panel_questions'] ) ), 'strlen' ) );
// Open spots fill with what visitors ask most (#622, round 1 mockup 9): the line-up, what shows now, and when it last changed.
$sitestaffr_panel_q_auto    = class_exists( 'SiteStaffr_Panel_Questions' ) ? SiteStaffr_Panel_Questions::candidates() : array();
$sitestaffr_panel_q_hidden  = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $sitestaffr_panel_resolved['panel_questions_hidden'] ) ), 'strlen' ) );
// The originals of most asked ones the owner kept and reworded: they never fill a spot again.
$sitestaffr_panel_q_kept    = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $sitestaffr_panel_resolved['panel_questions_kept'] ) ), 'strlen' ) );
$sitestaffr_panel_q_fill_on = 'off' !== $sitestaffr_panel_resolved['panel_questions_fill'];
$sitestaffr_panel_q_shown   = ( $sitestaffr_panel_q_fill_on && class_exists( 'SiteStaffr_Panel_Questions' ) ) ? SiteStaffr_Panel_Questions::fill( array_slice( $sitestaffr_panel_q_lines, 0, 3 ), $sitestaffr_panel_q_auto, array_merge( $sitestaffr_panel_q_hidden, $sitestaffr_panel_q_kept ) ) : array();
$sitestaffr_panel_q_asked   = in_array( 'visitors', array_column( $sitestaffr_panel_q_auto, 'source' ), true );
$sitestaffr_panel_q_changed = class_exists( 'SiteStaffr_Panel_Questions' ) ? SiteStaffr_Panel_Questions::changed_at() : 0;

// The Call us button (Workshop, Main actions) is the business phone: not a setting, shown with where to change it.
$sitestaffr_panel_business = get_option( 'sitestaffr_settings', array() );
$sitestaffr_panel_phone    = ( is_array( $sitestaffr_panel_business ) && isset( $sitestaffr_panel_business['business_phone'] ) && is_string( $sitestaffr_panel_business['business_phone'] ) ) ? trim( $sitestaffr_panel_business['business_phone'] ) : '';
$sitestaffr_panel_phone_at = admin_url( 'admin.php?page=sitestaffr-settings#business_phone' );

// The brand window's values: the Brand colors, the Brand icon in use, its logo and the WordPress one.
$sitestaffr_panel_brand_data = array(
	'colors'   => array_values( isset( $sitestaffr_panel_stored['colors'] ) ? (array) $sitestaffr_panel_stored['colors'] : array() ),
	'icon'     => (string) ( isset( $sitestaffr_panel_stored['icon_id'] ) ? absint( $sitestaffr_panel_stored['icon_id'] ) : 0 ),
	'logo'     => $sitestaffr_panel_logo,
	'siteLogo' => SiteStaffr_Panel_Look::icon_url( 0 ),
);

// The look pictures: the visitor panel's own files, in small frames of their own (admin-panel-settings.js).
$sitestaffr_panel_thumbs = array(
	'css'        => array(
		SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-chat-panel.css?ver=' . SITESTAFFR_VERSION,
		SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-panel-looks.css?ver=' . SITESTAFFR_VERSION,
	),
	'js'         => SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-panel.js?ver=' . SITESTAFFR_VERSION,
	'render'     => $sitestaffr_panel_render,
	'siteRadius' => SiteStaffr_Panel_Look::site_radius(),
	'logo'       => $sitestaffr_panel_logo,
);

// Fine-tune by where it shows (#609, round 3 mockups 2 and 3). The four groups, and the parts of the
// preview an owner can click or pick by name: name, where it shows, and the group it opens in.
$sitestaffr_panel_groups = array(
	'window' => __( 'Whole window', 'sitestaffr' ),
	'first'  => __( 'First screen', 'sitestaffr' ),
	'convo'  => __( 'Conversation', 'sitestaffr' ),
	// On computers sits here too (#626): Floating window or Side panel.
	'phones' => __( 'Computers and phones', 'sitestaffr' ),
);
$sitestaffr_panel_parts = array(
	'panel'     => array( __( 'Window', 'sitestaffr' ), 'window', __( 'Every screen', 'sitestaffr' ) ),
	'header'    => array( __( 'Header', 'sitestaffr' ), 'window', __( 'Every screen', 'sitestaffr' ) ),
	'greeting'  => array( __( 'Greeting', 'sitestaffr' ), 'first', __( 'First screen', 'sitestaffr' ) ),
	'modes'     => array( __( 'Talk and Type', 'sitestaffr' ), 'first', __( 'First screen', 'sitestaffr' ) ),
	'questions' => array( __( 'Questions', 'sitestaffr' ), 'first', __( 'First screen', 'sitestaffr' ) ),
	'messages'  => array( __( 'Messages', 'sitestaffr' ), 'convo', __( 'Conversation', 'sitestaffr' ) ),
	'phones'    => array( __( 'On phones', 'sitestaffr' ), 'phones', __( 'Phones only', 'sitestaffr' ) ),
);

// The font list (#609): Like my site (named for the theme's font), the theme's other fonts, then Clean,
// Serif and Mono, which every device has. value => array( name, stack for the sample ).
$sitestaffr_panel_fonts = array( 'site' => array( '' !== $sitestaffr_panel_font ? $sitestaffr_panel_font : __( 'Like my site', 'sitestaffr' ), 'inherit' ) );
// The site's body text font beside its heading font (#820), when Match my site read a different one.
if ( '' !== $sitestaffr_panel_text && strtolower( $sitestaffr_panel_text ) !== strtolower( $sitestaffr_panel_font ) ) {
	$sitestaffr_panel_fonts['text'] = array( $sitestaffr_panel_text, SiteStaffr_Panel_Look::font_stack( 'text' ) );
}
foreach ( SiteStaffr_Panel_Look::site_fonts() as $sitestaffr_slug => $sitestaffr_font ) {
	$sitestaffr_panel_fonts[ 'f-' . $sitestaffr_slug ] = $sitestaffr_font;
}
$sitestaffr_panel_fonts['clean'] = array( __( 'Clean', 'sitestaffr' ), 'ui-sans-serif, -apple-system, "Segoe UI", Roboto, Arial, sans-serif' );
$sitestaffr_panel_fonts['serif'] = array( __( 'Serif', 'sitestaffr' ), SiteStaffr_Panel_Look::FONT_STACKS['serif'] );
$sitestaffr_panel_fonts['mono']  = array( __( 'Mono', 'sitestaffr' ), SiteStaffr_Panel_Look::FONT_STACKS['mono'] );

// Each look's own words, shown as the placeholders an empty box keeps (sitestaffr-panel.js draws them).
$sitestaffr_panel_short = SiteStaffr_Panel_Look::short_name( html_entity_decode( SiteStaffr_Widget_Settings_Provider::chat_title(), ENT_QUOTES, 'UTF-8' ) );
$sitestaffr_panel_words = array(
	'front_desk'  => array( 'Hi! How can we help?', 'Talk', 'Speak, hands-free', 'Type', 'Chat by text' ),
	'concierge'   => array( 'Good morning. / Good afternoon.', 'Speak with us', 'A short voice conversation', 'Write to us', 'Ask by text, at your pace' ),
	'workshop'    => array( '', 'Talk', 'Hands full? Just talk.', 'Text', 'Type it out.' ),
	'quick_sheet' => array( '', 'Talk to us', 'Voice, hands-free', 'Ask a question', 'Type it, get an answer now' ),
	'talk_now'    => array( 'Talk to ' . $sitestaffr_panel_short, 'Tap to talk', '', '', '' ),
	'poster'      => array( 'Hi! How can we help?', 'Talk to us', 'Speak, hands-free', 'Type to us', 'Chat by text' ),
	'blueprint'   => array( 'Hi! How can we help?', 'Talk', 'Speak, hands-free', 'Type', 'Chat by text' ),
	'sketch'      => array( 'Hi! How can we help?', 'Talk', 'Speak, hands-free', 'Type', 'Chat by text' ),
	'lobby'       => array( 'Good morning. How can we help?', 'Talk', 'By voice', 'Type', 'By text' ),
	'atrium'      => array( 'How can we help?', 'Talk', 'By voice', 'Type', 'By text' ),
);
foreach ( $sitestaffr_panel_words as $sitestaffr_key => $sitestaffr_words ) {
	$sitestaffr_panel_words[ $sitestaffr_key ] = array_combine( array_keys( SiteStaffr_Panel_Look::WORD_LIMITS ), $sitestaffr_words );
}

$sitestaffr_panel_changes = count( SiteStaffr_Panel_Look::changes( $settings ) );
$sitestaffr_panel_font_on = 'clean' === $sitestaffr_panel_resolved['panel_font']
	? __( 'Clean', 'sitestaffr' )
	: ( '' !== $sitestaffr_panel_font ? $sitestaffr_panel_font : __( 'Like your site', 'sitestaffr' ) );
?>
<div class="sitestaffr-ws-panel" data-autosave-skip
	data-panel-looks="<?php echo esc_attr( wp_json_encode( SiteStaffr_Panel_Look::LOOKS ) ); ?>"
	data-panel-settings="<?php echo esc_attr( wp_json_encode( array_merge( $sitestaffr_panel_resolved, $sitestaffr_panel_lang ? array_merge( ...array_map( static function ( $sitestaffr_lang ) use ( $settings ) { return SiteStaffr_Panel_Look::language_values( $settings, $sitestaffr_lang ); }, $sitestaffr_panel_lang['others'] ) ) : array(), array( 'panel_overrides' => implode( ',', $sitestaffr_panel_yours ) ) ) ) ); ?>"
	<?php if ( $sitestaffr_panel_lang ) : ?>
	data-panel-language="<?php echo esc_attr( wp_json_encode( $sitestaffr_panel_lang ) ); ?>"
	<?php endif; ?>
	data-panel-brand="<?php echo esc_attr( $sitestaffr_panel_brand ); ?>"
	data-panel-brand-data="<?php echo esc_attr( wp_json_encode( $sitestaffr_panel_brand_data ) ); ?>"
	data-panel-enabled="<?php echo $sitestaffr_panel_enabled ? '1' : '0'; ?>"
	data-panel-thumbs="<?php echo esc_attr( wp_json_encode( $sitestaffr_panel_thumbs ) ); ?>">

	<div class="sitestaffr-ws-panel-pick">
		<h4 class="sitestaffr-ws-panel-h" id="sitestaffr-label-panel_look"><?php esc_html_e( 'Look', 'sitestaffr' ); ?></h4>
		<div class="sitestaffr-ws-panel-cards" role="group" aria-labelledby="sitestaffr-label-panel_look">
			<?php foreach ( $sitestaffr_panel_looks as $sitestaffr_key => $sitestaffr_look ) : ?>
				<?php $sitestaffr_on = $sitestaffr_key === $sitestaffr_panel_live_look; ?>
				<div class="sitestaffr-ws-panel-card<?php echo $sitestaffr_on ? ' is-active' : ''; ?>">
					<span class="sitestaffr-ws-panel-thumb" data-panel-thumb="<?php echo esc_attr( $sitestaffr_key ); ?>" aria-hidden="true"></span>
					<button type="button" class="sitestaffr-ws-panel-look<?php echo $sitestaffr_on ? ' is-active' : ''; ?>" data-panel-look="<?php echo esc_attr( $sitestaffr_key ); ?>" aria-pressed="<?php echo $sitestaffr_on ? 'true' : 'false'; ?>">
						<span class="sitestaffr-ws-panel-live" data-panel-live-tag <?php echo $sitestaffr_on && $sitestaffr_panel_enabled ? '' : 'hidden'; ?>><?php esc_html_e( 'Live', 'sitestaffr' ); ?></span>
						<b data-panel-look-name><?php echo esc_html( $sitestaffr_look[0] ); ?></b>
						<small><?php echo esc_html( $sitestaffr_look[1] ); ?></small>
					</button>
				</div>
			<?php endforeach; ?>
		</div>

		<?php // Color, logo and font: one row, and Edit opens them in a window (mockup 1). ?>
		<div class="sitestaffr-ws-panel-brand" data-panel-site
			data-panel-site-from="<?php esc_attr_e( 'From your site', 'sitestaffr' ); ?>"
			data-panel-site-own="<?php esc_attr_e( 'Your color', 'sitestaffr' ); ?>"
			data-panel-font-clean="<?php esc_attr_e( 'Clean', 'sitestaffr' ); ?>"
			data-panel-font-site="<?php echo esc_attr( '' !== $sitestaffr_panel_font ? $sitestaffr_panel_font : __( 'Like your site', 'sitestaffr' ) ); ?>">
			<span class="sitestaffr-ws-panel-swatch" data-panel-site-swatch style="<?php echo esc_attr( 'background:' . SiteStaffr_Panel_Look::brand( $settings ) ); ?>"></span>
			<img class="sitestaffr-ws-panel-site-logo" data-panel-site-logo src="<?php echo esc_url( $sitestaffr_panel_logo ); ?>" alt="" <?php echo '' !== $sitestaffr_panel_logo ? '' : 'hidden'; ?> />
			<span class="sitestaffr-ws-panel-brand-text">
				<b><?php esc_html_e( 'Color, logo and font', 'sitestaffr' ); ?></b>
				<small data-panel-site-text><?php echo esc_html( ( 'site' === $sitestaffr_panel_color ? __( 'From your site', 'sitestaffr' ) : __( 'Your color', 'sitestaffr' ) ) . ' · ' . $sitestaffr_panel_font_on ); ?></small>
			</span>
			<button type="button" class="button" data-panel-brand-open aria-haspopup="dialog"><?php esc_html_e( 'Edit', 'sitestaffr' ); ?></button>
		</div>
	</div>

	<?php require SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/panel-preview.php'; ?>

	<details class="sitestaffr-ws-panel-fold" data-panel-fold
		data-panel-part-groups="<?php echo esc_attr( wp_json_encode( array_map( static function ( $part ) { return $part[1]; }, $sitestaffr_panel_parts ) ) ); ?>"
		data-panel-group-names="<?php echo esc_attr( wp_json_encode( $sitestaffr_panel_groups ) ); ?>"
		data-panel-words="<?php echo esc_attr( wp_json_encode( $sitestaffr_panel_words ) ); ?>"
		data-panel-no-word="<?php esc_attr_e( 'Not on this look', 'sitestaffr' ); ?>"
		data-panel-aa-dark="<?php esc_attr_e( 'Dark text, easy to read', 'sitestaffr' ); ?>"
		data-panel-aa-light="<?php esc_attr_e( 'Light text, easy to read', 'sitestaffr' ); ?>"
		data-panel-aa-reads="<?php echo esc_attr( /* translators: %s: a contrast ratio, e.g. 7.2 */ __( 'Reads at %s to 1', 'sitestaffr' ) ); ?>"
		data-panel-text-refused="<?php echo esc_attr( /* translators: %s: a contrast ratio under 4.5, e.g. 2.4 */ __( 'Hard to read here (%s to 1). Visitors keep the automatic text until you pick a color with more contrast.', 'sitestaffr' ) ); ?>"
		data-panel-swatch-main="<?php esc_attr_e( 'Main color', 'sitestaffr' ); ?>"
		data-panel-fold-none="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Front Desk */ __( 'Same as %s', 'sitestaffr' ) ); ?>"
		data-panel-fold-one="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Workshop */ __( '1 change from %s', 'sitestaffr' ) ); ?>"
		data-panel-fold-many="<?php echo esc_attr( /* translators: 1: how many settings the owner changed, 2 or more, 2: name of the look, e.g. Workshop */ __( '%1$s changes from %2$s', 'sitestaffr' ) ); ?>"
		data-panel-back-text="<?php echo esc_attr( /* translators: %s: name of the look, e.g. Workshop */ __( 'Back to %s', 'sitestaffr' ) ); ?>">
		<summary>
			<span class="sitestaffr-ws-panel-fold-title"><?php esc_html_e( 'Fine-tune', 'sitestaffr' ); ?></span>
			<span class="sitestaffr-ws-panel-fold-count" data-panel-fold-count>
				<?php
				if ( 0 === $sitestaffr_panel_changes ) {
					/* translators: %s: name of the look, e.g. Front Desk */
					echo esc_html( sprintf( __( 'Same as %s', 'sitestaffr' ), $sitestaffr_panel_look_name ) );
				} elseif ( 1 === $sitestaffr_panel_changes ) {
					/* translators: %s: name of the look, e.g. Workshop */
					echo esc_html( sprintf( __( '1 change from %s', 'sitestaffr' ), $sitestaffr_panel_look_name ) );
				} else {
					/* translators: 1: how many settings the owner changed, 2 or more, 2: name of the look, e.g. Workshop */
					echo esc_html( sprintf( __( '%1$s changes from %2$s', 'sitestaffr' ), $sitestaffr_panel_changes, $sitestaffr_panel_look_name ) );
				}
				?>
			</span>
			<?php // The one way back: inside the summary row, so it is beside the count; its click never toggles the fold. ?>
			<button type="button" class="button-link sitestaffr-ws-panel-back" data-panel-back <?php echo $sitestaffr_panel_changes ? '' : 'hidden'; ?>><?php echo esc_html( sprintf( /* translators: %s: name of the look, e.g. Workshop */ __( 'Back to %s', 'sitestaffr' ), $sitestaffr_panel_look_name ) ); ?></button>
		</summary>

		<div class="sitestaffr-ws-panel-fold-body">
			<?php // Round 3 (#609): mockup 3's way in (click a part of the preview, or its name here), mockup 2's four groups for what opens. ?>
			<p class="sitestaffr-ws-panel-hint">
				<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 11V5.5a1.5 1.5 0 0 1 3 0V11"/><path d="M12 10.5V9a1.5 1.5 0 0 1 3 0v2"/><path d="M15 10.5a1.5 1.5 0 0 1 3 0V15a6 6 0 0 1-6 6h-1a6 6 0 0 1-5-2.7L3.5 14a1.5 1.5 0 0 1 2.4-1.8L9 15"/></svg>
				<?php esc_html_e( 'Click any part of the preview to change it.', 'sitestaffr' ); ?>
			</p>
			<div class="sitestaffr-ws-panel-parts" role="group" aria-label="<?php esc_attr_e( 'Parts of the chat window', 'sitestaffr' ); ?>" data-panel-parts-row>
				<?php foreach ( $sitestaffr_panel_parts as $sitestaffr_part => $sitestaffr_part_info ) : ?>
					<button type="button" class="sitestaffr-ws-panel-part" data-panel-part="<?php echo esc_attr( $sitestaffr_part ); ?>" data-panel-part-where="<?php echo esc_attr( $sitestaffr_part_info[2] ); ?>" aria-pressed="false"><?php echo esc_html( $sitestaffr_part_info[0] ); ?></button>
				<?php endforeach; ?>
			</div>

			<div class="sitestaffr-ws-panel-tabs" role="group" aria-label="<?php esc_attr_e( 'Where it shows', 'sitestaffr' ); ?>">
				<?php foreach ( $sitestaffr_panel_groups as $sitestaffr_group => $sitestaffr_group_name ) : ?>
					<button type="button" class="sitestaffr-ws-panel-tab" data-panel-group="<?php echo esc_attr( $sitestaffr_group ); ?>" aria-pressed="<?php echo 'window' === $sitestaffr_group ? 'true' : 'false'; ?>">
						<span class="sitestaffr-ws-panel-scr sitestaffr-ws-panel-scr--<?php echo esc_attr( $sitestaffr_group ); ?>" aria-hidden="true"></span>
						<span class="sitestaffr-ws-panel-tab-name"><?php echo esc_html( $sitestaffr_group_name ); ?></span>
						<span class="sitestaffr-ws-panel-tab-count" data-panel-group-count hidden></span>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="sitestaffr-ws-panel-pane" data-panel-pane>
				<h5 class="sitestaffr-ws-panel-part-title" data-panel-part-title hidden><span data-panel-part-name></span> <small data-panel-part-where-text></small></h5>

				<?php
				// Whole window (#609, mockup 1): any color, with the look's own as the first choices.
				$sitestaffr_panel_color_row(
					'panel_bg_color',
					__( 'Background', 'sitestaffr' ),
					array(
						'light'  => array( __( 'Light', 'sitestaffr' ), 'light' ),
						'tinted' => array( __( 'Tinted', 'sitestaffr' ), 'tinted' ),
						'dark'   => array( __( 'Dark', 'sitestaffr' ), 'dark' ),
					),
					'window',
					'panel',
					'panel_background'
				);
				$sitestaffr_panel_color_row(
					'panel_header',
					__( 'Header', 'sitestaffr' ),
					array(
						''     => array( __( 'Like the look', 'sitestaffr' ), 'look' ),
						'main' => array( __( 'Main color', 'sitestaffr' ), 'main' ),
					),
					'window',
					'header'
				);
				$sitestaffr_panel_color_row( 'panel_buttons', __( 'Buttons', 'sitestaffr' ), array( '' => array( __( 'Main color', 'sitestaffr' ), 'main' ) ), 'window', 'modes' );
				$sitestaffr_panel_color_row( 'panel_text', __( 'Text', 'sitestaffr' ), array( '' => array( __( 'Automatic', 'sitestaffr' ), 'auto' ) ), 'window', 'panel' );
				?>
				<?php // Corners in any size, 0 to 24 px; Like my site follows the theme (#609). Square, Soft and Round are 2, 10 and 20 px. ?>
				<div class="sitestaffr-ws-panel-row" data-panel-field="panel_corners"<?php $sitestaffr_panel_where( 'window', 'panel' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_corners"><?php esc_html_e( 'Corners', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-panel-corners" role="group" aria-labelledby="sitestaffr-label-panel_corners" data-panel-seg="panel_corners" data-panel-site-radius="<?php echo (int) SiteStaffr_Panel_Look::site_radius(); ?>">
						<button type="button" class="sitestaffr-ws-panel-pill" data-value="site" aria-pressed="false"><?php esc_html_e( 'Like my site', 'sitestaffr' ); ?></button>
						<span class="sitestaffr-ws-panel-range">
							<i class="is-square" aria-hidden="true"></i>
							<input type="range" min="0" max="24" step="1" data-panel-corners-range aria-label="<?php esc_attr_e( 'Corner size in pixels', 'sitestaffr' ); ?>" />
							<i class="is-round" aria-hidden="true"></i>
							<output data-panel-corners-out></output>
						</span>
					</div>
					<input type="hidden" data-panel-control="panel_corners" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_corners'] ); ?>" />
				</div>

				<?php // The font list: the theme's own fonts first, then three that every device has (#609). Nothing is downloaded. ?>
				<div class="sitestaffr-ws-panel-row sitestaffr-ws-panel-row--top" data-panel-field="panel_font"<?php $sitestaffr_panel_where( 'window', 'panel' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_font_list"><?php esc_html_e( 'Font', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-panel-fonts" role="group" aria-labelledby="sitestaffr-label-panel_font_list" data-panel-seg="panel_font">
						<?php foreach ( $sitestaffr_panel_fonts as $sitestaffr_value => $sitestaffr_font ) : ?>
							<button type="button" data-value="<?php echo esc_attr( $sitestaffr_value ); ?>" aria-pressed="false"><b style="<?php echo esc_attr( 'font-family:' . $sitestaffr_font[1] ); ?>">Aa</b><small><?php echo esc_html( $sitestaffr_font[0] ); ?></small></button>
						<?php endforeach; ?>
					</div>
				</div>

				<?php
				// The business name and the greeting in the site's heading font (#820), offered once Match my site knows it.
				if ( '' !== $sitestaffr_panel_font ) {
					$sitestaffr_panel_seg(
						'panel_heading',
						__( 'Headings', 'sitestaffr' ),
						array(
							'same' => __( 'Same as text', 'sitestaffr' ),
							/* translators: %s: the site's heading font, e.g. Fraunces */
							'site' => sprintf( __( 'Like my site (%s)', 'sitestaffr' ), $sitestaffr_panel_font ),
						),
						$sitestaffr_panel_resolved['panel_heading'],
						'window',
						'header greeting'
					);
				} else {
					?>
					<input type="hidden" data-panel-control="panel_heading" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_heading'] ); ?>" />
					<?php
				}
				?>

				<div class="sitestaffr-ws-panel-row"<?php $sitestaffr_panel_where( 'window', 'panel header' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name"><?php esc_html_e( 'Logo, color and font', 'sitestaffr' ); ?></span></div>
					<p class="sitestaffr-ws-panel-link">
						<?php
						/* translators: %s: the name of the row above the looks, "Color, logo and font" */
						echo wp_kses( sprintf( __( 'In %s', 'sitestaffr' ), '<b>' . esc_html__( 'Color, logo and font', 'sitestaffr' ) . '</b>' ), array( 'b' => array() ) );
						?>
						<button type="button" class="button" data-panel-brand-open aria-haspopup="dialog"><?php esc_html_e( 'Edit', 'sitestaffr' ); ?></button>
					</p>
				</div>

				<?php
				// First screen.
				$sitestaffr_panel_seg( 'panel_start', __( 'Opens on', 'sitestaffr' ), $sitestaffr_panel_start_options, $sitestaffr_panel_resolved['panel_start'], 'first', 'greeting modes' );
				?>
				<?php // Atrium's welcome picture (#820, mockup 4): optional, from the Media Library; the script shows the row on Atrium only. ?>
				<div class="sitestaffr-ws-panel-row" data-panel-field="panel_picture" data-panel-picture-row<?php $sitestaffr_panel_where( 'first', 'header' ); ?> <?php echo 'atrium' === $sitestaffr_panel_resolved['panel_look'] ? '' : 'hidden'; ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_picture"><?php esc_html_e( 'Welcome picture', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-panel-picture">
						<span class="sitestaffr-ws-panel-picture-thumb" data-panel-picture-thumb aria-hidden="true"<?php echo '' !== $sitestaffr_panel_pic_url ? ' style="' . esc_attr( 'background-image:url("' . esc_url( $sitestaffr_panel_pic_url ) . '")' ) . '"' : ' hidden'; ?>></span>
						<button type="button" class="button" data-panel-picture-choose aria-describedby="sitestaffr-label-panel_picture" data-panel-media-title="<?php esc_attr_e( 'Welcome picture', 'sitestaffr' ); ?>" data-panel-media-button="<?php esc_attr_e( 'Use this picture', 'sitestaffr' ); ?>" data-panel-text-choose="<?php esc_attr_e( 'Choose a picture', 'sitestaffr' ); ?>" data-panel-text-replace="<?php esc_attr_e( 'Replace', 'sitestaffr' ); ?>"><?php echo esc_html( '' !== $sitestaffr_panel_pic_url ? __( 'Replace', 'sitestaffr' ) : __( 'Choose a picture', 'sitestaffr' ) ); ?></button>
						<button type="button" class="button-link" data-panel-picture-remove <?php echo '' !== $sitestaffr_panel_pic_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'sitestaffr' ); ?></button>
						<p class="description"><?php esc_html_e( 'Optional. A wide photo of your place or your work, across the top of the first screen.', 'sitestaffr' ); ?></p>
					</div>
					<input type="hidden" data-panel-control="panel_picture" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_picture'] ); ?>" data-panel-picture-url="<?php echo esc_url( $sitestaffr_panel_pic_url ); ?>" />
				</div>
				<?php

				// The owner's words (#609, mockup 4). They never change with a look, like the questions.
				if ( $sitestaffr_panel_lang ) {
					$sitestaffr_panel_language_row();
				}
				$sitestaffr_panel_word_row( __( 'Greeting', 'sitestaffr' ), array( 'panel_greeting' ), 'greeting' );
				$sitestaffr_panel_word_row( __( 'Talk button', 'sitestaffr' ), array( 'panel_talk', 'panel_talk_note' ), 'modes' );
				$sitestaffr_panel_word_row( __( 'Type button', 'sitestaffr' ), array( 'panel_type', 'panel_type_note' ), 'modes' );
				?>
				<?php // Main action is gone (#598): every choice drew Call. Workshop and Main actions show the number it calls and where to change it (the script keeps `hidden` true). ?>
				<div class="sitestaffr-ws-panel-row" data-panel-call-line<?php $sitestaffr_panel_where( 'first', 'modes' ); ?> <?php echo ( 'main_actions' === $sitestaffr_panel_resolved['panel_start'] || 'workshop' === $sitestaffr_panel_resolved['panel_look'] ) ? '' : 'hidden'; ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name"><?php esc_html_e( 'Call us button', 'sitestaffr' ); ?></span></div>
					<p class="sitestaffr-ws-panel-call">
						<?php if ( '' !== $sitestaffr_panel_phone ) : ?>
							<?php
							/* translators: %s: the business phone number */
							echo wp_kses( sprintf( __( '%s, from your business details', 'sitestaffr' ), '<b>' . esc_html( $sitestaffr_panel_phone ) . '</b>' ), array( 'b' => array() ) );
							?>
							<a href="<?php echo esc_url( $sitestaffr_panel_phone_at ); ?>"><?php esc_html_e( 'Change', 'sitestaffr' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'No phone number yet, so visitors see no Call us button.', 'sitestaffr' ); ?>
							<a href="<?php echo esc_url( $sitestaffr_panel_phone_at ); ?>"><?php esc_html_e( 'Add one', 'sitestaffr' ); ?></a>
						<?php endif; ?>
					</p>
				</div>

				<?php // "Visitors can" is a view onto #fixed_mode (Fixed Widget), which owns the site's mode: Publish writes it there and that section's own autosave saves it (decision 3). Once the new panel is on, the Fixed Widget row is hidden (Task 7.4), so this is the only visible control for it. ?>
				<div class="sitestaffr-ws-panel-row" data-panel-field="mode"<?php $sitestaffr_panel_where( 'first', 'modes' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-mode"><?php esc_html_e( 'Visitors can', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-seg" role="group" aria-labelledby="sitestaffr-label-mode" data-panel-mode data-value="<?php echo esc_attr( $sitestaffr_panel_mode ); ?>" data-panel-voice-owned="<?php esc_attr_e( 'Talk only', 'sitestaffr' ); ?>" <?php echo $sitestaffr_panel_owns_mode ? 'data-panel-owns-mode="1"' : ''; ?>>
						<button type="button" data-value="both" aria-pressed="<?php echo 'both' === $sitestaffr_panel_mode ? 'true' : 'false'; ?>"><?php esc_html_e( 'Talk or type', 'sitestaffr' ); ?></button>
						<button type="button" data-value="text" aria-pressed="<?php echo 'text' === $sitestaffr_panel_mode ? 'true' : 'false'; ?>"><?php esc_html_e( 'Type only', 'sitestaffr' ); ?></button>
						<?php // Talk only stays a choice once the Fixed Widget row is hidden; before that it is shown only while it is the site's mode. ?>
						<button type="button" data-value="voice" aria-pressed="<?php echo 'voice' === $sitestaffr_panel_mode ? 'true' : 'false'; ?>" <?php echo ( $sitestaffr_panel_owns_mode || 'voice' === $sitestaffr_panel_mode ) ? '' : 'hidden'; ?>><?php echo esc_html( $sitestaffr_panel_owns_mode ? __( 'Talk only', 'sitestaffr' ) : __( 'Talk only (set in Fixed Widget)', 'sitestaffr' ) ); ?></button>
					</div>
				</div>

				<div class="sitestaffr-ws-panel-row sitestaffr-ws-panel-row--top" data-panel-field="panel_questions"<?php $sitestaffr_panel_where( 'first', 'questions' ); ?>>
					<?php $sitestaffr_panel_label( 'panel_questions', __( 'Common questions', 'sitestaffr' ) ); ?>
					<div class="sitestaffr-ws-panel-questions" role="group" aria-labelledby="sitestaffr-label-panel_questions"
						data-panel-questions data-panel-q-auto="<?php echo esc_attr( wp_json_encode( array_values( $sitestaffr_panel_q_auto ) ) ); ?>"
						data-panel-q-label="<?php echo esc_attr( /* translators: %d: 1, 2 or 3 */ __( 'Question %d', 'sitestaffr' ) ); ?>"
						data-panel-q-remove-label="<?php echo esc_attr( /* translators: %s: the question */ __( 'Remove question: %s', 'sitestaffr' ) ); ?>"
						data-panel-q-keep-label="<?php echo esc_attr( /* translators: %s: the question */ __( 'Keep as yours: %s', 'sitestaffr' ) ); ?>"
						data-panel-q-hide-label="<?php echo esc_attr( /* translators: %s: the question */ __( 'Hide: %s', 'sitestaffr' ) ); ?>"
						data-panel-q-keep-text="<?php esc_attr_e( 'Keep', 'sitestaffr' ); ?>"
						data-panel-q-tag-own="<?php esc_attr_e( 'Yours', 'sitestaffr' ); ?>"
						data-panel-q-tag-asked="<?php esc_attr_e( 'Most asked', 'sitestaffr' ); ?>"
						data-panel-q-tag-site="<?php esc_attr_e( 'From your site', 'sitestaffr' ); ?>"
						data-panel-q-site-note="<?php esc_attr_e( 'until visitors ask more', 'sitestaffr' ); ?>"
						data-panel-q-count-one="<?php echo esc_attr( /* translators: %d: how many conversations */ _n( '%d conversation', '%d conversations', 1, 'sitestaffr' ) ); ?>"
						data-panel-q-count-many="<?php echo esc_attr( /* translators: %d: how many conversations */ _n( '%d conversation', '%d conversations', 2, 'sitestaffr' ) ); ?>"
						data-panel-q-hidden-one="<?php echo esc_attr( /* translators: %d: how many questions */ _n( '%d most asked question hidden.', '%d most asked questions hidden.', 1, 'sitestaffr' ) ); ?>"
						data-panel-q-hidden-many="<?php echo esc_attr( /* translators: %d: how many questions */ _n( '%d most asked question hidden.', '%d most asked questions hidden.', 2, 'sitestaffr' ) ); ?>">
						<?php // The switch is an ordinary on/off control; the screen's toggle code draws it and saves it. ?>
						<button type="button" class="sitestaffr-ws-panel-q-fill" data-panel-toggle="panel_questions_fill" aria-pressed="<?php echo $sitestaffr_panel_q_fill_on ? 'true' : 'false'; ?>"><i aria-hidden="true"></i><span id="sitestaffr-label-panel_questions_fill"><?php esc_html_e( 'Fill open spots with what visitors ask most', 'sitestaffr' ); ?></span></button>
						<ol class="sitestaffr-ws-panel-q-list" data-panel-q-list>
							<?php foreach ( array_slice( $sitestaffr_panel_q_lines, 0, 3 ) as $sitestaffr_i => $sitestaffr_line ) : ?>
								<li class="sitestaffr-ws-panel-q is-own">
									<div class="sitestaffr-ws-panel-q-main">
										<input type="text" maxlength="80" data-panel-q value="<?php echo esc_attr( $sitestaffr_line ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: 1, 2 or 3 */ __( 'Question %d', 'sitestaffr' ), $sitestaffr_i + 1 ) ); ?>" />
										<span class="sitestaffr-ws-panel-q-meta"><span class="sitestaffr-ws-panel-q-tag is-own"><?php esc_html_e( 'Yours', 'sitestaffr' ); ?></span></span>
									</div>
									<div class="sitestaffr-ws-panel-q-acts">
										<button type="button" class="button sitestaffr-ws-panel-q-remove" data-panel-q-remove aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the question */ __( 'Remove question: %s', 'sitestaffr' ), $sitestaffr_line ) ); ?>"><span aria-hidden="true">&times;</span></button>
									</div>
								</li>
							<?php endforeach; ?>
							<?php foreach ( $sitestaffr_panel_q_shown as $sitestaffr_auto ) : ?>
								<li class="sitestaffr-ws-panel-q is-auto" data-panel-q-auto-row data-question="<?php echo esc_attr( $sitestaffr_auto['question'] ); ?>">
									<div class="sitestaffr-ws-panel-q-main">
										<span class="sitestaffr-ws-panel-q-text"><?php echo esc_html( $sitestaffr_auto['question'] ); ?></span>
										<span class="sitestaffr-ws-panel-q-meta">
											<?php if ( 'visitors' === $sitestaffr_auto['source'] ) : ?>
												<span class="sitestaffr-ws-panel-q-tag"><?php esc_html_e( 'Most asked', 'sitestaffr' ); ?></span><?php echo esc_html( sprintf( /* translators: %d: how many conversations */ _n( '%d conversation', '%d conversations', (int) $sitestaffr_auto['count'], 'sitestaffr' ), (int) $sitestaffr_auto['count'] ) ); ?>
											<?php else : ?>
												<span class="sitestaffr-ws-panel-q-tag is-site"><?php esc_html_e( 'From your site', 'sitestaffr' ); ?></span><?php esc_html_e( 'until visitors ask more', 'sitestaffr' ); ?>
											<?php endif; ?>
										</span>
									</div>
									<div class="sitestaffr-ws-panel-q-acts">
										<button type="button" class="button-link sitestaffr-ws-panel-q-keep" data-panel-q-keep aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the question */ __( 'Keep as yours: %s', 'sitestaffr' ), $sitestaffr_auto['question'] ) ); ?>"><?php esc_html_e( 'Keep', 'sitestaffr' ); ?></button>
										<button type="button" class="button sitestaffr-ws-panel-q-remove" data-panel-q-hide aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the question */ __( 'Hide: %s', 'sitestaffr' ), $sitestaffr_auto['question'] ) ); ?>"><span aria-hidden="true">&times;</span></button>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
						<button type="button" class="button-link sitestaffr-ws-panel-q-add" data-panel-q-add <?php echo count( $sitestaffr_panel_q_lines ) >= 3 ? 'hidden' : ''; ?>><?php esc_html_e( '+ Add your own question', 'sitestaffr' ); ?></button>
						<p class="sitestaffr-ws-panel-q-hidden" data-panel-q-hidden-line <?php echo ( $sitestaffr_panel_q_fill_on && $sitestaffr_panel_q_hidden ) ? '' : 'hidden'; ?>>
							<span data-panel-q-hidden-text><?php echo esc_html( sprintf( /* translators: %d: how many questions */ _n( '%d most asked question hidden.', '%d most asked questions hidden.', count( $sitestaffr_panel_q_hidden ), 'sitestaffr' ), count( $sitestaffr_panel_q_hidden ) ) ); ?></span>
							<button type="button" class="button-link" data-panel-q-unhide><?php esc_html_e( 'Show again', 'sitestaffr' ); ?></button>
						</p>
						<p class="sitestaffr-ws-panel-q-change" data-panel-q-change <?php echo $sitestaffr_panel_q_fill_on ? '' : 'hidden'; ?>>
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
							<span>
							<?php
							if ( $sitestaffr_panel_q_asked && $sitestaffr_panel_q_changed ) {
								/* translators: %s: a date, such as Oct 26 */
								echo esc_html( sprintf( __( 'Last changed %s. Most asked updates on its own from the last 90 days of conversations.', 'sitestaffr' ), wp_date( 'M j', $sitestaffr_panel_q_changed ) ) );
							} else {
								esc_html_e( 'No question has come up in two conversations yet. Until one does, open spots fill from your site.', 'sitestaffr' );
							}
							?>
							</span>
						</p>
						<p class="description"><?php esc_html_e( 'Yours stay put. Keep turns a most asked one into yours, so you can reword it.', 'sitestaffr' ); ?></p>
					</div>
					<input type="hidden" data-panel-control="panel_questions" value="<?php echo esc_attr( implode( "\n", $sitestaffr_panel_q_lines ) ); ?>" />
					<input type="hidden" data-panel-control="panel_questions_fill" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_questions_fill'] ); ?>" />
					<input type="hidden" data-panel-control="panel_questions_hidden" value="<?php echo esc_attr( implode( "\n", $sitestaffr_panel_q_hidden ) ); ?>" />
					<input type="hidden" data-panel-control="panel_questions_kept" value="<?php echo esc_attr( implode( "\n", $sitestaffr_panel_q_kept ) ); ?>" />
				</div>

				<?php // Show or hide the hours and the phone line. The AI assistant line is not a choice: it always shows, so visitors know it is an AI (#250), and it has no control here (#631). ?>
				<div class="sitestaffr-ws-panel-row" data-panel-field="panel_hours"<?php $sitestaffr_panel_where( 'first', 'header callline' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_show"><?php esc_html_e( 'Show', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-panel-togs" role="group" aria-labelledby="sitestaffr-label-panel_show">
						<button type="button" class="sitestaffr-ws-panel-tog" data-panel-toggle="panel_hours" aria-pressed="false"><i aria-hidden="true"></i><span id="sitestaffr-label-panel_hours"><?php esc_html_e( 'Opening hours', 'sitestaffr' ); ?></span></button>
						<button type="button" class="sitestaffr-ws-panel-tog" data-panel-toggle="panel_phone_line" aria-pressed="false"><i aria-hidden="true"></i><span id="sitestaffr-label-panel_phone_line"><?php esc_html_e( 'Phone number', 'sitestaffr' ); ?></span></button>					</div>
					<input type="hidden" data-panel-control="panel_hours" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_hours'] ); ?>" />
					<input type="hidden" data-panel-control="panel_phone_line" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_phone_line'] ); ?>" />
				</div>

				<?php
				// Conversation (#609, mockup 1): each side's own color.
				$sitestaffr_panel_color_row( 'panel_visitor', __( "Visitor's messages", 'sitestaffr' ), array( '' => array( __( 'Main color', 'sitestaffr' ), 'main' ) ), 'convo', 'messages' );
				$sitestaffr_panel_color_row( 'panel_assistant', __( "Assistant's replies", 'sitestaffr' ), array( '' => array( __( 'Like the look', 'sitestaffr' ), 'look' ) ), 'convo', 'messages' );
				$sitestaffr_panel_seg(
					'panel_beside',
					__( 'Beside replies', 'sitestaffr' ),
					array(
						'none'    => __( 'Nothing', 'sitestaffr' ),
						'logo'    => __( 'Logo', 'sitestaffr' ),
						'initial' => __( 'Initial', 'sitestaffr' ),
					),
					$sitestaffr_panel_resolved['panel_beside'],
					'convo',
					'messages'
				);

				// On computers (#626, round 2 mockup 6): a setting, not a look, so choosing another look keeps it.
				?>
				<div class="sitestaffr-ws-panel-row" data-panel-field="panel_desktop"<?php $sitestaffr_panel_where( 'phones', 'phones' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_desktop"><?php esc_html_e( 'On computers', 'sitestaffr' ); ?></span></div>
					<div class="sitestaffr-ws-panel-place">
						<div class="sitestaffr-ws-seg" role="group" data-panel-seg="panel_desktop" aria-labelledby="sitestaffr-label-panel_desktop">
							<button type="button" data-value="float" aria-pressed="<?php echo 'side' !== $sitestaffr_panel_resolved['panel_desktop'] ? 'true' : 'false'; ?>"><?php esc_html_e( 'Floating window', 'sitestaffr' ); ?></button>
							<button type="button" data-value="side" aria-pressed="<?php echo 'side' === $sitestaffr_panel_resolved['panel_desktop'] ? 'true' : 'false'; ?>"><?php esc_html_e( 'Side panel', 'sitestaffr' ); ?></button>
						</div>
						<p class="sitestaffr-ws-panel-place-note"><?php esc_html_e( 'Full height, on the same side as your chat button. Works with every look.', 'sitestaffr' ); ?></p>
					</div>
					<input type="hidden" data-panel-control="panel_desktop" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_desktop'] ); ?>" />
				</div>
				<?php
				// On phones has one choice until the half sheet passes its real-iPhone check; it is a choice once it has two.
				if ( $sitestaffr_panel_sheet_ok ) {
					$sitestaffr_panel_seg(
						'panel_phone',
						__( 'On phones', 'sitestaffr' ),
						array(
							'full'  => __( 'Full screen', 'sitestaffr' ),
							'sheet' => __( 'Half sheet', 'sitestaffr' ),
						),
						$sitestaffr_panel_resolved['panel_phone'],
						'phones',
						'phones'
					);
				} else {
					?>
					<div class="sitestaffr-ws-panel-row" data-panel-field="panel_phone"<?php $sitestaffr_panel_where( 'phones', 'phones' ); ?>>
						<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-label-panel_phone"><?php esc_html_e( 'On phones', 'sitestaffr' ); ?></span></div>
						<p class="sitestaffr-ws-panel-lock"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><?php esc_html_e( 'Full screen. Half sheet comes once it passes its iPhone check.', 'sitestaffr' ); ?></p>
						<input type="hidden" data-panel-control="panel_phone" value="<?php echo esc_attr( $sitestaffr_panel_resolved['panel_phone'] ); ?>" />
					</div>
					<?php
				}
				?>
				<?php // Panels close only from their close button (#358): no one loses a conversation to a stray tap. ?>
				<div class="sitestaffr-ws-panel-row"<?php $sitestaffr_panel_where( 'phones', 'phones' ); ?>>
					<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name"><?php esc_html_e( 'Closing', 'sitestaffr' ); ?></span></div>
					<p class="sitestaffr-ws-panel-lock"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><?php esc_html_e( 'Only the close button, so no one loses a conversation', 'sitestaffr' ); ?></p>
				</div>
			</div>
		</div>
	</details>

	<?php
	// The three windows. The script moves them to the end of <body>: the leave window must show from
	// any tab, and a window inside a hidden tab panel would not.
	require SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/panel-windows.php';
	?>
</div>
