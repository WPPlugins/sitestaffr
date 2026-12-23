<?php
/**
 * Usage Manager for minute-based quota management.
 *
 * Legacy local billing path (pre-cutover). When SITESTAFFR_BILLING_CUTOVER
 * is enabled, get_minutes_balance() reads from middleware-backed cache instead.
 *
 * - Consumption order: included minutes first, then purchased (add-on)
 * - 30-second free threshold (calls <30s don't deduct minutes)
 * - When exhausted: the entitlement gate blocks at middleware level
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table names are internally derived from $wpdb->prefix and values are sanitized/prepared before query execution.
class SiteStaffr_Usage_Manager {

    private static $instance = null;

    /**
     * Free threshold in seconds.
     *
     * Calls shorter than this don't deduct minutes.
     */
    private $free_threshold = 30;

    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
    }

    private function __clone() {
    }

    public function __wakeup() {
        throw new Exception( 'Cannot unserialize singleton' );
    }

    public static function plan_quota_table() {
        /*
         * THE ONLY COPY. Mirrors config/billing.js `included_seconds` in the middleware,
         * which is the authority, and the pricing published on sitestaffr.com.
         *
         * ⚠️ Stale duplicate copies once showed two different quotas for the same plan on
         * one screen after a repricing. Every consumer must call this; the
         * plan-quota-single-source test fails if a second copy appears or values drift.
         */
        return array(
            'trial'    => 30,
            'starter'  => 100,
            'business' => 300,
            'pro'      => 600,
        );
    }

    /**
     * Included voice minutes for a plan; null resolves the site's active plan, unknown falls back to Starter.
     */
    public static function plan_quota_minutes( $plan = null ) {
        $quotas = self::plan_quota_table();
        if ( null === $plan || '' === $plan ) {
            $plan = self::resolve_active_plan();
        }
        $plan = sanitize_key( $plan );
        return isset( $quotas[ $plan ] ) ? (int) $quotas[ $plan ] : (int) $quotas['starter'];
    }

    /**
     * The site's active plan key, from the middleware billing cache when available.
     */
    public static function resolve_active_plan() {
        $plan_name = '';
        if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
            $cache = SiteStaffr_Billing_State::get_cache();
            $plan_name = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
        }
        if ( empty( $plan_name ) ) {
            $subscription = get_option( 'sitestaffr_subscription', array() );
            $plan_name = isset( $subscription['plan_name'] ) ? sanitize_key( $subscription['plan_name'] ) : 'starter';
        }
        return $plan_name;
    }

    private static function get_plan_included_minutes() {
        return self::plan_quota_minutes();
    }

    /**
     * Current balance; runs the monthly reset check first.
     *
     * @return   array    Balance array with keys: included, purchased, total.
     */
    public function get_minutes_balance() {
        // Phase 5 cutover path: read middleware-backed billing cache.
        if ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_cutover_enabled() ) {
            $cache_balance = SiteStaffr_Billing_State::get_minutes_balance();
            if ( is_array( $cache_balance ) ) {
                return $cache_balance;
            }
        }

        // Modifies the balance when a reset is due.
        $this->check_monthly_reset();

        $balance = get_option( 'sitestaffr_minute_balance', array() );

        $balance = wp_parse_args(
            $balance,
            array(
                'included_minutes_remaining'       => self::get_plan_included_minutes(),
                'purchased_minutes_remaining'      => 0,
                'last_reset_date'                  => current_time( 'Y-m-d' ),
                'total_included_used_this_period'  => 0,
                'total_purchased_used_lifetime'    => 0,
            )
        );

        return array(
            'included'  => (int) $balance['included_minutes_remaining'],
            'purchased' => (int) $balance['purchased_minutes_remaining'],
            'total'     => (int) $balance['included_minutes_remaining'] + (int) $balance['purchased_minutes_remaining'],
        );
    }

    public function has_minutes_available( $required_minutes = 1 ) {
        $balance = $this->get_minutes_balance();
        return $balance['total'] >= $required_minutes;
    }

    /**
     * Deduct minutes for a call: under 30 seconds is free, otherwise ROUND(duration / 60)
     * from included minutes first, then purchased.
     *
     * @return   array|WP_Error            Success array or WP_Error on failure.
     */
    public function deduct_minutes( $call_id, $duration_seconds ) {
        global $wpdb;

        if ( ! is_numeric( $call_id ) || $call_id <= 0 ) {
            return new WP_Error(
                'invalid_call_id',
                __( 'Invalid conversation ID provided', 'sitestaffr' )
            );
        }

        if ( ! is_numeric( $duration_seconds ) || $duration_seconds < 0 ) {
            return new WP_Error(
                'invalid_duration',
                __( 'Invalid duration provided', 'sitestaffr' )
            );
        }

        if ( $duration_seconds < $this->free_threshold ) {
            $calls_table = $wpdb->prefix . 'phoneease_calls';
            $classification_update = $wpdb->update(
                $calls_table,
                array(
                    'is_billable'      => 0,
                    'billable_minutes' => 0,
                ),
                array( 'id' => (int) $call_id ),
                array( '%d', '%d' ),
                array( '%d' )
            );

            if ( false === $classification_update ) {
                SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Failed to mark under-threshold call {$call_id} as non-billable - {$wpdb->last_error}" );
            }

            return array(
                'success'  => true,
                'deducted' => 0,
                'balance'  => $this->get_minutes_balance(),
                'reason'   => 'under_free_threshold',
            );
        }

        // Calls >= 30s are billed for the full duration (the threshold only exempts sub-30s calls).
        $billable_seconds = $duration_seconds;
        $billable_minutes = (int) round( $billable_seconds / 60 );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $balance = get_option( 'sitestaffr_minute_balance', array() );

            $balance = wp_parse_args(
                $balance,
                array(
                    'included_minutes_remaining'       => self::get_plan_included_minutes(),
                    'purchased_minutes_remaining'      => 0,
                    'last_reset_date'                  => current_time( 'Y-m-d' ),
                    'total_included_used_this_period'  => 0,
                    'total_purchased_used_lifetime'    => 0,
                )
            );

            $included_remaining  = (int) $balance['included_minutes_remaining'];
            $purchased_remaining = (int) $balance['purchased_minutes_remaining'];

            $total_available = $included_remaining + $purchased_remaining;
            if ( $total_available < $billable_minutes ) {
                $wpdb->query( 'ROLLBACK' );

                return new WP_Error(
                    'insufficient_minutes',
                    sprintf(
                        /* translators: %1$d: Required minutes, %2$d: Available minutes */
                        __( 'Insufficient minutes. Required: %1$d, Available: %2$d', 'sitestaffr' ),
                        $billable_minutes,
                        $total_available
                    )
                );
            }

            // Deduct from included minutes first, then purchased
            $deducted_from = '';
            $minutes_from_included = 0;
            $minutes_from_purchased = 0;

            if ( $included_remaining >= $billable_minutes ) {
                // All from included
                $minutes_from_included = $billable_minutes;
                $balance['included_minutes_remaining'] = $included_remaining - $billable_minutes;
                $deducted_from = 'included';
            } else {
                // Part from included, part from purchased
                $minutes_from_included = $included_remaining;
                $minutes_from_purchased = $billable_minutes - $included_remaining;

                $balance['included_minutes_remaining'] = 0;
                $balance['purchased_minutes_remaining'] = $purchased_remaining - $minutes_from_purchased;
                $deducted_from = 'included+purchased';
            }

            $balance['total_included_used_this_period'] = (int) $balance['total_included_used_this_period'] + $minutes_from_included;
            $balance['total_purchased_used_lifetime'] = (int) $balance['total_purchased_used_lifetime'] + $minutes_from_purchased;

            $update_result = update_option( 'sitestaffr_minute_balance', $balance );

            if ( ! $update_result && get_option( 'sitestaffr_minute_balance' ) !== $balance ) {
                throw new Exception( 'Failed to update minute balance option' );
            }

            $calls_table = $wpdb->prefix . 'phoneease_calls';

            $update_call_result = $wpdb->update(
                $calls_table,
                array(
                    'billable_minutes' => $billable_minutes,
                    'deducted_from'    => $deducted_from,
                ),
                array( 'id' => $call_id ),
                array( '%s', '%s' ),
                array( '%d' )
            );

            if ( $update_call_result === false ) {
                throw new Exception( 'Failed to update call record: ' . $wpdb->last_error );
            }

            $billing_table = $wpdb->prefix . 'phoneease_billing_transactions';

            $transaction_result = $wpdb->insert(
                $billing_table,
                array(
                    'user_id'            => get_current_user_id(),
                    'transaction_type'   => 'deduction',
                    'amount'             => 0.00,
                    'minutes_added'      => -$billable_minutes,
                    'description'        => sprintf(
                        'Call deduction: %d minutes (%s) - Call ID: %d',
                        $billable_minutes,
                        $deducted_from,
                        $call_id
                    ),
                    'created_at'         => current_time( 'mysql' ),
                ),
                array( '%d', '%s', '%f', '%d', '%s', '%s' )
            );

            if ( $transaction_result === false ) {
                throw new Exception( 'Failed to log billing transaction: ' . $wpdb->last_error );
            }

            $wpdb->query( 'COMMIT' );

            SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Successfully deducted {$billable_minutes} minutes for call ID {$call_id}" );

            return array(
                'success'  => true,
                'deducted' => $billable_minutes,
                'balance'  => array(
                    'included'  => (int) $balance['included_minutes_remaining'],
                    'purchased' => (int) $balance['purchased_minutes_remaining'],
                    'total'     => (int) $balance['included_minutes_remaining'] + (int) $balance['purchased_minutes_remaining'],
                ),
            );

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );

            SiteStaffr_Logger::legacy( 'SiteStaffr Usage Manager: Deduction failed - ' . $e->getMessage() );

            return new WP_Error(
                'deduction_failed',
                sprintf(
                    /* translators: %s: Error message */
                    __( 'Failed to deduct minutes: %s', 'sitestaffr' ),
                    $e->getMessage()
                )
            );
        }
    }

    /**
     * Add purchased minutes to the balance ($10 = 100 minutes) and record the transaction.
     *
     * @param    float     $amount                  Amount paid (e.g., 10.00).
     * @param    string    $stripe_transaction_id   Stripe transaction ID (optional).
     * @return   array|WP_Error                     Success array or WP_Error on failure.
     */
    public function purchase_minutes( $amount, $stripe_transaction_id = null ) {
        global $wpdb;

        if ( ! is_numeric( $amount ) || $amount <= 0 ) {
            return new WP_Error(
                'invalid_amount',
                __( 'Invalid purchase amount provided', 'sitestaffr' )
            );
        }

        // Calculate minutes: $10 = 100 minutes
        $minutes_purchased = (int) ( $amount / 10 ) * 100;

        if ( $minutes_purchased <= 0 ) {
            return new WP_Error(
                'invalid_minutes',
                __( 'Purchase amount too small to generate minutes', 'sitestaffr' )
            );
        }

        SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Processing purchase of {$minutes_purchased} minutes for \${$amount}" );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $balance = get_option( 'sitestaffr_minute_balance', array() );

            $balance = wp_parse_args(
                $balance,
                array(
                    'included_minutes_remaining'       => self::get_plan_included_minutes(),
                    'purchased_minutes_remaining'      => 0,
                    'last_reset_date'                  => current_time( 'Y-m-d' ),
                    'total_included_used_this_period'  => 0,
                    'total_purchased_used_lifetime'    => 0,
                )
            );

            $balance['purchased_minutes_remaining'] = (int) $balance['purchased_minutes_remaining'] + $minutes_purchased;

            $update_result = update_option( 'sitestaffr_minute_balance', $balance );

            if ( ! $update_result && get_option( 'sitestaffr_minute_balance' ) !== $balance ) {
                throw new Exception( 'Failed to update minute balance option' );
            }

            $billing_table = $wpdb->prefix . 'phoneease_billing_transactions';

            $transaction_result = $wpdb->insert(
                $billing_table,
                array(
                    'user_id'               => get_current_user_id(),
                    'transaction_type'      => 'purchase',
                    'amount'                => $amount,
                    'minutes_added'         => $minutes_purchased,
                    'description'           => sprintf(
                        'Purchased %d minutes for $%.2f',
                        $minutes_purchased,
                        $amount
                    ),
                    'stripe_transaction_id' => $stripe_transaction_id,
                    'created_at'            => current_time( 'mysql' ),
                ),
                array( '%d', '%s', '%f', '%d', '%s', '%s', '%s' )
            );

            if ( $transaction_result === false ) {
                throw new Exception( 'Failed to log billing transaction: ' . $wpdb->last_error );
            }

            $wpdb->query( 'COMMIT' );

            SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Successfully purchased {$minutes_purchased} minutes" );

            return array(
                'success'       => true,
                'minutes_added' => $minutes_purchased,
                'new_balance'   => array(
                    'included'  => (int) $balance['included_minutes_remaining'],
                    'purchased' => (int) $balance['purchased_minutes_remaining'],
                    'total'     => (int) $balance['included_minutes_remaining'] + (int) $balance['purchased_minutes_remaining'],
                ),
            );

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );

            SiteStaffr_Logger::legacy( 'SiteStaffr Usage Manager: Purchase failed - ' . $e->getMessage() );

            return new WP_Error(
                'purchase_failed',
                sprintf(
                    /* translators: %s: Error message */
                    __( 'Failed to purchase minutes: %s', 'sitestaffr' ),
                    $e->getMessage()
                )
            );
        }
    }

    /**
     * Reset included minutes to the plan quota when the billing cycle has rolled over.
     * Never touches purchased minutes.
     *
     * @return   bool    True if reset occurred, false otherwise.
     */
    public function check_monthly_reset() {
        global $wpdb;

        $subscription = get_option( 'sitestaffr_subscription', array() );

        $subscription = wp_parse_args(
            $subscription,
            array(
                'billing_cycle_start' => current_time( 'Y-m-d' ),
                'next_billing_date'   => current_datetime()->modify( '+1 month' )->format( 'Y-m-d' ),
            )
        );

        $balance = get_option( 'sitestaffr_minute_balance', array() );

        $balance = wp_parse_args(
            $balance,
            array(
                'included_minutes_remaining'       => self::get_plan_included_minutes(),
                'purchased_minutes_remaining'      => 0,
                'last_reset_date'                  => current_time( 'Y-m-d' ),
                'total_included_used_this_period'  => 0,
                'total_purchased_used_lifetime'    => 0,
            )
        );

        $last_reset_date = $balance['last_reset_date'];
        $current_date = current_time( 'Y-m-d' );

        if ( $current_date < $subscription['next_billing_date'] ) {
            return false;
        }

        SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Monthly reset triggered (last reset: {$last_reset_date}, current: {$current_date})" );

        $wpdb->query( 'START TRANSACTION' );

        try {
            $previous_included_remaining = $balance['included_minutes_remaining'];
            $previous_included_used = $balance['total_included_used_this_period'];

            $balance['included_minutes_remaining'] = self::get_plan_included_minutes();
            $balance['last_reset_date'] = $current_date;
            $balance['total_included_used_this_period'] = 0;

            // DO NOT touch purchased minutes or the purchased usage counter.

            $update_result = update_option( 'sitestaffr_minute_balance', $balance );

            if ( ! $update_result && get_option( 'sitestaffr_minute_balance' ) !== $balance ) {
                throw new Exception( 'Failed to update minute balance option' );
            }

            $subscription['billing_cycle_start'] = $current_date;
            $current_cycle_date                 = date_create_immutable( $current_date, wp_timezone() );
            $subscription['next_billing_date'] = $current_cycle_date instanceof DateTimeImmutable
                ? $current_cycle_date->modify( '+1 month' )->format( 'Y-m-d' )
                : current_datetime()->modify( '+1 month' )->format( 'Y-m-d' );

            $subscription_result = update_option( 'sitestaffr_subscription', $subscription );

            if ( ! $subscription_result && get_option( 'sitestaffr_subscription' ) !== $subscription ) {
                throw new Exception( 'Failed to update subscription option' );
            }

            $billing_table = $wpdb->prefix . 'phoneease_billing_transactions';

            $transaction_result = $wpdb->insert(
                $billing_table,
                array(
                    'user_id'          => get_current_user_id(),
                    'transaction_type' => 'monthly_reset',
                    'amount'           => 0.00,
                    'minutes_added'    => self::get_plan_included_minutes(),
                    'description'      => sprintf(
                        'Monthly billing cycle reset: %d included minutes restored (previous period: %d remaining, %d used)',
                        self::get_plan_included_minutes(),
                        $previous_included_remaining,
                        $previous_included_used
                    ),
                    'created_at'       => current_time( 'mysql' ),
                ),
                array( '%d', '%s', '%f', '%d', '%s', '%s' )
            );

            if ( $transaction_result === false ) {
                throw new Exception( 'Failed to log reset transaction: ' . $wpdb->last_error );
            }

            $wpdb->query( 'COMMIT' );

            SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Monthly reset completed successfully (next reset: {$subscription['next_billing_date']})" );

            return true;

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );

            SiteStaffr_Logger::legacy( 'SiteStaffr Usage Manager: Monthly reset failed - ' . $e->getMessage() );

            return false;
        }
    }

    /**
     * Record a blocked call (no minutes available) for analytics:
     * minute_quota_exceeded = 1, call_status = 'blocked-no-minutes', billable_minutes = 0.
     *
     * @param    string    $phone_number    Caller phone number.
     * @param    string    $session_id      Session identifier (optional).
     * @return   int|WP_Error               Call ID on success, WP_Error on failure.
     */
    public function record_blocked_call( $phone_number, $session_id = null ) {
        global $wpdb;

        if ( empty( $phone_number ) ) {
            return new WP_Error(
                'invalid_phone_number',
                __( 'Phone number is required', 'sitestaffr' )
            );
        }

        $to_number = '';

        if ( empty( $session_id ) ) {
            $session_id = 'BLOCKED_' . uniqid();
        }

        $calls_table = $wpdb->prefix . 'phoneease_calls';

        $result = $wpdb->insert(
            $calls_table,
            array(
                'session_id'             => $session_id,
                'from_number'            => $phone_number,
                'to_number'              => $to_number,
                'call_status'            => 'blocked-no-minutes',
                'is_billable'            => 0,
                'call_duration'          => 0,
                'billable_minutes'       => 0.00,
                'minute_quota_exceeded'  => 1,
                'started_at'             => time(), // Unix timestamp (timezone-agnostic)
                'ended_at'               => current_time( 'mysql' ),
                'is_read'                => 0,
                'is_test_call'           => 0,
                'created_at'             => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%s', '%d', '%d', '%s' ) // started_at is now %d (int)
        );

        if ( $result === false ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Usage Manager: Failed to record blocked call - ' . $wpdb->last_error );

            return new WP_Error(
                'database_error',
                sprintf(
                    /* translators: %s: Error message */
                    __( 'Failed to record blocked conversation: %s', 'sitestaffr' ),
                    $wpdb->last_error
                )
            );
        }

        $call_id = $wpdb->insert_id;

        SiteStaffr_Logger::legacy( "SiteStaffr Usage Manager: Blocked call recorded with ID {$call_id}" );

        return $call_id;
    }

    /**
     * Usage statistics for a date range; defaults to the current billing period.
     *
     * @param    string    $start_date    Start date (Y-m-d format, optional).
     * @param    string    $end_date      End date (Y-m-d format, optional).
     * @return   array                    Usage statistics array.
     */
    public function get_usage_stats( $start_date = null, $end_date = null ) {
        global $wpdb;

        $calls_table = $wpdb->prefix . 'phoneease_calls';

        if ( empty( $start_date ) || empty( $end_date ) ) {
            $balance = get_option( 'sitestaffr_minute_balance', array() );
            $start_date = isset( $balance['last_reset_date'] ) ? $balance['last_reset_date'] : current_time( 'Y-m-d' );
            $end_date = current_time( 'Y-m-d' );
        }

        // Normalize date inputs to full-day datetime window.
        $start_dt = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $start_date ) ? $start_date . ' 00:00:00' : $start_date;
        $end_dt   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $end_date ) ? $end_date . ' 23:59:59' : $end_date;

        $free_threshold = (int) $this->free_threshold;
        $effective_minutes_expr = "CASE
            WHEN billable_minutes IS NOT NULL AND billable_minutes > 0 THEN billable_minutes
            WHEN call_duration >= {$free_threshold} THEN ROUND(call_duration / 60)
            ELSE 0
        END";

        // Minutes are voice-only. Text chats live in the same table with a
        // billable on-screen duration, so every minute SUM below is scoped to
        // voice; without this, text time is double-counted as voice minutes.
        $voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();

        /*
         * Dynamic table identifiers and SQL expressions below are built from
         * trusted internals ($wpdb->prefix and integer-cast thresholds).
         * User input remains parameterized via placeholders.
         */
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $not_form    = SiteStaffr_Call_Manager::not_form_where_sql();
        $total_calls = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND minute_quota_exceeded = 0
                 AND {$not_form}",
                $start_dt,
                $end_dt
            )
        );

        $blocked_calls = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND minute_quota_exceeded = 1",
                $start_dt,
                $end_dt
            )
        );

        $billable_calls = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND minute_quota_exceeded = 0
                 AND is_billable = 1
                 AND {$effective_minutes_expr} > 0",
                $start_dt,
                $end_dt
            )
        );

        // Total billable minutes used in the window (fallback-safe).
        $total_used = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM({$effective_minutes_expr}), 0) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND minute_quota_exceeded = 0
                 AND is_billable = 1
                 AND {$voice_only}",
                $start_dt,
                $end_dt
            )
        );

        $included_used = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM({$effective_minutes_expr}), 0) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND deducted_from = 'included'
                 AND {$voice_only}",
                $start_dt,
                $end_dt
            )
        );

        $purchased_used = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM({$effective_minutes_expr}), 0) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND deducted_from LIKE %s
                 AND {$voice_only}",
                $start_dt,
                $end_dt,
                '%purchased%'
            )
        );

        // Simplification: the included portion of mixed calls is not tracked separately.
        $mixed_calls_total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM({$effective_minutes_expr}), 0) FROM {$calls_table}
                 WHERE created_at >= %s AND created_at <= %s
                 AND deducted_from = 'included+purchased'
                 AND {$voice_only}",
                $start_dt,
                $end_dt
            )
        );

        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $included_used = (float) $included_used;
        $purchased_used = (float) $purchased_used;
        $total_used = (float) $total_used;

        // If legacy deduction fields are absent, attribute remaining usage to included minutes.
        if ( ( $included_used + $purchased_used ) <= 0 && $total_used > 0 ) {
            $included_used = $total_used;
        } elseif ( $total_used > ( $included_used + $purchased_used ) ) {
            $included_used += ( $total_used - ( $included_used + $purchased_used ) );
        }

        return array(
            'included_used'  => (int) round( $included_used ),
            'purchased_used' => (int) round( $purchased_used ),
            'billable_calls' => (int) $billable_calls,
            'blocked_calls'  => (int) $blocked_calls,
            'total_calls'    => (int) $total_calls,
            'start_date'     => $start_date,
            'end_date'       => $end_date,
        );
    }
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
