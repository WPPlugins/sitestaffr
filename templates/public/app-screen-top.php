<?php
/**
 * The SiteStaffr App's locked, code, entry and message screens: the document head, the icons and
 * the header in the business's brand (plugin #653). Nothing here depends on the visitor, so the
 * locked page and the entry page stay the same bytes for everyone at one address.
 *
 * Expects $chrome (SiteStaffr_Leads_Page::locked_chrome()) and optionally $sitestaffr_cancel (a
 * URL for the header's Cancel).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_business = (string) $chrome['business_name'];
$sitestaffr_ver      = rawurlencode( SITESTAFFR_VERSION );
$sitestaffr_title    = ( '' !== $sitestaffr_business ? $sitestaffr_business . ' — ' : '' ) . __( 'Leads', 'sitestaffr' );
/* translators: %s: business name. */
$sitestaffr_app_name = trim( sprintf( __( '%s Leads', 'sitestaffr' ), wp_strip_all_tags( $sitestaffr_business ) ) );
$sitestaffr_style    = SiteStaffr_Leads_Page::brand_style( $chrome['palette'] );
$sitestaffr_cancel   = isset( $sitestaffr_cancel ) ? (string) $sitestaffr_cancel : '';
?>
<!DOCTYPE html>
<html lang="en" class="no-js">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="<?php echo esc_attr( $chrome['theme'] ); ?>">
	<meta name="mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( $sitestaffr_app_name ); ?>">
	<title><?php echo esc_html( $sitestaffr_title ); ?></title>
	<?php if ( ! empty( $chrome['app'] ) ) : ?>
		<link rel="manifest" href="<?php echo esc_url( $chrome['app']['manifest'] ); ?>">
		<link rel="apple-touch-icon" href="<?php echo esc_url( $chrome['app']['icon'] ); ?>">
	<?php endif; ?>
	<link rel="stylesheet" href="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css?ver=' . $sitestaffr_ver ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-leads-page.css?ver=' . $sitestaffr_ver ); ?>">
</head>
<body class="sitestaffr-lp"<?php echo '' !== $sitestaffr_style ? ' style="' . esc_attr( $sitestaffr_style ) . '"' : ''; ?>>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
	<symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></symbol>
	<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></symbol>
	<symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
	<symbol id="i-devlock" viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="2.5"/><rect x="9" y="11" width="6" height="5" rx="1"/><path d="M10.2 11V9.6a1.8 1.8 0 0 1 3.6 0V11"/></symbol>
	<symbol id="i-reset" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5"/></symbol>
	<symbol id="i-unlink" viewBox="0 0 24 24"><path d="M9 17H7A5 5 0 0 1 7 7h2M15 7h2a5 5 0 0 1 4 8M8 12h3M2 2l20 20"/></symbol>
	<symbol id="i-out" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></symbol>
</svg>

<main class="lp-app">
	<?php // The screens on the way in center the business over the card, as on a sign-in page (header round 1, number 4). ?>
	<header class="lp-head lp-apphead is-center">
		<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-brand.php'; ?>
		<?php if ( '' !== $sitestaffr_cancel ) : ?>
			<a class="cs-cancel" href="<?php echo esc_url( $sitestaffr_cancel ); ?>"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></a>
		<?php endif; ?>
	</header>

	<div class="lp-col">
