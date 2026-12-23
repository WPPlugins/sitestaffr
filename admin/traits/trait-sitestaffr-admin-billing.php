<?php
/**
 * Billing actions and middleware integration helpers for SiteStaffr admin.
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

trait SiteStaffr_Admin_Billing_Trait {

    /**
     * Handle explicit admin-requested billing cache refresh (on demand, not on every render).
     */
    public function handle_refresh_billing_cache_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
        }

        check_admin_referer( 'sitestaffr_refresh_billing_cache' );

        $return_page = isset( $_POST['return_page'] ) ? sanitize_key( wp_unslash( $_POST['return_page'] ) ) : 'sitestaffr-usage';
        if ( ! in_array( $return_page, array( 'sitestaffr', 'sitestaffr-usage' ), true ) ) {
            $return_page = 'sitestaffr-usage';
        }

        $redirect_url = admin_url( 'admin.php?page=' . $return_page );
        if ( 'sitestaffr-usage' === $return_page ) {
            $cycle_offset = isset( $_POST['cycle_offset'] ) ? absint( wp_unslash( $_POST['cycle_offset'] ) ) : 0;
            if ( $cycle_offset > 0 ) {
                $redirect_url = add_query_arg( 'cycle_offset', $cycle_offset, $redirect_url );
            }
        }

        $refreshed = false;
        if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
            $refreshed = SiteStaffr_Billing_State::maybe_refresh_cache( true );
        }

        if ( 'sitestaffr' === $return_page ) {
            $redirect_url = add_query_arg( 'message', $refreshed ? 'billing_cache_refreshed' : 'billing_cache_refresh_failed', $redirect_url );
        } else {
            $redirect_url = add_query_arg( $refreshed ? 'billing_message' : 'billing_error', $refreshed ? 'cache_refreshed' : 'cache_refresh_failed', $redirect_url );
            $redirect_url = wp_nonce_url( $redirect_url, 'sitestaffr_usage_nav' );
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Create a Stripe Checkout session via middleware and redirect the admin to Stripe.
     */
    public function handle_billing_checkout_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
        }

        check_admin_referer( 'sitestaffr_billing_checkout' );

        $checkout_type = isset( $_POST['checkout_type'] ) ? sanitize_key( wp_unslash( $_POST['checkout_type'] ) ) : '';
        $account_id    = get_option( 'sitestaffr_account_id', '' );

        if ( empty( $account_id ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'missing_account' ) ) );
            exit;
        }

        if ( ! in_array( $checkout_type, array( 'subscription', 'addon' ), true ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'invalid_request' ) ) );
            exit;
        }

        $usage_url = admin_url( 'admin.php?page=sitestaffr-usage' );
        $payload   = array(
            'account_id'  => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( get_option( 'sitestaffr_installation_id', '' ) ),
            'site_url'    => esc_url_raw( sitestaffr_canonical_site_url() ),
            'type'        => $checkout_type,
            'success_url' => wp_nonce_url( add_query_arg( 'billing_message', 'checkout_success', $usage_url ), 'sitestaffr_usage_nav' ),
            'cancel_url'  => wp_nonce_url( add_query_arg( 'billing_message', 'checkout_canceled', $usage_url ), 'sitestaffr_usage_nav' ),
        );

        if ( 'subscription' === $checkout_type ) {
            $plan_name   = isset( $_POST['plan_name'] ) ? sanitize_key( wp_unslash( $_POST['plan_name'] ) ) : '';
            $valid_plans = array( 'starter', 'business', 'pro' );
            if ( ! in_array( $plan_name, $valid_plans, true ) ) {
                wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'invalid_plan' ) ) );
                exit;
            }
            $payload['plan_name'] = $plan_name;
        } else {
            $addon_type   = isset( $_POST['addon_type'] ) ? sanitize_key( wp_unslash( $_POST['addon_type'] ) ) : '';
            $valid_addons = array( 'minutes_50' );
            if ( ! in_array( $addon_type, $valid_addons, true ) ) {
                wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'invalid_addon' ) ) );
                exit;
            }
            $payload['addon_type'] = $addon_type;

            // Optional quantity, clamped to 1-10.
            $quantity = isset( $_POST['quantity'] ) ? absint( wp_unslash( $_POST['quantity'] ) ) : 1;
            $quantity = max( 1, min( 10, $quantity ) );
            if ( $quantity > 1 ) {
                $payload['quantity'] = $quantity;
            }
        }

        $result = $this->post_billing_middleware_endpoint( '/api/billing/create-checkout-session', $payload );
        if ( $this->is_comped_checkout_refusal( $result ) ) {
            $this->refresh_wizard_billing_cache();
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'has_plan' ) ) );
            exit;
        }
        if ( is_wp_error( $result ) ) {
            wp_safe_redirect(
                $this->get_billing_admin_redirect_url(
                    array(
                        'billing_error' => 'request_failed',
                        'billing_code'  => sanitize_key( $result->get_error_code() ),
                    )
                )
            );
            exit;
        }

        $checkout_url = isset( $result['checkout_url'] ) ? esc_url_raw( $result['checkout_url'] ) : '';
        if ( empty( $checkout_url ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'invalid_response' ) ) );
            exit;
        }

        $this->redirect_to_billing_url_or_fallback( $checkout_url );
    }

    /**
     * Create a Stripe Customer Portal session via middleware and redirect the admin.
     */
    public function handle_billing_portal_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
        }

        check_admin_referer( 'sitestaffr_billing_portal' );

        $account_id = get_option( 'sitestaffr_account_id', '' );
        if ( empty( $account_id ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'missing_account' ) ) );
            exit;
        }

        $payload = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( get_option( 'sitestaffr_installation_id', '' ) ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
            'return_url'      => wp_nonce_url( add_query_arg( 'billing_message', 'portal_return', admin_url( 'admin.php?page=sitestaffr-usage' ) ), 'sitestaffr_usage_nav' ),
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/create-portal-session', $payload );
        if ( is_wp_error( $result ) ) {
            wp_safe_redirect(
                $this->get_billing_admin_redirect_url(
                    array(
                        'billing_error' => 'request_failed',
                        'billing_code'  => sanitize_key( $result->get_error_code() ),
                    )
                )
            );
            exit;
        }

        $portal_url = isset( $result['portal_url'] ) ? esc_url_raw( $result['portal_url'] ) : '';
        if ( empty( $portal_url ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'invalid_response' ) ) );
            exit;
        }

        $this->redirect_to_billing_url_or_fallback( $portal_url );
    }

    /**
     * Handle cancel-downgrade form submission.
     *
     * Middleware `POST /api/billing/cancel-downgrade` reverts the Stripe subscription price
     * and clears `scheduled_downgrade_plan` in Firestore.
     */
    public function handle_cancel_downgrade_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
        }

        check_admin_referer( 'sitestaffr_cancel_downgrade' );

        $account_id      = get_option( 'sitestaffr_account_id', '' );
        $installation_id = get_option( 'sitestaffr_installation_id', '' );

        if ( empty( $account_id ) ) {
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'missing_account' ) ) );
            exit;
        }

        $payload = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( $installation_id ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/cancel-downgrade', $payload );

        if ( is_wp_error( $result ) ) {
            // Too late once the renewal has billed the lower plan (middleware #382): going back is
            // now an upgrade. Refresh in case the renewal notice landed while this request ran.
            $error_data = $result->get_error_data();
            if ( 'http_409' === $result->get_error_code() && is_array( $error_data ) && isset( $error_data['error'] ) && 'downgrade_already_billed' === $error_data['error'] ) {
                if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
                    SiteStaffr_Billing_State::maybe_refresh_cache( true );
                }
                wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'downgrade_already_billed' ) ) );
                exit;
            }
            wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_error' => 'request_failed' ) ) );
            exit;
        }

        if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
            SiteStaffr_Billing_State::maybe_refresh_cache( true );
        }

        wp_safe_redirect( $this->get_billing_admin_redirect_url( array( 'billing_message' => 'downgrade_canceled' ) ) );
        exit;
    }

    /**
     * Build the nonce-signed Usage page redirect URL for billing actions.
     *
     * @param array $query_args Optional query args.
     * @return string
     */
    private function get_billing_admin_redirect_url( $query_args = array() ) {
        $url = admin_url( 'admin.php?page=sitestaffr-usage' );
        if ( ! empty( $query_args ) ) {
            $url = add_query_arg( $query_args, $url );
        }

        return wp_nonce_url( $url, 'sitestaffr_usage_nav' );
    }

    /**
     * AJAX: create a Stripe hosted Checkout session for the Setup Wizard.
     */
    public function ajax_create_wizard_checkout() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'sitestaffr_setup_wizard' ) ) {
            $this->send_wizard_checkout_refusal( 'refresh', '' );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            $this->send_wizard_checkout_refusal( 'refresh', '' );
            return;
        }

        $plan_name   = isset( $_POST['plan_name'] ) ? sanitize_key( wp_unslash( $_POST['plan_name'] ) ) : '';
        $valid_plans = array( 'starter', 'business', 'pro' );

        if ( ! in_array( $plan_name, $valid_plans, true ) ) {
            wp_send_json_error( array( 'message' => 'Invalid plan selected.' ) );
            return;
        }

        // A plan bought or changed since the page loaded must stop a second checkout, so read the plan fresh.
        $cache     = SiteStaffr_Billing_State::get_cache();
        $synced_at = ! empty( $cache['last_synced_at'] ) ? (int) strtotime( $cache['last_synced_at'] ) : 0;
        if ( get_option( 'sitestaffr_account_id' ) && get_option( 'sitestaffr_installation_id' ) && ( time() - $synced_at ) > 60 ) {
            $this->refresh_wizard_billing_cache();
            $cache = SiteStaffr_Billing_State::get_cache();
        }

        $plan_state = SiteStaffr_Wizard_Plan_State::from_cache( $cache, time() );
        if ( 'comped' === $plan_state['kind'] ) {
            $this->send_wizard_checkout_refusal( 'has_plan', $plan_name );
            return;
        }
        if ( 'paid' === $plan_state['kind'] ) {
            $this->send_wizard_checkout_refusal( $plan_state['plan'] === $plan_name ? 'same_plan' : 'has_plan_paid', $plan_name );
            return;
        }

        $account_id      = get_option( 'sitestaffr_account_id', '' );
        $installation_id = get_option( 'sitestaffr_installation_id', '' );
        $wizard_url      = admin_url( 'admin.php?page=sitestaffr-setup' );
        $payload = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( $installation_id ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
            'type'            => 'subscription',
            'plan_name'       => $plan_name,
            'success_url'     => add_query_arg( 'checkout_complete', '1', $wizard_url ),
            'cancel_url'      => $wizard_url,
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/create-checkout-session', $payload );

        if ( is_wp_error( $result ) ) {
            $data   = $result->get_error_data();
            $reason = ( is_array( $data ) && isset( $data['reason'] ) ) ? (string) $data['reason'] : '';
            if ( $this->is_comped_checkout_refusal( $result ) ) {
                $this->refresh_wizard_billing_cache();
                $this->send_wizard_checkout_refusal( 'has_plan', $plan_name );
            } elseif ( 'same_plan' === $reason || ( '' === $reason && 'http_400' === $result->get_error_code() && isset( $cache['plan_name'] ) && $cache['plan_name'] === $plan_name ) ) {
                $this->send_wizard_checkout_refusal( 'same_plan', $plan_name );
            } elseif ( 'subscription_exists' === $reason ) {
                $this->send_wizard_checkout_refusal( 'has_plan_smaller', $plan_name );
            } else {
                $this->send_wizard_checkout_refusal( 'failed', $plan_name );
            }
            return;
        }

        $checkout_url = isset( $result['checkout_url'] ) ? esc_url_raw( $result['checkout_url'] ) : '';
        if ( empty( $checkout_url ) ) {
            $this->send_wizard_checkout_refusal( 'failed', $plan_name );
            return;
        }

        // The page navigates straight to this link, so it gets the same Stripe-only host check as the upgrade path (#483).
        $checkout_host = wp_parse_url( $checkout_url, PHP_URL_HOST );
        $checkout_host = is_string( $checkout_host ) ? strtolower( $checkout_host ) : '';
        if ( 'https' !== wp_parse_url( $checkout_url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\\.)stripe\\.com$/', $checkout_host ) ) {
            $this->send_wizard_checkout_refusal( 'failed', $plan_name );
            return;
        }

        wp_send_json_success(
            array(
                'checkoutUrl' => $checkout_url,
            )
        );
    }

    /**
     * Whether the middleware refused a checkout because this site is comped (middleware #558).
     *
     * @param array|WP_Error $result Middleware result.
     * @return bool
     */
    private function is_comped_checkout_refusal( $result ) {
        if ( ! is_wp_error( $result ) || 'http_409' !== $result->get_error_code() ) {
            return false;
        }
        $data = $result->get_error_data();
        return is_array( $data ) && isset( $data['reason'] ) && 'comped' === $data['reason'];
    }

    /**
     * Pull the billing cache from the middleware now (a seam so tests can stand in for the network).
     */
    private function refresh_wizard_billing_cache() {
        SiteStaffr_Billing_State::maybe_refresh_cache( true );
    }

    /**
     * Answer a refused setup checkout in words the page shows under the plan cards (#739).
     * The middleware's own error text is never passed through.
     *
     * @param string $kind      refresh, same_plan, has_plan, has_plan_paid, has_plan_smaller or failed.
     * @param string $plan_name The plan the owner pressed.
     */
    private function send_wizard_checkout_refusal( $kind, $plan_name ) {
        $labels = array(
            'starter'  => __( 'Starter', 'sitestaffr' ),
            'business' => __( 'Business', 'sitestaffr' ),
            'pro'      => __( 'Pro', 'sitestaffr' ),
        );
        if ( 'refresh' === $kind ) {
            wp_send_json_error(
                array(
                    'reason'  => 'refresh',
                    'title'   => __( 'This page needs a refresh.', 'sitestaffr' ),
                    'message' => __( 'Nothing was charged. Refresh this page and try again.', 'sitestaffr' ),
                )
            );
            return;
        }
        if ( 'same_plan' === $kind ) {
            wp_send_json_error(
                array(
                    'reason'  => 'same_plan',
                    /* translators: %s: plan name, e.g. Starter. */
                    'title'   => sprintf( __( 'This site is already on %s, so nothing was charged.', 'sitestaffr' ), isset( $labels[ $plan_name ] ) ? $labels[ $plan_name ] : $plan_name ),
                    'message' => __( 'Change plans in Usage & Billing once setup is done.', 'sitestaffr' ),
                )
            );
            return;
        }
        if ( 'has_plan' === $kind || 'has_plan_paid' === $kind || 'has_plan_smaller' === $kind ) {
            $messages = array(
                'has_plan'         => __( 'Questions about your plan? Write to support@sitestaffr.com.', 'sitestaffr' ),
                'has_plan_paid'    => __( 'Change plans in Usage & Billing once setup is done.', 'sitestaffr' ),
                'has_plan_smaller' => __( 'To move to a smaller plan, use Change plan in Usage & Billing once setup is done.', 'sitestaffr' ),
            );
            wp_send_json_error(
                array(
                    'reason'  => 'has_plan',
                    'title'   => __( 'This site already has a plan, so nothing was charged.', 'sitestaffr' ),
                    'message' => $messages[ $kind ],
                )
            );
            return;
        }
        wp_send_json_error(
            array(
                'reason'  => 'failed',
                'title'   => __( 'Checkout did not open.', 'sitestaffr' ),
                'message' => __( 'Nothing was charged. Check your connection and press the plan again.', 'sitestaffr' ),
            )
        );
    }

    /**
     * The plan this site may move up to from Usage & Billing, or '' (#592). The same rule the page
     * uses to show "Move to ...", read from the billing cache: the next plan up, on an active paid
     * plan that is not Free or comped. A scheduled downgrade does not block it here, because the
     * "Keep voice answering" offer may still show the move then.
     *
     * @return string
     */
    private function billing_move_up_plan_key() {
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-keep-voice.php';
        $cache = class_exists( 'SiteStaffr_Billing_State' ) ? SiteStaffr_Billing_State::get_cache() : array();
        $cache = is_array( $cache ) ? $cache : array();
        $next  = SiteStaffr_Usage_Keep_Voice::move_up_plan_from_cache( $cache, SiteStaffr_Usage_Keep_Voice::plans( SiteStaffr_Usage_Manager::plan_quota_table() ) );
        return null !== $next ? $next['key'] : '';
    }

    /**
     * AJAX: fetch a proration preview for a plan upgrade via middleware `POST /api/billing/preview-upgrade`.
     */
    public function ajax_preview_upgrade() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'sitestaffr_billing_upgrade' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ), 403 );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
            return;
        }

        $plan_name   = isset( $_POST['plan_name'] ) ? sanitize_key( wp_unslash( $_POST['plan_name'] ) ) : '';
        $valid_plans = array( 'starter', 'business', 'pro' );
        if ( ! in_array( $plan_name, $valid_plans, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid plan selected.', 'sitestaffr' ) ) );
            return;
        }
        // Only the next plan up, on an active paid plan (#592): the one move the page offers.
        if ( $plan_name !== $this->billing_move_up_plan_key() ) {
            wp_send_json_error( array( 'message' => __( 'This plan change is not available here. Use Manage billing to change your plan.', 'sitestaffr' ) ), 409 );
            return;
        }

        $account_id      = get_option( 'sitestaffr_account_id', '' );
        $installation_id = get_option( 'sitestaffr_installation_id', '' );

        if ( empty( $account_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Account not found. Please complete site registration.', 'sitestaffr' ) ) );
            return;
        }

        $payload = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( $installation_id ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
            'target_plan'     => $plan_name,
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/preview-upgrade', $payload );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        $preview = isset( $result['data'] ) ? $result['data'] : $result;
        wp_send_json_success( $preview );
    }

    /**
     * AJAX: start an upgrade via a new Stripe Checkout session for the target plan.
     *
     * Middleware applies the prorated credit to the customer balance; on checkout
     * completion the webhook cancels the old subscription.
     */
    public function ajax_execute_upgrade() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'sitestaffr_billing_upgrade' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ), 403 );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
            return;
        }

        $plan_name   = isset( $_POST['plan_name'] ) ? sanitize_key( wp_unslash( $_POST['plan_name'] ) ) : '';
        $valid_plans = array( 'starter', 'business', 'pro' );
        if ( ! in_array( $plan_name, $valid_plans, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid plan selected.', 'sitestaffr' ) ) );
            return;
        }
        // Only the next plan up, on an active paid plan (#592): the one move the page offers.
        if ( $plan_name !== $this->billing_move_up_plan_key() ) {
            wp_send_json_error( array( 'message' => __( 'This plan change is not available here. Use Manage billing to change your plan.', 'sitestaffr' ) ), 409 );
            return;
        }

        $account_id      = get_option( 'sitestaffr_account_id', '' );
        $installation_id = get_option( 'sitestaffr_installation_id', '' );

        if ( empty( $account_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Account not found. Please complete site registration.', 'sitestaffr' ) ) );
            return;
        }

        $usage_url = admin_url( 'admin.php?page=sitestaffr-usage' );
        $payload   = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( $installation_id ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
            'type'            => 'subscription',
            'plan_name'       => $plan_name,
            'success_url'     => wp_nonce_url( add_query_arg( 'billing_message', 'checkout_success', $usage_url ), 'sitestaffr_usage_nav' ),
            'cancel_url'      => wp_nonce_url( add_query_arg( 'billing_message', 'checkout_canceled', $usage_url ), 'sitestaffr_usage_nav' ),
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/create-checkout-session', $payload );

        if ( $this->is_comped_checkout_refusal( $result ) ) {
            $this->refresh_wizard_billing_cache();
            wp_send_json_error( array( 'message' => __( 'This site already has a plan, so nothing was charged.', 'sitestaffr' ) . ' ' . __( 'Questions about your plan? Write to support@sitestaffr.com.', 'sitestaffr' ) ) );
            return;
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        $checkout_url = isset( $result['checkout_url'] ) ? esc_url_raw( $result['checkout_url'] ) : '';
        if ( empty( $checkout_url ) ) {
            wp_send_json_error( array( 'message' => __( 'Failed to create checkout session.', 'sitestaffr' ) ) );
            return;
        }

        // The page navigates straight to this link, so it gets the form path's Stripe-only host check (#483).
        $checkout_host = wp_parse_url( $checkout_url, PHP_URL_HOST );
        $checkout_host = is_string( $checkout_host ) ? strtolower( $checkout_host ) : '';
        if ( 'https' !== wp_parse_url( $checkout_url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\\.)stripe\\.com$/', $checkout_host ) ) {
            wp_send_json_error( array( 'message' => __( 'Billing service returned an untrusted redirect URL.', 'sitestaffr' ) ) );
            return;
        }

        wp_send_json_success( array( 'checkout_url' => $checkout_url ) );
    }

    /**
     * AJAX: instant downgrade via middleware `POST /api/billing/downgrade-subscription`.
     *
     * No proration; the customer keeps current included minutes until renewal.
     */
    public function ajax_execute_downgrade() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'sitestaffr_billing_upgrade' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sitestaffr' ) ), 403 );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sitestaffr' ) ), 403 );
            return;
        }

        $plan_name   = isset( $_POST['plan_name'] ) ? sanitize_key( wp_unslash( $_POST['plan_name'] ) ) : '';
        $valid_plans = array( 'starter', 'business', 'pro' );
        if ( ! in_array( $plan_name, $valid_plans, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid plan selected.', 'sitestaffr' ) ) );
            return;
        }

        $account_id      = get_option( 'sitestaffr_account_id', '' );
        $installation_id = get_option( 'sitestaffr_installation_id', '' );

        if ( empty( $account_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Account not found. Please complete site registration.', 'sitestaffr' ) ) );
            return;
        }

        $payload = array(
            'account_id'      => sanitize_text_field( $account_id ),
            'installation_id' => sanitize_text_field( $installation_id ),
            'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
            'target_plan'     => $plan_name,
        );

        $result = $this->post_billing_middleware_endpoint( '/api/billing/downgrade-subscription', $payload );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success( array( 'message' => __( 'Plan downgraded successfully. You keep your current minutes until renewal.', 'sitestaffr' ) ) );
    }

    /**
     * Post an HMAC-signed billing request to middleware.
     *
     * @param string $path    Endpoint path.
     * @param array  $payload Request payload.
     * @return array|WP_Error
     */
    private function post_billing_middleware_endpoint( $path, $payload ) {
        $api_secret = $this->get_billing_api_secret();
        if ( empty( $api_secret ) ) {
            return new WP_Error( 'missing_api_secret', __( 'Billing API secret is missing.', 'sitestaffr' ) );
        }

        $middleware_url = defined( 'SITESTAFFR_MIDDLEWARE_URL' ) ? SITESTAFFR_MIDDLEWARE_URL : '';
        if ( empty( $middleware_url ) ) {
            return new WP_Error( 'missing_middleware_url', __( 'Middleware URL is missing.', 'sitestaffr' ) );
        }

        $payload_json = wp_json_encode( $payload );
        if ( false === $payload_json ) {
            return new WP_Error( 'encode_failed', __( 'Failed to encode billing request payload.', 'sitestaffr' ) );
        }

        $timestamp     = (string) time();
        $payload_to_sign = $timestamp . '.' . $payload_json;
        $signature_raw = hash_hmac( 'sha256', $payload_to_sign, $api_secret, true );
        $signature_b64 = base64_encode( $signature_raw );

        $site_url_header = '';
        if ( ! empty( $payload['site_url'] ) ) {
            $site_url_header = esc_url_raw( $payload['site_url'] );
        } else {
            $site_url_header = esc_url_raw( sitestaffr_canonical_site_url() );
        }

        $response = wp_remote_post(
            rtrim( $middleware_url, '/' ) . $path,
            array(
                'timeout' => 12,
                'headers' => array(
                    'Content-Type'          => 'application/json',
                    'X-SiteStaffr-Signature' => $signature_b64,
                    'X-SiteStaffr-Timestamp' => $timestamp,
                    'X-SiteStaffr-Site-URL'  => $site_url_header,
                ),
                'body'    => $payload_json,
            )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( $code < 200 || $code >= 300 ) {
            return new WP_Error(
                'http_' . $code,
                sprintf(
                    /* translators: %d: HTTP status code */
                    __( 'Billing middleware returned HTTP %d.', 'sitestaffr' ),
                    (int) $code
                ),
                is_array( $data ) ? $data : array( 'raw' => $body )
            );
        }

        if ( ! is_array( $data ) || empty( $data['success'] ) ) {
            return new WP_Error( 'invalid_payload', __( 'Billing middleware returned an invalid payload.', 'sitestaffr' ) );
        }

        return $data;
    }

    /**
     * Redirect to a Stripe-hosted billing URL via wp_safe_redirect with a per-request host allowlist.
     *
     * @param string $url Destination URL from middleware.
     * @return void
     */
    private function redirect_to_billing_url_or_fallback( $url ) {
        $clean_url = esc_url_raw( $url );
        $host      = wp_parse_url( $clean_url, PHP_URL_HOST );
        $host      = is_string( $host ) ? strtolower( $host ) : '';

        if ( ! empty( $host ) && preg_match( '/(^|\\.)stripe\\.com$/', $host ) ) {
            $allow_stripe_host = static function( $allowed_hosts ) use ( $host ) {
                if ( ! is_array( $allowed_hosts ) ) {
                    $allowed_hosts = array();
                }
                $allowed_hosts[] = $host;
                return array_values( array_unique( array_filter( $allowed_hosts ) ) );
            };

            add_filter( 'allowed_redirect_hosts', $allow_stripe_host );
            $did_redirect = wp_safe_redirect( $clean_url );
            remove_filter( 'allowed_redirect_hosts', $allow_stripe_host );

            if ( $did_redirect ) {
                exit;
            }
        }

        wp_safe_redirect(
            $this->get_billing_admin_redirect_url(
                array(
                    'billing_error' => 'invalid_redirect_host',
                )
            )
        );
        exit;
    }

    /**
     * Resolve the API secret used for middleware HMAC signing.
     *
     * @return string
     */
    private function get_billing_api_secret() {
        $site_api_secret = get_option( 'sitestaffr_site_api_secret' );
        if ( ! empty( $site_api_secret ) ) {
            return $site_api_secret;
        }

        $global_api_secret = get_option( 'sitestaffr_api_secret' );
        if ( ! empty( $global_api_secret ) ) {
            return $global_api_secret;
        }

        return '';
    }

}
