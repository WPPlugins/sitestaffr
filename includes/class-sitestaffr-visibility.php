<?php
/**
 * AI-Visibility Tracker — state store + prompt seeding.
 *
 * State (prompts, run history, latest run) lives in a single option; no DB table.
 *
 * seed_prompts() asks the middleware's signed `/visibility/seed-prompts` endpoint to
 * generate prompts from the free-text `business_profile`. If that fails or returns
 * nothing usable it falls back to seed_prompts_from_settings(), which reads
 * forward-compatible 'services', 'city' and 'area' keys (Business Settings has none
 * yet) and degrades to branded-only prompts rather than emitting a hollow
 * "best  in " prompt. Seeding never breaks when the middleware is unreachable or the
 * account isn't entitled.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.36.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SiteStaffr_Visibility {

    const STATE_OPTION = 'sitestaffr_visibility_state';

    /** Prompts are capped at 10 (mirrors the middleware's MAX_PROMPTS in routes/visibility.js). */
    const MAX_PROMPTS = 10;

    /** Keep the last 12 runs of summary history (roughly a year of monthly checks). */
    const MAX_HISTORY = 12;

    public static function get_state() {
        $state = get_option( self::STATE_OPTION, array() );
        if ( ! is_array( $state ) ) {
            $state = array();
        }

        return array_merge(
            array(
                'prompts' => array(),
                'history' => array(),
                'latest'  => null,
            ),
            $state
        );
    }

    /** Autoload OFF: only read on the admin's AI-Visibility page. */
    public static function save_state( array $state ) {
        update_option( self::STATE_OPTION, $state, false );
    }

    /** Seed from the middleware, falling back to local settings so seeding never breaks. */
    public static function seed_prompts() {
        $remote = self::request_seed_prompts();
        if ( ! is_wp_error( $remote ) && is_array( $remote ) ) {
            $prompts = self::sanitize_seeded_prompts( $remote );
            if ( ! empty( $prompts ) ) {
                return $prompts;
            }
        }

        return self::seed_prompts_from_settings();
    }

    /** Local fallback: branded prompts plus services x location unbranded prompts, capped at MAX_PROMPTS. */
    private static function seed_prompts_from_settings() {
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $prompts = array();

        $business_name = isset( $settings['business_name'] ) ? trim( stripslashes( (string) $settings['business_name'] ) ) : '';
        if ( '' !== $business_name ) {
            $prompts[] = self::make_prompt( sprintf( 'What is %s?', $business_name ), 'branded' );
            $prompts[] = self::make_prompt( sprintf( 'Is %s any good?', $business_name ), 'branded' );
        }

        $services = self::get_services( $settings );
        $city     = self::get_location_field( $settings, 'city' );
        $area     = self::get_location_field( $settings, 'area' );
        // A single configured location seeds both templates.
        if ( '' === $city ) {
            $city = $area;
        }
        if ( '' === $area ) {
            $area = $city;
        }

        foreach ( $services as $service ) {
            if ( '' !== $city ) {
                $prompts[] = self::make_prompt( sprintf( 'best %s in %s', $service, $city ), 'unbranded' );
            }
            if ( '' !== $area ) {
                $prompts[] = self::make_prompt( sprintf( 'who offers %s near %s', $service, $area ), 'unbranded' );
            }
        }

        return array_slice( $prompts, 0, self::MAX_PROMPTS );
    }

    /** The middleware response is untrusted: sanitize text, whitelist type, drop empties, cap at MAX_PROMPTS. */
    private static function sanitize_seeded_prompts( array $raw ) {
        $prompts = array();

        foreach ( $raw as $entry ) {
            if ( ! is_array( $entry ) || ! isset( $entry['text'] ) ) {
                continue;
            }

            $text = sanitize_text_field( (string) $entry['text'] );
            if ( '' === $text ) {
                continue;
            }

            $type = isset( $entry['type'] ) ? (string) $entry['type'] : 'unbranded';
            $type = in_array( $type, array( 'branded', 'unbranded' ), true ) ? $type : 'unbranded';

            $prompts[] = self::make_prompt( $text, $type );

            if ( count( $prompts ) >= self::MAX_PROMPTS ) {
                break;
            }
        }

        return $prompts;
    }

    /**
     * Ask `/visibility/seed-prompts` for prompts. Signing and identity sourcing mirror request_run().
     *
     * `business_profile` is sourced like SiteStaffr_Blog_Manager::get_content_business_description():
     * the raw body setting, stripped of any legacy SUMMARY section.
     *
     * @since 1.36.0
     * @return array|WP_Error Decoded `prompts` array, or WP_Error on any failure.
     */
    private static function request_seed_prompts() {
        $site_token = get_option( 'sitestaffr_site_token', '' );
        if ( empty( $site_token ) ) {
            return new WP_Error( 'http', __( 'Site token not configured for middleware authentication.', 'sitestaffr' ) );
        }

        $preflight = SiteStaffr_Public_Middleware_Client::get_public_preflight_config(
            SiteStaffr_Public_Middleware_Client::get_current_api_secret()
        );
        if ( $preflight['missing_api_secret'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret() );
        }
        if ( $preflight['missing_middleware_url'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url() );
        }

        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $business_name = isset( $settings['business_name'] ) ? stripslashes( (string) $settings['business_name'] ) : '';

        // Mirror Blog Manager: detailed profile body, else the business_context summary.
        $summary = isset( $settings['business_context'] ) ? trim( (string) $settings['business_context'] ) : '';
        $body    = isset( $settings['business_profile'] ) ? trim( (string) $settings['business_profile'] ) : '';
        if ( '' !== $body && class_exists( 'SiteStaffr_Admin' ) ) {
            $body = SiteStaffr_Admin::strip_summary_section( $body );
        }
        $business_profile = '' !== $body ? $body : $summary;

        $site_url = sitestaffr_canonical_site_url();

        $request_body = array(
            'site_token'       => $site_token,
            'site_url'         => $site_url,
            'business_name'    => $business_name,
            'business_profile' => $business_profile,
        );

        $payload = wp_json_encode( $request_body );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Visibility: seed-prompts request payload - ' . $payload );
        }

        $endpoint = SiteStaffr_Public_Middleware_Client::build_middleware_endpoint(
            $preflight['middleware_url'],
            SiteStaffr_Public_Middleware_Client::path_visibility_seed_prompts()
        );

        $response = SiteStaffr_Public_Middleware_Client::post_signed_json_with_json_response(
            $endpoint,
            $payload,
            $preflight['api_secret'],
            null,
            '',
            60,
            SiteStaffr_Public_Middleware_Client::extra_headers_json()
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'http',
                SiteStaffr_Public_Middleware_Client::msg_failed_to_connect_to_middleware_prefix() . SiteStaffr_Public_Middleware_Client::get_wp_http_error_message( $response )
            );
        }

        $status_code  = (int) $response['status_code'];
        $decoded_body = $response['decoded_body'];

        if ( 200 !== $status_code ) {
            return new WP_Error(
                'http',
                sprintf(
                    /* translators: %d is the HTTP status code returned by the middleware. */
                    __( 'Middleware returned HTTP %d.', 'sitestaffr' ),
                    $status_code
                )
            );
        }

        $validation = SiteStaffr_Public_Middleware_Client::validate_json_payload(
            $response['json_error'],
            $decoded_body,
            array( 'ok', 'prompts' )
        );
        if ( ! $validation['ok'] || empty( $decoded_body['ok'] ) || ! is_array( $decoded_body['prompts'] ) ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_invalid_middleware_response() );
        }

        return $decoded_body['prompts'];
    }

    /**
     * Ask the middleware for prompt candidates targeting visibility gaps (missed prompts and the
     * competitors winning them), excluding tracked prompts. Returns sanitized suggestions.
     *
     * @since 1.36.2
     * @return array|WP_Error Suggestions (possibly empty); WP_Error on transport/config failure.
     */
    public static function suggest_prompts() {
        $state = self::get_state();

        $existing = array();
        if ( ! empty( $state['prompts'] ) && is_array( $state['prompts'] ) ) {
            foreach ( $state['prompts'] as $p ) {
                if ( is_array( $p ) && ! empty( $p['text'] ) ) {
                    $existing[] = (string) $p['text'];
                }
            }
        }

        $missed = array();
        $competitors = array();
        $latest = ( isset( $state['latest'] ) && is_array( $state['latest'] ) ) ? $state['latest'] : array();
        if ( ! empty( $latest['prompts'] ) && is_array( $latest['prompts'] ) ) {
            foreach ( $latest['prompts'] as $p ) {
                if ( is_array( $p ) && empty( $p['cited'] ) && ! empty( $p['text'] ) ) {
                    $missed[] = (string) $p['text'];
                }
            }
        }
        if ( ! empty( $latest['competitorsAggregate'] ) && is_array( $latest['competitorsAggregate'] ) ) {
            foreach ( $latest['competitorsAggregate'] as $row ) {
                if ( is_array( $row ) && ! empty( $row['domain'] ) ) {
                    $competitors[] = (string) $row['domain'];
                }
            }
        }

        $remote = self::request_suggest_prompts( $existing, $missed, array_slice( $competitors, 0, 10 ) );
        if ( is_wp_error( $remote ) ) {
            return $remote;
        }

        return self::sanitize_seeded_prompts( is_array( $remote ) ? $remote : array() );
    }

    /** Signed suggest-prompts POST; mirrors request_seed_prompts() plus the gap-signal fields. */
    private static function request_suggest_prompts( $existing_prompts, $missed_prompts, $competitors ) {
        $site_token = get_option( 'sitestaffr_site_token', '' );
        if ( empty( $site_token ) ) {
            return new WP_Error( 'http', __( 'Site token not configured for middleware authentication.', 'sitestaffr' ) );
        }

        $preflight = SiteStaffr_Public_Middleware_Client::get_public_preflight_config(
            SiteStaffr_Public_Middleware_Client::get_current_api_secret()
        );
        if ( $preflight['missing_api_secret'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret() );
        }
        if ( $preflight['missing_middleware_url'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url() );
        }

        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $business_name = isset( $settings['business_name'] ) ? stripslashes( (string) $settings['business_name'] ) : '';

        // Same profile sourcing as request_seed_prompts().
        $summary = isset( $settings['business_context'] ) ? trim( (string) $settings['business_context'] ) : '';
        $body    = isset( $settings['business_profile'] ) ? trim( (string) $settings['business_profile'] ) : '';
        if ( '' !== $body && class_exists( 'SiteStaffr_Admin' ) ) {
            $body = SiteStaffr_Admin::strip_summary_section( $body );
        }
        $business_profile = '' !== $body ? $body : $summary;

        $request_body = array(
            'site_token'       => $site_token,
            'site_url'         => sitestaffr_canonical_site_url(),
            'business_name'    => $business_name,
            'business_profile' => $business_profile,
            'existing_prompts' => array_values( array_map( 'strval', (array) $existing_prompts ) ),
            'missed_prompts'   => array_values( array_map( 'strval', (array) $missed_prompts ) ),
            'competitors'      => array_values( array_map( 'strval', (array) $competitors ) ),
        );

        $payload = wp_json_encode( $request_body );

        $endpoint = SiteStaffr_Public_Middleware_Client::build_middleware_endpoint(
            $preflight['middleware_url'],
            SiteStaffr_Public_Middleware_Client::path_visibility_suggest_prompts()
        );

        $response = SiteStaffr_Public_Middleware_Client::post_signed_json_with_json_response(
            $endpoint,
            $payload,
            $preflight['api_secret'],
            null,
            '',
            60,
            SiteStaffr_Public_Middleware_Client::extra_headers_json()
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'http',
                SiteStaffr_Public_Middleware_Client::msg_failed_to_connect_to_middleware_prefix() . SiteStaffr_Public_Middleware_Client::get_wp_http_error_message( $response )
            );
        }

        $status_code  = (int) $response['status_code'];
        $decoded_body = $response['decoded_body'];

        if ( 200 !== $status_code ) {
            return new WP_Error(
                'http',
                sprintf(
                    /* translators: %d is the HTTP status code returned by the middleware. */
                    __( 'Middleware returned HTTP %d.', 'sitestaffr' ),
                    $status_code
                )
            );
        }

        $validation = SiteStaffr_Public_Middleware_Client::validate_json_payload(
            $response['json_error'],
            $decoded_body,
            array( 'ok', 'prompts' )
        );
        if ( ! $validation['ok'] || empty( $decoded_body['ok'] ) || ! is_array( $decoded_body['prompts'] ) ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_invalid_middleware_response() );
        }

        return $decoded_body['prompts'];
    }

    /**
     * Run a visibility check via the signed `/visibility/run` endpoint, using the same HMAC
     * signing, identity options and api-secret fallback (per-site, then global) as SiteStaffr_AI_Client.
     *
     * @since 1.36.0
     * @param string $run_type 'auto' or 'manual'.
     * @return array|WP_Error Decoded `run` array (with `rate_limit` when present); WP_Error with code
     *                        'free_plan' | 'rate_limited' | 'not_entitled' | 'http' on failure.
     */
    public static function request_run( $run_type ) {
        $run_type = in_array( $run_type, array( 'auto', 'manual' ), true ) ? $run_type : 'manual';

        $site_token = get_option( 'sitestaffr_site_token', '' );
        if ( empty( $site_token ) ) {
            return new WP_Error( 'http', __( 'Site token not configured for middleware authentication.', 'sitestaffr' ) );
        }

        $preflight = SiteStaffr_Public_Middleware_Client::get_public_preflight_config(
            SiteStaffr_Public_Middleware_Client::get_current_api_secret()
        );
        if ( $preflight['missing_api_secret'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_api_secret() );
        }
        if ( $preflight['missing_middleware_url'] ) {
            return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_config_missing_middleware_url() );
        }

        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $business_name = isset( $settings['business_name'] ) ? stripslashes( (string) $settings['business_name'] ) : '';

        $site_url = sitestaffr_canonical_site_url();
        $host     = wp_parse_url( $site_url, PHP_URL_HOST );
        $domains  = ( is_string( $host ) && '' !== $host ) ? array( $host ) : array();

        $account_id      = sanitize_text_field( (string) get_option( 'sitestaffr_account_id', '' ) );
        $installation_id = sanitize_text_field( (string) get_option( 'sitestaffr_installation_id', '' ) );

        $state   = self::get_state();
        $prompts = ( ! empty( $state['prompts'] ) && is_array( $state['prompts'] ) ) ? $state['prompts'] : self::seed_prompts();

        // Key order matches the data contract in docs/superpowers/plans/2026-07-21-ai-visibility-tracker.md
        // (site_token, site_url, account_id, installation_id, business_name, domains, run_type, prompts).
        $request_body = array(
            'site_token'      => $site_token,
            'site_url'        => $site_url,
            'account_id'      => $account_id,
            'installation_id' => $installation_id,
            'business_name'   => $business_name,
            'domains'         => $domains,
            'run_type'        => $run_type,
            'prompts'         => $prompts,
        );

        $payload = wp_json_encode( $request_body );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Visibility: request payload - ' . $payload );
        }

        $endpoint = SiteStaffr_Public_Middleware_Client::build_middleware_endpoint(
            $preflight['middleware_url'],
            SiteStaffr_Public_Middleware_Client::path_visibility_run()
        );

        $response = SiteStaffr_Public_Middleware_Client::post_signed_json_with_json_response(
            $endpoint,
            $payload,
            $preflight['api_secret'],
            null,
            '',
            60,
            SiteStaffr_Public_Middleware_Client::extra_headers_json()
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'http',
                SiteStaffr_Public_Middleware_Client::msg_failed_to_connect_to_middleware_prefix() . SiteStaffr_Public_Middleware_Client::get_wp_http_error_message( $response )
            );
        }

        $status_code  = (int) $response['status_code'];
        $decoded_body = $response['decoded_body'];

        if ( 200 === $status_code ) {
            $validation = SiteStaffr_Public_Middleware_Client::validate_json_payload(
                $response['json_error'],
                $decoded_body,
                array( 'ok', 'run' )
            );
            if ( ! $validation['ok'] || empty( $decoded_body['ok'] ) || ! is_array( $decoded_body['run'] ) ) {
                return new WP_Error( 'http', SiteStaffr_Public_Middleware_Client::msg_invalid_middleware_response() );
            }

            $run = $decoded_body['run'];
            if ( isset( $decoded_body['rate_limit'] ) ) {
                $run['rate_limit'] = $decoded_body['rate_limit'];
            }

            return $run;
        }

        $reason    = ( is_array( $decoded_body ) && isset( $decoded_body['reason'] ) ) ? (string) $decoded_body['reason'] : '';
        $error_data = array();
        if ( is_array( $decoded_body ) && isset( $decoded_body['resets_at'] ) ) {
            $error_data['resets_at'] = $decoded_body['resets_at'];
        }

        // Free plan (middleware #300): show the service's message, which says what to do.
        if ( 'free_plan' === $reason ) {
            $free_message = class_exists( 'SiteStaffr_Free_Plan' ) ? SiteStaffr_Free_Plan::refusal_message( $decoded_body ) : '';
            return new WP_Error( 'free_plan', '' !== $free_message ? $free_message : __( 'AI Visibility is included on paid plans.', 'sitestaffr' ), $error_data );
        }

        if ( 429 === $status_code || 'rate_limited' === $reason ) {
            return new WP_Error( 'rate_limited', __( 'Visibility check rate limit reached.', 'sitestaffr' ), $error_data );
        }

        if ( 403 === $status_code || 'not_entitled' === $reason ) {
            return new WP_Error( 'not_entitled', __( 'This site is not entitled to run visibility checks.', 'sitestaffr' ), $error_data );
        }

        return new WP_Error(
            'http',
            sprintf(
                /* translators: %d is the HTTP status code returned by the middleware. */
                __( 'Middleware returned HTTP %d.', 'sitestaffr' ),
                $status_code
            ),
            $error_data
        );
    }

    /**
     * (Re)schedule the monthly tick for the first of next month (UTC) as a single
     * self-rescheduling event.
     *
     * Scheduled unconditionally, with no plan gate: the tracker ships with "no new paywall", so
     * is_autopilot_allowed() would wrongly exclude starter/trial accounts. The middleware's
     * entitlement check is the real gate; run_tick() logs and skips a refused tick.
     *
     * Called on activation, self-healed on admin_init, and after prompt saves.
     *
     * @since 1.36.0
     */
    public static function reschedule() {
        wp_clear_scheduled_hook( 'sitestaffr_visibility_tick' );

        $next = self::get_next_month_start_utc();
        wp_schedule_single_event( $next, 'sitestaffr_visibility_tick' );
    }

    /**
     * Monthly cron tick: run an automatic check, record it, email the report, reschedule.
     *
     * record_run() runs BEFORE the email: the email's trend delta reads the previous history point,
     * which only exists once this run is appended. Sending first would compare against itself.
     *
     * @since 1.36.0
     */
    public static function run_tick() {
        // Re-entrancy guard: WP-Cron can fire concurrently under traffic.
        if ( get_transient( 'sitestaffr_visibility_lock' ) ) {
            return;
        }
        set_transient( 'sitestaffr_visibility_lock', 1, 10 * MINUTE_IN_SECONDS );

        try {
            $run = self::request_run( 'auto' );

            if ( is_wp_error( $run ) ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Visibility: monthly tick failed - ' . $run->get_error_message() );
                return;
            }

            // Order matters — see docblock above.
            self::record_run( $run );

            if ( class_exists( 'SiteStaffr_Email_Notifications' ) ) {
                $notifier = new SiteStaffr_Email_Notifications();
                $notifier->send_visibility_report( $run );
            }
        } finally {
            delete_transient( 'sitestaffr_visibility_lock' );
            self::reschedule();
        }
    }

    /** Midnight UTC on the first of next month, relative to $from (default now). */
    private static function get_next_month_start_utc( $from = null ) {
        $from = null === $from ? time() : (int) $from;

        try {
            $tz  = new DateTimeZone( 'UTC' );
            $now = ( new DateTimeImmutable( '@' . $from ) )->setTimezone( $tz );
            $next = $now->modify( 'first day of next month' )->setTime( 0, 0, 0 );
            return $next->getTimestamp();
        } catch ( Exception $e ) {
            // Should be unreachable ('UTC' is always a valid timezone), but
            // never leave the tracker permanently unscheduled.
            return $from + 30 * DAY_IN_SECONDS;
        }
    }

    /** Append a summary to history (last MAX_HISTORY) and store the full run as `latest`. */
    public static function record_run( array $run ) {
        $state = self::get_state();

        $summary = array(
            'date'       => isset( $run['date'] ) ? $run['date'] : current_time( 'mysql' ),
            'score'      => isset( $run['score'] ) ? $run['score'] : null,
            'byPlatform' => isset( $run['byPlatform'] ) ? $run['byPlatform'] : array(),
        );

        $history   = is_array( $state['history'] ) ? $state['history'] : array();
        $history[] = $summary;
        if ( count( $history ) > self::MAX_HISTORY ) {
            $history = array_slice( $history, -1 * self::MAX_HISTORY );
        }

        $state['history'] = $history;
        $state['latest']  = $run;

        self::save_state( $state );
    }

    private static function make_prompt( $text, $type ) {
        return array(
            'id'   => uniqid( 'vp_', true ),
            'text' => $text,
            'type' => $type,
        );
    }

    /** Forward-compatible 'services' key (array or comma-separated string); Business Settings has none yet. */
    private static function get_services( array $settings ) {
        $raw = isset( $settings['services'] ) ? $settings['services'] : '';

        if ( is_array( $raw ) ) {
            $items = $raw;
        } elseif ( is_string( $raw ) && '' !== trim( $raw ) ) {
            $items = explode( ',', $raw );
        } else {
            return array();
        }

        $items = array_map(
            function ( $item ) {
                return trim( (string) $item );
            },
            $items
        );
        $items = array_filter(
            $items,
            function ( $item ) {
                return '' !== $item;
            }
        );

        return array_values( array_unique( $items ) );
    }

    /** Forward-compatible 'city'/'area' field, like get_services(). */
    private static function get_location_field( array $settings, $key ) {
        if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
            return trim( $settings[ $key ] );
        }
        return '';
    }
}
