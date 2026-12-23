<?php
/**
 * The SiteStaffr App's bottom, shared by every tab (plugin #580, #654): the "Powered by SiteStaffr"
 * sign-off that ends each tab (Home round 3, number 5), the phone's tab bar and the scripts. Closes
 * what leads-app-top.php opened.
 *
 * Expects $chrome and $sitestaffr_tabs (from leads-app-top.php).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-signoff.php'; ?>
	</div>
	<?php $sitestaffr_tabs( 'lp-bar' ); ?>
</main>
<script>/* SiteStaffr App (#653): the address bar never keeps the proof, so a copied address opens the locked page. */(function(){try{var u=new URL(window.location.href);if(u.searchParams.has('v')){u.searchParams.delete('v');window.history.replaceState(window.history.state,'',u.toString());}}catch(e){}}());</script>
<script>/* SiteStaffr App (#656): a change is sent once. A second tap on a form already sent does nothing, and its buttons grey out after the browser has read which one was pressed; coming back to the page enables them again. */(function(){function each(f,on){var b=f.querySelectorAll('button,input[type=submit]');for(var i=0;i<b.length;i++){b[i].disabled=on;}}document.addEventListener('submit',function(e){var f=e.target;if(!f||'post'!==f.method||e.defaultPrevented){return;}if(f.getAttribute('data-sent')){e.preventDefault();return;}f.setAttribute('data-sent','1');setTimeout(function(){each(f,true);},0);});window.addEventListener('pageshow',function(){var s=document.querySelectorAll('form[data-sent]');for(var i=0;i<s.length;i++){s[i].removeAttribute('data-sent');each(s[i],false);}});}());</script>
<?php if ( ! empty( $chrome['app'] ) ) : ?>
<script>window.sitestaffrLeadsApp = <?php echo wp_json_encode( array( 'sw' => $chrome['app']['sw'], 'scope' => $chrome['app']['scope'] ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<?php endif; ?>
<script src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-leads-page.js?ver=' . rawurlencode( SITESTAFFR_VERSION ) ); ?>" defer></script>
</body>
</html>
