<?php
/**
 * The locked SiteStaffr App (plugin #653; approved code-screen round 1 number 1, wording round 2
 * 1a, number 4: with one person on Who can sign in, one tap sends the code).
 *
 * As the GET answer ($auto) it is the same bytes for everyone at this address: it shows only
 * SiteStaffr_Leads_Page::locked_data() and posts `open` by itself, so a browser that holds a pass
 * moves on to its data URL. As a POST answer it never posts by itself, and may name the masked
 * people a code can go to.
 *
 * Expects $chrome, $locked (locked_data()), $form_to, $auto, $message, $recipients, and $reset_at
 * (the Settings row to reset the link at, '' unless codes are paused).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon  = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_stats = array(
	array( $locked['conversations'], _n( 'conversation', 'conversations', $locked['conversations'], 'sitestaffr' ) ),
	array( $locked['leads'], _n( 'lead', 'leads', $locked['leads'], 'sitestaffr' ) ),
);
if ( null !== $locked['closed'] ) {
	$sitestaffr_stats[] = array( $locked['closed'], __( 'while closed', 'sitestaffr' ) );
}

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<div class="lp-wk-status">
			<span class="lp-wk-pill<?php echo 'ok' === $locked['tone'] ? '' : ' is-warn'; ?>"><span class="lp-wk-dot" aria-hidden="true"></span><?php echo esc_html( $locked['label'] ); ?></span>
			<?php if ( '' !== $locked['detail'] ) : ?>
				<span><?php echo esc_html( $locked['detail'] ); ?></span>
			<?php endif; ?>
		</div>

		<section class="lp-card cs-card cs-lockcard">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Unlock to see your leads', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'Names and conversations stay hidden on a shared link.', 'sitestaffr' ); ?></p>

			<?php if ( '' !== $message ) : ?>
				<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<?php
			/**
			 * Other ways to unlock, drawn above the emailed code (the passkey button, P9 / plugin #688).
			 * Whatever runs here must print the same bytes for every visitor when $auto is true.
			 *
			 * @param bool   $auto    The GET page, the same for everyone.
			 * @param string $form_to Where the page's forms post.
			 */
			do_action( 'sitestaffr_app_unlock_methods', (bool) $auto, $form_to );
			?>

			<?php if ( ! empty( $reset_at ) ) : ?>
				<?php // Reset round 1, number 5: no code to ask for, so the way out is Reset in WordPress. ?>
				<a class="lp-btn lp-ghost lp-wide" href="<?php echo esc_url( $reset_at ); ?>"><?php echo $sitestaffr_icon( 'reset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Reset in WordPress', 'sitestaffr' ); ?> <svg class="lp-i rr-out" aria-hidden="true"><use href="#i-out"/></svg></a>
				<p class="cs-small"><?php esc_html_e( 'For a lost phone or a shared link.', 'sitestaffr' ); ?></p>
			<?php elseif ( count( $recipients ) > 1 ) : ?>
				<div class="cs-pick">
					<?php foreach ( $recipients as $sitestaffr_to ) : ?>
						<form method="post" action="<?php echo esc_url( $form_to ); ?>">
							<input type="hidden" name="app_action" value="send_code">
							<input type="hidden" name="recipient" value="<?php echo esc_attr( $sitestaffr_to['ref'] ); ?>">
							<button type="submit" class="cs-to"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span><?php echo esc_html( $sitestaffr_to['label'] ); ?></span><em><?php esc_html_e( 'Send code', 'sitestaffr' ); ?></em></button>
						</form>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<form class="cs-wide" method="post" action="<?php echo esc_url( $form_to ); ?>">
					<input type="hidden" name="app_action" value="send_code">
					<?php if ( 1 === count( $recipients ) ) : ?>
						<input type="hidden" name="recipient" value="<?php echo esc_attr( $recipients[0]['ref'] ); ?>">
					<?php endif; ?>
					<button type="submit" class="lp-btn lp-wide">
						<?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<?php if ( 1 === count( $recipients ) ) : ?>
							<?php /* translators: %s: a masked email address, e.g. s•••@example.com. */ ?>
							<span class="lp-ellipsis"><?php echo esc_html( sprintf( __( 'Email a code to %s', 'sitestaffr' ), $recipients[0]['label'] ) ); ?></span>
						<?php else : ?>
							<?php esc_html_e( 'Email me a code', 'sitestaffr' ); ?>
						<?php endif; ?>
					</button>
				</form>
			<?php endif; ?>
		</section>

		<p class="cs-k">
			<?php /* translators: %s: the first of the seven days, e.g. "Oct 27". */ ?>
			<span><?php echo esc_html( sprintf( __( 'Last 7 days · %s to today', 'sitestaffr' ), wp_date( 'M j', (int) $locked['since'] ) ) ); ?></span>
		</p>
		<div class="lp-wk-stats">
			<?php foreach ( $sitestaffr_stats as $sitestaffr_stat ) : ?>
				<div class="lp-card lp-wk-stat"><b><?php echo esc_html( number_format_i18n( (int) $sitestaffr_stat[0] ) ); ?></b><span><?php echo esc_html( $sitestaffr_stat[1] ); ?></span></div>
			<?php endforeach; ?>
		</div>

		<?php if ( $auto ) : ?>
			<form class="cs-open" method="post" action="<?php echo esc_url( $form_to ); ?>" data-sitestaffr-auto-open>
				<input type="hidden" name="app_action" value="open">
				<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Already unlocked here? Open the app', 'sitestaffr' ); ?></button>
			</form>
		<?php endif; ?>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
