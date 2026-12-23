<?php
/**
 * The business in the SiteStaffr App header, for every App screen (header round 1, 2026-11-09):
 * a wide logo alone, or a 44px tile (logo, icon or initials) beside the name set as a wordmark.
 * SiteStaffr_Leads_Page::header_layout() decides from site settings only, so this prints the
 * same bytes for every visitor at one address.
 *
 * Expects $chrome (its 'head' is header_layout()) and $sitestaffr_business.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_head = $chrome['head'];
?>
<span class="lp-brandmark is-<?php echo esc_attr( $sitestaffr_head['mode'] ); ?>">
	<?php if ( 'logo' === $sitestaffr_head['mode'] ) : ?>
		<img class="lp-logo<?php echo $sitestaffr_head['alone'] ? ' is-alone' : ''; ?>" src="<?php echo esc_url( $sitestaffr_head['logo'] ); ?>" alt="<?php echo esc_attr( $sitestaffr_business ); ?>">
	<?php else : ?>
		<?php if ( 'image' === $sitestaffr_head['tile'] ) : ?>
			<span class="lp-tile<?php echo $sitestaffr_head['full'] ? ' is-full' : ''; ?>"><img src="<?php echo esc_url( $sitestaffr_head['src'] ); ?>" alt=""></span>
		<?php else : ?>
			<span class="lp-tile is-initials" aria-hidden="true"><?php echo esc_html( $sitestaffr_head['initials'] ); ?></span>
		<?php endif; ?>
		<b<?php echo $sitestaffr_head['long'] ? ' class="is-long"' : ''; ?>><?php echo esc_html( $sitestaffr_head['name'] ); ?></b>
	<?php endif; ?>
</span>
