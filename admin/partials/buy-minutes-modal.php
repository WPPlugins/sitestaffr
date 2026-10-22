<?php
// "Add voice minutes" window (shared on every SiteStaffr screen).
// One step before checkout: what is charged and how far it gets you (Usage & Billing mockup 2-rev1, #483).
if ( ! defined( 'WPINC' ) ) { die; }

$sitestaffr_buy_modal_balance = array(
	'included'  => 0,
	'purchased' => 0,
	'total'     => 0,
);

if ( isset( $included ) || isset( $purchased ) || isset( $total ) ) {
	$sitestaffr_buy_modal_balance['included']  = isset( $included ) ? max( 0, (int) $included ) : 0;
	$sitestaffr_buy_modal_balance['purchased'] = isset( $purchased ) ? max( 0, (int) $purchased ) : 0;
	$sitestaffr_buy_modal_balance['total']     = isset( $total )
		? max( 0, (int) $total )
		: ( $sitestaffr_buy_modal_balance['included'] + $sitestaffr_buy_modal_balance['purchased'] );
} elseif ( class_exists( 'SiteStaffr_Usage_Manager' ) ) {
	$sitestaffr_buy_modal_usage_manager = SiteStaffr_Usage_Manager::get_instance();
	if ( $sitestaffr_buy_modal_usage_manager && method_exists( $sitestaffr_buy_modal_usage_manager, 'get_minutes_balance' ) ) {
		$sitestaffr_live_balance = $sitestaffr_buy_modal_usage_manager->get_minutes_balance();
		if ( is_array( $sitestaffr_live_balance ) ) {
			$sitestaffr_buy_modal_balance['included']  = isset( $sitestaffr_live_balance['included'] ) ? max( 0, (int) $sitestaffr_live_balance['included'] ) : 0;
			$sitestaffr_buy_modal_balance['purchased'] = isset( $sitestaffr_live_balance['purchased'] ) ? max( 0, (int) $sitestaffr_live_balance['purchased'] ) : 0;
			$sitestaffr_buy_modal_balance['total']     = isset( $sitestaffr_live_balance['total'] )
				? max( 0, (int) $sitestaffr_live_balance['total'] )
				: ( $sitestaffr_buy_modal_balance['included'] + $sitestaffr_buy_modal_balance['purchased'] );
		}
	}
}

// Usage & Billing passes its pace: the opening line, and the minutes the rest of the cycle needs.
$sitestaffr_buy_modal_lead = ! empty( $sitestaffr_buy_modal_pace_line )
	? (string) $sitestaffr_buy_modal_pace_line
	/* translators: %d: voice minutes left. */
	: sprintf( __( 'You have %d voice minutes left.', 'sitestaffr' ), $sitestaffr_buy_modal_balance['total'] );
$sitestaffr_buy_modal_need = isset( $sitestaffr_buy_modal_shortfall ) && null !== $sitestaffr_buy_modal_shortfall ? (int) $sitestaffr_buy_modal_shortfall : '';
?>
<div class="sitestaffr-modal-overlay" id="sitestaffr-buy-modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="sitestaffr-buy-modal-title" style="display: none;" data-shortfall="<?php echo esc_attr( $sitestaffr_buy_modal_need ); ?>">
	<div class="sitestaffr-modal sitestaffr-ub-modal" role="document">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-buy-modal-title"><?php esc_html_e( 'Add voice minutes', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<p class="sitestaffr-ub-modal-lead"><?php echo esc_html( $sitestaffr_buy_modal_lead ); ?></p>
			<div class="sitestaffr-ub-step">
				<button type="button" class="sitestaffr-stepper-btn sitestaffr-stepper-minus" aria-label="<?php esc_attr_e( 'One pack fewer', 'sitestaffr' ); ?>" disabled>&minus;</button>
				<output id="sitestaffr-buy-packs-label" aria-live="polite"><?php esc_html_e( '1 pack, 60 minutes', 'sitestaffr' ); ?></output>
				<button type="button" class="sitestaffr-stepper-btn sitestaffr-stepper-plus" aria-label="<?php esc_attr_e( 'One pack more', 'sitestaffr' ); ?>">+</button>
				<input type="hidden" id="sitestaffr-addon-quantity" value="1">
			</div>
			<table class="sitestaffr-ub-sum" aria-live="polite">
				<tbody>
					<tr><td id="sitestaffr-modal-minutes"><?php esc_html_e( '60 voice minutes', 'sitestaffr' ); ?></td><td id="sitestaffr-modal-price"><?php esc_html_e( '$20', 'sitestaffr' ); ?></td></tr>
					<tr><td class="sitestaffr-ub-sum-note" colspan="2"><?php esc_html_e( 'Paid on the secure checkout page that opens next', 'sitestaffr' ); ?></td></tr>
					<tr class="t"><td><?php esc_html_e( 'Total', 'sitestaffr' ); ?></td><td id="sitestaffr-modal-total"><?php esc_html_e( '$20', 'sitestaffr' ); ?></td></tr>
				</tbody>
			</table>
			<p class="sitestaffr-ub-note" id="sitestaffr-buy-lasts">
				<svg class="sitestaffr-ub-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></svg>
				<span data-lasts="<?php esc_attr_e( 'Lasts until your reset at this pace. Add-on minutes never expire.', 'sitestaffr' ); ?>" data-plain="<?php esc_attr_e( 'Add-on minutes never expire.', 'sitestaffr' ); ?>"><?php esc_html_e( 'Add-on minutes never expire.', 'sitestaffr' ); ?></span>
			</p>
		</div>
		<div class="sitestaffr-modal-footer">
			<button type="button" class="button sitestaffr-modal-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" id="sitestaffr-buy-form">
				<input type="hidden" name="action" value="sitestaffr_billing_checkout">
				<input type="hidden" name="checkout_type" value="addon">
				<input type="hidden" name="addon_type" value="minutes_50">
				<input type="hidden" name="quantity" value="1" id="sitestaffr-buy-quantity">
				<?php wp_nonce_field( 'sitestaffr_billing_checkout' ); ?>
				<button type="submit" class="button button-primary sitestaffr-modal-confirm"><?php esc_html_e( 'Continue to payment', 'sitestaffr' ); ?></button>
			</form>
		</div>
	</div>
</div>
