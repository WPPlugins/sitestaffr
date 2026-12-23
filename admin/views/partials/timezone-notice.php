<?php
/**
 * "Is this your time zone?" (#696), under the business hours in the setup wizard and on Settings.
 *
 * Shown only while the site still runs on WordPress's default clock (no zone name, offset 0). Hours are
 * then read on UTC, so the chat would tell a Florida visitor "Closed" from noon on; until a zone is set
 * the chat says nothing about open or closed (SiteStaffr_Business_Hours::timezone_unset()).
 *
 * admin/js/sitestaffr-timezone-notice.js fills the button with the owner's browser time zone and saves it
 * through wp_ajax_sitestaffr_set_site_timezone. Everything the script needs rides on data attributes, so
 * the partial works on any screen that enqueues that script.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'SiteStaffr_Business_Hours' ) || ! SiteStaffr_Business_Hours::timezone_unset() ) {
	return;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-scoped.
$tz_utc_now = wp_date( get_option( 'time_format', 'g:i a' ), null, new DateTimeZone( 'UTC' ) );
?>
<div class="sitestaffr-tz-notice"
	data-sitestaffr-tz-notice
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'sitestaffr_set_site_timezone' ) ); ?>"
	data-use-label="<?php /* translators: %s: a city from the owner's time zone, like "New York". */ echo esc_attr__( 'Use %s time', 'sitestaffr' ); ?>"
	data-saving-label="<?php echo esc_attr__( 'Saving...', 'sitestaffr' ); ?>"
	data-error-label="<?php echo esc_attr__( 'That didn\'t save. Choose your time zone in Settings > General instead.', 'sitestaffr' ); ?>">
	<p>
		<strong><?php esc_html_e( 'Set your time zone', 'sitestaffr' ); ?></strong><br>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: the current time on UTC, like "6:20 pm". */
				__( 'Your site\'s clock is on UTC, where it\'s %s now. Until you set your own time zone, the chat won\'t tell visitors whether you\'re open.', 'sitestaffr' ),
				$tz_utc_now
			)
		);
		?>
	</p>
	<p class="sitestaffr-tz-actions">
		<button type="button" class="button button-primary sitestaffr-tz-use" hidden></button>
		<a href="<?php echo esc_url( admin_url( 'options-general.php#timezone_string' ) ); ?>"><?php esc_html_e( 'Choose it in Settings > General', 'sitestaffr' ); ?></a>
	</p>
	<p class="sitestaffr-tz-status" role="status" aria-live="polite"></p>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
