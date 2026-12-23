<?php
/**
 * Email notifications for call events, delegated to the middleware (SendGrid) instead of wp_mail().
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

/**
 * Data provider: builds the call payload from the DB; the middleware renders and delivers.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table names are internally derived from $wpdb->prefix and values are placeholder-prepared.
class SiteStaffr_Email_Notifications {

    /** Last mail error message, for diagnostic display. */
    private $last_mail_error = '';

    public function get_last_mail_error() {
        return $this->last_mail_error;
    }

    /**
     * Send the notification email for a completed call via the middleware. Fires on
     * sitestaffr_call_completed (any terminal status).
     *
     * @param array|null $recipients Explicit list from the "Email Conversation" picker. Overrides the
     *                                configured primary+CC and skips the enabled-toggle gate (a manual send).
     * @return bool True if the email was sent.
     */
    public function send_call_notification( $call_id, $call_status = '', $recipients = null ) {
        SiteStaffr_Logger::legacy( 'SiteStaffr Email: send_call_notification called for call_id: ' . $call_id . ', status: ' . $call_status );

        $settings = get_option( 'sitestaffr_settings', array() );

        $manual = is_array( $recipients ) && ! empty( $recipients );

        // Automatic sends only; a manual "Email Conversation" always sends. The Settings switch is
        // about conversations: a form that has its own "Email new leads to" address is an explicit
        // choice, so it sends even with that switch off (#466). A form without its own address
        // follows the switch like any other lead.
        $call = null;
        if ( ! $manual && ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_CONVERSATION ) ) {
            $call = $this->get_call_data( $call_id );
            $own  = $call && isset( $call->service_type ) && SiteStaffr_Call_Manager::is_form( $call->service_type )
                && class_exists( 'SiteStaffr_Form_Submissions' ) && ! empty( SiteStaffr_Form_Submissions::recipients_for( $call ) );
            if ( ! $own ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    SiteStaffr_Logger::legacy( 'SiteStaffr Email: Conversation notifications are switched off' );
                }
                return false;
            }
        }

        if ( null === $call ) {
            $call = $this->get_call_data( $call_id );
        }
        if ( ! $call ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Cannot send notification - call not found: ' . $call_id );
            return false;
        }

        // #466: a form sent from a page is never billable and has its own lead address.
        $is_form = isset( $call->service_type ) && SiteStaffr_Call_Manager::is_form( $call->service_type );

        // Explicit picker list, else the form's own address, else Settings -> Email Notifications.
        $form_to = ( ! $manual && $is_form && class_exists( 'SiteStaffr_Form_Submissions' ) ) ? SiteStaffr_Form_Submissions::recipients_for( $call ) : array();
        if ( $manual ) {
            list( $to, $cc_recipients ) = $this->split_recipients( $recipients );
        } elseif ( ! empty( $form_to ) ) {
            $to            = array_shift( $form_to );
            $cc_recipients = $form_to;
        } else {
            list( $to, $cc_recipients ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_CONVERSATION );
        }

        if ( empty( $to ) || ! is_email( $to ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: No valid notification email configured' );
            return false;
        }

        if ( ! $is_form && isset( $call->is_billable ) && $call->is_billable == 0 ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Email: Call {$call_id} filtered (is_billable=0) - email notification skipped" );
            return false;
        }

        // Automatic sends skip test conversations; a manual send still goes.
        if ( ! $manual && ! empty( $call->is_test_call ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Email: Call {$call_id} is a test conversation - email notification skipped" );
            return false;
        }

        // Notification scope: default every conversation; "qualified" limits automatic emails to
        // lead-capturing ones. The flag is set at priority 5 by SiteStaffr_Leads::maybe_flag_qualified_lead,
        // before this notify (10).
        if ( ! SiteStaffr_Notification_Scope::should_notify(
            SiteStaffr_Notification_Scope::from_settings( $settings ),
            ! empty( $call->is_qualified_lead ),
            $manual
        ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Email: Call {$call_id} is not a qualified lead and the notification scope is qualified-only - skipped" );
            return false;
        }

        SiteStaffr_Logger::legacy( "SiteStaffr Email: Sending notification for billable call {$call_id}" );

        $email_data = array(
            'business_name'  => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
            'call_started_at' => $this->format_started_at_eastern( $call->started_at ),
            'call_duration_seconds' => ! empty( $call->call_duration ) ? (int) $call->call_duration : 0,
            'call_status'    => $call->call_status,
            'is_test_call'   => ! empty( $call->is_test_call ),
            'summary_html'   => ! empty( $call->ai_summary ) ? SiteStaffr_Leads::unlink_unsafe_mailto( SiteStaffr_Call_Manager::unslash_recap( $call->ai_summary, isset( $call->service_type ) ? $call->service_type : '' ) ) : '',
            'dashboard_url'  => admin_url( 'admin.php?page=sitestaffr' ),
            'call_detail_url' => $this->get_call_url( $call_id ),
            'settings_url'   => self::emails_url( true ),
            'leads_url'      => class_exists( 'SiteStaffr_Leads' ) ? SiteStaffr_Leads::get_page_url() : '',
            // A form lead is not affected by the plan (forms work on every plan, #466).
            'plan_inactive'  => ( ! $is_form && class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_subscription_inactive() ),
            // Drives the status pill (qualified leads only); flag set at priority 5, before this notify (10).
            'qualified_lead' => ! empty( $call->is_qualified_lead ),
            // Brand primary (Settings -> Brand) for the header and main button (middleware #290); the
            // stock teal reads as "no brand set".
            'brand_color'    => class_exists( 'SiteStaffr_Brand' ) ? SiteStaffr_Brand::primary() : '',
        );

        // The chat window's shape, so the email matches it (middleware #290).
        $email_data = array_merge( $email_data, self::chat_look_fields() );

        // Lead contact for the email's Call/Email card; qualified leads only. The recap already
        // carries the same contact, so this exposes nothing new to the middleware.
        if ( ! empty( $call->is_qualified_lead ) ) {
            $email_data['lead_name']     = isset( $call->lead_name ) ? (string) $call->lead_name : '';
            $email_data['lead_phone']    = isset( $call->lead_phone ) ? (string) $call->lead_phone : '';
            // The email's Email button is a mailto: link (#553): an address that would add a hidden copy gets none.
            $email_data['lead_email']    = isset( $call->lead_email ) ? SiteStaffr_Leads::mailto_email( $call->lead_email ) : '';
            $email_data['lead_interest'] = isset( $call->lead_interest ) ? (string) $call->lead_interest : '';
        }

        // "Open in SiteStaffr" deep link and how they reached out; only for someone the leads page
        // lists (qualified, or left a phone or email).
        $email_data['channel'] = $is_form ? 'form' : ( in_array( (string) $call->service_type, array( 'chat_widget', 'chat_button' ), true ) ? 'text' : 'voice' );
        if ( class_exists( 'SiteStaffr_Leads' ) && ( ! empty( $call->is_qualified_lead ) || '' !== trim( (string) $call->lead_phone ) || '' !== trim( (string) $call->lead_email ) ) ) {
            $email_data['lead_url'] = SiteStaffr_Leads::get_lead_url( $call_id );
        }

        // Chat-ended indicator: only forward allowlisted values; legacy rows /
        // absent column stay omitted so middleware renders nothing.
        if ( isset( $call->ended_by ) && in_array( $call->ended_by, array( 'ai_ended', 'visitor_left', 'timed_out', 'link_clicked', 'abuse' ), true ) ) {
            $email_data['ended_by'] = $call->ended_by;
        }

        if ( class_exists( 'SiteStaffr_Health_Terms' ) && SiteStaffr_Health_Terms::handles_patient_info() ) {
            $email_data = self::without_visitor_details( $email_data, $call_id );
        }

        $result = $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_notification_email(),
            $to,
            $email_data,
            $cc_recipients
        );

        $recipient_log = $to;
        if ( ! empty( $cc_recipients ) ) {
            $recipient_log .= sprintf(
                /* translators: %d: Number of CC recipients */
                __( ' (+%d CC)', 'sitestaffr' ),
                count( $cc_recipients )
            );
        }
        $this->log_email_result( $call_id, $recipient_log, $result );

        return $result;
    }

    /**
     * A lead email for a practice whose visitors may share health details (plugin #765; Mario,
     * 2026-11-19): nothing the visitor gave leaves the site, not even a name or number, because the
     * email provider signs no health data agreement. The middleware words the subject from the time
     * alone and the email links to the lead, where the practice reads the rest.
     *
     * @param array $email_data The lead email's fields.
     * @param int   $call_id    The conversation.
     * @return array
     */
    public static function without_visitor_details( array $email_data, $call_id ) {
        foreach ( array( 'summary_html', 'lead_name', 'lead_phone', 'lead_email', 'lead_interest' ) as $key ) {
            unset( $email_data[ $key ] );
        }
        if ( empty( $email_data['lead_url'] ) && class_exists( 'SiteStaffr_Leads' ) ) {
            $email_data['lead_url'] = SiteStaffr_Leads::get_lead_url( $call_id );
        }
        $email_data['handles_patient_info'] = true;
        $email_data['site_timezone']        = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '';
        return $email_data;
    }

    /**
     * The Chat Window settings the lead email follows (middleware #290): header style, corners, label
     * style, and the header color if the owner picked one. Shape only; the email keeps its light
     * background. A Neon launcher is not special: Neon styles the launcher only (#331).
     */
    private static function chat_look_fields() {
        if ( ! class_exists( 'SiteStaffr_Widget_Settings_Provider' ) ) {
            require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-settings-provider.php';
        }

        $settings = SiteStaffr_Widget_Settings_Provider::get_widget_settings();
        $settings = is_array( $settings ) ? $settings : array();
        $style  = SiteStaffr_Widget_Settings_Provider::chat_style( $settings );
        $fields = array(
            'chat_header'  => (string) $style['chat_header'],
            'chat_corners' => (int) $style['chat_corners'],
            'chat_labels'  => (string) $style['chat_labels'],
        );
        if ( 'custom' === $style['chat_header_color'] && 'light' !== $style['chat_header'] ) {
            $fields['header_color'] = (string) $style['chat_header_custom'];
        }

        return $fields;
    }

    /**
     * Send a "post ready to review" email with a scoped, expiring no-login review link. Only the
     * title and a short preview travel to the middleware; the post body stays in WordPress.
     *
     * @param array|null $recipients Explicit list ("Email Review Link" picker); overrides primary+CC.
     * @param bool       $force      Deliberate manual re-send: bypasses send-once and the enabled toggle.
     * @return bool True if the middleware accepted the request.
     */
    public function send_blog_ready_notification( $wp_post_id, $recipients = null, $force = false ) {
        $wp_post_id = absint( $wp_post_id );
        $post       = $wp_post_id ? get_post( $wp_post_id ) : null;
        if ( ! $post ) {
            return false;
        }

        $manual = is_array( $recipients ) && ! empty( $recipients );

        // Send-once invariant lives with the sender, so every automatic caller gets
        // it for free. A forced manual send (Email Review Link) bypasses it.
        if ( ! $force && get_post_meta( $wp_post_id, '_sitestaffr_blog_review_emailed', true ) ) {
            return true;
        }

        $settings = get_option( 'sitestaffr_settings', array() );

        // Blog emails use the Blog agent's OWN recipient list. Automatic sends honor its enable
        // toggle; a manual send (Email Review Link) bypasses it.
        if ( $manual ) {
            list( $to, $cc_recipients ) = $this->split_recipients( $recipients );
        } else {
            if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_BLOG_READY ) ) {
                return false;
            }
            list( $to, $cc_recipients ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_BLOG_READY );
        }
        if ( empty( $to ) || ! is_email( $to ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: No valid recipient for blog-ready notice' );
            return false;
        }

        $review_url = class_exists( 'SiteStaffr_Magic_Link' )
            ? SiteStaffr_Magic_Link::generate_scoped_url( 'blog-review', $wp_post_id, 'sitestaffr_blog_review', 30 * DAY_IN_SECONDS )
            : '';
        if ( '' === $review_url ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Could not sign blog review link (no secret); skipping notice' );
            return false;
        }

        $preview = wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '…' );
        $thumb   = get_the_post_thumbnail_url( $wp_post_id, 'large' );

        $email_data = array(
            'business_name'      => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
            'post_title'         => get_the_title( $wp_post_id ),
            'post_preview'       => $preview,
            'featured_image_url' => $thumb ? $thumb : '',
            'review_url'         => $review_url,
            'settings_url'       => self::emails_url( false ),
        );

        $result = $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_blog_ready_email(),
            $to,
            $email_data,
            $cc_recipients
        );

        if ( $result ) {
            update_post_meta( $wp_post_id, '_sitestaffr_blog_review_emailed', 1 );
        }

        $recipient_log = $to;
        if ( ! empty( $cc_recipients ) ) {
            $recipient_log .= ' +' . count( $cc_recipients ) . ' CC';
        }
        SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Email: blog-ready notice for post #%d to %s — %s', $wp_post_id, $recipient_log, $result ? 'SUCCESS' : 'FAILED' ) );

        return $result;
    }

    /**
     * Send a "post published" email when Autopilot auto-publishes; the CTA is the permalink. Send-once
     * guarded so an idempotent re-delivery cannot double-email.
     *
     * @return bool True if the middleware accepted the request.
     */
    public function send_blog_published_notification( $wp_post_id ) {
        $wp_post_id = absint( $wp_post_id );
        $post       = $wp_post_id ? get_post( $wp_post_id ) : null;
        if ( ! $post ) {
            return false;
        }

        if ( get_post_meta( $wp_post_id, '_sitestaffr_blog_published_emailed', true ) ) {
            return true;
        }

        if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_BLOG_PUBLISHED ) ) {
            return false;
        }
        list( $to, $cc_recipients ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_BLOG_PUBLISHED );
        if ( empty( $to ) || ! is_email( $to ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: No valid recipient for blog-published notice' );
            return false;
        }

        $settings = get_option( 'sitestaffr_settings', array() );
        $preview  = wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '…' );
        $thumb    = get_the_post_thumbnail_url( $wp_post_id, 'large' );

        $email_data = array(
            'business_name'      => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
            'post_title'         => get_the_title( $wp_post_id ),
            'post_preview'       => $preview,
            'featured_image_url' => $thumb ? $thumb : '',
            'view_url'           => get_permalink( $wp_post_id ),
            'settings_url'       => admin_url( 'admin.php?page=sitestaffr-my-agent' ),
        );

        $result = $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_blog_published_email(),
            $to,
            $email_data,
            $cc_recipients
        );

        if ( $result ) {
            update_post_meta( $wp_post_id, '_sitestaffr_blog_published_emailed', 1 );
        }

        $recipient_log = $to;
        if ( ! empty( $cc_recipients ) ) {
            $recipient_log .= ' +' . count( $cc_recipients ) . ' CC';
        }
        SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Email: blog-published notice for post #%d to %s — %s', $wp_post_id, $recipient_log, $result ? 'SUCCESS' : 'FAILED' ) );

        return $result;
    }

    /**
     * Send the monthly "AI visibility" report email. Recipients come from Settings -> Email
     * Notifications (its own row, NO fallback to conversation notifications). The middleware route is
     * per-recipient with no CC, so each address gets its own signed POST.
     *
     * Called after record_run() has appended this run to history, so the "previous" trend point is the
     * second-to-last entry.
     *
     * @param array $run Completed visibility run (score/prompts/date/byPlatform).
     * @return bool True if at least one recipient's email was sent.
     */
    public function send_visibility_report( array $run ) {
        // Own recipient row; never borrow the Blog agent's list.
        if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_VISIBILITY ) ) {
            return false;
        }
        list( $primary, $cc ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_VISIBILITY );

        $recipients = array();
        $seen       = array();
        if ( ! empty( $primary ) ) {
            $recipients[] = $primary;
            $seen[ strtolower( $primary ) ] = true;
        }
        foreach ( $cc as $cc_email ) {
            $key = strtolower( $cc_email );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $recipients[] = $cc_email;
        }

        if ( empty( $recipients ) ) {
            return false;
        }

        $settings      = get_option( 'sitestaffr_settings', array() );
        $business_name = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr';

        $score_source = ( isset( $run['score'] ) && is_array( $run['score'] ) ) ? $run['score'] : array();
        $score        = array(
            'cited' => isset( $score_source['cited'] ) ? (int) $score_source['cited'] : 0,
            'total' => isset( $score_source['total'] ) ? (int) $score_source['total'] : 0,
        );

        $by_platform    = ( isset( $run['byPlatform'] ) && is_array( $run['byPlatform'] ) ) ? $run['byPlatform'] : array();
        $email_platform = array();
        foreach ( array( 'perplexity', 'chatgpt', 'gemini' ) as $platform_key ) {
            $p = ( isset( $by_platform[ $platform_key ] ) && is_array( $by_platform[ $platform_key ] ) ) ? $by_platform[ $platform_key ] : array();
            $email_platform[ $platform_key ] = array(
                'cited'     => isset( $p['cited'] ) ? max( 0, (int) $p['cited'] ) : 0,
                'total'     => isset( $p['total'] ) ? max( 0, (int) $p['total'] ) : 0,
                'available' => ! empty( $p['available'] ),
            );
        }

        $aggregate         = ( isset( $run['competitorsAggregate'] ) && is_array( $run['competitorsAggregate'] ) ) ? $run['competitorsAggregate'] : array();
        $email_competitors = array();
        foreach ( array_slice( $aggregate, 0, 5 ) as $row ) {
            if ( ! is_array( $row ) || empty( $row['domain'] ) ) {
                continue;
            }
            $email_competitors[] = array(
                'domain' => (string) $row['domain'],
                'count'  => isset( $row['count'] ) ? max( 0, (int) $row['count'] ) : 0,
            );
        }

        $email_data = array(
            'business_name' => $business_name,
            'score'         => $score,
            'trend_delta'   => $this->calculate_visibility_trend_delta( $score['cited'] ),
            'by_platform'   => $email_platform,
            'competitors'   => $email_competitors,
            'top_gap'       => $this->find_visibility_top_gap( $run ),
            'dashboard_url' => admin_url( 'admin.php?page=sitestaffr-my-agent&agent=blog&tab=visibility' ),
        );

        $sent_any = false;
        foreach ( $recipients as $recipient ) {
            $result = $this->send_via_middleware(
                SiteStaffr_Public_Middleware_Client::path_send_visibility_report_email(),
                $recipient,
                $email_data
            );
            if ( $result ) {
                $sent_any = true;
            }
            SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Email: visibility report to %s — %s', $recipient, $result ? 'SUCCESS' : 'FAILED' ) );
        }

        return $sent_any;
    }

    /**
     * Trend delta vs. the previous history point: the second-to-last entry, since record_run() has
     * already appended the current run. Returns 0 when there is no prior point.
     */
    private function calculate_visibility_trend_delta( $current_cited ) {
        if ( ! class_exists( 'SiteStaffr_Visibility' ) ) {
            return 0;
        }

        $state   = SiteStaffr_Visibility::get_state();
        $history = is_array( $state['history'] ) ? $state['history'] : array();
        if ( count( $history ) < 2 ) {
            return 0;
        }

        $previous       = $history[ count( $history ) - 2 ];
        $previous_cited = ( is_array( $previous ) && isset( $previous['score']['cited'] ) ) ? (int) $previous['score']['cited'] : 0;

        return (int) $current_cited - $previous_cited;
    }

    /**
     * The first tracked prompt that was NOT cited, plus its first competitor; null when every prompt
     * was cited or there are none.
     *
     * @return array|null { text, competitor }
     */
    private function find_visibility_top_gap( array $run ) {
        $prompts = ( isset( $run['prompts'] ) && is_array( $run['prompts'] ) ) ? $run['prompts'] : array();

        foreach ( $prompts as $prompt ) {
            if ( ! is_array( $prompt ) || ! empty( $prompt['cited'] ) ) {
                continue;
            }

            $competitors = ( isset( $prompt['competitors'] ) && is_array( $prompt['competitors'] ) ) ? $prompt['competitors'] : array();

            return array(
                'text'       => isset( $prompt['text'] ) ? (string) $prompt['text'] : '',
                'competitor' => ! empty( $competitors[0] ) ? (string) $competitors[0] : '',
            );
        }

        return null;
    }

    /**
     * Send the one-time welcome email after the setup wizard. Send-once via an option; a failed send
     * leaves it unset so the next completion retries.
     */
    public function send_welcome_email() {
        if ( get_option( 'sitestaffr_welcome_email_sent' ) ) {
            return true;
        }

        $settings = get_option( 'sitestaffr_settings', array() );

        $to = ! empty( $settings['notification_email'] ) ? $settings['notification_email'] : get_option( 'admin_email' );
        if ( empty( $to ) || ! is_email( $to ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: No valid recipient for welcome email' );
            return false;
        }

        $email_data = array(
            'business_name'      => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
            'notification_email' => $to,
            'dashboard_url'      => admin_url( 'admin.php?page=sitestaffr' ),
            'settings_url'       => self::emails_url( true ),
            'leads_url'          => class_exists( 'SiteStaffr_Leads' ) ? SiteStaffr_Leads::get_page_url() : '',
            // The three first steps (#532): "Try your agent" opens the site, "Place a button" the
            // Button tab. The middleware uses the site that signed the request, so site_url is a hint.
            'site_url'           => home_url( '/' ),
            'button_url'         => self::button_tab_url(),
            'trial_ends'         => self::trial_end_date(),
        );
        $email_data = array_merge( $email_data, self::brand_fields() );

        $result = $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_welcome_email(),
            $to,
            $email_data
        );

        if ( $result ) {
            update_option( 'sitestaffr_welcome_email_sent', 1, false );
        }

        SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Email: welcome email to %s — %s', $to, $result ? 'SUCCESS' : 'FAILED' ) );

        return $result;
    }

    /**
     * Send a test email via the middleware. $agent_label ("Text & Voice Agent" / "Blog Agent") is
     * shown so the recipient knows which test arrived.
     */
    public function send_test_email( $to = null, $agent_label = '' ) {
        $this->last_mail_error = '';
        $settings = get_option( 'sitestaffr_settings', array() );

        $cc_recipients = array();
        if ( ! $to ) {
            // With no address, go wherever a real conversation notification would.
            list( $to, $cc_recipients ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_CONVERSATION );
        }

        if ( empty( $to ) || ! is_email( $to ) ) {
            $this->last_mail_error = 'Invalid recipient email address.';
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Cannot send test email - invalid recipient' );
            return false;
        }

        $email_data = array(
            'business_name'      => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'Your Business',
            'notification_email' => ! empty( $settings['notification_email'] ) ? $settings['notification_email'] : '',
            'agent_label'        => (string) $agent_label,
            'dashboard_url'      => admin_url( 'admin.php?page=sitestaffr' ),
            'settings_url'       => self::emails_url( false ),
            'current_utc'        => gmdate( 'c' ),
        );
        $email_data = array_merge( $email_data, self::brand_fields() );

        $result = $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_test_email(),
            $to,
            $email_data,
            $cc_recipients
        );

        $recipient_log = $to;
        if ( ! empty( $cc_recipients ) ) {
            $recipient_log .= ' +' . count( $cc_recipients ) . ' CC';
        }

        if ( $result ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Test email sent successfully to ' . $recipient_log );
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Test email FAILED to send to ' . $recipient_log . ( $this->last_mail_error ? ' — ' . $this->last_mail_error : '' ) );
        }

        return $result;
    }

    /**
     * Send an agent-health alert to the owner (variant: payment|trial|minutes|trial_free|all_clear).
     *
     * Deliberately ignores `email_notifications_enabled`: that toggle means "stop emailing me about
     * conversations", but a paused agent is a service failure, and the owner most likely to mute
     * conversation email is the one least likely to notice the outage in wp-admin.
     *
     * @param string $variant
     * @param array  $extra   Variant-specific fields (trial_free: the trial and Free month counts).
     */
    public function send_health_alert( $variant, array $extra = array() ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        list( $to, $health_cc ) = self::health_recipients( true );
        if ( '' === $to ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Health: switched off or no valid address - health alert skipped' );
            return false;
        }

        $email_data = array_merge(
            $extra,
            array(
                'variant'       => (string) $variant,
                'business_name' => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
                'manage_url'    => isset( $extra['manage_url'] ) ? (string) $extra['manage_url'] : 'https://sitestaffr.com/manage/',
                'plan_name'     => self::plan_label(),
                'settings_url'  => self::emails_url( false ),
            ),
            self::brand_fields()
        );

        return (bool) $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_health_alert_email(),
            $to,
            $email_data,
            $health_cc
        );
    }

    /**
     * Voice minutes used up, or the Free plan's monthly note (owner emails round 1, #532). Both used
     * to go out as plain text through wp_mail() and ignored the email settings; SiteStaffr now sends
     * them, under the "Agent stopped answering" switch.
     *
     * @param string $kind 'voice_minutes' | 'free_month'.
     * @param array  $data The counts and dates for that kind (see the middleware's renderUsageAlert).
     * @return bool True when the middleware accepted the email.
     */
    public function send_usage_alert( $kind, array $data ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        // Voice running out is an outage of one channel: it keeps the health alert's WordPress-admin
        // fallback. The Free note is an upsell, so it goes only where the owner pointed the alerts.
        list( $to, $cc ) = self::health_recipients( 'voice_minutes' === $kind );
        if ( '' === $to ) {
            return false;
        }

        $email_data = array_merge(
            $data,
            array(
                'kind'          => (string) $kind,
                'business_name' => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
                'settings_url'  => self::emails_url( false ),
            ),
            self::brand_fields()
        );

        $sent = (bool) $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_usage_alert_email(),
            $to,
            $email_data,
            $cc
        );

        if ( ! $sent ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: usage alert (' . $kind . ') failed - ' . $this->last_mail_error );
        }

        return $sent;
    }

    /**
     * The Monday summary (owner emails concept 6, #533). SiteStaffr draws it in the business's brand
     * and sends one per site per week; this only asks. Goes where the leads go, under its own switch.
     *
     * @param array $data The week's counts and lists (see the middleware's renderWeeklySummary).
     * @return bool True when the middleware accepted the email (a skipped or already-sent week counts).
     */
    public function send_weekly_summary( array $data ) {
        if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_WEEKLY ) ) {
            return false;
        }
        list( $to, $cc ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_WEEKLY );
        if ( '' === $to || ! is_email( $to ) ) {
            return false;
        }

        $sent = (bool) $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_weekly_summary_email(),
            $to,
            $this->owner_email_data( $data ),
            $cc
        );
        if ( ! $sent ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: weekly summary failed - ' . $this->last_mail_error );
        }
        return $sent;
    }

    /**
     * The heads-up before the agent stops (concept 7, #533): 'trial_7d', 'trial_1d' or 'minutes'.
     * Goes where the alerts go, never to the WordPress admin, and only with "Warn me before it
     * happens" on.
     *
     * @param array $data The trigger and its dates and counts (see the middleware's renderHeadsUp).
     * @return bool True when the middleware accepted the email.
     */
    public function send_heads_up( array $data ) {
        if ( ! SiteStaffr_Email_Recipients::warns_before_stop() ) {
            return false;
        }
        list( $to, $cc ) = self::health_recipients( false );
        if ( '' === $to ) {
            return false;
        }

        $sent = (bool) $this->send_via_middleware(
            SiteStaffr_Public_Middleware_Client::path_send_heads_up_email(),
            $to,
            $this->owner_email_data( $data ),
            $cc
        );
        if ( ! $sent ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: heads-up failed - ' . $this->last_mail_error );
        }
        return $sent;
    }

    /** What every owner email carries: the business name, its brand and the Email Notifications link. */
    private function owner_email_data( array $data ) {
        $settings = get_option( 'sitestaffr_settings', array() );
        return array_merge(
            $data,
            array(
                'business_name' => ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : 'SiteStaffr',
                'settings_url'  => self::emails_url( false ),
            ),
            self::brand_fields()
        );
    }

    /**
     * Where the "Agent stopped answering" emails go: [ to, cc[] ], or [ '', [] ] when switched off
     * or there is no address.
     *
     * @param bool $admin_fallback Fall back to the WordPress admin when no address is set.
     * @return array{0:string,1:array<int,string>}
     */
    private static function health_recipients( $admin_fallback ) {
        if ( $admin_fallback ) {
            if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_HEALTH )
                && ! SiteStaffr_Email_Recipients::health_is_falling_back() ) {
                return array( '', array() );
            }
            // The alternative to the wrong person is nobody, and this says the agent stopped answering.
            list( $to, $cc ) = SiteStaffr_Email_Recipients::resolve_health();
        } else {
            if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_HEALTH ) ) {
                return array( '', array() );
            }
            list( $to, $cc ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_HEALTH );
        }

        if ( empty( $to ) || ! is_email( $to ) ) {
            return array( '', array() );
        }
        return array( $to, $cc );
    }

    /**
     * The business's own brand for an owner email (Mario, 2026-10-22): the primary color and logo
     * from Settings -> Brand. The middleware draws SiteStaffr's look for whatever is empty, reads the
     * stock teal as "no brand set", and drops a logo that is not on this site.
     *
     * @return array{brand_color:string,logo_url:string}
     */
    public static function brand_fields() {
        if ( ! class_exists( 'SiteStaffr_Brand' ) ) {
            return array( 'brand_color' => '', 'logo_url' => '' );
        }
        return array(
            'brand_color' => (string) SiteStaffr_Brand::primary(),
            'logo_url'    => self::email_logo_url(),
        );
    }

    /**
     * The logo as a mail app can show it, or ''. Mail apps fetch it themselves, so https only, and
     * raster only: most of them cannot draw an SVG.
     */
    private static function email_logo_url() {
        $logo_id = (int) SiteStaffr_Brand::logo_id();
        if ( $logo_id <= 0 || ! in_array( (string) get_post_mime_type( $logo_id ), array( 'image/png', 'image/jpeg', 'image/gif' ), true ) ) {
            return '';
        }
        $url = wp_get_attachment_image_url( $logo_id, 'medium' );
        return ( is_string( $url ) && 0 === stripos( $url, 'https://' ) ) ? $url : '';
    }

    /** "Business", for the alert's Plan row; '' when the plan is not a paid one. */
    private static function plan_label() {
        if ( ! class_exists( 'SiteStaffr_Billing_State' ) || ! class_exists( 'SiteStaffr_Usage_Keep_Voice' ) ) {
            return '';
        }
        $cache = SiteStaffr_Billing_State::get_cache();
        $key   = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
        $plans = SiteStaffr_Usage_Keep_Voice::plans();
        return isset( $plans[ $key ] ) ? $plans[ $key ]['label'] : '';
    }

    /** The trial's last day as YYYY-MM-DD (America/New_York), or '' outside a running trial. */
    private static function trial_end_date() {
        if ( ! class_exists( 'SiteStaffr_Billing_State' ) ) {
            return '';
        }
        $cache = SiteStaffr_Billing_State::get_cache();
        if ( ! isset( $cache['subscription_status'] ) || 'trial_active' !== $cache['subscription_status'] || empty( $cache['trial_expires_at'] ) ) {
            return '';
        }
        $ts = strtotime( (string) $cache['trial_expires_at'] );
        return ( false !== $ts && $ts > time() ) ? wp_date( 'Y-m-d', $ts, new DateTimeZone( 'America/New_York' ) ) : '';
    }

    /**
     * Where an owner email's "Email settings" footer link goes (plugin #658, middleware #449): the
     * SiteStaffr App's Emails screen. An email that already carries the leads link (the lead email,
     * the welcome) opens it with that link; every other owner email gets the tokenless address,
     * which asks for a code before it shows anything. wp-admin's Settings is the fallback when the
     * App is not loaded.
     *
     * @param bool $with_link Whether this email already carries the private leads link.
     * @return string
     */
    public static function emails_url( $with_link ) {
        if ( $with_link && class_exists( 'SiteStaffr_Leads' ) && class_exists( 'SiteStaffr_App' ) ) {
            return SiteStaffr_Leads::get_app_url( 'emails' );
        }
        if ( class_exists( 'SiteStaffr_App' ) ) {
            return SiteStaffr_App::entry_url( 'emails' );
        }
        return admin_url( 'admin.php?page=sitestaffr-settings' );
    }

    /** Widget & Button, opened on its Button tab (admin/js/sitestaffr-tabs.js reads the hash). */
    public static function button_tab_url() {
        return admin_url( 'admin.php?page=sitestaffr-widget-settings#ws-tab-button' );
    }

    /**
     * Send email via the middleware (SendGrid) with an HMAC-signed POST.
     */
    private function send_via_middleware( $path, $to, $email_data, $cc_recipients = array() ) {
        $api_secret = $this->get_api_secret();
        $preflight  = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $api_secret );

        if ( $preflight['missing_api_secret'] || $preflight['missing_middleware_url'] ) {
            $this->last_mail_error = 'Email service not configured. Please complete plugin setup.';
            SiteStaffr_Logger::legacy( 'SiteStaffr Email: Missing API secret or middleware URL' );
            return false;
        }

        $site_token = get_option( 'sitestaffr_site_token', '' );

        $payload = array(
            'site_token' => $site_token,
            'site_url'   => sitestaffr_canonical_site_url(),
            'to'         => $to,
            'email_data' => $email_data,
        );
        $normalized_cc = $this->normalize_cc_recipients( $cc_recipients, $to );
        if ( ! empty( $normalized_cc ) ) {
            // Include CC at both top-level and in email_data for middleware compatibility.
            $payload['cc'] = $normalized_cc;
            $payload['email_data']['cc'] = $normalized_cc;
        }

        $payload_json = wp_json_encode( $payload );
        $endpoint     = SiteStaffr_Public_Middleware_Client::build_middleware_endpoint(
            $preflight['middleware_url'],
            $path
        );

        $response = SiteStaffr_Public_Middleware_Client::post_signed_json_with_json_response(
            $endpoint,
            $payload_json,
            $api_secret,
            null,
            '',
            SiteStaffr_Public_Middleware_Client::timeout_email(),
            SiteStaffr_Public_Middleware_Client::extra_headers_json()
        );

        if ( is_wp_error( $response ) ) {
            $this->last_mail_error = 'Failed to connect to email service: ' . $response->get_error_message();
            return false;
        }

        $status_code  = isset( $response['status_code'] ) ? (int) $response['status_code'] : 0;
        $decoded_body = isset( $response['decoded_body'] ) ? $response['decoded_body'] : null;

        if ( 200 === $status_code && ! empty( $decoded_body['success'] ) ) {
            return true;
        }

        $error_detail = '';
        if ( is_array( $decoded_body ) ) {
            if ( ! empty( $decoded_body['detail'] ) ) {
                $error_detail = $decoded_body['detail'];
            } elseif ( ! empty( $decoded_body['error'] ) ) {
                $error_detail = $decoded_body['error'];
            }
        }

        $this->last_mail_error = ! empty( $error_detail )
            ? 'Email service error: ' . $error_detail
            : 'Email service returned status ' . $status_code;

        SiteStaffr_Logger::legacy(
            sprintf(
                'SiteStaffr Email: Middleware returned %s',
                SiteStaffr_Public_Middleware_Client::get_status_body_for_log(
                    $status_code,
                    isset( $response['body'] ) ? $response['body'] : ''
                )
            )
        );

        return false;
    }

    private function get_api_secret() {
        // Per-site secret first, then the global one.
        $site_api_secret = get_option( 'sitestaffr_site_api_secret' );
        if ( ! empty( $site_api_secret ) ) {
            return $site_api_secret;
        }

        $api_secret = get_option( 'sitestaffr_api_secret' );
        if ( empty( $api_secret ) ) {
            $api_secret = bin2hex( random_bytes( 32 ) );
            update_option( 'sitestaffr_api_secret', $api_secret );
        }

        return $api_secret;
    }


    private function parse_notification_email_list( $raw_emails ) {
        if ( ! is_string( $raw_emails ) || '' === trim( $raw_emails ) ) {
            return array();
        }

        $parts = preg_split( '/[,;\r\n]+/', $raw_emails );
        if ( false === $parts || empty( $parts ) ) {
            return array();
        }

        $emails = array();
        $seen   = array();

        foreach ( $parts as $part ) {
            $candidate = trim( (string) $part );
            if ( '' === $candidate ) {
                continue;
            }

            $email = sanitize_email( $candidate );
            if ( empty( $email ) || ! is_email( $email ) ) {
                continue;
            }

            $key = strtolower( $email );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $seen[ $key ] = true;
            $emails[] = $email;
        }

        return $emails;
    }

    /**
     * Unique valid CC emails, excluding the primary recipient.
     */
    private function normalize_cc_recipients( $cc_recipients, $primary_email = '' ) {
        if ( ! is_array( $cc_recipients ) || empty( $cc_recipients ) ) {
            return array();
        }

        $normalized = array();
        $seen = array();
        $primary_normalized = strtolower( sanitize_email( $primary_email ) );

        foreach ( $cc_recipients as $cc_recipient ) {
            $email = sanitize_email( (string) $cc_recipient );
            if ( empty( $email ) || ! is_email( $email ) ) {
                continue;
            }

            $email_key = strtolower( $email );
            if ( '' !== $primary_normalized && $email_key === $primary_normalized ) {
                continue;
            }
            if ( isset( $seen[ $email_key ] ) ) {
                continue;
            }

            $seen[ $email_key ] = true;
            $normalized[] = $email;
        }

        return $normalized;
    }



    /**
     * Split an explicit list into [primary $to, $cc[]]: the first valid address is primary, the
     * rest (deduped, capped at 5) are CC.
     */
    private function split_recipients( $recipients ) {
        $valid = array();
        $seen  = array();
        foreach ( (array) $recipients as $candidate ) {
            $email = sanitize_email( (string) $candidate );
            if ( empty( $email ) || ! is_email( $email ) ) {
                continue;
            }
            $key = strtolower( $email );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $valid[]      = $email;
        }

        if ( empty( $valid ) ) {
            return array( '', array() );
        }

        $to = array_shift( $valid );
        return array( $to, array_slice( $valid, 0, 5 ) );
    }

    private function get_call_data( $call_id ) {
        global $wpdb;

        $table = $wpdb->prefix . 'phoneease_calls';

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- trusted plugin table name.
                $call_id
            )
        );
    }

    private function log_email_result( $call_id, $to, $sent ) {
        $status = $sent ? 'SUCCESS' : 'FAILED';
        SiteStaffr_Logger::legacy( sprintf( 'SiteStaffr Email: %s - Call #%d notification to %s', $status, $call_id, $to ) );
    }

    public function format_phone_number( $number ) {
        if ( class_exists( 'SiteStaffr_Call_Manager' ) && method_exists( 'SiteStaffr_Call_Manager', 'format_phone_number' ) ) {
            return SiteStaffr_Call_Manager::format_phone_number( $number );
        }

        $clean = preg_replace( '/[^0-9]/', '', $number );

        if ( strlen( $clean ) === 11 && substr( $clean, 0, 1 ) === '1' ) {
            $area_code = substr( $clean, 1, 3 );
            $prefix = substr( $clean, 4, 3 );
            $line = substr( $clean, 7, 4 );
            return "($area_code) $prefix-$line";
        }

        if ( strlen( $clean ) === 10 ) {
            $area_code = substr( $clean, 0, 3 );
            $prefix = substr( $clean, 3, 3 );
            $line = substr( $clean, 6, 4 );
            return "($area_code) $prefix-$line";
        }

        return $number;
    }

    public function format_duration( $seconds ) {
        if ( empty( $seconds ) || $seconds <= 0 ) {
            return __( '0 seconds', 'sitestaffr' );
        }

        $minutes = floor( $seconds / 60 );
        $remaining_seconds = $seconds % 60;

        if ( $minutes > 0 ) {
            return sprintf(
                /* translators: 1: Number of minutes, 2: Number of seconds */
                __( '%1$d min %2$d sec', 'sitestaffr' ),
                $minutes,
                $remaining_seconds
            );
        }

        return sprintf(
            /* translators: %d: Number of seconds */
            __( '%d seconds', 'sitestaffr' ),
            $seconds
        );
    }

    public function format_datetime( $datetime ) {
        if ( empty( $datetime ) ) {
            return __( 'Unknown', 'sitestaffr' );
        }

        $timestamp = strtotime( $datetime );
        $date_format = get_option( 'date_format', 'F j, Y' );
        $time_format = get_option( 'time_format', 'g:i a' );

        return date_i18n( $date_format . ' ' . $time_format, $timestamp );
    }

    public function get_call_url( $call_id ) {
        return SiteStaffr_Leads::get_conversation_url( $call_id );
    }

    /**
     * started_at (Unix seconds or ms) as ISO 8601 in Eastern Time; empty string when empty.
     */
    private function format_started_at_eastern( $started_at ) {
        if ( empty( $started_at ) ) {
            return '';
        }

        $ts = (int) $started_at;
        if ( $ts > 9999999999 ) {
            $ts = (int) floor( $ts / 1000 );
        }

        if ( $ts <= 0 ) {
            return '';
        }

        try {
            $dt = new DateTime( '@' . $ts );
            $dt->setTimezone( new DateTimeZone( 'America/New_York' ) );
            return $dt->format( 'c' );
        } catch ( Exception $e ) {
            return '';
        }
    }

    private function get_status_label( $status ) {
        $labels = array(
            'completed'  => __( 'Completed', 'sitestaffr' ),
            'no-answer'  => __( 'Missed', 'sitestaffr' ),
            'busy'       => __( 'Busy', 'sitestaffr' ),
            'failed'     => __( 'Failed', 'sitestaffr' ),
            'canceled'   => __( 'Canceled', 'sitestaffr' ),
            'in-progress' => __( 'In Progress', 'sitestaffr' ),
            'ringing'    => __( 'Ringing', 'sitestaffr' ),
            'queued'     => __( 'Queued', 'sitestaffr' ),
        );

        return isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'New', 'sitestaffr' );
    }
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
