<?php
/**
 * The four-line summary of the health data terms (plugin #765), on the App's terms screen and the
 * signer's page. The third line follows Mario's 2026-11-19 ruling: lead emails to a practice carry
 * no visitor details at all, so the mockup's "name and contact details" would no longer be true.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_ht_lines = array(
	'ht-pass'  => __( 'Messages only pass through us, to the AI, your website and your recaps.', 'sitestaffr' ),
	'ht-ask'   => __( 'Visitors are asked not to share medical details; the AI never asks.', 'sitestaffr' ),
	'ht-recap' => __( 'Recap emails carry no visitor details, just the time and a link to the lead.', 'sitestaffr' ),
	'ht-leak'  => __( 'Any leak is reported to you within 10 business days.', 'sitestaffr' ),
);
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-ht-pass" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V21H3z"/></symbol>
	<symbol id="i-ht-ask" viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
	<symbol id="i-ht-recap" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
	<symbol id="i-ht-leak" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></symbol>
</svg>
<ul class="ht-sum">
	<?php foreach ( $sitestaffr_ht_lines as $sitestaffr_ht_icon => $sitestaffr_ht_line ) : ?>
		<li><svg class="lp-i" aria-hidden="true"><use href="#i-<?php echo esc_attr( $sitestaffr_ht_icon ); ?>"/></svg><span><?php echo esc_html( $sitestaffr_ht_line ); ?></span></li>
	<?php endforeach; ?>
</ul>
