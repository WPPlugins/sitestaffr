<?php
/**
 * The plan a site already has, as setup's plan step needs to know it (#739).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Wizard_Plan_State {

	const PLANS = array( 'starter', 'business', 'pro' );

	/**
	 * Decide which of five states a site is in from the billing cache.
	 *
	 * Order matters: comped beats everything, then paid, free, a running trial, else new.
	 *
	 * @param array $cache  Billing cache.
	 * @param int   $now_ts Now.
	 * @return array kind (comped|paid|free|trial|new), plan, trial_end_ts, trial_days_left, free_limit, free_resets_ts.
	 */
	public static function from_cache( array $cache, $now_ts ) {
		$now_ts = (int) $now_ts;
		$state  = array(
			'kind'            => 'new',
			'plan'            => '',
			'trial_end_ts'    => 0,
			'trial_days_left' => 0,
			'free_limit'      => 0,
			'free_resets_ts'  => 0,
		);

		$status    = isset( $cache['subscription_status'] ) ? (string) $cache['subscription_status'] : '';
		$plan_name = isset( $cache['plan_name'] ) ? (string) $cache['plan_name'] : '';
		$known     = in_array( $plan_name, self::PLANS, true ) ? $plan_name : '';

		if ( SiteStaffr_Billing_State::is_exempt( $cache ) ) {
			$state['kind'] = 'comped';
			$state['plan'] = $known;
			return $state;
		}

		if ( in_array( $status, array( 'active', 'past_due', 'unpaid' ), true ) && '' !== $known ) {
			$state['kind'] = 'paid';
			$state['plan'] = $known;
			return $state;
		}

		if ( SiteStaffr_Billing_State::is_free_plan( $cache ) ) {
			$usage                   = SiteStaffr_Billing_State::free_usage( $cache );
			$state['kind']           = 'free';
			$state['free_limit']     = null !== $usage ? (int) $usage['limit'] : 50;
			$state['free_resets_ts'] = ( null !== $usage && null !== $usage['resets_ts'] ) ? (int) $usage['resets_ts'] : 0;
			return $state;
		}

		if ( 'trial_active' === $status || 'trial' === $plan_name ) {
			$end = ! empty( $cache['subscription_current_period_end'] ) ? strtotime( (string) $cache['subscription_current_period_end'] ) : false;
			if ( false !== $end && $end > $now_ts ) {
				$credit                   = SiteStaffr_Billing_State::trial_credit_days( $cache, $now_ts );
				$state['kind']            = 'trial';
				$state['trial_end_ts']    = (int) $end;
				$state['trial_days_left'] = $credit > 0 ? $credit : (int) ceil( ( $end - $now_ts ) / DAY_IN_SECONDS );
			}
		}

		return $state;
	}
}
