<?php
/**
 * The page a health data terms invitation opens (plugin #765; mockup 3): the terms and the form,
 * the full text, the code, the receipt, or an expired link. Every form posts back to the signed
 * link itself.
 *
 * Expects (from SiteStaffr_Health_Terms_Page::render): $screen, $state, $chrome (locked_chrome()),
 * $practice, $terms.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon    = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_link    = (string) $state['link'];
$sitestaffr_message = (string) $state['message'];
$sitestaffr_values  = is_array( $state['values'] ) ? $state['values'] : array();
$sitestaffr_value   = static function ( $key ) use ( $sitestaffr_values ) {
	return isset( $sitestaffr_values[ $key ] ) && is_string( $sitestaffr_values[ $key ] ) ? $sitestaffr_values[ $key ] : '';
};
$sitestaffr_invite  = is_array( $state['invite'] ) ? $state['invite'] : array();
$sitestaffr_alert   = static function ( $message ) use ( $sitestaffr_icon ) {
	if ( '' !== $message ) {
		echo '<div class="cs-msg" role="alert">' . $sitestaffr_icon( 'alert' ) . '<p>' . esc_html( $message ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}
};
$sitestaffr_cancel  = 'full' === $screen ? $sitestaffr_link : '';

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></symbol>
</svg>
<?php if ( 'expired' === $screen ) : ?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'unlink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'This link has expired', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'Ask the person who sent it for a new one.', 'sitestaffr' ); ?></p>
		</section>

<?php elseif ( 'full' === $screen ) : ?>
		<section class="lp-card ht-full">
			<?php if ( '' === $terms ) : ?>
				<p><?php esc_html_e( 'The terms could not be loaded. Try again later.', 'sitestaffr' ); ?></p>
			<?php else : ?>
				<?php echo wp_kses_post( $terms ); ?>
			<?php endif; ?>
		</section>

<?php elseif ( 'done' === $screen ) : ?>
		<?php $sitestaffr_record = SiteStaffr_Health_Terms::clean_record( is_array( $state['record'] ) ? $state['record'] : array() ); ?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Terms accepted', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'A copy is on its way to your email. You can close this page.', 'sitestaffr' ); ?></p>
			<ul class="ht-receipt">
				<li><span><?php esc_html_e( 'Accepted by', 'sitestaffr' ); ?></span><b><?php echo esc_html( trim( $sitestaffr_record['name'] . ( '' !== $sitestaffr_record['title'] ? ', ' . $sitestaffr_record['title'] : '' ) ) ); ?></b></li>
				<li><span><?php esc_html_e( 'For', 'sitestaffr' ); ?></span><b><?php echo esc_html( '' !== $sitestaffr_record['practice_name'] ? $sitestaffr_record['practice_name'] : $practice ); ?></b></li>
				<li><span><?php esc_html_e( 'When', 'sitestaffr' ); ?></span><b><?php echo esc_html( SiteStaffr_Health_Terms::when( $sitestaffr_record['accepted_at'] ) ); ?></b></li>
				<li><span><?php esc_html_e( 'Version', 'sitestaffr' ); ?></span><b><?php echo esc_html( $sitestaffr_record['terms_version'] ); ?></b></li>
			</ul>
		</section>

<?php elseif ( 'code' === $screen ) : ?>
		<?php
		$sitestaffr_fields = $state['fields'];
		$sitestaffr_carry  = static function () use ( $sitestaffr_fields, $state ) {
			echo '<input type="hidden" name="ht_name" value="' . esc_attr( $sitestaffr_fields['name'] ) . '">';
			echo '<input type="hidden" name="ht_title" value="' . esc_attr( $sitestaffr_fields['title'] ) . '">';
			echo '<input type="hidden" name="ht_authority" value="1">';
			echo '<input type="hidden" name="sent_to" value="' . esc_attr( $state['sent_to'] ) . '">';
		};
		?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Confirm it\'s you', 'sitestaffr' ); ?></h1>
			<?php /* translators: %s: a masked email address, e.g. a•••@example.com. */ ?>
			<p class="cs-sub"><?php echo wp_kses( sprintf( __( 'To accept the terms, enter the code we sent to %s.', 'sitestaffr' ), '<b>' . esc_html( $state['sent_to'] ) . '</b>' ), array( 'b' => array() ) ); ?></p>
			<?php $sitestaffr_alert( $sitestaffr_message ); ?>
			<form class="cs-wide cs-codeform" method="post" action="<?php echo esc_url( $sitestaffr_link ); ?>">
				<?php $sitestaffr_carry(); ?>
				<input type="hidden" name="challenge_id" value="<?php echo esc_attr( $state['challenge_id'] ); ?>">
				<label class="cs-code<?php echo '' !== $sitestaffr_message ? ' is-bad' : ''; ?>">
					<span class="screen-reader-text"><?php esc_html_e( '6-digit code', 'sitestaffr' ); ?></span>
					<input class="cs-code-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus aria-describedby="cs-code-life">
					<span class="cs-boxes" aria-hidden="true"><span></span><span></span><span></span><span class="is-gap"></span><span></span><span></span></span>
				</label>
				<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Confirm and accept', 'sitestaffr' ); ?></button>
			</form>
			<p class="cs-small" id="cs-code-life"><?php esc_html_e( 'It works for 10 minutes.', 'sitestaffr' ); ?></p>
			<form class="cs-small" method="post" action="<?php echo esc_url( $sitestaffr_link ); ?>">
				<?php $sitestaffr_carry(); ?>
				<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Send a new code', 'sitestaffr' ); ?></button>
			</form>
		</section>

<?php else : ?>
		<section class="lp-card cs-card ht-left">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Health data terms', 'sitestaffr' ); ?></h1>
			<?php if ( ! empty( $sitestaffr_invite['sent_by'] ) ) : ?>
				<p class="ht-from">
					<?php
					/* translators: 1: who sent the terms, 2: date, e.g. "Nov 19". */
					echo esc_html( sprintf( __( 'Sent by %1$s on %2$s', 'sitestaffr' ), $sitestaffr_invite['sent_by'], wp_date( 'M j', (int) $sitestaffr_invite['sent_at'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<p class="cs-sub"><?php esc_html_e( 'SiteStaffr never looks at, uses or sells patient information. The law asks for that promise in writing.', 'sitestaffr' ); ?></p>
			<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/health-terms-summary.php'; ?>
			<a class="ht-link" href="<?php echo esc_url( add_query_arg( 'full', '1', $sitestaffr_link ) ); ?>">
				<?php
				/* translators: %s: version, e.g. 1.0. */
				echo esc_html( sprintf( __( 'Read the full terms (version %s)', 'sitestaffr' ), SiteStaffr_Health_Terms::VERSION ) );
				?>
			</a>
			<?php $sitestaffr_alert( $sitestaffr_message ); ?>
			<form class="ht-form" method="post" action="<?php echo esc_url( $sitestaffr_link ); ?>">
				<label class="ht-field"><?php esc_html_e( 'Your full name', 'sitestaffr' ); ?><input type="text" name="ht_name" maxlength="100" autocomplete="name" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_name' ) ); ?>"></label>
				<label class="ht-field"><?php esc_html_e( 'Your title', 'sitestaffr' ); ?><input type="text" name="ht_title" maxlength="100" autocomplete="organization-title" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_title' ) ); ?>"></label>
				<label class="ht-check"><input type="checkbox" name="ht_authority" value="1" required<?php checked( '1', $sitestaffr_value( 'ht_authority' ) ); ?>><span>
					<?php
					/* translators: %s: the practice's name. */
					echo esc_html( sprintf( __( 'I am authorized to accept these terms on behalf of %s.', 'sitestaffr' ), $practice ) );
					?>
				</span></label>
				<button type="submit" class="lp-btn lp-wide">
					<?php
					/* translators: %s: the practice's name. */
					echo esc_html( sprintf( __( 'Accept for %s', 'sitestaffr' ), $practice ) );
					?>
				</button>
			</form>
			<p class="cs-small"><?php esc_html_e( 'Next, a code to your email confirms it is you.', 'sitestaffr' ); ?></p>
		</section>
<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php'; ?>
