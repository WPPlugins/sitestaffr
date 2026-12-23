<?php
/**
 * Setup wizard step 2, the plan cards (#739).
 *
 * A new site sees today's four cards. A site that already has a plan sees that plan marked and
 * the only button on it, because the free trial and the other plans no longer apply.
 *
 * Expects $wizard_plan_state from SiteStaffr_Wizard_Plan_State::from_cache().
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kind      = $wizard_plan_state['kind'];
$own_plan  = $wizard_plan_state['plan'];
$has_plan  = in_array( $kind, array( 'paid', 'free', 'comped' ), true );
$comped    = 'comped' === $kind;
$no_charge = __( 'No charge', 'sitestaffr' );

$plan_cards = array(
	'starter'  => array(
		'label'    => __( 'Starter', 'sitestaffr' ),
		'price'    => '$29',
		'minutes'  => __( '100 voice minutes included', 'sitestaffr' ),
		'features' => array(
			__( 'Unlimited AI text chat', 'sitestaffr' ),
			__( '2 AI voice options', 'sitestaffr' ),
			__( '57+ languages', 'sitestaffr' ),
			__( 'Email summaries after every conversation', 'sitestaffr' ),
		),
	),
	'business' => array(
		'label'    => __( 'Business', 'sitestaffr' ),
		'price'    => '$69',
		'minutes'  => __( '300 voice minutes included', 'sitestaffr' ),
		'features' => array(
			__( 'Unlimited AI text chat', 'sitestaffr' ),
			__( '5 AI voice options', 'sitestaffr' ),
			__( 'Custom greeting message', 'sitestaffr' ),
			__( '57+ languages', 'sitestaffr' ),
		),
	),
	'pro'      => array(
		'label'    => __( 'Pro', 'sitestaffr' ),
		'price'    => '$129',
		'minutes'  => __( '600 voice minutes included', 'sitestaffr' ),
		'features' => array(
			__( 'Unlimited AI text chat', 'sitestaffr' ),
			__( 'All 10 AI voices', 'sitestaffr' ),
			__( 'Custom greeting message', 'sitestaffr' ),
			__( '57+ languages', 'sitestaffr' ),
		),
	),
);

$show_trial_card = in_array( $kind, array( 'new', 'trial' ), true );
$show_first_card = $show_trial_card || 'free' === $kind || ( $comped && '' === $own_plan );

if ( $has_plan ) {
	$heading = __( 'Your plan', 'sitestaffr' );
	if ( 'free' === $kind ) {
		$description = __( 'This site is on the Free plan. Continue to keep it.', 'sitestaffr' );
	} elseif ( '' !== $own_plan ) {
		/* translators: %s: plan name, e.g. Starter. */
		$description = sprintf( __( 'This site is on %s. Continue to keep it.', 'sitestaffr' ), $plan_cards[ $own_plan ]['label'] );
	} else {
		$description = __( 'This site has a complimentary plan. Continue to keep it.', 'sitestaffr' );
	}
} elseif ( 'trial' === $kind ) {
	$heading     = __( 'Choose how you want to start', 'sitestaffr' );
	$description = __( 'Your free trial is already running. You can switch plans any time from Usage & Billing.', 'sitestaffr' );
} else {
	$heading     = __( 'Choose how you want to start', 'sitestaffr' );
	$description = __( 'The free trial needs no credit card. You can switch plans any time from Usage & Billing.', 'sitestaffr' );
}
?>
<h2><?php echo esc_html( $heading ); ?></h2>
<p class="sitestaffr-step-description">
	<?php echo esc_html( $description ); ?>
</p>

<div class="sitestaffr-plan-cards<?php echo $show_first_card ? ' sitestaffr-plan-cards--four' : ''; ?>">
	<?php if ( 'new' === $kind || 'trial' === $kind ) : ?>
		<?php $is_trial = 'trial' === $kind; ?>
		<div class="sitestaffr-plan-card sitestaffr-plan-trial<?php echo $is_trial ? ' sitestaffr-plan-card--yours' : ''; ?>" data-plan="free">
			<div class="sitestaffr-plan-badge"><?php echo $is_trial ? esc_html__( 'Your trial', 'sitestaffr' ) : esc_html__( 'Start here', 'sitestaffr' ); ?></div>
			<div class="sitestaffr-plan-name"><?php esc_html_e( 'Free Trial', 'sitestaffr' ); ?></div>
			<?php if ( $is_trial ) : ?>
				<?php /* translators: %s: number of trial days left. */ ?>
				<div class="sitestaffr-plan-price">$0<span>/<?php echo esc_html( sprintf( _n( '%s day left', '%s days left', $wizard_plan_state['trial_days_left'], 'sitestaffr' ), number_format_i18n( $wizard_plan_state['trial_days_left'] ) ) ); ?></span></div>
			<?php else : ?>
				<div class="sitestaffr-plan-price">$0<span>/<?php esc_html_e( '30 days', 'sitestaffr' ); ?></span></div>
			<?php endif; ?>
			<div class="sitestaffr-plan-minutes"><?php esc_html_e( '30 minutes included', 'sitestaffr' ); ?></div>
			<ul class="sitestaffr-plan-features">
				<?php if ( $is_trial ) : ?>
					<?php /* translators: %s: a date such as Dec 7. */ ?>
					<li><?php echo esc_html( sprintf( __( 'Ends %s', 'sitestaffr' ), wp_date( 'M j', $wizard_plan_state['trial_end_ts'] ) ) ); ?></li>
				<?php endif; ?>
				<li><?php esc_html_e( 'No credit card required', 'sitestaffr' ); ?></li>
				<li><?php esc_html_e( 'Try voice and text on your own site', 'sitestaffr' ); ?></li>
				<?php if ( ! $is_trial ) : ?>
					<li><?php esc_html_e( 'Upgrade whenever you are ready', 'sitestaffr' ); ?></li>
				<?php endif; ?>
			</ul>
			<button type="button" class="sitestaffr-plan-select-btn" id="start-free-trial" data-plan="free">
				<?php echo $is_trial ? esc_html__( 'Continue your trial', 'sitestaffr' ) : esc_html__( 'Start free trial', 'sitestaffr' ); ?>
			</button>
		</div>
	<?php elseif ( 'free' === $kind ) : ?>
		<div class="sitestaffr-plan-card sitestaffr-plan-card--yours" data-plan="free">
			<div class="sitestaffr-plan-badge"><?php esc_html_e( 'Your plan', 'sitestaffr' ); ?></div>
			<div class="sitestaffr-plan-name"><?php esc_html_e( 'Free plan', 'sitestaffr' ); ?></div>
			<div class="sitestaffr-plan-price">$0</div>
			<?php /* translators: %s: number of AI conversations per month. */ ?>
			<div class="sitestaffr-plan-minutes"><?php echo esc_html( sprintf( __( 'Text chat, %s AI conversations a month', 'sitestaffr' ), number_format_i18n( $wizard_plan_state['free_limit'] ) ) ); ?></div>
			<ul class="sitestaffr-plan-features">
				<li><?php esc_html_e( 'No voice', 'sitestaffr' ); ?></li>
				<?php if ( $wizard_plan_state['free_resets_ts'] ) : ?>
					<?php /* translators: %s: a date such as Dec 1. */ ?>
					<li><?php echo esc_html( sprintf( __( 'Resets %s', 'sitestaffr' ), wp_date( 'M j', $wizard_plan_state['free_resets_ts'] ) ) ); ?></li>
				<?php endif; ?>
			</ul>
			<button type="button" class="sitestaffr-plan-select-btn" data-plan="current"><?php esc_html_e( 'Continue on Free', 'sitestaffr' ); ?></button>
		</div>
	<?php elseif ( $comped && '' === $own_plan ) : ?>
		<div class="sitestaffr-plan-card sitestaffr-plan-card--yours" data-plan="complimentary">
			<div class="sitestaffr-plan-badge"><?php esc_html_e( 'Your plan', 'sitestaffr' ); ?></div>
			<div class="sitestaffr-plan-name"><?php esc_html_e( 'Complimentary', 'sitestaffr' ); ?></div>
			<div class="sitestaffr-plan-price"><?php echo esc_html( $no_charge ); ?></div>
			<ul class="sitestaffr-plan-features">
				<li><?php esc_html_e( 'No voice cap', 'sitestaffr' ); ?></li>
			</ul>
			<button type="button" class="sitestaffr-plan-select-btn" data-plan="current"><?php esc_html_e( 'Continue', 'sitestaffr' ); ?></button>
		</div>
	<?php endif; ?>

	<?php foreach ( $plan_cards as $key => $card ) : ?>
		<?php
		$is_yours   = $has_plan && $key === $own_plan;
		$is_popular = ! $has_plan && 'business' === $key;
		$classes    = 'sitestaffr-plan-card';
		if ( $is_yours ) {
			$classes .= ' sitestaffr-plan-card--yours';
		} elseif ( $has_plan ) {
			$classes .= ' sitestaffr-plan-card--other';
		} elseif ( $is_popular ) {
			$classes .= ' sitestaffr-plan-popular';
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-plan="<?php echo esc_attr( $key ); ?>">
			<?php if ( $is_yours ) : ?>
				<div class="sitestaffr-plan-badge"><?php esc_html_e( 'Your plan', 'sitestaffr' ); ?></div>
			<?php elseif ( $is_popular ) : ?>
				<div class="sitestaffr-plan-badge"><?php esc_html_e( 'Most Popular', 'sitestaffr' ); ?></div>
			<?php endif; ?>
			<div class="sitestaffr-plan-name"><?php echo esc_html( $card['label'] ); ?></div>
			<?php if ( $is_yours && $comped ) : ?>
				<div class="sitestaffr-plan-price"><?php echo esc_html( $no_charge ); ?></div>
			<?php else : ?>
				<div class="sitestaffr-plan-price"><?php echo esc_html( $card['price'] ); ?><span>/<?php esc_html_e( 'mo', 'sitestaffr' ); ?></span></div>
			<?php endif; ?>
			<div class="sitestaffr-plan-minutes"><?php echo esc_html( $card['minutes'] ); ?></div>
			<ul class="sitestaffr-plan-features">
				<?php foreach ( $card['features'] as $feature ) : ?>
					<li><?php echo esc_html( $feature ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $is_yours ) : ?>
				<button type="button" class="sitestaffr-plan-select-btn" data-plan="current">
					<?php /* translators: %s: plan name, e.g. Starter. */ ?>
					<?php echo esc_html( sprintf( __( 'Continue with %s', 'sitestaffr' ), $card['label'] ) ); ?>
				</button>
			<?php elseif ( ! $has_plan ) : ?>
				<button type="button" class="sitestaffr-plan-select-btn" data-plan="<?php echo esc_attr( $key ); ?>">
					<?php /* translators: %s: plan name, e.g. Starter. */ ?>
					<?php echo esc_html( sprintf( __( 'Select %s', 'sitestaffr' ), $card['label'] ) ); ?>
				</button>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>

<?php if ( $comped ) : ?>
	<p class="sitestaffr-plan-change-note">
		<?php esc_html_e( 'Questions about your plan?', 'sitestaffr' ); ?>
		<?php /* translators: %s: support email address. */ ?>
		<a href="mailto:support@sitestaffr.com"><?php echo esc_html( sprintf( __( 'Write to %s.', 'sitestaffr' ), 'support@sitestaffr.com' ) ); ?></a>
	</p>
<?php elseif ( $has_plan ) : ?>
	<p class="sitestaffr-plan-change-note"><?php esc_html_e( 'Want a different plan? Change it in Usage & Billing once setup is done.', 'sitestaffr' ); ?></p>
<?php endif; ?>

<div class="sitestaffr-wizard-checkout-msg" id="wizard-checkout-msg" role="alert" hidden>
	<span class="dashicons" aria-hidden="true"></span>
	<div>
		<p><b id="wizard-checkout-msg-title"></b></p>
		<p class="sitestaffr-wizard-checkout-msg-body" id="wizard-checkout-msg-body"></p>
	</div>
	<button type="button" class="sitestaffr-btn-next" id="wizard-checkout-msg-continue" hidden>
		<?php esc_html_e( 'Continue setup', 'sitestaffr' ); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
	</button>
</div>
