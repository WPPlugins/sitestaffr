<?php
/**
 * The answers of a form lead, shown under its recap on the shared conversation page and in the
 * leads app (#466). The recap's own list is dropped when the narrative is built (it holds
 * contact details for a chat), so a form's answers are drawn from the stored answers instead:
 * every answer, escaped, never parsed, so nothing a visitor typed can pass for a "Suggested
 * follow-up:" line or any other part of the page.
 *
 * Expects $sitestaffr_answers, a list of array( 'label' => string, 'value' => string ) from
 * SiteStaffr_Leads_Page::form_answers(). Prints nothing when it is empty (a chat).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! empty( $sitestaffr_answers ) ) :
	?>
<dl class="lp-answers">
	<?php foreach ( $sitestaffr_answers as $sitestaffr_answer ) : ?>
		<dt><?php echo esc_html( $sitestaffr_answer['label'] ); ?></dt>
		<dd><?php echo str_replace( "\n", '<br>', esc_html( $sitestaffr_answer['value'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped first; only our own line breaks are added. ?></dd>
	<?php endforeach; ?>
</dl>
	<?php
endif;
