<?php
/**
 * Closes what app-screen-top.php opened: the "Powered by SiteStaffr" sign-off (the same partial
 * every App tab ends with) and the screens' one script.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-signoff.php'; ?>
	</div>
</main>
<script src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-app-lock.js?ver=' . rawurlencode( SITESTAFFR_VERSION ) ); ?>"></script>
</body>
</html>
