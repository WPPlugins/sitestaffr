<?php
/**
 * Blog Agent AJAX handlers.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      1.21.0
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

trait SiteStaffr_Admin_Blog_Ajax_Trait {

    /**
     * Generate a blog post via middleware.
     *
     * @since 1.21.0
     */
    public function ajax_blog_generate_post() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $topic = isset( $_POST['topic'] ) ? sanitize_text_field( wp_unslash( $_POST['topic'] ) ) : '';
        $keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

        if ( '' === $topic ) {
            wp_send_json_error( array( 'message' => __( 'Topic is required.', 'sitestaffr' ) ) );
            return;
        }

        $allowed_tones     = array( 'professional', 'friendly', 'authoritative' );
        $allowed_languages = array( 'en', 'es', 'fr', 'pt' );
        $allowed_wc        = array( 800, 1200, 1500, 2000, 2500 );

        $settings      = get_option( 'sitestaffr_settings', array() );
        $blog_settings = SiteStaffr_Blog_Manager::get_settings();

        // Check post budget.
        $post_budget = isset( $blog_settings['post_budget'] ) ? (int) $blog_settings['post_budget'] : 8;
        $post_used   = isset( $blog_settings['post_budget_used'] ) ? (int) $blog_settings['post_budget_used'] : 0;
        if ( $post_used >= $post_budget && $post_budget > 0 ) {
            wp_send_json_error( array( 'message' => __( 'Monthly post budget reached. Try again next month.', 'sitestaffr' ) ) );
            return;
        }

        $saved_tone = isset( $blog_settings['tone'] ) ? sanitize_key( $blog_settings['tone'] ) : 'professional';
        if ( ! in_array( $saved_tone, $allowed_tones, true ) ) {
            $saved_tone = 'professional';
        }

        $saved_wc_target = isset( $blog_settings['word_count_target'] ) ? absint( $blog_settings['word_count_target'] ) : 1500;
        if ( ! in_array( $saved_wc_target, $allowed_wc, true ) ) {
            $saved_wc_target = 1500;
        }

        $saved_language = isset( $blog_settings['language'] ) ? sanitize_key( substr( (string) $blog_settings['language'], 0, 2 ) ) : 'en';
        if ( ! in_array( $saved_language, $allowed_languages, true ) ) {
            $saved_language = 'en';
        }

        $tone = isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : $saved_tone;
        if ( ! in_array( $tone, $allowed_tones, true ) ) {
            $tone = $saved_tone;
        }

        $wc_target = isset( $_POST['word_count_target'] ) ? absint( $_POST['word_count_target'] ) : $saved_wc_target;
        if ( ! in_array( $wc_target, $allowed_wc, true ) ) {
            $wc_target = $saved_wc_target;
        }

        $language = isset( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : $saved_language;
        if ( ! in_array( $language, $allowed_languages, true ) ) {
            $language = $saved_language;
        }

        // Manual posts: the user's toggle is the sole authority.
        // Absent or 0 → no generation; never fall back to the saved default.
        $image_generation = ! empty( $_POST['image_generation'] );

        $business_context = array(
            'name'        => isset( $settings['business_name'] ) ? $settings['business_name'] : '',
            'description' => isset( $settings['business_context'] ) ? $settings['business_context'] : '',
        );

        $existing_content = array();
        $posts_pages      = get_posts(
            array(
                'post_type'      => array( 'post', 'page' ),
                'post_status'    => 'publish',
                'posts_per_page' => 50,
            )
        );

        if ( ! empty( $posts_pages ) ) {
            $page_ids = wp_list_pluck( $posts_pages, 'ID' );

            // Prime post-meta cache for all IDs in one query so subsequent
            // get_post_meta() calls hit the cache instead of the database.
            update_postmeta_cache( $page_ids );

            // Find which of these pages are parents of published child pages.
            global $wpdb;
            $placeholders   = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $raw_parents    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_parent != 0 AND post_parent IN ({$placeholders})", $page_ids ) );
            $parent_ids_map = array_flip( array_map( 'intval', $raw_parents ) );

            foreach ( $posts_pages as $post_obj ) {
                $pid = (int) $post_obj->ID;

                // Check noindex via Yoast SEO and Rank Math (uses primed meta cache).
                $yoast_noindex = (int) get_post_meta( $pid, '_yoast_wpseo_meta-robots-noindex', true );
                $rm_robots     = get_post_meta( $pid, 'rank_math_robots', true );
                $is_noindex    = 1 === $yoast_noindex || ( is_array( $rm_robots ) && in_array( 'noindex', $rm_robots, true ) );

                $word_count = (int) str_word_count( wp_strip_all_tags( $post_obj->post_content ) );

                $existing_content[] = array(
                    'title'        => get_the_title( $post_obj ),
                    'url'          => wp_make_link_relative( get_permalink( $post_obj ) ),
                    'type'         => $post_obj->post_type,
                    'noindex'      => $is_noindex,
                    'has_children' => isset( $parent_ids_map[ $pid ] ),
                    'word_count'   => $word_count,
                );
            }
        }

        $preferences = array(
            'tone'              => $tone,
            'word_count_target' => (int) $wc_target,
            'language'          => $language,
            'image_generation'  => $image_generation,
        );

        $ai_client = new SiteStaffr_AI_Client();
        $result = $ai_client->generate_blog_post( array(
            'topic'            => $topic,
            'keyword'          => $keyword,
            'business_context' => $business_context,
            'existing_content' => $existing_content,
            'preferences'      => $preferences,
        ) );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        $job_id = isset( $result['job_id'] ) ? sanitize_text_field( $result['job_id'] ) : '';
        if ( '' === $job_id ) {
            wp_send_json_error( array( 'message' => __( 'No job ID returned from middleware.', 'sitestaffr' ) ) );
            return;
        }

        $row_id = SiteStaffr_Blog_Manager::create_job( $job_id, $topic, $keyword, array(
            'topic'            => $topic,
            'keyword'          => $keyword,
            'business_context' => $business_context,
            'preferences'      => $preferences,
        ) );

        if ( ! $row_id ) {
            wp_send_json_error( array( 'message' => __( 'Failed to save job record.', 'sitestaffr' ) ) );
            return;
        }

        wp_send_json_success( array(
            'job_id'            => $job_id,
            'row_id'            => $row_id,
            'status'            => 'generating',
            'estimated_seconds' => isset( $result['estimated_seconds'] ) ? (int) $result['estimated_seconds'] : 45,
        ) );
    }

    /**
     * Check blog post generation status.
     *
     * @since 1.21.0
     */
    public function ajax_blog_check_status() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        $row_id = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;

        if ( '' === $job_id || 0 === $row_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing job or row ID.', 'sitestaffr' ) ) );
            return;
        }

        $ai_client = new SiteStaffr_AI_Client();
        $result = $ai_client->get_blog_status( $job_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        $status = isset( $result['status'] ) ? $result['status'] : 'generating';

        if ( 'complete' === $status ) {
            // The signed webhook is the ONLY content channel: the draft is created
            // by the server-to-server push (which survives the admin page being
            // closed), never by this poll. The status response carries no post or
            // image content — completion is detected via the local row's wp_post_id.
            $row        = SiteStaffr_Blog_Manager::get_job( $row_id );
            $wp_post_id = ( $row && ! empty( $row->wp_post_id ) ) ? (int) $row->wp_post_id : 0;

            if ( $wp_post_id ) {
                // Title/word count/image state come from the delivered payload stored
                // locally by the webhook — never from the (content-free) poll response.
                $delivered_row = ( $row && ! empty( $row->response_payload ) ) ? json_decode( $row->response_payload, true ) : null;
                $delivered_post = isset( $delivered_row['post'] ) ? $delivered_row['post'] : array();

                // The body HTML is retained in the stored payload (only the raw
                // image bytes are stripped), so the preview can be rebuilt here
                // without re-fetching from the middleware. The image is pulled
                // from the media library it was just attached to.
                $featured_image = get_the_post_thumbnail_url( $wp_post_id, 'large' );

                wp_send_json_success( array(
                    'status'                  => 'complete',
                    'wp_post_id'              => $wp_post_id,
                    'edit_url'                => get_edit_post_link( $wp_post_id, 'raw' ),
                    'title'                   => isset( $delivered_post['title'] ) ? $delivered_post['title'] : '',
                    'word_count'              => isset( $delivered_post['word_count'] ) ? (int) $delivered_post['word_count'] : 0,
                    'image_generation_failed' => ! empty( $delivered_post['featured_image_error'] ),
                    'preview_html'            => isset( $delivered_post['body_html'] ) ? wp_kses_post( $delivered_post['body_html'] ) : '',
                    'featured_image'          => $featured_image ? $featured_image : '',
                ) );
                return;
            }

            // No local draft yet. If the middleware reports a delivery_error, the push
            // failed and there is no fallback content channel — surface the failure so
            // the row does not loop on "Finalizing…" forever.
            $delivery_error = isset( $result['delivery_error'] ) ? (string) $result['delivery_error'] : '';
            if ( '' !== $delivery_error ) {
                SiteStaffr_Blog_Manager::update_job( $row_id, 'failed', array(
                    'response_payload' => wp_json_encode( $result ),
                    'completed_at'     => current_time( 'mysql' ),
                ) );
                wp_send_json_error( array(
                    'status'  => 'failed',
                    'message' => sprintf(
                        /* translators: %s: delivery error detail from the middleware */
                        __( 'Delivery failed: %s', 'sitestaffr' ),
                        $delivery_error
                    ),
                ) );
                return;
            }

            // Generation is done but the push has not landed yet — keep polling so the
            // "finalizing" state shows until the webhook creates the draft.
            wp_send_json_success( array(
                'status'   => 'generating',
                'step'     => __( 'Finalizing…', 'sitestaffr' ),
                'progress' => 95,
            ) );
            return;
        }

        if ( 'failed' === $status ) {
            SiteStaffr_Blog_Manager::update_job( $row_id, 'failed', array(
                'response_payload' => wp_json_encode( $result ),
                'completed_at'     => current_time( 'mysql' ),
            ) );

            wp_send_json_error( array(
                'status'  => 'failed',
                'message' => isset( $result['error'] ) ? $result['error'] : __( 'Generation failed.', 'sitestaffr' ),
            ) );
            return;
        }

        wp_send_json_success( array(
            'status'   => 'generating',
            'step'     => isset( $result['step'] ) ? $result['step'] : '',
            'progress' => isset( $result['progress'] ) ? (int) $result['progress'] : 0,
        ) );
    }

    /**
     * Get blog drafts list.
     *
     * @since 1.21.0
     */
    public function ajax_blog_get_drafts() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $jobs = SiteStaffr_Blog_Manager::get_all_jobs();
        $drafts = array();

        foreach ( $jobs as $job ) {
            $draft = array(
                'id'         => (int) $job->id,
                'job_id'     => $job->job_id,
                'topic'      => $job->topic,
                'keyword'    => $job->keyword,
                'status'     => $job->status,
                'created_at' => $job->created_at,
                'wp_post_id' => $job->wp_post_id ? (int) $job->wp_post_id : null,
                'edit_url'   => $job->wp_post_id ? get_edit_post_link( (int) $job->wp_post_id, 'raw' ) : '',
            );
            $drafts[] = $draft;
        }

        wp_send_json_success( array( 'drafts' => $drafts ) );
    }

    /**
     * Delete a blog post job and its WordPress draft.
     *
     * @since 1.21.0
     */
    public function ajax_blog_delete_post() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( 0 === $id ) {
            wp_send_json_error( array( 'message' => __( 'Missing post ID.', 'sitestaffr' ) ) );
            return;
        }

        $job = SiteStaffr_Blog_Manager::get_job( $id );
        if ( ! $job ) {
            wp_send_json_error( array( 'message' => __( 'Post not found.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! empty( $job->wp_post_id ) ) {
            wp_delete_post( (int) $job->wp_post_id, true );
        }

        SiteStaffr_Blog_Manager::delete_job( $id );

        wp_send_json_success();
    }

    /**
     * Save Blog Agent settings (including autopilot config).
     *
     * @since 1.21.0
     */
    public function ajax_blog_save_settings() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $allowed_tones     = array( 'professional', 'friendly', 'authoritative' );
        $allowed_languages = array( 'en', 'es', 'fr', 'pt' );
        $allowed_wc        = array( 800, 1200, 1500, 2000, 2500 );

        $tone = isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : 'professional';
        if ( ! in_array( $tone, $allowed_tones, true ) ) {
            $tone = 'professional';
        }

        $wc_target = isset( $_POST['word_count_target'] ) ? absint( $_POST['word_count_target'] ) : 1500;
        if ( ! in_array( $wc_target, $allowed_wc, true ) ) {
            $wc_target = 1500;
        }

        $language = isset( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : 'en';
        if ( ! in_array( $language, $allowed_languages, true ) ) {
            $language = 'en';
        }

        $blog_settings = SiteStaffr_Blog_Manager::get_settings();
        $blog_settings['tone']              = $tone;
        $blog_settings['word_count_target'] = $wc_target;
        $blog_settings['language']          = $language;

        // Autopilot settings.
        $blog_settings['autopilot_enabled']  = ! empty( $_POST['autopilot_enabled'] );
        $blog_settings['auto_publish']       = ! empty( $_POST['auto_publish'] );
        $blog_settings['topic_approval']     = ! empty( $_POST['topic_approval_manual'] ) ? 'manual' : 'auto';
        $blog_settings['image_generation']   = ! empty( $_POST['image_generation'] );

        // Schedule.
        if ( isset( $_POST['schedule_days'] ) && is_array( $_POST['schedule_days'] ) ) {
            $valid_days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
            $blog_settings['schedule_days'] = array_values( array_intersect(
                array_map( 'sanitize_key', wp_unslash( $_POST['schedule_days'] ) ),
                $valid_days
            ) );
        }

        $blog_settings['schedule_time'] = isset( $_POST['schedule_time'] )
            ? sanitize_text_field( wp_unslash( $_POST['schedule_time'] ) )
            : '09:00';

        // Blog Agent scheduling is fixed to Eastern time for Autopilot.
        $blog_settings['schedule_timezone'] = 'America/New_York';

        SiteStaffr_Blog_Manager::save_settings( $blog_settings );

        // Sync autopilot config to middleware.
        if ( $blog_settings['autopilot_enabled'] ) {
            $ai_client = new SiteStaffr_AI_Client();
            $sync_result = $ai_client->save_autopilot_settings( array(
                'autopilot_enabled'  => true,
                'schedule_days'      => isset( $blog_settings['schedule_days'] ) ? $blog_settings['schedule_days'] : array( 'tuesday', 'thursday' ),
                'schedule_time'      => $blog_settings['schedule_time'],
                'schedule_timezone'  => $blog_settings['schedule_timezone'],
                'topic_approval'     => $blog_settings['topic_approval'],
                'auto_publish'       => $blog_settings['auto_publish'],
                'image_generation'   => $blog_settings['image_generation'],
                'tone'               => $tone,
                'word_count_target'  => $wc_target,
                'language'           => $language,
            ) );

            if ( is_wp_error( $sync_result ) ) {
                wp_send_json_error( array( 'message' => __( 'Settings saved locally but failed to sync to server.', 'sitestaffr' ) ) );
                return;
            }

            // Store budget info from middleware response.
            if ( isset( $sync_result['config'] ) ) {
                $config = $sync_result['config'];
                if ( isset( $config['post_budget'] ) ) {
                    $blog_settings['post_budget']           = (int) $config['post_budget'];
                    $blog_settings['post_budget_used']      = (int) ( isset( $config['post_budget_used'] ) ? $config['post_budget_used'] : 0 );
                    $blog_settings['topic_budget']          = (int) ( isset( $config['topic_budget'] ) ? $config['topic_budget'] : 16 );
                    $blog_settings['topic_budget_used']     = (int) ( isset( $config['topic_budget_used'] ) ? $config['topic_budget_used'] : 0 );
                    $blog_settings['next_due_at']           = isset( $config['next_due_at'] ) ? $config['next_due_at'] : '';
                    SiteStaffr_Blog_Manager::save_settings( $blog_settings );
                }
            }
        }

        wp_send_json_success( array( 'message' => __( 'Settings saved.', 'sitestaffr' ) ) );
    }

    /**
     * Resolve the shared secret used to verify middleware delivery pushes.
     *
     * Mirrors SiteStaffr_AI_Client::get_api_secret(): prefer the per-site secret
     * issued at registration, then the locally generated fallback. The middleware
     * signs delivery with the matching secret (per-site, else PHONEEASE_API_SECRET).
     *
     * @since 1.22.15
     * @return string Shared HMAC secret, or '' if none is configured.
     */
    private function get_delivery_secret() {
        $secret = get_option( 'sitestaffr_site_api_secret', '' );
        if ( ! empty( $secret ) ) {
            return $secret;
        }
        $secret = get_option( 'sitestaffr_api_secret', '' );
        return is_string( $secret ) ? $secret : '';
    }

    /**
     * Verify an HMAC signature over a raw delivery body.
     *
     * Pure (no WordPress dependencies) so it can be unit-tested directly. Mirrors
     * the middleware signer: base64( HMAC-SHA256( "<timestamp>.<raw_body>", secret ) ),
     * with a 5-minute replay window matching authenticate.js.
     *
     * @since 1.22.15
     * @param string      $raw_body         Exact request body bytes that were signed.
     * @param string      $timestamp_header X-SiteStaffr-Timestamp header value.
     * @param string      $signature_header X-SiteStaffr-Signature header value (base64).
     * @param string      $secret           Shared HMAC secret.
     * @param int|null    $now              Current unix time (injectable for tests).
     * @return string One of: 'valid', 'missing', 'no_secret', 'stale', 'invalid'.
     */
    public static function check_delivery_signature( $raw_body, $timestamp_header, $signature_header, $secret, $now = null ) {
        if ( '' === (string) $signature_header || '' === (string) $timestamp_header ) {
            return 'missing';
        }
        if ( '' === (string) $secret ) {
            return 'no_secret';
        }

        $timestamp = (int) $timestamp_header;
        $now       = ( null === $now ) ? time() : (int) $now;
        if ( abs( $now - $timestamp ) > 300 ) {
            return 'stale';
        }

        $expected = base64_encode( hash_hmac( 'sha256', (string) $timestamp_header . '.' . (string) $raw_body, $secret, true ) );
        if ( ! hash_equals( $expected, (string) $signature_header ) ) {
            return 'invalid';
        }

        return 'valid';
    }

    /**
     * Receive a completed blog post pushed from the middleware (server-to-server).
     *
     * Sole creator of the WordPress draft for BOTH manual and autopilot posts, so
     * completion never depends on the admin browser staying open. The featured
     * image arrives inline in this push and is sideloaded into the media library;
     * it is never stored on SiteStaffr infrastructure. Idempotent per job_id.
     *
     * @since 1.22.0
     */
    public function ajax_blog_receive_post() {
        // Authenticate the server-to-server push via HMAC over the EXACT raw body,
        // mirroring the plugin's own outbound signing in class-sitestaffr-ai-client.php
        // and the middleware's inbound verification in authenticate.js. The old
        // plaintext site_token comparison has been removed — the signature is the
        // sole credential.
        $raw_body         = file_get_contents( 'php://input' );
        $signature_header = isset( $_SERVER['HTTP_X_SITESTAFFR_SIGNATURE'] ) ? wp_unslash( $_SERVER['HTTP_X_SITESTAFFR_SIGNATURE'] ) : '';
        $timestamp_header = isset( $_SERVER['HTTP_X_SITESTAFFR_TIMESTAMP'] ) ? wp_unslash( $_SERVER['HTTP_X_SITESTAFFR_TIMESTAMP'] ) : '';

        $verdict = self::check_delivery_signature( $raw_body, $timestamp_header, $signature_header, $this->get_delivery_secret() );
        if ( 'valid' !== $verdict ) {
            wp_send_json_error( array( 'message' => 'Invalid signature.' ) );
            return;
        }

        $data = json_decode( $raw_body, true );

        if ( empty( $data ) || empty( $data['post'] ) || empty( $data['post']['title'] ) ) {
            wp_send_json_error( array( 'message' => 'Missing post data.' ) );
            return;
        }

        $job_id       = isset( $data['job_id'] ) ? sanitize_text_field( $data['job_id'] ) : '';
        $post         = $data['post'];
        $is_autopilot = ! empty( $data['autopilot'] );

        // This server-push is the sole place a draft gets created (for manual and
        // autopilot alike), so completion no longer depends on the admin browser.
        // Manual generations already created a local row at request time — reuse
        // it; autopilot has none, so create one. Idempotent: if this job already
        // produced a draft, return it without creating a duplicate or draining
        // budget twice (the manual status poll may also arrive).
        $existing = '' !== $job_id ? SiteStaffr_Blog_Manager::get_job_by_job_id( $job_id ) : null;
        if ( $existing && ! empty( $existing->wp_post_id ) ) {
            wp_send_json_success( array(
                'wp_post_id' => (int) $existing->wp_post_id,
                'status'     => get_post_status( (int) $existing->wp_post_id ) ?: 'draft',
                'duplicate'  => true,
            ) );
            return;
        }

        if ( $existing ) {
            $row_id = (int) $existing->id;
        } else {
            $topic   = isset( $post['title'] ) ? sanitize_text_field( $post['title'] ) : '';
            $keyword = isset( $post['target_keyword'] ) ? sanitize_text_field( $post['target_keyword'] ) : '';
            $row_id  = SiteStaffr_Blog_Manager::create_job( $job_id, $topic, $keyword, $data );
        }
        if ( ! $row_id ) {
            wp_send_json_error( array( 'message' => 'Failed to save job record.' ) );
            return;
        }

        // Determine post status.
        $blog_settings = SiteStaffr_Blog_Manager::get_settings();
        $auto_publish  = isset( $blog_settings['auto_publish'] ) ? (bool) $blog_settings['auto_publish'] : true;

        $post_status = 'draft';
        $publish_at  = null;
        if ( $is_autopilot && $auto_publish ) {
            $post_status = 'publish';
            $publish_at  = isset( $data['publish_at'] ) ? sanitize_text_field( $data['publish_at'] ) : null;
        }

        $wp_post_id = SiteStaffr_Blog_Manager::create_wp_draft( $row_id, $post, $post_status, $publish_at );

        if ( is_wp_error( $wp_post_id ) ) {
            SiteStaffr_Blog_Manager::update_job( $row_id, 'failed' );
            wp_send_json_error( array( 'message' => $wp_post_id->get_error_message() ) );
            return;
        }

        // Drain budget once per completed post. Manual posts are metered by the
        // plugin's own counters (drain both post and topic by 1); autopilot is
        // metered server-side and only mirrors the remaining values from the push.
        if ( $is_autopilot ) {
            if ( isset( $data['post_budget_remaining'] ) ) {
                $blog_settings['post_budget_remaining'] = (int) $data['post_budget_remaining'];
            }
            if ( isset( $data['topic_queue_remaining'] ) ) {
                $blog_settings['topic_queue_remaining'] = (int) $data['topic_queue_remaining'];
            }
        } else {
            $blog_settings['post_budget_used']  = (int) ( isset( $blog_settings['post_budget_used'] ) ? $blog_settings['post_budget_used'] : 0 ) + 1;
            $blog_settings['topic_budget_used'] = (int) ( isset( $blog_settings['topic_budget_used'] ) ? $blog_settings['topic_budget_used'] : 0 ) + 1;
        }
        SiteStaffr_Blog_Manager::save_settings( $blog_settings );

        // Persist the job record WITHOUT the raw image bytes — the image is
        // already in the media library, so keeping the multi-MB data URL in the
        // database would just bloat it. The small featured_image_error flag is
        // retained for diagnostics.
        $stored = $data;
        if ( isset( $stored['post']['featured_image_url'] ) ) {
            $stored['post']['featured_image_url'] = '';
        }
        SiteStaffr_Blog_Manager::update_job( $row_id, 'complete', array(
            'response_payload' => wp_json_encode( $stored ),
            'completed_at'     => current_time( 'mysql' ),
        ) );

        wp_send_json_success( array(
            'wp_post_id' => $wp_post_id,
            'status'     => $post_status,
        ) );
    }

    /**
     * Smoke test: create a draft and attach a 1×1 PNG via the data-URL path.
     *
     * Dev/staging only — gated by manage_options and SITESTAFFR_BLOG_AGENT_ENABLED.
     * Creates a clearly labelled test draft, runs attach_featured_image_from_data_url(),
     * verifies _thumbnail_id is set, and returns IDs + edit URL for manual inspection.
     * The draft is intentionally left in place so the result can be reviewed and deleted.
     *
     * @since 1.22.14
     */
    public function ajax_blog_smoke_test() {
        if ( ! defined( 'SITESTAFFR_BLOG_AGENT_ENABLED' ) || ! SITESTAFFR_BLOG_AGENT_ENABLED ) {
            wp_send_json_error( array( 'message' => 'Blog Agent dev/staging smoke test is not enabled in this build.' ) );
            return;
        }

        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Security check failed.' ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
            return;
        }

        $post_id = wp_insert_post( array(
            'post_title'   => '[SiteStaffr Smoke Test] Image Upload Test',
            'post_status'  => 'draft',
            'post_content' => 'Auto-generated by the SiteStaffr image upload smoke test. Safe to delete.',
            'post_type'    => 'post',
        ), true );

        if ( is_wp_error( $post_id ) ) {
            wp_send_json_error( array( 'message' => 'wp_insert_post failed: ' . $post_id->get_error_message() ) );
            return;
        }

        // Minimal 1×1 transparent PNG — same payload as blog-image-data-url-self-test.php.
        $data_url = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $attachment_id = SiteStaffr_Blog_Manager::attach_featured_image_from_data_url( $post_id, $data_url, 'Smoke test image' );

        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_post( $post_id, true );
            wp_send_json_error( array(
                'message'    => 'attach_featured_image_from_data_url failed: ' . $attachment_id->get_error_message(),
                'wp_post_id' => $post_id,
            ) );
            return;
        }

        $thumbnail_id = (int) get_post_meta( $post_id, '_thumbnail_id', true );
        if ( $thumbnail_id !== (int) $attachment_id ) {
            wp_send_json_error( array(
                'message'       => '_thumbnail_id mismatch: expected ' . $attachment_id . ', got ' . $thumbnail_id,
                'wp_post_id'    => $post_id,
                'attachment_id' => $attachment_id,
            ) );
            return;
        }

        $attachment = get_post( $attachment_id );
        if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
            wp_send_json_error( array(
                'message'       => 'Attachment post not found after sideload.',
                'wp_post_id'    => $post_id,
                'attachment_id' => $attachment_id,
            ) );
            return;
        }

        wp_send_json_success( array(
            'wp_post_id'    => $post_id,
            'attachment_id' => $attachment_id,
            'edit_url'      => get_edit_post_link( $post_id, 'raw' ),
            'message'       => 'Smoke test passed. Draft and attachment created successfully. Delete the test draft when done.',
        ) );
    }

    /**
     * Get upcoming topics from middleware.
     *
     * @since 1.22.0
     */
    public function ajax_blog_get_topics() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $ai_client = new SiteStaffr_AI_Client();
        $result = $ai_client->get_autopilot_topics();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success( $result );
    }

    /**
     * Skip/delete an upcoming topic.
     *
     * @since 1.22.0
     */
    public function ajax_blog_skip_topic() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $topic_id = isset( $_POST['topic_id'] ) ? sanitize_text_field( wp_unslash( $_POST['topic_id'] ) ) : '';
        if ( '' === $topic_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing topic ID.', 'sitestaffr' ) ) );
            return;
        }

        $ai_client = new SiteStaffr_AI_Client();
        $result = $ai_client->delete_autopilot_topic( $topic_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success();
    }

    /**
     * Approve an upcoming topic for generation.
     *
     * @since 1.22.0
     */
    public function ajax_blog_approve_topic() {
        if ( ! check_ajax_referer( 'sitestaffr_blog_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sitestaffr' ) ) );
            return;
        }

        $topic_id = isset( $_POST['topic_id'] ) ? sanitize_text_field( wp_unslash( $_POST['topic_id'] ) ) : '';
        if ( '' === $topic_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing topic ID.', 'sitestaffr' ) ) );
            return;
        }

        $ai_client = new SiteStaffr_AI_Client();
        $result = $ai_client->approve_autopilot_topic( $topic_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
            return;
        }

        wp_send_json_success();
    }
}
