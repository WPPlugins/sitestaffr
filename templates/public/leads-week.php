<?php
/**
 * The leads app's This week tab (plugin #651, SiteStaffr App round 1, mockup 1): whether the
 * agent is working, the week's three numbers and what people asked about. Read only.
 *
 * Expects (from SiteStaffr_Leads_Page::render_week):
 *   $week, $window, $range, $status, $show_closed, $show_topics, $other_url, $chrome
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_stats = array(
	array( $week['conversations'], _n( 'conversation', 'conversations', $week['conversations'], 'sitestaffr' ) ),
	array( $week['leads'], _n( 'lead', 'leads', $week['leads'], 'sitestaffr' ) ),
);
if ( $show_closed ) {
	$sitestaffr_stats[] = array( $week['closed'], __( 'while closed', 'sitestaffr' ) );
}

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
		<div class="lp-wk-status">
			<span class="lp-wk-pill<?php echo 'ok' === $status['tone'] ? '' : ' is-warn'; ?>"><span class="lp-wk-dot" aria-hidden="true"></span><?php echo esc_html( $status['label'] ); ?></span>
			<?php if ( '' !== $status['detail'] ) : ?>
				<span><?php echo esc_html( $status['detail'] ); ?></span>
			<?php endif; ?>
		</div>

		<div class="lp-top">
			<b><?php echo esc_html( $window['current'] ? __( 'This week', 'sitestaffr' ) : __( 'Last week', 'sitestaffr' ) ); ?></b>
			<span><?php echo esc_html( $range ); ?></span>
		</div>

		<div class="lp-wk-stats">
			<?php foreach ( $sitestaffr_stats as $sitestaffr_stat ) : ?>
				<div class="lp-card lp-wk-stat"><b><?php echo esc_html( number_format_i18n( (int) $sitestaffr_stat[0] ) ); ?></b><span><?php echo esc_html( $sitestaffr_stat[1] ); ?></span></div>
			<?php endforeach; ?>
		</div>

		<?php if ( $show_topics ) : ?>
			<section class="lp-next">
				<h2><?php esc_html_e( 'What people asked about', 'sitestaffr' ); ?></h2>
				<div class="lp-card">
					<?php foreach ( $week['topics'] as $sitestaffr_topic => $sitestaffr_count ) : ?>
						<div class="lp-wk-topic"><span><?php echo esc_html( (string) $sitestaffr_topic ); ?></span><em><?php echo esc_html( number_format_i18n( (int) $sitestaffr_count ) ); ?></em></div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<p class="lp-wk-more"><a href="<?php echo esc_url( $other_url ); ?>"><?php echo esc_html( $window['current'] ? __( 'See last week', 'sitestaffr' ) : __( 'See this week', 'sitestaffr' ) ); ?></a></p>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
