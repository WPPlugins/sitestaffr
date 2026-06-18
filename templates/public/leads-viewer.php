<?php
/**
 * Public Leads Viewer template (token-authenticated, no WordPress login).
 *
 * Reuses the transcript-viewer shell classes (sitestaffr-tv-*) for a consistent
 * branded look, with leads-specific table styling in sitestaffr-leads-viewer.css.
 *
 * Expects (from SiteStaffr_Leads::maybe_render_leads_page):
 *   $leads, $business_name, $logo_url, $cycle_start, $csv_url
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_lead_count = is_array( $leads ) ? count( $leads ) : 0;

$sitestaffr_cycle_label = '';
$sitestaffr_cycle_ts    = strtotime( (string) $cycle_start );
if ( false !== $sitestaffr_cycle_ts ) {
	$sitestaffr_cycle_label = gmdate( 'F j, Y', $sitestaffr_cycle_ts );
}

$sitestaffr_page_title = ! empty( $business_name )
	? $business_name . ' — Qualified Leads'
	: 'Qualified Leads';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $sitestaffr_page_title ); ?></title>
	<?php wp_head(); ?>
</head>
<body>

	<!-- Top Bar (contained) -->
	<div class="sitestaffr-tv-topbar">
		<div class="sitestaffr-tv-topbar-inner">
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="SiteStaffr">
			<?php if ( $sitestaffr_lead_count > 0 ) : ?>
				<a href="<?php echo esc_url( $csv_url ); ?>" class="sitestaffr-leads-csv-btn"><?php echo esc_html__( 'Download CSV', 'sitestaffr' ); ?></a>
			<?php endif; ?>
		</div>
	</div>

	<div class="sitestaffr-tv-container">

		<?php if ( ! empty( $business_name ) ) : ?>
			<div class="sitestaffr-tv-biz-header">
				<h1><?php echo esc_html( $business_name ); ?></h1>
			</div>
		<?php endif; ?>

		<div class="sitestaffr-tv-card">
			<div class="sitestaffr-tv-card-header">
				<h2><?php echo esc_html__( 'Qualified Leads', 'sitestaffr' ); ?></h2>
				<span class="sitestaffr-tv-card-meta">
					<?php
					if ( $sitestaffr_cycle_label ) {
						/* translators: %s: cycle start date */
						echo esc_html( sprintf( __( 'Current billing cycle — since %s', 'sitestaffr' ), $sitestaffr_cycle_label ) );
					}
					?>
				</span>
			</div>
			<div class="sitestaffr-tv-card-body">
				<p class="sitestaffr-leads-subhead">
					<span class="sitestaffr-leads-count">
						<?php
						/* translators: %d: number of leads */
						echo esc_html( sprintf( _n( '%d lead', '%d leads', $sitestaffr_lead_count, 'sitestaffr' ), $sitestaffr_lead_count ) );
						?>
					</span>
				</p>

				<?php if ( 0 === $sitestaffr_lead_count ) : ?>
					<p class="sitestaffr-tv-empty"><?php echo esc_html__( 'No qualified leads captured this cycle yet.', 'sitestaffr' ); ?></p>
				<?php else : ?>
					<table class="sitestaffr-leads-table">
						<thead>
							<tr>
								<th><?php echo esc_html__( 'Date', 'sitestaffr' ); ?></th>
								<th><?php echo esc_html__( 'Name', 'sitestaffr' ); ?></th>
								<th><?php echo esc_html__( 'Contact', 'sitestaffr' ); ?></th>
								<th><?php echo esc_html__( 'What they wanted', 'sitestaffr' ); ?></th>
								<th><?php echo esc_html__( 'Conversation', 'sitestaffr' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $leads as $sitestaffr_lead ) : ?>
								<?php
								$sitestaffr_transcript_url = class_exists( 'SiteStaffr_Magic_Link' ) ? SiteStaffr_Magic_Link::generate_url( (int) $sitestaffr_lead->id ) : '';
								$sitestaffr_clean_phone    = preg_replace( '/[^\d+]/', '', (string) $sitestaffr_lead->lead_phone );
								?>
								<tr>
									<td><?php echo esc_html( SiteStaffr_Leads::format_lead_date( $sitestaffr_lead ) ); ?></td>
									<td><?php echo esc_html( $sitestaffr_lead->lead_name ); ?></td>
									<td>
										<?php if ( ! empty( $sitestaffr_lead->lead_phone ) ) : ?>
											<a href="<?php echo esc_attr( 'tel:' . $sitestaffr_clean_phone ); ?>"><?php echo esc_html( $sitestaffr_lead->lead_phone ); ?></a><br>
										<?php endif; ?>
										<?php if ( ! empty( $sitestaffr_lead->lead_email ) ) : ?>
											<a href="<?php echo esc_attr( 'mailto:' . $sitestaffr_lead->lead_email ); ?>"><?php echo esc_html( $sitestaffr_lead->lead_email ); ?></a>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $sitestaffr_lead->lead_interest ); ?></td>
									<td>
										<?php if ( $sitestaffr_transcript_url ) : ?>
											<a href="<?php echo esc_url( $sitestaffr_transcript_url ); ?>"><?php echo esc_html__( 'View', 'sitestaffr' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
