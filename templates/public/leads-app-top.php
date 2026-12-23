<?php
/**
 * The SiteStaffr App's top, shared by every tab (plugin #580, This week #651, the four tabs #654):
 * the document head, the icon sprite, the header in the business's brand, the tabs a computer
 * shows under it, and on the Leads tab its Waiting, Everyone and All conversations (#655).
 * A phone shows the same four tabs at the bottom (leads-app-bottom.php).
 *
 * Expects $chrome (SiteStaffr_Leads_Page::app_chrome()), and optionally $sitestaffr_page_css
 * (SiteStaffr_Paper::page_css(), the line at the foot of each printed page).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_business = (string) $chrome['business_name'];
$sitestaffr_ver      = rawurlencode( SITESTAFFR_VERSION );
$sitestaffr_sections = array(
	'home'    => array( $chrome['home_url'], __( 'Home', 'sitestaffr' ), 'home' ),
	'leads'   => array( $chrome['page_url'], __( 'Leads', 'sitestaffr' ), 'people' ),
	'agent'   => array( $chrome['agent_url'], __( 'Agent', 'sitestaffr' ), 'agent' ),
	'account' => array( $chrome['account_url'], __( 'Account', 'sitestaffr' ), 'card' ),
);
// The open tab. A missing or unknown section falls back to Leads, the screen this page always was.
$sitestaffr_section  = ( isset( $chrome['section'] ) && isset( $sitestaffr_sections[ $chrome['section'] ] ) ) ? $chrome['section'] : 'leads';
$sitestaffr_title    = ( '' !== $sitestaffr_business ? $sitestaffr_business . ' — ' : '' ) . $sitestaffr_sections[ $sitestaffr_section ][1];
// The home screen name. iPhone reads this meta, not the manifest, so it matches serve_manifest().
/* translators: %s: business name. */
$sitestaffr_app_name = trim( sprintf( __( '%s Leads', 'sitestaffr' ), wp_strip_all_tags( $sitestaffr_business ) ) );
$sitestaffr_style    = SiteStaffr_Leads_Page::brand_style( $chrome['palette'] );

/**
 * The four tabs, for the top (computer) and the bottom bar (phone). The Leads tab carries the
 * number of people waiting.
 *
 * @param string $where 'is-top' or 'lp-bar'.
 */
$sitestaffr_tabs = static function ( $where ) use ( $chrome, $sitestaffr_sections, $sitestaffr_section ) {
	echo '<nav class="lp-tabs ' . esc_attr( $where ) . '" aria-label="' . esc_attr__( 'App', 'sitestaffr' ) . '">';
	foreach ( $sitestaffr_sections as $sitestaffr_key => $tab ) {
		$on = $sitestaffr_key === $sitestaffr_section;
		echo '<a class="lp-tab' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( $tab[0] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>';
		echo '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $tab[2] ) . '"/></svg>' . esc_html( $tab[1] );
		if ( 'leads' === $sitestaffr_key && $chrome['waiting'] > 0 ) {
			/* translators: %d: number of people waiting. */
			echo '<span class="lp-count" aria-label="' . esc_attr( sprintf( _n( '%d waiting', '%d waiting', $chrome['waiting'], 'sitestaffr' ), $chrome['waiting'] ) ) . '">' . esc_html( (string) (int) $chrome['waiting'] ) . '</span>';
		}
		echo '</a>';
	}
	echo '</nav>';
};

/** The Leads tab's own views, under the tab bar on every device (#655: the week opens from Home). */
$sitestaffr_views = array(
	'waiting'  => array( $chrome['page_url'], __( 'Waiting', 'sitestaffr' ) ),
	'everyone' => array( $chrome['everyone_url'], __( 'Everyone', 'sitestaffr' ) ),
	'all'      => array( $chrome['all_url'], __( 'All conversations', 'sitestaffr' ) ),
);
?>
<!DOCTYPE html>
<html lang="en">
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
	<link rel="stylesheet" href="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . SiteStaffr_Paper::STYLE . '?ver=' . $sitestaffr_ver ); ?>">
	<?php if ( ! empty( $sitestaffr_page_css ) ) : ?>
		<style><?php echo $sitestaffr_page_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SiteStaffr_Paper::page_css() escapes every string it writes. ?></style>
	<?php endif; ?>
</head>
<body class="sitestaffr-lp"<?php echo '' !== $sitestaffr_style ? ' style="' . esc_attr( $sitestaffr_style ) . '"' : ''; ?>>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
	<symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></symbol>
	<symbol id="i-mic" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/></symbol>
	<symbol id="i-chat" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></symbol>
	<symbol id="i-form" viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></symbol>
	<symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
	<symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
	<symbol id="i-cloud" viewBox="0 0 24 24"><path d="M17.5 19a4.5 4.5 0 1 0-1.3-8.8A6 6 0 0 0 4.6 12.4 3.5 3.5 0 0 0 6.5 19z"/></symbol>
	<symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
	<symbol id="i-people" viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/></symbol>
	<symbol id="i-list" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></symbol>
	<symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></symbol>
	<symbol id="i-week" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/></symbol>
	<symbol id="i-home" viewBox="0 0 24 24"><path d="M3 11 12 3l9 8M5 9.5V21h14V9.5"/></symbol>
	<symbol id="i-agent" viewBox="0 0 24 24"><rect x="4" y="7" width="16" height="13" rx="3"/><path d="M12 3v4M9 13h.01M15 13h.01M9 17h6"/></symbol>
	<symbol id="i-card" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></symbol>
</svg>

<main class="lp-app">
	<?php // Everyone's Print draws its own letterhead (leads-everyone.php), so the app's header stays off paper there. ?>
	<header class="lp-head lp-apphead<?php echo 'everyone' === $chrome['tab'] ? ' r-screen-only' : ''; ?>">
		<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-brand.php'; ?>
	</header>

	<div class="lp-col">
		<?php $sitestaffr_tabs( 'is-top' ); ?>
		<?php if ( 'leads' === $sitestaffr_section ) : ?>
			<nav class="lp-sub" aria-label="<?php esc_attr_e( 'Leads', 'sitestaffr' ); ?>">
				<?php foreach ( $sitestaffr_views as $sitestaffr_key => $sitestaffr_view ) : ?>
					<a class="<?php echo $sitestaffr_key === $chrome['tab'] ? 'is-on' : ''; ?>" href="<?php echo esc_url( $sitestaffr_view[0] ); ?>"<?php echo $sitestaffr_key === $chrome['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $sitestaffr_view[1] ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
