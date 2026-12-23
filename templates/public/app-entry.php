<?php
/**
 * The tokenless SiteStaffr App address (`?sitestaffr_app=1&tab=…`, in owner email footers), plugin
 * #653. As the GET answer ($auto) it is the same bytes for every visitor and posts `open` by
 * itself, which takes a browser with a pass to its data URL. It never offers a code: anyone else
 * can only ask for the app link to be emailed to this site's own lead recipients.
 *
 * With $reset it is the page an old link opens after Reset (plugin #588; Reset round 1, number 5):
 * "This link was reset", the same two forms, and both carry `reset` so the answer keeps saying so.
 *
 * Expects $chrome, $form_to, $auto, $message, $reset.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card cs-lockcard">
			<span class="lp-big"><?php echo $sitestaffr_icon( $reset ? 'unlink' : 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<?php if ( $reset ) : ?>
				<h1 class="cs-h"><?php esc_html_e( 'This link was reset', 'sitestaffr' ); ?></h1>
				<?php if ( '' === $message ) : ?>
					<p class="cs-sub"><?php esc_html_e( "There's a newer one. We can email it to your team.", 'sitestaffr' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<h1 class="cs-h"><?php esc_html_e( 'Open the SiteStaffr App', 'sitestaffr' ); ?></h1>
				<p class="cs-sub"><?php esc_html_e( 'This address opens the app on a phone or computer that is already unlocked. Not here? We can email the app link to your team.', 'sitestaffr' ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== $message ) : ?>
				<div class="cs-msg cs-ok" role="status"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<?php if ( $auto && ! $reset ) : ?>
				<form class="cs-wide" method="post" action="<?php echo esc_url( $form_to ); ?>" data-sitestaffr-auto-open>
					<input type="hidden" name="app_action" value="open">
					<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Open the app', 'sitestaffr' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( '' === $message ) : ?>
				<form class="cs-wide" method="post" action="<?php echo esc_url( $form_to ); ?>">
					<input type="hidden" name="app_action" value="email_link">
					<?php if ( $reset ) : ?>
						<input type="hidden" name="reset" value="1">
					<?php endif; ?>
					<button type="submit" class="lp-btn<?php echo $reset ? '' : ' lp-ghost'; ?> lp-wide"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Email me the app link', 'sitestaffr' ); ?></button>
				</form>
			<?php endif; ?>
		</section>
		<?php if ( $auto && $reset ) : ?>
			<?php // The reset phone's own pass still works: its installed app opens the old link, and this takes it to the new one. ?>
			<form class="cs-open" method="post" action="<?php echo esc_url( $form_to ); ?>" data-sitestaffr-auto-open>
				<input type="hidden" name="app_action" value="open">
				<input type="hidden" name="reset" value="1">
				<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Already unlocked here? Open the app', 'sitestaffr' ); ?></button>
			</form>
		<?php endif; ?>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
