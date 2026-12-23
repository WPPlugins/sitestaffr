<?php
/**
 * The "Powered by SiteStaffr" sign-off that ends every SiteStaffr App screen: each tab, and the
 * entry, locked, code and message screens on the way in (plugin #654). It is SiteStaffr's one mark
 * on those screens, so they share this one partial and its .lp-sign style and cannot drift apart.
 *
 * Static on purpose: no per-request data, so the locked page stays the same bytes for every GET.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
		<div class="lp-sign"><span><?php esc_html_e( 'Powered by', 'sitestaffr' ); ?></span><img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo-trim.png' ); ?>" alt="SiteStaffr"></div>
