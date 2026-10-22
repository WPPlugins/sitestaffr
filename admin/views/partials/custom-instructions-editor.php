<?php
/**
 * Custom Instructions editor partial.
 *
 * The business-wide instruction list. Rendered inline on My AI Agent and inside a modal on
 * Widget & Button, where a button shows what it inherits — same markup, same JS module
 * (admin/js/sitestaffr-custom-instructions.js), so the two surfaces cannot drift.
 *
 * Hooks are classes, not ids: the module scopes every selector to the root element it is
 * given, so a screen could render this twice without the two instances fighting.
 *
 * Expects in scope:
 *   $ci_list  array  Stored instructions ({ id, text, enabled }).
 *   $ci_limit int    How many the plan allows.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 * @since      1.49.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$ci_list  = isset( $ci_list ) && is_array( $ci_list ) ? $ci_list : array();
$ci_limit = isset( $ci_limit ) ? (int) $ci_limit : 0;
$ci_max   = SiteStaffr_Admin::CUSTOM_INSTRUCTION_MAX_LENGTH;
// Shown as the agent will use them: on a smaller plan the extras render switched off (#494).
$ci_list  = SiteStaffr_Admin::cap_custom_instructions( $ci_list, $ci_limit );
?>

<div class="sitestaffr-ci-editor">

	<p class="description sitestaffr-ci-over-note"<?php echo count( $ci_list ) > $ci_limit ? '' : ' style="display:none;"'; ?>>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: custom instructions the plan includes */
				_n( 'Your plan includes %d instruction. The rest are kept, switched off. Turn one off to turn another on.', 'Your plan includes %d instructions. The rest are kept, switched off. Turn one off to turn another on.', $ci_limit, 'sitestaffr' ),
				$ci_limit
			)
		);
		?>
	</p>

	<div class="sitestaffr-ci-form" style="display:none;">
		<textarea class="sitestaffr-ci-textarea" maxlength="<?php echo (int) $ci_max; ?>" rows="3"
			placeholder="<?php esc_attr_e( 'e.g., After answering the first question, ask for name, email, and phone number', 'sitestaffr' ); ?>"></textarea>
		<div class="sitestaffr-ci-form-footer">
			<span class="sitestaffr-ci-char-count"><span class="sitestaffr-ci-char-current">0</span> / <?php echo (int) $ci_max; ?></span>
			<div class="sitestaffr-ci-form-actions">
				<button type="button" class="button sitestaffr-ci-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
				<button type="button" class="button button-primary sitestaffr-ci-save" disabled><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
			</div>
		</div>
		<input type="hidden" class="sitestaffr-ci-edit-id" value="" />
	</div>

	<div class="sitestaffr-ci-list">
		<?php foreach ( $ci_list as $ci ) : ?>
			<div class="sitestaffr-ci-card<?php echo empty( $ci['enabled'] ) ? ' is-disabled' : ''; ?>" data-ci-id="<?php echo esc_attr( $ci['id'] ); ?>">
				<label class="sitestaffr-toggle-switch">
					<input type="checkbox" class="sitestaffr-ci-toggle" <?php checked( ! empty( $ci['enabled'] ) ); ?> />
					<span class="sitestaffr-toggle-slider"></span>
				</label>
				<span class="sitestaffr-ci-text"><?php echo esc_html( $ci['text'] ); ?></span>
				<span class="sitestaffr-ci-char-badge"><?php echo absint( mb_strlen( $ci['text'] ) ); ?> / <?php echo (int) $ci_max; ?></span>
				<span class="sitestaffr-ci-status"></span>
				<div class="sitestaffr-ci-actions">
					<button type="button" class="sitestaffr-ci-edit" title="<?php esc_attr_e( 'Edit', 'sitestaffr' ); ?>">
						<span class="dashicons dashicons-edit-page"></span>
					</button>
					<button type="button" class="sitestaffr-ci-delete" title="<?php esc_attr_e( 'Delete', 'sitestaffr' ); ?>">
						<span class="dashicons dashicons-trash"></span>
					</button>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<p class="description sitestaffr-ci-empty"<?php echo count( $ci_list ) ? ' style="display:none;"' : ''; ?>>
		<em><?php esc_html_e( 'No global instructions yet.', 'sitestaffr' ); ?></em>
	</p>

</div>
