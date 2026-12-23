<?php
/**
 * The SiteStaffr App's Health data terms screens (plugin #765; approved mockups 2 and 3 of
 * 2026-11-19): the terms to accept, the receipt once accepted, the full text, and "Send it to them".
 *
 * Accept posts accept_health_terms and Send posts send_health_terms through the App's action gate
 * (SiteStaffr_App::dispatch()), with this pass's app_csrf.
 *
 * Expects (from SiteStaffr_App_Health_Terms::render): $screen ('terms', 'receipt', 'full', 'send'),
 * $data (status, practice, terms, me), $state (message, values), $chrome.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon     = static function ( $name, $class = '' ) {
	return '<svg class="lp-i ' . esc_attr( $class ) . '" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_status   = $data['status'];
$sitestaffr_practice = (string) $data['practice'];
$sitestaffr_values   = is_array( $state['values'] ) ? $state['values'] : array();
$sitestaffr_value    = static function ( $key ) use ( $sitestaffr_values ) {
	return isset( $sitestaffr_values[ $key ] ) && is_string( $sitestaffr_values[ $key ] ) ? $sitestaffr_values[ $key ] : '';
};
$sitestaffr_message  = (string) $state['message'];
$sitestaffr_back     = 'terms' === $screen || 'receipt' === $screen ? $chrome['account_url'] : SiteStaffr_App_Health_Terms::url();
$sitestaffr_back_txt = 'terms' === $screen || 'receipt' === $screen ? __( 'Account', 'sitestaffr' ) : __( 'Health data terms', 'sitestaffr' );
$sitestaffr_form     = static function ( $action ) {
	echo '<form class="ht-form" method="post" action="' . esc_url( SiteStaffr_App_Health_Terms::url() ) . '">';
	echo '<input type="hidden" name="app_action" value="' . esc_attr( $action ) . '">';
	echo SiteStaffr_App::csrf_field( $action ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></symbol>
	<symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
	<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></symbol>
</svg>
		<a class="ac-back" href="<?php echo esc_url( $sitestaffr_back ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php echo esc_html( $sitestaffr_back_txt ); ?></a>

<?php if ( 'full' === $screen ) : ?>
		<section class="lp-card ht-full">
			<?php if ( '' === $data['terms'] ) : ?>
				<p><?php esc_html_e( 'The terms could not be loaded. Update SiteStaffr, then try again.', 'sitestaffr' ); ?></p>
			<?php else : ?>
				<?php echo wp_kses_post( $data['terms'] ); ?>
			<?php endif; ?>
		</section>

<?php elseif ( 'receipt' === $screen ) : ?>
		<?php $sitestaffr_record = is_array( $sitestaffr_status['record'] ) ? $sitestaffr_status['record'] : array(); ?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Terms accepted', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'A copy went to the email of the person who accepted.', 'sitestaffr' ); ?></p>
			<ul class="ht-receipt">
				<li><span><?php esc_html_e( 'Accepted by', 'sitestaffr' ); ?></span><b><?php echo esc_html( trim( $sitestaffr_record['name'] . ( '' !== $sitestaffr_record['title'] ? ', ' . $sitestaffr_record['title'] : '' ) ) ); ?></b></li>
				<li><span><?php esc_html_e( 'For', 'sitestaffr' ); ?></span><b><?php echo esc_html( '' !== $sitestaffr_record['practice_name'] ? $sitestaffr_record['practice_name'] : $sitestaffr_practice ); ?></b></li>
				<li><span><?php esc_html_e( 'When', 'sitestaffr' ); ?></span><b><?php echo esc_html( SiteStaffr_Health_Terms::when( $sitestaffr_record['accepted_at'] ) ); ?></b></li>
				<li><span><?php esc_html_e( 'Version', 'sitestaffr' ); ?></span><b><?php echo esc_html( $sitestaffr_record['terms_version'] ); ?></b></li>
				<?php if ( 'code' === $sitestaffr_record['confirmed_by'] && '' !== $sitestaffr_record['confirmed_to'] ) : ?>
					<li><span><?php esc_html_e( 'Confirmed by code to', 'sitestaffr' ); ?></span><b><?php echo esc_html( $sitestaffr_record['confirmed_to'] ); ?></b></li>
				<?php elseif ( '' !== $sitestaffr_record['email_masked'] ) : ?>
					<li><span><?php esc_html_e( 'Email', 'sitestaffr' ); ?></span><b><?php echo esc_html( $sitestaffr_record['email_masked'] ); ?></b></li>
				<?php endif; ?>
			</ul>
			<a class="ht-link" href="<?php echo esc_url( SiteStaffr_App_Health_Terms::url( 'health-terms-full' ) ); ?>"><?php esc_html_e( 'Read the terms', 'sitestaffr' ); ?></a>
		</section>

<?php elseif ( 'send' === $screen ) : ?>
		<section class="lp-card cs-card ht-left">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Send it to them', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'The owner or someone allowed to sign for the practice gets a link to read and accept.', 'sitestaffr' ); ?></p>
			<?php if ( '' !== $sitestaffr_message ) : ?>
				<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
			<?php endif; ?>
			<?php $sitestaffr_form( 'send_health_terms' ); ?>
				<label class="ht-field"><?php esc_html_e( 'Their name', 'sitestaffr' ); ?><input type="text" name="ht_name" maxlength="100" autocomplete="off" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_name' ) ); ?>"></label>
				<label class="ht-field"><?php esc_html_e( 'Their email', 'sitestaffr' ); ?><input type="email" name="ht_email" maxlength="200" autocomplete="off" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_email' ) ); ?>"></label>
				<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Send the terms', 'sitestaffr' ); ?></button>
			</form>
			<p class="cs-small"><?php esc_html_e( 'You will see here when they accept. The link works for 14 days.', 'sitestaffr' ); ?></p>
		</section>

<?php else : ?>
		<section class="lp-card cs-card ht-left">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Health data terms', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><?php esc_html_e( 'We never look at, use or sell patient information. The law asks for that promise in writing.', 'sitestaffr' ); ?></p>
			<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/health-terms-summary.php'; ?>
			<a class="ht-link" href="<?php echo esc_url( SiteStaffr_App_Health_Terms::url( 'health-terms-full' ) ); ?>">
				<?php
				/* translators: %s: version, e.g. 1.0. */
				echo esc_html( sprintf( __( 'Read the full terms (version %s)', 'sitestaffr' ), SiteStaffr_Health_Terms::VERSION ) );
				?>
			</a>
			<?php if ( is_array( $sitestaffr_status['invite'] ) && '' !== $sitestaffr_status['invite']['email_masked'] ) : ?>
				<p class="ht-sent">
					<?php
					/* translators: 1: a name, 2: a masked email address. */
					echo esc_html( sprintf( __( 'Sent to %1$s (%2$s). Waiting for them to accept.', 'sitestaffr' ), $sitestaffr_status['invite']['name'], $sitestaffr_status['invite']['email_masked'] ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $sitestaffr_message ) : ?>
				<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
			<?php endif; ?>
			<?php $sitestaffr_form( 'accept_health_terms' ); ?>
				<label class="ht-field"><?php esc_html_e( 'Your full name', 'sitestaffr' ); ?><input type="text" name="ht_name" maxlength="100" autocomplete="name" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_name' ) ); ?>"></label>
				<label class="ht-field"><?php esc_html_e( 'Your title', 'sitestaffr' ); ?><input type="text" name="ht_title" maxlength="100" autocomplete="organization-title" required value="<?php echo esc_attr( $sitestaffr_value( 'ht_title' ) ); ?>"></label>
				<label class="ht-check"><input type="checkbox" name="ht_authority" value="1" required<?php checked( '1', $sitestaffr_value( 'ht_authority' ) ); ?>><span>
					<?php
					/* translators: %s: the practice's name. */
					echo esc_html( sprintf( __( 'I am authorized to accept these terms on behalf of %s.', 'sitestaffr' ), $sitestaffr_practice ) );
					?>
				</span></label>
				<button type="submit" class="lp-btn lp-wide">
					<?php
					/* translators: %s: the practice's name. */
					echo esc_html( sprintf( __( 'Accept for %s', 'sitestaffr' ), $sitestaffr_practice ) );
					?>
				</button>
			</form>
			<p class="cs-small"><a href="<?php echo esc_url( SiteStaffr_App_Health_Terms::url( 'health-terms-send' ) ); ?>"><?php esc_html_e( 'Not the person who can accept? Send it to them', 'sitestaffr' ); ?></a></p>
		</section>
<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
