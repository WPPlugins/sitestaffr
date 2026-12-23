<?php
/**
 * Forms on a page (#466): how the form looks on a page. Opened from the "On a page" strip on
 * the Form tab only.
 *
 * Round 2 mockup 1 (approved 2026-11-03, with Mario's change that owners can set the background
 * color and every other color): four style cards over a small picture of the form, then the
 * choices a style never changes (Background, colors, Button text), then Fine-tune, which counts the
 * owner's changes from the style, then Custom CSS. It mirrors the chat window's looks
 * (admin/views/partials/panel-settings.php, SiteStaffrPanel.model).
 *
 * - The style cards are static markup from the real renderer, drawn once by PHP in small frames of
 *   their own, so wp-admin's form CSS cannot reach them and no card makes a request.
 * - The preview is the real renderer's form alone (ajax_form_preview()), drawn by
 *   admin/js/sitestaffr-form-page.js in a same-origin frame with only sitestaffr-form.css, for the same
 *   reason. The theme's web font is not loaded there, so the script says "In your site's font" only
 *   when the frame really has it.
 * - The style table is SiteStaffr_Forms::LOOK_STYLES, localized to the script; the controls here are
 *   plain buttons whose data-value is the stored value.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'SiteStaffr_Panel_Look' ) && file_exists( SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php';
}

$sitestaffr_look_styles = SiteStaffr_Forms::look_styles();

// Each line says what the style looks like, never who it suits.
$sitestaffr_look_cards = array(
	'simple'  => array( __( 'Simple', 'sitestaffr' ), __( 'Boxed fields, labels above', 'sitestaffr' ) ),
	'refined' => array( __( 'Refined', 'sitestaffr' ), __( 'Underlined fields, small capitals, square', 'sitestaffr' ) ),
	'soft'    => array( __( 'Soft', 'sitestaffr' ), __( 'Tinted fields, labels inside, round', 'sitestaffr' ) ),
	'compact' => array( __( 'Compact', 'sitestaffr' ), __( 'Tight spacing, outlined button', 'sitestaffr' ) ),
);

$sitestaffr_look_font = class_exists( 'SiteStaffr_Panel_Look' ) ? SiteStaffr_Panel_Look::site_font_name() : '';

// The brand colors for Button color; the first one is the brand's main color, which is what an empty
// Button color already uses, so picking it stores nothing.
$sitestaffr_look_brand = array();
if ( class_exists( 'SiteStaffr_Brand' ) ) {
	$sitestaffr_look_brand = method_exists( 'SiteStaffr_Brand', 'colors' ) ? (array) SiteStaffr_Brand::colors() : array( SiteStaffr_Brand::primary() );
}
$sitestaffr_look_brand = array_slice( array_values( array_filter( $sitestaffr_look_brand, 'is_string' ) ), 0, 6 );

/**
 * One picture of the form in a style: the real renderer's markup for a small sample form, in a
 * frame with only the form stylesheet. admin/js/sitestaffr-form-page.js paints the owner's
 * background and button color on it.
 *
 * @param array $style The style's values (SiteStaffr_Forms::LOOK_STYLES).
 * @return string A complete HTML document.
 */
$sitestaffr_look_thumb = static function ( array $style ) {
	$sample = SiteStaffr_Forms::clean(
		array(
			'key'    => 'sample',
			'name'   => 'Sample',
			'fields' => array( array( 'type' => 'name' ), array( 'type' => 'phone' ), array( 'type' => 'email' ) ),
			'look'   => array_merge( $style, array( 'button_text' => __( 'Send', 'sitestaffr' ) ) ),
		)
	);

	return '<!doctype html><html><head><meta charset="utf-8">'
		. '<link rel="stylesheet" href="' . esc_url( SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-form.css?ver=' . SITESTAFFR_VERSION ) . '">'
		. '<style>html,body{margin:0}body{padding:26px 30px;font:300 18px/1.7 system-ui,sans-serif;background:#fff;color:#1d2327}.sitestaffr-form__alert,.sitestaffr-form__hp{display:none}</style>'
		. '</head><body>' . SiteStaffr_Form_Renderer::render( $sample, array( 'preview' => true ) ) . '</body></html>';
};

/**
 * One setting as a row of buttons that shows every choice. The buttons carry the stored value in
 * data-value; the script keeps the pressed one in step with the draft.
 *
 * @param string $key     The look key.
 * @param string $text    The visible label.
 * @param array  $options value => label.
 */
$sitestaffr_look_seg = static function ( $key, $text, array $options ) {
	?>
	<div class="sitestaffr-ws-panel-row sitestaffr-form-look-row">
		<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="<?php echo esc_attr( 'sitestaffr-form-look-label-' . $key ); ?>"><?php echo esc_html( $text ); ?></span></div>
		<div class="sitestaffr-ws-seg" role="group" data-look-seg="<?php echo esc_attr( $key ); ?>" aria-labelledby="<?php echo esc_attr( 'sitestaffr-form-look-label-' . $key ); ?>">
			<?php foreach ( $options as $sitestaffr_value => $sitestaffr_option ) : ?>
				<button type="button" data-value="<?php echo esc_attr( $sitestaffr_value ); ?>" aria-pressed="false"><?php echo esc_html( $sitestaffr_option ); ?></button>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
};

/**
 * One optional color: a small swatch that opens a color input, the color's name, and what it is now.
 * It starts empty ("Site default"); Default puts it back.
 *
 * @param string $key  The colors key.
 * @param string $text The visible name.
 */
$sitestaffr_look_color = static function ( $key, $text ) {
	?>
	<div class="sitestaffr-form-look-color is-unset" data-look-color="<?php echo esc_attr( $key ); ?>">
		<input type="color" value="#ffffff" data-look-color-input="<?php echo esc_attr( $key ); ?>" title="<?php esc_attr_e( 'Site default', 'sitestaffr' ); ?>" aria-label="<?php echo esc_attr( $text ); ?>" />
		<span class="sitestaffr-form-look-color-text">
			<b><?php echo esc_html( $text ); ?></b>
			<small data-look-color-state><?php esc_html_e( 'Site default', 'sitestaffr' ); ?></small>
			<button type="button" class="button-link" data-look-color-reset hidden><?php esc_html_e( 'Default', 'sitestaffr' ); ?></button>
		</span>
	</div>
	<?php
};
?>
<div class="sitestaffr-modal-overlay" id="sitestaffr-form-look-modal" style="display:none;" aria-hidden="true" hidden>
	<div class="sitestaffr-modal sitestaffr-modal--form-look" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-form-look-title">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-form-look-title"><?php esc_html_e( 'How the form looks on a page', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body sitestaffr-form-look-body">
			<div class="sitestaffr-form-look-controls">
				<p class="description"><?php esc_html_e( 'By default the form takes its font and colors from your site. Change only what you need.', 'sitestaffr' ); ?></p>

				<h4 class="sitestaffr-ws-panel-h" id="sitestaffr-form-look-style-h"><?php esc_html_e( 'Style', 'sitestaffr' ); ?></h4>
				<div class="sitestaffr-ws-panel-cards sitestaffr-form-look-cards" role="group" aria-labelledby="sitestaffr-form-look-style-h">
					<?php foreach ( $sitestaffr_look_cards as $sitestaffr_name => $sitestaffr_card ) : ?>
						<?php if ( ! isset( $sitestaffr_look_styles[ $sitestaffr_name ] ) ) { continue; } ?>
						<div class="sitestaffr-ws-panel-card" data-look-card="<?php echo esc_attr( $sitestaffr_name ); ?>">
							<span class="sitestaffr-form-look-thumb" aria-hidden="true"><iframe srcdoc="<?php echo esc_attr( $sitestaffr_look_thumb( $sitestaffr_look_styles[ $sitestaffr_name ] ) ); ?>" tabindex="-1" title="" data-look-thumb="<?php echo esc_attr( $sitestaffr_name ); ?>"></iframe></span>
							<button type="button" class="sitestaffr-ws-panel-look" data-look-style="<?php echo esc_attr( $sitestaffr_name ); ?>" aria-pressed="false"><b><?php echo esc_html( $sitestaffr_card[0] ); ?></b><small><?php echo esc_html( $sitestaffr_card[1] ); ?></small></button>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="sitestaffr-form-look-switch" id="sitestaffr-form-look-switch" role="alert" hidden>
					<p id="sitestaffr-form-look-switch-text"></p>
					<div>
						<button type="button" class="button" id="sitestaffr-form-look-switch-keep"></button>
						<button type="button" class="button button-primary" id="sitestaffr-form-look-switch-go"></button>
					</div>
				</div>

				<div class="sitestaffr-form-look-kept">
					<?php $sitestaffr_look_seg( 'background', __( 'Background', 'sitestaffr' ), array( 'light' => __( 'Light', 'sitestaffr' ), 'dark' => __( 'Dark', 'sitestaffr' ) ) ); ?>
					<p class="sitestaffr-form-look-note"><?php esc_html_e( 'Match the part of your page the form sits on.', 'sitestaffr' ); ?></p>

					<div class="sitestaffr-ws-panel-row sitestaffr-form-look-row">
						<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-form-look-label-button_color"><?php esc_html_e( 'Button color', 'sitestaffr' ); ?></span></div>
						<div>
							<div class="sitestaffr-form-look-sw" role="group" aria-labelledby="sitestaffr-form-look-label-button_color" id="sitestaffr-form-look-swatches">
								<?php foreach ( $sitestaffr_look_brand as $sitestaffr_i => $sitestaffr_hex ) : ?>
									<button type="button" style="<?php echo esc_attr( 'background:' . $sitestaffr_hex ); ?>" data-look-brand-color="<?php echo 0 === $sitestaffr_i ? '' : esc_attr( $sitestaffr_hex ); ?>" data-swatch="<?php echo esc_attr( strtolower( $sitestaffr_hex ) ); ?>" title="<?php echo esc_attr( 0 === $sitestaffr_i ? __( 'Your brand color', 'sitestaffr' ) : $sitestaffr_hex ); ?>" aria-label="<?php echo esc_attr( 0 === $sitestaffr_i ? __( 'Your brand color', 'sitestaffr' ) : $sitestaffr_hex ); ?>" aria-pressed="false"></button>
								<?php endforeach; ?>
								<button type="button" class="button-link sitestaffr-form-look-any" id="sitestaffr-form-look-any" aria-expanded="false" aria-controls="sitestaffr-form-look-any-box"><?php esc_html_e( 'Any color', 'sitestaffr' ); ?></button>
							</div>
							<div class="sitestaffr-form-look-any-box" id="sitestaffr-form-look-any-box" hidden>
								<input type="color" id="sitestaffr-form-look-color-picker" value="#3957ff" aria-label="<?php esc_attr_e( 'Pick a button color', 'sitestaffr' ); ?>" />
								<input type="text" id="sitestaffr-form-look-color" maxlength="7" autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e( 'Button color as a code, like #1F6FEB', 'sitestaffr' ); ?>" />
							</div>
						</div>
					</div>

					<div class="sitestaffr-ws-panel-row sitestaffr-form-look-row sitestaffr-ws-panel-row--top">
						<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name" id="sitestaffr-form-look-label-colors"><?php esc_html_e( 'More colors', 'sitestaffr' ); ?></span></div>
						<div>
							<div class="sitestaffr-form-look-colors" role="group" aria-labelledby="sitestaffr-form-look-label-colors">
								<?php
								$sitestaffr_look_color( 'background', __( 'Background', 'sitestaffr' ) );
								$sitestaffr_look_color( 'text', __( 'Text', 'sitestaffr' ) );
								$sitestaffr_look_color( 'label', __( 'Labels', 'sitestaffr' ) );
								$sitestaffr_look_color( 'line', __( 'Lines', 'sitestaffr' ) );
								$sitestaffr_look_color( 'button_text', __( 'Button text', 'sitestaffr' ) );
								?>
							</div>
							<p class="sitestaffr-form-look-note"><?php esc_html_e( 'Each one follows your site until you pick a color.', 'sitestaffr' ); ?></p>
						</div>
					</div>

					<div class="sitestaffr-ws-panel-row sitestaffr-form-look-row">
						<div class="sitestaffr-ws-panel-label"><label class="sitestaffr-ws-panel-name" for="sitestaffr-form-look-text"><?php esc_html_e( 'Button text', 'sitestaffr' ); ?></label></div>
						<div><input type="text" id="sitestaffr-form-look-text" class="sitestaffr-form-look-input" maxlength="40" placeholder="<?php esc_attr_e( 'Send', 'sitestaffr' ); ?>" /></div>
					</div>
				</div>

				<details class="sitestaffr-ws-panel-fold" id="sitestaffr-form-look-fold"
					data-fold-none="<?php echo esc_attr( /* translators: %s: name of the style, e.g. Refined */ __( 'Same as %s', 'sitestaffr' ) ); ?>"
					data-fold-one="<?php echo esc_attr( /* translators: %s: name of the style, e.g. Refined */ __( '1 change from %s', 'sitestaffr' ) ); ?>"
					data-fold-many="<?php echo esc_attr( /* translators: 1: how many settings the owner changed, 2 or more, 2: name of the style, e.g. Refined */ __( '%1$s changes from %2$s', 'sitestaffr' ) ); ?>"
					data-fold-back="<?php echo esc_attr( /* translators: %s: name of the style, e.g. Refined */ __( 'Back to %s', 'sitestaffr' ) ); ?>">
					<summary>
						<span class="sitestaffr-ws-panel-fold-title"><?php esc_html_e( 'Fine-tune', 'sitestaffr' ); ?></span>
						<span class="sitestaffr-ws-panel-fold-count" id="sitestaffr-form-look-fold-count"></span>
						<button type="button" class="button-link sitestaffr-ws-panel-back" id="sitestaffr-form-look-back" hidden></button>
					</summary>
					<div class="sitestaffr-ws-panel-fold-body">
						<?php
						$sitestaffr_look_seg( 'fields', __( 'Fields', 'sitestaffr' ), array( 'boxed' => __( 'Boxed', 'sitestaffr' ), 'underline' => __( 'Underline', 'sitestaffr' ), 'filled' => __( 'Filled', 'sitestaffr' ) ) );
						$sitestaffr_look_seg( 'labels', __( 'Labels', 'sitestaffr' ), array( 'above' => __( 'Normal', 'sitestaffr' ), 'caps' => __( 'Small caps', 'sitestaffr' ), 'inside' => __( 'Inside the field', 'sitestaffr' ) ) );
						?>
						<div class="sitestaffr-ws-panel-row sitestaffr-form-look-row">
							<div class="sitestaffr-ws-panel-label"><span class="sitestaffr-ws-panel-name"><?php esc_html_e( 'Button', 'sitestaffr' ); ?></span></div>
							<div class="sitestaffr-form-look-btnrow">
								<div class="sitestaffr-ws-seg" role="group" data-look-seg="button_shape" aria-label="<?php esc_attr_e( 'Button shape', 'sitestaffr' ); ?>">
									<button type="button" data-value="filled" aria-pressed="false"><?php esc_html_e( 'Filled', 'sitestaffr' ); ?></button>
									<button type="button" data-value="outline" aria-pressed="false"><?php esc_html_e( 'Outline', 'sitestaffr' ); ?></button>
								</div>
								<div class="sitestaffr-ws-seg" role="group" data-look-seg="button_case" aria-label="<?php esc_attr_e( 'Button text case', 'sitestaffr' ); ?>">
									<button type="button" data-value="normal" aria-pressed="false"><?php esc_html_e( 'Normal', 'sitestaffr' ); ?></button>
									<button type="button" data-value="upper" aria-pressed="false"><?php esc_html_e( 'Uppercase', 'sitestaffr' ); ?></button>
								</div>
								<div class="sitestaffr-ws-seg" role="group" data-look-seg="button_size" aria-label="<?php esc_attr_e( 'Button size', 'sitestaffr' ); ?>">
									<button type="button" data-value="regular" aria-pressed="false"><?php esc_html_e( 'Regular', 'sitestaffr' ); ?></button>
									<button type="button" data-value="large" aria-pressed="false"><?php esc_html_e( 'Large', 'sitestaffr' ); ?></button>
								</div>
								<label class="sitestaffr-form-look-check"><input type="checkbox" id="sitestaffr-form-look-wide" /> <?php esc_html_e( 'Full width', 'sitestaffr' ); ?></label>
							</div>
						</div>
						<?php
						$sitestaffr_look_seg( 'corners', __( 'Corners', 'sitestaffr' ), array( 'square' => __( 'Square', 'sitestaffr' ), 'rounded' => __( 'Rounded', 'sitestaffr' ), 'pill' => __( 'Pill', 'sitestaffr' ) ) );
						$sitestaffr_look_seg( 'spacing', __( 'Spacing', 'sitestaffr' ), array( 'compact' => __( 'Compact', 'sitestaffr' ), 'comfortable' => __( 'Comfortable', 'sitestaffr' ), 'roomy' => __( 'Roomy', 'sitestaffr' ) ) );
						?>
					</div>
				</details>

				<details class="sitestaffr-ws-advanced">
					<summary><?php esc_html_e( 'Custom CSS', 'sitestaffr' ); ?> <span class="sitestaffr-ws-advanced-hint"><?php esc_html_e( 'optional', 'sitestaffr' ); ?></span></summary>
					<div class="sitestaffr-ws-advanced-body">
						<textarea id="sitestaffr-form-look-css" rows="6" maxlength="5000" spellcheck="false" class="code"></textarea>
						<p class="description" id="sitestaffr-form-look-css-help"><?php esc_html_e( 'Applies to this form only. Start rules with a class such as .sitestaffr-form__submit.', 'sitestaffr' ); ?></p>
						<p class="description" id="sitestaffr-form-look-css-locked" hidden><?php esc_html_e( 'Only administrators who can add raw HTML to the site can change this.', 'sitestaffr' ); ?></p>
						<p class="sitestaffr-form-look-css-error" id="sitestaffr-form-look-css-error" role="alert" hidden></p>
					</div>
				</details>
			</div>
			<div class="sitestaffr-form-look-preview-wrap">
				<div class="sitestaffr-form-look-pvhead">
					<p class="sitestaffr-form-look-preview-label"><?php esc_html_e( 'Preview', 'sitestaffr' ); ?></p>
					<?php // Hidden until the script knows whether the frame really has the font; the theme's web font is not loaded there. ?>
					<small id="sitestaffr-form-look-font" hidden
						<?php if ( '' !== $sitestaffr_look_font ) : ?>
						data-font-yes="<?php echo esc_attr( sprintf( /* translators: %s: the name of the site's font, e.g. Rubik */ __( "In your site's font, %s", 'sitestaffr' ), $sitestaffr_look_font ) ); ?>"
						data-font-no="<?php echo esc_attr( sprintf( /* translators: %s: the name of the site's font, e.g. Rubik */ __( 'Your pages use %s; this preview uses a similar font.', 'sitestaffr' ), $sitestaffr_look_font ) ); ?>"
						<?php endif; ?>></small>
				</div>
				<div class="sitestaffr-form-look-preview" id="sitestaffr-form-look-preview" aria-live="polite"></div>
			</div>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button" data-sitestaffr-dismiss><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary" id="sitestaffr-form-look-save"><?php esc_html_e( 'Use this look', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>
