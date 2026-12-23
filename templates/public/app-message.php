<?php
/**
 * A one-line SiteStaffr App answer: a refused action, a check that could not run, a part of the
 * app not built yet (plugin #653).
 *
 * Expects $chrome, $heading, $line.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card">
			<span class="lp-big"><svg class="lp-i" aria-hidden="true"><use href="#i-alert"/></svg></span>
			<h1 class="cs-h"><?php echo esc_html( $heading ); ?></h1>
			<p class="cs-sub"><?php echo esc_html( $line ); ?></p>
		</section>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
