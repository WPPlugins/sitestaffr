<?php
/**
 * The Contact details control on My AI Agent (middleware #488): what the agent collects.
 *
 * @var array $settings The sitestaffr_settings option.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_cd_current = SiteStaffr_Contact_Details::get( $settings );
$sitestaffr_cd_own     = SiteStaffr_Contact_Details::buttons_that_differ();
$sitestaffr_cd_labels  = array(
	'off'         => __( "Don't ask", 'sitestaffr' ),
	'phone'       => __( 'Phone', 'sitestaffr' ),
	'phone_email' => __( 'Phone and email', 'sitestaffr' ),
	'email'       => __( 'Email', 'sitestaffr' ),
);
?>
<div class="sitestaffr-cd">
	<div class="sitestaffr-cd-top">
		<b><?php esc_html_e( 'Contact details', 'sitestaffr' ); ?></b>
		<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Help', 'sitestaffr' ); ?>" data-tooltip="<?php esc_attr_e( 'Choose which contact details your AI agent asks visitors for before it wraps up.', 'sitestaffr' ); ?>">
			<span class="dashicons dashicons-info" aria-hidden="true"></span>
		</span>
		<span class="sitestaffr-cd-status"></span>
	</div>
	<span class="sitestaffr-cd-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Contact details', 'sitestaffr' ); ?>">
		<?php foreach ( SiteStaffr_Contact_Details::CHOICES as $sitestaffr_cd_choice ) : ?>
			<button type="button" role="radio" class="<?php echo $sitestaffr_cd_choice === $sitestaffr_cd_current ? 'is-on' : ''; ?>" aria-checked="<?php echo $sitestaffr_cd_choice === $sitestaffr_cd_current ? 'true' : 'false'; ?>" data-choice="<?php echo esc_attr( $sitestaffr_cd_choice ); ?>" data-line="<?php echo esc_attr( SiteStaffr_Contact_Details::line( $sitestaffr_cd_choice ) ); ?>"><?php echo esc_html( $sitestaffr_cd_labels[ $sitestaffr_cd_choice ] ); ?></button>
		<?php endforeach; ?>
	</span>
	<p class="sitestaffr-cd-line" aria-live="polite"><?php echo esc_html( SiteStaffr_Contact_Details::line( $sitestaffr_cd_current ) ); ?></p>
	<p class="description"><?php esc_html_e( "A visitor can always say no; your agent accepts it and doesn't ask again.", 'sitestaffr' ); ?></p>
	<?php if ( empty( $sitestaffr_cd_own ) ) : ?>
		<p class="description"><?php esc_html_e( "Buttons with their own form ask that form's questions instead.", 'sitestaffr' ); ?></p>
	<?php else : ?>
		<div class="sitestaffr-cd-own">
			<b><?php esc_html_e( 'Buttons that ask differently', 'sitestaffr' ); ?></b>
			<ul>
				<?php foreach ( $sitestaffr_cd_own as $sitestaffr_cd_row ) : ?>
					<li><a href="<?php echo esc_url( $sitestaffr_cd_row['url'] ); ?>"><?php echo esc_html( $sitestaffr_cd_row['label'] ); ?></a> <?php echo esc_html( $sitestaffr_cd_row['text'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
</div>
