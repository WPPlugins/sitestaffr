<?php
/**
 * Blog Agent manager: blog post job CRUD and WordPress draft creation.
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
class SiteStaffr_Blog_Manager {

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sitestaffr_blog_posts';
    }

    public static function create_job( $job_id, $topic, $keyword, $request_payload = array() ) {
        global $wpdb;

        $result = $wpdb->insert(
            self::table(),
            array(
                'job_id'          => $job_id,
                'topic'           => $topic,
                'keyword'         => $keyword,
                'status'          => 'generating',
                'request_payload' => wp_json_encode( $request_payload ),
                'created_at'      => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        return $result ? $wpdb->insert_id : false;
    }

    /** Status is one of generating|complete|failed. */
    public static function update_job( $id, $status, $data = array() ) {
        global $wpdb;

        $update = array_merge( $data, array( 'status' => $status ) );
        $format = array();

        foreach ( $update as $key => $value ) {
            if ( in_array( $key, array( 'wp_post_id', 'id' ), true ) ) {
                $format[] = '%d';
            } else {
                $format[] = '%s';
            }
        }

        $result = $wpdb->update(
            self::table(),
            $update,
            array( 'id' => $id ),
            $format,
            array( '%d' )
        );

        return $result !== false;
    }

    public static function get_job( $id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE id = %d',
                self::table(),
                $id
            )
        );
    }

    public static function get_job_by_job_id( $job_id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE job_id = %s',
                self::table(),
                $job_id
            )
        );
    }

    public static function get_job_by_wp_post_id( $wp_post_id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE wp_post_id = %d',
                self::table(),
                $wp_post_id
            )
        );
    }

    public static function get_all_jobs( $limit = 50 ) {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d',
                self::table(),
                $limit
            )
        );
    }

    /** created_at is site-local, so parse it in the site timezone before converting to Eastern. */
    public static function format_job_created_at( $created_at ) {
        if ( '' === (string) $created_at ) {
            return ''; // DateTime('') would silently mean "now".
        }
        try {
            $date = new DateTime( (string) $created_at, wp_timezone() );
        } catch ( Exception $e ) {
            return '';
        }

        return wp_date( 'M j, g:i a', $date->getTimestamp(), new DateTimeZone( 'America/New_York' ) );
    }

    public static function delete_job( $id ) {
        global $wpdb;

        $result = $wpdb->delete(
            self::table(),
            array( 'id' => $id ),
            array( '%d' )
        );

        return $result !== false;
    }

    /**
     * Import a delivered post payload into WordPress.
     *
     * Shared by the signed push (ajax_blog_receive_post) and the pull poller (pickup_poll); the
     * caller authenticates. Idempotent per job_id: a job that already produced a draft returns it
     * without duplicating or draining budget twice.
     *
     * @return array|WP_Error array( wp_post_id, status, duplicate ) or error.
     */
    public static function import_delivered_post( $data ) {
        if ( empty( $data ) || empty( $data['post'] ) || empty( $data['post']['title'] ) ) {
            return new WP_Error( 'missing_post_data', 'Missing post data.' );
        }

        $job_id = isset( $data['job_id'] ) ? sanitize_text_field( $data['job_id'] ) : '';
        $post   = $data['post'];

        $existing = '' !== $job_id ? self::get_job_by_job_id( $job_id ) : null;

        // Autopilot comes from OUR job row, never the middleware payload (no authority over publish
        // behavior); the payload flag is only a fallback for in-flight jobs from older versions.
        $is_autopilot = ! empty( $data['autopilot'] );
        if ( $existing && ! empty( $existing->request_payload ) ) {
            $request_payload = json_decode( $existing->request_payload, true );
            if ( is_array( $request_payload ) && array_key_exists( 'autopilot', $request_payload ) ) {
                $is_autopilot = ! empty( $request_payload['autopilot'] );
            }
        }
        if ( $existing && ! empty( $existing->wp_post_id ) ) {
            return array(
                'wp_post_id' => (int) $existing->wp_post_id,
                'status'     => get_post_status( (int) $existing->wp_post_id ) ?: 'draft',
                'duplicate'  => true,
            );
        }

        if ( $existing ) {
            $row_id = (int) $existing->id;
        } else {
            $topic   = isset( $post['title'] ) ? sanitize_text_field( $post['title'] ) : '';
            $keyword = isset( $post['target_keyword'] ) ? sanitize_text_field( $post['target_keyword'] ) : '';
            $row_id  = self::create_job( $job_id, $topic, $keyword, $data );
        }
        if ( ! $row_id ) {
            return new WP_Error( 'job_record_failed', 'Failed to save job record.' );
        }

        // Only autopilot publishes on arrival (when auto_publish is on) or emails; everything else
        // lands as a draft.
        $blog_settings = self::get_settings();
        $auto_publish  = isset( $blog_settings['auto_publish'] ) ? (bool) $blog_settings['auto_publish'] : true;
        $review_mode   = ! empty( $blog_settings['review_by_email'] );

        if ( $is_autopilot && $review_mode ) {
            $post_status = 'draft';
        } elseif ( $is_autopilot && $auto_publish ) {
            $post_status = 'publish';
        } else {
            $post_status = 'draft';
        }

        $wp_post_id = self::create_wp_draft( $row_id, $post, $post_status );

        if ( is_wp_error( $wp_post_id ) ) {
            self::update_job( $row_id, 'failed' );
            return $wp_post_id;
        }

        // Post budget is NOT drained here: the middleware is the source of truth
        // (sync_budget_from_middleware()); incrementing locally double-counted.

        // Store the job record without the multi-MB image data URL (already in the media library).
        $stored = $data;
        if ( isset( $stored['post']['featured_image_url'] ) ) {
            $stored['post']['featured_image_url'] = '';
        }
        self::update_job( $row_id, 'complete', array(
            'response_payload' => wp_json_encode( $stored ),
            'completed_at'     => current_time( 'mysql' ),
        ) );

        // Autopilot-only emails; each sender holds its own send-once guard.
        if ( $is_autopilot && class_exists( 'SiteStaffr_Email_Notifications' ) ) {
            $notifier = new SiteStaffr_Email_Notifications();
            if ( $review_mode && 'draft' === $post_status ) {
                $notifier->send_blog_ready_notification( $wp_post_id );
            } elseif ( 'publish' === $post_status ) {
                $notifier->send_blog_published_notification( $wp_post_id );
            }
        }

        return array(
            'wp_post_id' => $wp_post_id,
            'status'     => $post_status,
            'duplicate'  => false,
        );
    }

    public static function create_wp_draft( $job_id_row, $post_data, $post_status = 'draft', $publish_at = null ) {
        if ( empty( $post_data['title'] ) || empty( $post_data['body_html'] ) ) {
            return new WP_Error( 'missing_post_data', 'Post title and body are required.' );
        }

        $author_id = get_current_user_id();
        if ( ! $author_id ) {
            $admins    = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
            $author_id = ! empty( $admins ) ? (int) $admins[0] : 0;
        }

        $wp_post = array(
            'post_title'   => sanitize_text_field( $post_data['title'] ),
            'post_content' => wp_kses_post( $post_data['body_html'] ),
            'post_excerpt' => sanitize_textarea_field( isset( $post_data['excerpt'] ) ? $post_data['excerpt'] : '' ),
            'post_status'  => $post_status,
            'post_type'    => 'post',
            'post_name'    => sanitize_title( isset( $post_data['slug'] ) ? $post_data['slug'] : $post_data['title'] ),
        );

        if ( $author_id ) {
            $wp_post['post_author'] = $author_id;
        }

        if ( 'publish' === $post_status && $publish_at ) {
            $wp_post['post_date']     = get_date_from_gmt( $publish_at );
            $wp_post['post_date_gmt'] = $publish_at;
        }

        $wp_post_id = wp_insert_post( $wp_post, true );

        if ( is_wp_error( $wp_post_id ) ) {
            return $wp_post_id;
        }

        // Snap returned terms to existing categories so near-duplicates reuse the site's taxonomy.
        $cat_ids = array();
        if ( ! empty( $post_data['categories'] ) && is_array( $post_data['categories'] ) ) {
            $existing_cats = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 200 ) );
            $existing_cats = is_wp_error( $existing_cats ) ? array() : $existing_cats;
            foreach ( $post_data['categories'] as $cat_name ) {
                $cat_name = is_string( $cat_name ) ? sanitize_text_field( $cat_name ) : '';
                if ( '' === $cat_name ) {
                    continue;
                }
                // Skip an explicit "Uncategorized" so WP's default stays.
                if ( preg_match( '/^uncategorized$/i', $cat_name ) ) {
                    continue;
                }
                $cat_name = self::snapTaxonomy( $cat_name, $existing_cats );
                $term     = term_exists( $cat_name, 'category' );
                if ( ! $term ) {
                    $term = wp_insert_term( $cat_name, 'category' );
                }
                if ( ! is_wp_error( $term ) ) {
                    $cat_ids[] = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
                } else {
                    SiteStaffr_Logger::legacy( 'Blog: category term failed for "' . $cat_name . '": ' . $term->get_error_message() );
                }
            }
            if ( ! empty( $cat_ids ) ) {
                wp_set_post_categories( $wp_post_id, $cat_ids );
            }
        }
        delete_option( 'sitestaffr_blog_category_diag' );

        if ( ! empty( $post_data['tags'] ) && is_array( $post_data['tags'] ) ) {
            $existing_tags = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 200 ) );
            $existing_tags = is_wp_error( $existing_tags ) ? array() : $existing_tags;
            $snapped_tags  = array();
            foreach ( $post_data['tags'] as $tag_name ) {
                $snapped_tags[] = sanitize_text_field( self::snapTaxonomy( $tag_name, $existing_tags ) );
            }
            wp_set_post_tags( $wp_post_id, $snapped_tags );
        }

        $meta_title = ! empty( $post_data['meta_title'] ) ? sanitize_text_field( $post_data['meta_title'] ) : '';
        $meta_desc  = ! empty( $post_data['meta_description'] ) ? sanitize_text_field( $post_data['meta_description'] ) : '';
        $focus_kw   = ! empty( $post_data['target_keyword'] ) ? sanitize_text_field( $post_data['target_keyword'] ) : '';

        // Description uses the resolver shared with the no-login review handler.
        if ( $meta_desc ) {
            self::set_seo_meta_description( $wp_post_id, $meta_desc );
        }
        if ( defined( 'WPSEO_VERSION' ) ) {
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_title', $meta_title );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_focuskw', $focus_kw );
            }
        } elseif ( defined( 'RANK_MATH_VERSION' ) ) {
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, 'rank_math_title', $meta_title );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, 'rank_math_focus_keyword', $focus_kw );
            }
        } else {
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_title', $meta_title );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_keyword', $focus_kw );
            }
        }

        if ( ! empty( $post_data['schema_json_ld'] ) ) {
            $schema_data = $post_data['schema_json_ld'];
            if ( is_string( $schema_data ) ) {
                $decoded = json_decode( $schema_data, true );
                if ( json_last_error() === JSON_ERROR_NONE ) {
                    $schema_data = $decoded;
                }
            }

            $has_seo_schema = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
            if ( ! $has_seo_schema && is_array( $schema_data ) ) {
                $schema_html = "\n" . '<script type="application/ld+json">' . wp_json_encode( $schema_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';

                // Cron-driven pull imports run with no user, so kses would strip <script> and leave
                // raw JSON in the body. Bypass it (the push path runs as admin); safe because the
                // JSON is server-generated on an HMAC-authenticated path.
                kses_remove_filters();
                wp_update_post( array(
                    'ID'           => $wp_post_id,
                    'post_content' => get_post_field( 'post_content', $wp_post_id ) . $schema_html,
                ) );
                kses_init_filters();
            }
        }

        if ( ! empty( $post_data['featured_image_url'] ) ) {
            $image_url  = $post_data['featured_image_url'];
            $image_alt  = isset( $post_data['featured_image_alt'] ) ? $post_data['featured_image_alt'] : '';

            // Keyword-rich filename (image SEO signal) from the post slug.
            $image_basename = sanitize_title( ! empty( $post_data['slug'] ) ? $post_data['slug'] : $post_data['title'] );

            if ( 0 === strpos( $image_url, 'data:image/' ) ) {
                // gpt-image returns the PNG inline as a data URL: nothing to retry, so no pending
                // meta or cron fallback.
                $image_result = self::attach_featured_image_from_data_url( $wp_post_id, $image_url, $image_alt, $image_basename );
                if ( is_wp_error( $image_result ) ) {
                    error_log( 'SiteStaffr Blog: Featured image decode/attach failed: ' . $image_result->get_error_message() );
                }
            } else {
                // Legacy DALL-E remote URL: persist it first so a cron retry can recover from a
                // mid-download timeout.
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_url', esc_url_raw( $image_url ) );
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_alt', sanitize_text_field( $image_alt ) );

                $image_result = self::attach_featured_image( $wp_post_id, $image_url, $image_alt, $image_basename );
                if ( is_wp_error( $image_result ) ) {
                    error_log( 'SiteStaffr Blog: Featured image sideload failed: ' . $image_result->get_error_message() );
                    wp_schedule_single_event( time() + 30, 'sitestaffr_attach_blog_image', array( $wp_post_id ) );
                } else {
                    delete_post_meta( $wp_post_id, '_sitestaffr_pending_image_url' );
                    delete_post_meta( $wp_post_id, '_sitestaffr_pending_image_alt' );
                }
            }
        } elseif ( ! empty( $post_data['featured_image_prompt'] ) ) {
            update_post_meta( $wp_post_id, '_sitestaffr_image_prompt', sanitize_textarea_field( $post_data['featured_image_prompt'] ) );
        }
        if ( ! empty( $post_data['featured_image_alt'] ) ) {
            update_post_meta( $wp_post_id, '_sitestaffr_image_alt', sanitize_text_field( $post_data['featured_image_alt'] ) );
        }

        self::update_job( $job_id_row, 'complete', array(
            'wp_post_id'   => $wp_post_id,
            'completed_at' => current_time( 'mysql' ),
        ) );

        return $wp_post_id;
    }

    /**
     * Meta-description key for the active SEO plugin (Yoast, Rank Math, else SiteStaffr).
     *
     * Shared with the no-login review handler so the mapping never drifts.
     */
    public static function seo_meta_description_key() {
        if ( defined( 'WPSEO_VERSION' ) ) {
            return '_yoast_wpseo_metadesc';
        }
        if ( defined( 'RANK_MATH_VERSION' ) ) {
            return 'rank_math_description';
        }
        return '_sitestaffr_meta_description';
    }

    public static function get_seo_meta_description( $post_id ) {
        return (string) get_post_meta( (int) $post_id, self::seo_meta_description_key(), true );
    }

    /** Same detection chain as seo_meta_description_key(). */
    public static function seo_meta_title_key() {
        if ( defined( 'WPSEO_VERSION' ) ) {
            return '_yoast_wpseo_title';
        }
        if ( defined( 'RANK_MATH_VERSION' ) ) {
            return 'rank_math_title';
        }
        return '_sitestaffr_meta_title';
    }

    public static function get_seo_meta_title( $post_id ) {
        return (string) get_post_meta( (int) $post_id, self::seo_meta_title_key(), true );
    }

    public static function set_seo_meta_title( $post_id, $title ) {
        update_post_meta( (int) $post_id, self::seo_meta_title_key(), sanitize_text_field( $title ) );
    }

    public static function set_seo_meta_description( $post_id, $desc ) {
        update_post_meta( (int) $post_id, self::seo_meta_description_key(), sanitize_text_field( $desc ) );
    }

    /**
     * Conservatively snap a returned taxonomy term to an existing site term.
     *
     * Reuses an existing term only when slug/stem/alias equivalent. Deliberately strict so distinct
     * terms do not merge (Marketing must not collapse into Market).
     *
     * @return string Existing term name to reuse, or the original term unchanged.
     */
    public static function snapTaxonomy( $term_name, $existing_terms ) {
        $term_name = is_string( $term_name ) ? trim( $term_name ) : '';
        if ( '' === $term_name || empty( $existing_terms ) || ! is_array( $existing_terms ) ) {
            return $term_name;
        }

        $candidate_keys = self::taxonomy_match_keys( $term_name );
        if ( empty( $candidate_keys ) ) {
            return $term_name;
        }

        foreach ( $existing_terms as $existing ) {
            $existing_name = '';
            $existing_slug = '';
            if ( is_object( $existing ) ) {
                $existing_name = isset( $existing->name ) ? $existing->name : '';
                $existing_slug = isset( $existing->slug ) ? $existing->slug : '';
            } elseif ( is_array( $existing ) ) {
                $existing_name = isset( $existing['name'] ) ? $existing['name'] : '';
                $existing_slug = isset( $existing['slug'] ) ? $existing['slug'] : '';
            } else {
                $existing_name = (string) $existing;
            }

            $existing_keys = array_merge(
                self::taxonomy_match_keys( $existing_name ),
                self::taxonomy_match_keys( $existing_slug )
            );
            if ( ! empty( array_intersect( $candidate_keys, $existing_keys ) ) ) {
                return (string) $existing_name;
            }
        }

        return $term_name;
    }

    private static function taxonomy_match_keys( $name ) {
        $slug = strtolower( trim( (string) $name ) );
        $slug = preg_replace( '/[^a-z0-9]+/', '-', $slug );
        $slug = trim( $slug, '-' );
        if ( '' === $slug ) {
            return array();
        }

        $keys = array( $slug );
        if ( 's' === substr( $slug, -1 ) && strlen( $slug ) >= 5 ) {
            $keys[] = substr( $slug, 0, -1 );
        }

        // Conservative stem for "chatbot(s)" near-duplicates: ai-chatbot can snap to an existing
        // ai-chat term, but generic chatbot does not.
        if ( substr( $slug, -4 ) === 'bots' && strlen( $slug ) > 4 ) {
            $keys[] = substr( $slug, 0, -4 );
        } elseif ( substr( $slug, -3 ) === 'bot' && strlen( $slug ) > 3 ) {
            $keys[] = substr( $slug, 0, -3 );
        }

        return array_values( array_unique( array_filter( $keys ) ) );
    }

    public static function attach_featured_image( $post_id, $image_url, $alt_text = '', $basename = '' ) {
        self::load_media_dependencies();

        $tmp_file = download_url( $image_url, 60 );
        if ( is_wp_error( $tmp_file ) ) {
            return $tmp_file;
        }

        $filename = ( $basename ? $basename : 'blog-featured-' . $post_id ) . '.png';

        return self::sideload_tmp_file( $post_id, $tmp_file, $filename, $alt_text );
    }

    /** Decode a gpt-image data URL (data:image/<type>;base64,<data>) and attach it as the featured image. */
    public static function attach_featured_image_from_data_url( $post_id, $data_url, $alt_text = '', $basename = '' ) {
        if ( ! preg_match( '#^data:image/([a-z0-9.+-]+);base64,(.+)$#is', $data_url, $matches ) ) {
            return new WP_Error( 'invalid_data_url', 'Featured image is not a valid base64 image data URL.' );
        }

        $binary = base64_decode( $matches[2], true );
        if ( false === $binary || '' === $binary ) {
            return new WP_Error( 'decode_failed', 'Failed to decode base64 featured image.' );
        }

        self::load_media_dependencies();

        $subtype  = strtolower( $matches[1] );
        $ext      = 'jpeg' === $subtype ? 'jpg' : preg_replace( '/[^a-z0-9]/', '', $subtype );
        $filename = ( $basename ? $basename : 'blog-featured-' . $post_id ) . '.' . ( $ext ? $ext : 'png' );

        $tmp_file = wp_tempnam( $filename );
        if ( ! $tmp_file ) {
            return new WP_Error( 'tmp_failed', 'Could not create temp file for featured image.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing decoded bytes to a WP temp file before sideload.
        if ( false === file_put_contents( $tmp_file, $binary ) ) {
            @unlink( $tmp_file );
            return new WP_Error( 'write_failed', 'Could not write decoded featured image to disk.' );
        }

        return self::sideload_tmp_file( $post_id, $tmp_file, $filename, $alt_text );
    }

    /** Sideload a temp file as the featured image; deletes the temp file on failure. */
    private static function sideload_tmp_file( $post_id, $tmp_file, $filename, $alt_text = '' ) {
        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp_file,
        );

        // Third arg is the attachment title; alt text reads better than the raw filename.
        $attachment_id = media_handle_sideload( $file_array, $post_id, $alt_text ? sanitize_text_field( $alt_text ) : null );
        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp_file );
            return $attachment_id;
        }

        set_post_thumbnail( $post_id, $attachment_id );

        if ( $alt_text ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt_text ) );
        }

        return $attachment_id;
    }

    private static function load_media_dependencies() {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    /** WP-Cron callback: retry the featured image when create_wp_draft()'s inline sideload failed. */
    public static function process_pending_blog_image( $post_id ) {
        $url = get_post_meta( $post_id, '_sitestaffr_pending_image_url', true );
        $alt = get_post_meta( $post_id, '_sitestaffr_pending_image_alt', true );
        if ( ! $url ) {
            return;
        }
        $result = self::attach_featured_image( $post_id, $url, (string) $alt );
        if ( ! is_wp_error( $result ) ) {
            delete_post_meta( $post_id, '_sitestaffr_pending_image_url' );
            delete_post_meta( $post_id, '_sitestaffr_pending_image_alt' );
        } else {
            error_log( 'SiteStaffr Blog: Cron image attach failed for post ' . $post_id . ': ' . $result->get_error_message() );
        }
    }

    /**
     * Assemble the full generation payload from the site's own database.
     *
     * Single source for BOTH manual generation and the autopilot tick, so scheduled posts get the
     * same business context, link candidates and taxonomy as manual ones.
     *
     * `$hub` is the page on the site the topic was planned to support. The writer links it early
     * and again near the close; leave it empty for a topic with no planned page.
     */
    public static function build_generation_payload( $topic, $keyword, $preferences, $hub = '' ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        // Brand accent: reuse the widget's color so generated images echo the site palette.
        $widget_settings = get_option( 'sitestaffr_widget_settings', array() );
        $brand_color     = '';
        if ( is_array( $widget_settings ) && ! empty( $widget_settings['fixed_background_color'] ) ) {
            $brand_color = sanitize_hex_color( $widget_settings['fixed_background_color'] );
        }

        $business_context = array(
            'name'        => isset( $settings['business_name'] ) ? $settings['business_name'] : '',
            'description' => self::get_content_business_description(),
            'brand_color' => (string) $brand_color,
        );

        $existing_content = self::get_existing_content_candidates();

        $existing_categories = array();
        $existing_tags       = array();

        $category_terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 200 ) );
        if ( ! is_wp_error( $category_terms ) ) {
            foreach ( $category_terms as $cat_term ) {
                // Never advertise the default category as reusable: the AI takes it literally and
                // returns "Uncategorized" verbatim.
                if ( 'uncategorized' === $cat_term->slug ) {
                    continue;
                }
                $existing_categories[] = array(
                    'name'  => $cat_term->name,
                    'slug'  => $cat_term->slug,
                    'count' => (int) $cat_term->count,
                );
            }
        }

        $tag_terms = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 200 ) );
        if ( ! is_wp_error( $tag_terms ) ) {
            foreach ( $tag_terms as $tag_term ) {
                $existing_tags[] = array(
                    'name'  => $tag_term->name,
                    'slug'  => $tag_term->slug,
                    'count' => (int) $tag_term->count,
                );
            }
        }

        return array(
            'topic'            => $topic,
            'keyword'          => $keyword,
            'hub'              => self::open_hub( $hub ),
            'business_context' => $business_context,
            'existing_content' => $existing_content,
            'recently_linked'  => self::get_recently_linked_urls(),
            'categories'       => $existing_categories,
            'tags'             => $existing_tags,
            'preferences'      => self::add_image_preferences( $preferences ),
        );
    }

    /**
     * Merge the site-level featured-image settings into a generation request.
     *
     * Done here, not at each caller, so manual generation, generate-from-topic and the autopilot
     * tick cannot drift apart. Only `image_generation` is the caller's to decide.
     *
     * A caller MAY override `image_style` for one run; it is validated like the saved value, so an
     * unknown style falls back to the site default rather than reaching the model.
     */
    private static function add_image_preferences( $preferences ) {
        $blog_settings = self::get_settings();

        $styles = self::get_image_style_options();
        $style  = isset( $blog_settings['image_style'] ) ? (string) $blog_settings['image_style'] : '';
        if ( isset( $preferences['image_style'] ) && isset( $styles[ (string) $preferences['image_style'] ] ) ) {
            $style = (string) $preferences['image_style'];
        }
        if ( ! isset( $styles[ $style ] ) ) {
            $style = 'photographic';
        }

        $ratios = self::get_image_aspect_ratio_options();
        $ratio  = isset( $blog_settings['image_aspect_ratio'] ) ? (string) $blog_settings['image_aspect_ratio'] : '';
        if ( ! isset( $ratios[ $ratio ] ) ) {
            $ratio = '1536x864';
        }

        $use_colors = ! empty( $blog_settings['image_use_brand_colors'] );
        $colors     = array();
        $palette    = self::image_palette( $blog_settings );
        if ( $use_colors && ! empty( $palette ) ) {
            foreach ( $palette as $color ) {
                $valid = sanitize_hex_color( strtolower( (string) $color ) );
                if ( $valid ) {
                    $colors[] = $valid;
                }
            }
            $colors = array_slice( $colors, 0, self::MAX_BRAND_COLORS );
        }

        // Encode the logo only when the toggle is on: a site with it off never ships its logo.
        $use_logo = ! empty( $blog_settings['image_use_logo'] );
        $logo     = $use_logo
            ? self::get_logo_data_url( isset( $blog_settings['image_logo_id'] ) ? (int) $blog_settings['image_logo_id'] : 0 )
            : '';

        $preferences['image_style']            = $style;
        $preferences['image_aspect_ratio']     = $ratio;
        $preferences['image_direction']        = isset( $blog_settings['image_direction'] ) ? (string) $blog_settings['image_direction'] : '';
        $preferences['image_use_brand_colors']     = $use_colors;
        $preferences['image_brand_colors']         = $colors;
        $preferences['image_brand_color_primary']  = self::resolve_brand_color_primary( $blog_settings, $colors );
        // A toggle with no logo degrades to the unbranded path, never to an edit call with nothing
        // attached.
        $preferences['image_use_logo']         = $use_logo && '' !== $logo;
        $preferences['image_logo']             = $logo;

        return $preferences;
    }

    /**
     * Internal URLs the most recent posts already link to, so the middleware can rotate link
     * candidates.
     *
     * Drafts count: with review-by-email, recent generations sit unpublished, and rotation must see
     * their links too or consecutive drafts pick the same pages.
     *
     * @return string[] Up to 30 own-site URLs.
     */
    public static function get_recently_linked_urls() {
        $recent = get_posts( array(
            'post_status'    => array( 'publish', 'draft' ),
            'post_type'      => 'post',
            'has_password'   => false,
            'posts_per_page' => 10,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ) );

        $home_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $urls      = array();
        foreach ( $recent as $post ) {
            if ( ! preg_match_all( '/href=["\']([^"\']+)["\']/i', (string) $post->post_content, $matches ) ) {
                continue;
            }
            foreach ( $matches[1] as $href ) {
                $host = wp_parse_url( $href, PHP_URL_HOST );
                if ( null !== $host && $host !== $home_host ) {
                    continue;
                }
                $path = wp_parse_url( $href, PHP_URL_PATH );
                if ( empty( $path ) || '/' === $path ) {
                    continue;
                }
                $urls[ untrailingslashit( strtolower( $path ) ) ] = true;
            }
        }

        $locked = self::get_locked_urls();
        $open   = array_filter( array_keys( $urls ), function ( $url ) use ( $locked ) {
            return ! isset( $locked[ self::url_key( $url ) ] );
        } );
        return array_slice( array_values( $open ), 0, 30 );
    }

    /**
     * Addresses of published pages behind a password, as url_key() => true. For addresses saved or
     * written elsewhere (a planned topic, Google's search rows, a link in a post), which can outlive
     * the page being open.
     */
    public static function get_locked_urls() {
        $locked = get_posts(
            array(
                // Every type, not the blog list: this only takes links away, and any type can be linked.
                'post_type'      => array_values( get_post_types() ),
                'post_status'    => 'publish',
                'has_password'   => true,
                // Every language: translation plugins narrow a query to the one being viewed.
                'lang'           => '',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            )
        );

        $urls = array();
        foreach ( $locked as $post_id ) {
            $urls[ self::url_key( get_permalink( $post_id ) ) ] = true;
        }
        return $urls;
    }

    /** One spelling for an own-site address, relative or absolute. */
    public static function url_key( $url ) {
        return untrailingslashit( strtolower( rawurldecode( wp_make_link_relative( (string) $url ) ) ) );
    }

    /** The page a topic was planned around, or '' once that page is behind a password. */
    public static function open_hub( $hub ) {
        $hub = esc_url_raw( (string) $hub );
        return '' !== $hub && isset( self::get_locked_urls()[ self::url_key( $hub ) ] ) ? '' : $hub;
    }

    /** Rename it when the rules for the index change, so an updated site does not send the old one. */
    const CONTENT_INDEX_OPTION = 'sitestaffr_blog_content_index_v2';

    const CONTENT_INDEX_CRON = 'sitestaffr_blog_index_rebuild';

    /**
     * Post types that make up the site-content index.
     *
     * Every public type with pages a visitor can open, so the planner can de-dup against and link to
     * custom post types. Public alone is not enough: such a type can still have no pages (#875).
     */
    public static function get_indexable_post_types() {
        $types = array_values( array_intersect( SiteStaffr_Knowledge_Manager::get_listed_post_types(), get_post_types( array( 'public' => true ), 'names' ) ) );

        /** Filter the post types included in the Blog Agent content index. */
        return apply_filters( 'sitestaffr_blog_indexable_post_types', $types );
    }

    /**
     * Cached index of ALL published content ({ title, type, url }) across every public post type,
     * so topic de-dup sees CPTs.
     *
     * Cached in a WP option; invalidated on save_post/transition_post_status and rebuilt by a daily
     * cron backstop. Titles only (content-privacy).
     *
     * @return array<int,array{title:string,type:string,url:string}>
     */
    public static function get_published_content_index() {
        $cached = get_option( self::CONTENT_INDEX_OPTION, false );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        return self::rebuild_content_index();
    }

    public static function rebuild_content_index( $limit = 500 ) {
        $limit = max( 1, (int) $limit );
        $posts = get_posts(
            array(
                'post_type'      => self::get_indexable_post_types(),
                'post_status'    => 'publish',
                'has_password'   => false,
                // Every language: translation plugins narrow a query to the one being viewed.
                'lang'           => '',
                'posts_per_page' => $limit,
                'orderby'        => 'date',
                'order'          => 'DESC',
            )
        );

        $index = array();
        foreach ( $posts as $post_obj ) {
            $title = trim( wp_strip_all_tags( get_the_title( $post_obj ) ) );
            if ( '' === $title ) {
                continue;
            }
            $index[] = array(
                'title' => $title,
                'type'  => $post_obj->post_type,
                'url'   => wp_make_link_relative( get_permalink( $post_obj ) ),
            );
        }

        update_option( self::CONTENT_INDEX_OPTION, $index, false );
        delete_option( 'sitestaffr_blog_content_index' );
        return $index;
    }

    /** Invalidate the cached content index; hooked to save_post / transition_post_status. */
    public static function clear_content_index_cache() {
        delete_option( self::CONTENT_INDEX_OPTION );
    }

    const LINK_CANDIDATE_POST_LIMIT = 50;

    /**
     * Recent pages / CPT entries in the candidate list, queried separately from posts so a
     * daily-publishing site cannot push its marketing pages out of the window.
     *
     * Posts + pages must stay within the middleware's 100-item existing_content cap.
     */
    const LINK_CANDIDATE_PAGE_LIMIT = 50;

    /**
     * Build the internal-link candidate list (published content + signals).
     *
     * Posts and pages/CPTs are queried separately: a single shared window let evergreen marketing
     * pages age out on a site that publishes daily.
     */
    public static function get_existing_content_candidates() {
        $existing_content = array();
        $indexable        = self::get_indexable_post_types();
        $page_types       = array_values( array_diff( $indexable, array( 'post' ) ) );

        $query_recent = function ( $types, $limit ) {
            if ( empty( $types ) ) {
                return array();
            }
            return get_posts(
                array(
                    'post_type'      => array_values( (array) $types ),
                    'post_status'    => 'publish',
                    'has_password'   => false,
                    'posts_per_page' => $limit,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                )
            );
        };

        $posts_pages = array();
        if ( in_array( 'post', $indexable, true ) ) {
            $posts_pages = $query_recent( array( 'post' ), self::LINK_CANDIDATE_POST_LIMIT );
        }
        foreach ( $query_recent( $page_types, self::LINK_CANDIDATE_PAGE_LIMIT ) as $page_obj ) {
            $posts_pages[] = $page_obj;
        }

        if ( empty( $posts_pages ) ) {
            return $existing_content;
        }

        $page_ids = wp_list_pluck( $posts_pages, 'ID' );

        update_postmeta_cache( $page_ids );

        // Which pages are parents of published children (any type).
        global $wpdb;
        $placeholders   = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $raw_parents    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_parent != 0 AND post_parent IN ({$placeholders})", $page_ids ) );
        $parent_ids_map = array_flip( array_map( 'intval', $raw_parents ) );

        // Template-rendered pages have empty post_content; pull their text from the knowledge rows
        // the sync pipeline already wrote.
        $synced_excerpts = self::get_synced_excerpts_for_empty_posts( $posts_pages );

        foreach ( $posts_pages as $post_obj ) {
            $pid = (int) $post_obj->ID;

            $yoast_noindex = (int) get_post_meta( $pid, '_yoast_wpseo_meta-robots-noindex', true );
            $rm_robots     = get_post_meta( $pid, 'rank_math_robots', true );
            $is_noindex    = 1 === $yoast_noindex || ( is_array( $rm_robots ) && in_array( 'noindex', $rm_robots, true ) );

            $stripped_content = wp_strip_all_tags( $post_obj->post_content );
            $word_count       = (int) str_word_count( $stripped_content );

            $excerpt = $post_obj->post_excerpt
                ? wp_strip_all_tags( $post_obj->post_excerpt )
                : $stripped_content;

            // A template-rendered page reports 0 words and the middleware drops it as a stub. Send
            // word_count null instead: the middleware only filters on `typeof word_count ===
            // 'number'`. A genuinely empty page (no template, never synced) keeps reporting 0.
            if ( '' === trim( $stripped_content ) ) {
                $recovered = isset( $synced_excerpts[ $pid ] ) ? $synced_excerpts[ $pid ] : '';
                if ( '' === $recovered ) {
                    $recovered = self::get_meta_description( $pid );
                }
                if ( '' !== $recovered || self::has_rendering_template( $post_obj ) ) {
                    $word_count = null;
                    if ( '' === trim( (string) $excerpt ) ) {
                        $excerpt = $recovered;
                    }
                }
            }

            $excerpt = wp_trim_words( $excerpt, 30, '' );

            $existing_content[] = array(
                'title'        => get_the_title( $post_obj ),
                'url'          => wp_make_link_relative( get_permalink( $post_obj ) ),
                'type'         => $post_obj->post_type,
                'noindex'      => $is_noindex,
                'has_children' => isset( $parent_ids_map[ $pid ] ),
                'word_count'   => $word_count,
                'excerpt'      => $excerpt,
            );
        }

        return $existing_content;
    }

    /**
     * First synced knowledge chunk for every candidate whose post_content is empty.
     *
     * Reads back the template-rendered text the sync pipeline already extracted into `chunk_text`.
     *
     * @return array<int,string> post_id => excerpt text.
     */
    private static function get_synced_excerpts_for_empty_posts( $posts ) {
        $empty_ids = array();
        foreach ( $posts as $post_obj ) {
            if ( '' === trim( wp_strip_all_tags( $post_obj->post_content ) ) ) {
                $empty_ids[] = (int) $post_obj->ID;
            }
        }

        $empty_ids = array_values( array_unique( array_filter( $empty_ids ) ) );
        if ( empty( $empty_ids ) || ! class_exists( 'SiteStaffr_Database' ) ) {
            return array();
        }

        global $wpdb;
        $table        = SiteStaffr_Database::get_knowledge_table();
        $placeholders = implode( ',', array_fill( 0, count( $empty_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_id, chunk_text FROM %i WHERE post_id IN ({$placeholders}) AND chunk_text IS NOT NULL ORDER BY post_id ASC, chunk_index ASC",
                array_merge( array( $table ), $empty_ids )
            )
        );

        $excerpts = array();
        foreach ( (array) $rows as $row ) {
            $pid = (int) $row->post_id;
            if ( isset( $excerpts[ $pid ] ) ) {
                continue; // First chunk only — ordered by chunk_index.
            }
            $text = trim( wp_strip_all_tags( (string) $row->chunk_text ) );
            if ( '' !== $text ) {
                $excerpts[ $pid ] = $text;
            }
        }

        return $excerpts;
    }

    /** Last-resort excerpt for a template-rendered page not yet synced to the knowledge base. */
    private static function get_meta_description( $post_id ) {
        foreach ( array( '_yoast_wpseo_metadesc', 'rank_math_description' ) as $meta_key ) {
            $value = get_post_meta( $post_id, $meta_key, true );
            if ( is_string( $value ) && '' !== trim( $value ) ) {
                return trim( wp_strip_all_tags( $value ) );
            }
        }
        return '';
    }

    /**
     * Whether a PHP template, not post_content, renders the page. Mirrors the knowledge sync's
     * check: an assigned page template or an automatic `page-{slug}.php`.
     */
    private static function has_rendering_template( $post_obj ) {
        $template_slug = get_page_template_slug( $post_obj->ID );
        if ( ! empty( $template_slug ) && 'default' !== $template_slug ) {
            return true;
        }

        if ( 'page' === $post_obj->post_type && ! empty( $post_obj->post_name ) ) {
            if ( file_exists( get_stylesheet_directory() . '/page-' . $post_obj->post_name . '.php' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * All published titles across the site, for topic de-dup.
     *
     * Derived from the content index so it spans EVERY public post type:
     * get_existing_content_candidates() is windowed, so older content falls outside it and the
     * planner could re-suggest a covered topic. Titles only (content-privacy).
     */
    public static function get_all_published_titles( $limit = 200 ) {
        $limit = max( 1, (int) $limit );
        $clean = array();
        foreach ( self::get_published_content_index() as $entry ) {
            $title = isset( $entry['title'] ) ? trim( (string) $entry['title'] ) : '';
            if ( '' !== $title ) {
                $clean[] = $title;
            }
        }

        $clean = array_values( array_unique( $clean ) );
        return array_slice( $clean, 0, $limit );
    }

    /**
     * The local topic queue (all statuses, newest last), kept in the site's own database so
     * SiteStaffr infrastructure holds no per-site content.
     */
    public static function get_topic_queue() {
        $queue = get_option( self::TOPIC_QUEUE_OPTION, false );
        if ( false === $queue ) {
            // Not moved yet (an old site that has not loaded the migration): move it now, no loss.
            self::migrate_topic_queue();
            $queue = get_option( self::TOPIC_QUEUE_OPTION, array() );
        }
        return is_array( $queue ) ? array_values( $queue ) : array();
    }

    /**
     * Own option for the queue. It used to live inside the Blog Agent settings, so any background
     * job that saved the queue (a topic refill) rewrote every setting with its own older copy and
     * undid a change the owner made meanwhile (#402). Not autoloaded: only the Blog Agent reads it.
     */
    const TOPIC_QUEUE_OPTION = 'sitestaffr_blog_topic_queue';

    /**
     * One-time move of the queue out of the shared settings option. Copies first, then drops the
     * old key, so a stop between the two steps loses nothing. Safe to run repeatedly.
     */
    public static function migrate_topic_queue() {
        $settings = get_option( 'sitestaffr_settings', array() );
        $legacy   = ( is_array( $settings ) && isset( $settings['blog_agent']['topic_queue'] ) && is_array( $settings['blog_agent']['topic_queue'] ) )
            ? array_values( $settings['blog_agent']['topic_queue'] )
            : null;

        // add_option never overwrites, so a queue already saved in the new place wins.
        add_option( self::TOPIC_QUEUE_OPTION, null === $legacy ? array() : $legacy, '', false );

        if ( null !== $legacy || ( is_array( $settings ) && isset( $settings['blog_agent'] ) && array_key_exists( 'topic_queue', (array) $settings['blog_agent'] ) ) ) {
            $blog_settings = self::get_settings();
            unset( $blog_settings['topic_queue'] );
            self::save_settings( $blog_settings );
        }
    }

    /**
     * Persist the topic queue. Actionable and reserve rows are never trimmed; consumed history
     * (used/skipped/superseded) is capped at the newest 40 to bound previous-topic dedup context.
     */
    private static function save_topic_queue( $queue ) {
        $queue   = array_values( $queue );
        $live    = array();
        $history = array();
        foreach ( $queue as $topic ) {
            $status = isset( $topic['status'] ) ? $topic['status'] : '';
            if ( in_array( $status, array( 'queued', 'approved', 'reserve' ), true ) ) {
                $live[] = $topic;
            } else {
                $history[] = $topic;
            }
        }
        if ( count( $history ) > 40 ) {
            $history = array_slice( $history, -40 );
        }
        self::migrate_topic_queue_if_needed();
        update_option( self::TOPIC_QUEUE_OPTION, array_merge( $history, $live ), false );
    }

    private static function migrate_topic_queue_if_needed() {
        if ( false === get_option( self::TOPIC_QUEUE_OPTION, false ) ) {
            self::migrate_topic_queue();
        }
    }

    /**
     * Visible slate size, the same for every plan (display only; the post budget gates generation).
     * Reservoir rows sit behind it as status 'reserve' and are promoted on Skip/Generate.
     */
    const VISIBLE_SLATE = 8;

    public static function count_topic_pool() {
        $counts = array(
            'actionable' => 0,
            'reserve'    => 0,
        );
        foreach ( self::get_topic_queue() as $topic ) {
            $status = isset( $topic['status'] ) ? $topic['status'] : '';
            if ( in_array( $status, array( 'queued', 'approved' ), true ) ) {
                $counts['actionable']++;
            } elseif ( 'reserve' === $status ) {
                $counts['reserve']++;
            }
        }
        return $counts;
    }

    /**
     * Promote reserve topics into the visible slate.
     *
     * Each candidate is deduped against the site's CURRENT published titles (content published
     * after the batch was planned must not be re-covered); colliding rows are marked superseded and
     * the next reserve is tried.
     */
    public static function promote_from_reserve( $count = 1 ) {
        $count = max( 1, (int) $count );
        $queue = self::get_topic_queue();

        $published = array();
        foreach ( self::get_all_published_titles( 300 ) as $title ) {
            $published[ strtolower( trim( (string) $title ) ) ] = true;
        }

        // Promoted topics MOVE to the end of the queue so replacements render at the bottom of
        // Upcoming Topics and never jump ahead of topics the owner has seen.
        $promoted_rows = array();
        $promoted      = 0;
        $changed       = false;
        foreach ( $queue as $i => $topic ) {
            if ( $promoted >= $count ) {
                break;
            }
            if ( ! isset( $topic['status'] ) || 'reserve' !== $topic['status'] ) {
                continue;
            }
            $title_key = strtolower( trim( isset( $topic['topic'] ) ? (string) $topic['topic'] : '' ) );
            if ( '' === $title_key || isset( $published[ $title_key ] ) ) {
                $queue[ $i ]['status'] = 'superseded';
                $changed               = true;
                continue;
            }
            $topic['status'] = 'queued';
            $promoted_rows[] = $topic;
            unset( $queue[ $i ] );
            $promoted++;
            $changed = true;
        }

        if ( $changed ) {
            self::save_topic_queue( array_merge( array_values( $queue ), $promoted_rows ) );
        }
        return $promoted;
    }

    public static function update_topic_status( $topic_id, $status ) {
        $queue = self::get_topic_queue();
        $found = false;
        foreach ( $queue as &$topic ) {
            if ( isset( $topic['id'] ) && $topic['id'] === $topic_id ) {
                $topic['status'] = $status;
                if ( 'used' === $status ) {
                    $topic['used_at'] = current_time( 'mysql' );
                }
                $found = true;
                break;
            }
        }
        unset( $topic );
        if ( $found ) {
            self::save_topic_queue( $queue );
        }
        return $found;
    }

    /** Edit one topic's title and/or keyword. Local only (no topic credit); status is preserved. */
    public static function update_topic( $topic_id, $topic, $keyword ) {
        $queue = self::get_topic_queue();
        $found = false;
        foreach ( $queue as &$entry ) {
            if ( isset( $entry['id'] ) && $entry['id'] === $topic_id ) {
                $entry['topic']   = $topic;
                $entry['keyword'] = $keyword;
                $found            = true;
                break;
            }
        }
        unset( $entry );
        if ( $found ) {
            self::save_topic_queue( $queue );
        }
        return $found;
    }

    /**
     * Move one live topic to the front of the queue so it is written next.
     *
     * A reserve topic enters the visible slate; if that overfills it, the LAST visible topic goes
     * back to the FRONT of the reserve so it is promoted first again. Pure: returns the new queue,
     * or null when the id is not a live row.
     *
     * @return array|null
     */
    public static function reorder_write_next( $queue, $topic_id, $slate ) {
        $history    = array();
        $actionable = array();
        $reserve    = array();
        $picked     = null;
        foreach ( array_values( (array) $queue ) as $row ) {
            $status = isset( $row['status'] ) ? $row['status'] : '';
            $is_it  = isset( $row['id'] ) && $row['id'] === $topic_id;
            if ( in_array( $status, array( 'queued', 'approved' ), true ) ) {
                if ( $is_it ) {
                    $picked = $row;
                } else {
                    $actionable[] = $row;
                }
            } elseif ( 'reserve' === $status ) {
                if ( $is_it ) {
                    $picked = $row;
                } else {
                    $reserve[] = $row;
                }
            } else {
                $history[] = $row;
            }
        }
        if ( null === $picked ) {
            return null;
        }
        $picked['status'] = 'approved';
        array_unshift( $actionable, $picked );
        while ( count( $actionable ) > max( 1, (int) $slate ) ) {
            $bumped           = array_pop( $actionable );
            $bumped['status'] = 'reserve';
            array_unshift( $reserve, $bumped );
        }
        return array_merge( $history, $actionable, $reserve );
    }

    /** Persist reorder_write_next for one topic; false when it was not a live row. */
    public static function write_topic_next( $topic_id ) {
        $queue = self::get_topic_queue();

        // A reserve topic may have been published another way since promote_from_reserve() last
        // checked; supersede it rather than put a duplicate into the slate.
        $published = array();
        foreach ( self::get_all_published_titles( 300 ) as $title ) {
            $published[ strtolower( trim( (string) $title ) ) ] = true;
        }
        foreach ( $queue as $i => $row ) {
            if ( ! isset( $row['id'] ) || $row['id'] !== $topic_id ) {
                continue;
            }
            // Only a live row: a stale click must not flip a history row, which would drop it from
            // previous-topics dedup.
            $status = isset( $row['status'] ) ? $row['status'] : '';
            if ( ! in_array( $status, array( 'queued', 'approved', 'reserve' ), true ) ) {
                break;
            }
            $title_key = strtolower( trim( isset( $row['topic'] ) ? (string) $row['topic'] : '' ) );
            if ( '' !== $title_key && isset( $published[ $title_key ] ) ) {
                $queue[ $i ]['status'] = 'superseded';
                self::save_topic_queue( $queue );
                self::replace_consumed_topic();
                return false;
            }
            break;
        }

        $queue = self::reorder_write_next( $queue, $topic_id, self::VISIBLE_SLATE );
        if ( null === $queue ) {
            return false;
        }
        self::save_topic_queue( $queue );
        return true;
    }

    /**
     * Pop the oldest actionable topic, marking it used.
     *
     * Legacy 'queued' entries (removed manual-approval mode) count as actionable.
     *
     * @return array|null Topic entry or null when none actionable.
     */
    public static function pop_next_approved_topic() {
        $queue = self::get_topic_queue();
        foreach ( $queue as &$topic ) {
            if ( isset( $topic['status'] ) && in_array( $topic['status'], array( 'approved', 'queued' ), true ) ) {
                $topic['status']  = 'used';
                $topic['used_at'] = current_time( 'mysql' );
                $popped           = $topic;
                unset( $topic );
                self::save_topic_queue( $queue );
                return $popped;
            }
        }
        unset( $topic );
        return null;
    }

    /**
     * Keep the upcoming-topics queue topped up to the plan's slate size.
     *
     * Self-heals when the queue falls short (failed replacement, race), which a one-time seed could
     * not. The topic budget is the hard cap; the middleware clamps each fetch to what remains.
     *
     * @return bool Whether the visible slate is full.
     */
    public static function replenish_topics() {
        self::maybe_reset_budgets();

        $pool     = self::count_topic_pool();
        $shortfall = self::VISIBLE_SLATE - $pool['actionable'];
        if ( $shortfall > 0 && $pool['reserve'] > 0 ) {
            self::promote_from_reserve( $shortfall );
            $pool = self::count_topic_pool();
        }

        // Replan in the background (~30-60s); page loads and skips must never wait on it.
        if ( $pool['actionable'] + $pool['reserve'] < self::VISIBLE_SLATE ) {
            self::schedule_reservoir_refill();
        }

        return $pool['actionable'] >= self::VISIBLE_SLATE;
    }

    /**
     * Replace a consumed (skipped or used) topic from the reserve with no API call; tops up the
     * whole visible slate and schedules a background replan when the reservoir runs low.
     */
    public static function replace_consumed_topic() {
        $pool      = self::count_topic_pool();
        $promoted  = 0;
        $shortfall = self::VISIBLE_SLATE - $pool['actionable'];
        if ( $shortfall > 0 ) {
            $promoted = self::promote_from_reserve( $shortfall );
        }
        $pool = self::count_topic_pool();
        if ( $pool['actionable'] + $pool['reserve'] < self::VISIBLE_SLATE ) {
            self::schedule_reservoir_refill();
        }
        return $promoted;
    }

    public static function schedule_reservoir_refill() {
        if ( ! wp_next_scheduled( 'sitestaffr_blog_reservoir_refill' ) ) {
            wp_schedule_single_event( time() + 10, 'sitestaffr_blog_reservoir_refill' );
        }
    }

    /**
     * Fetch a planned reservoir batch (up to 40 topics) and store it: the visible slate fills
     * first, the rest lands as reserve. Old un-promoted reserve rows are superseded.
     *
     * The middleware rate-limits batch replans (~20h apart, waived when the reservoir is empty).
     */
    public static function fetch_reservoir_batch() {
        $blog_settings = self::get_settings();
        $queue         = self::get_topic_queue();
        $pool          = self::count_topic_pool();

        $args                    = self::build_topic_request_args( $blog_settings, $queue );
        $args['count']           = 40;
        $args['batch']           = true;
        // reservoir_low waives the server's 20h replan limit (30min floor still applies) whenever
        // the pool can't fill the visible slate; a draining queue must never sit starved.
        $args['reservoir_low']   = ( $pool['actionable'] + $pool['reserve'] < self::VISIBLE_SLATE );
        $args['reservoir_empty'] = ( 0 === $pool['actionable'] + $pool['reserve'] );

        $ai_client = new SiteStaffr_AI_Client();
        $topics    = $ai_client->suggest_blog_topics( $args );
        if ( is_wp_error( $topics ) || empty( $topics ) ) {
            return 0;
        }

        // The AI call takes 30-60s. Re-read the queue rather than reuse the pre-call copy: a Write
        // next / Skip / Edit made meanwhile would be reverted by the stale write-back. The settings
        // option is autoloaded, so flush its caches or the re-read returns the pre-call copy.
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'sitestaffr_settings', 'options' );
        $queue = self::get_topic_queue();
        $pool  = self::count_topic_pool();

        foreach ( $queue as &$stale ) {
            if ( isset( $stale['status'] ) && 'reserve' === $stale['status'] ) {
                $stale['status'] = 'superseded';
            }
        }
        unset( $stale );

        $slate_room = max( 0, self::VISIBLE_SLATE - $pool['actionable'] );

        $added = 0;
        foreach ( $topics as $suggestion ) {
            if ( empty( $suggestion['topic'] ) || empty( $suggestion['keyword'] ) ) {
                continue;
            }
            $queue[] = array_merge(
                array(
                    'id'         => wp_generate_uuid4(),
                    'topic'      => sanitize_text_field( $suggestion['topic'] ),
                    'keyword'    => sanitize_text_field( $suggestion['keyword'] ),
                    'rationale'  => isset( $suggestion['rationale'] ) ? sanitize_text_field( $suggestion['rationale'] ) : '',
                    'pillar'     => isset( $suggestion['pillar'] ) ? sanitize_text_field( $suggestion['pillar'] ) : '',
                    'shape'      => isset( $suggestion['shape'] ) ? sanitize_text_field( $suggestion['shape'] ) : '',
                    'status'     => $added < $slate_room ? 'approved' : 'reserve',
                    'created_at' => current_time( 'mysql' ),
                    'used_at'    => null,
                ),
                self::topic_row_extras( $suggestion )
            );
            $added++;
        }
        if ( $added > 0 ) {
            self::save_topic_queue( $queue );
        }

        return $added;
    }

    /**
     * The business description CONTENT features use: the rich Business Profile when present, else
     * the lean identity (reserved for the live receptionist prompt).
     */
    private static function get_content_business_description() {
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        // Storage is split: business_context = SUMMARY, business_profile = BODY only. Recombine,
        // stripping any legacy SUMMARY from the body.
        $summary = isset( $settings['business_context'] ) ? trim( (string) $settings['business_context'] ) : '';
        $body    = isset( $settings['business_profile'] ) ? trim( (string) $settings['business_profile'] ) : '';
        if ( '' !== $body && class_exists( 'SiteStaffr_Admin' ) ) {
            $body = SiteStaffr_Admin::strip_summary_section( $body );
        }
        if ( '' !== $summary && '' !== $body ) {
            return "SUMMARY\n\n" . $summary . "\n\n" . $body;
        }
        return '' !== $body ? $body : $summary;
    }

    /**
     * Audience and hub for a stored topic row: who the topic is for (Upcoming Topics filters by it)
     * and which existing page it links back to.
     *
     * @return array { audience: string, hub: string, search_query: string }
     */
    public static function topic_row_extras( $suggestion ) {
        $audience = isset( $suggestion['audience'] ) ? sanitize_text_field( $suggestion['audience'] ) : '';
        $hub      = isset( $suggestion['hub'] ) ? esc_url_raw( (string) $suggestion['hub'] ) : '';
        // The real Google search a topic was built on, shown as "From Google searches".
        $search_query = isset( $suggestion['search_query'] ) ? sanitize_text_field( $suggestion['search_query'] ) : '';
        return array(
            'audience'     => function_exists( 'mb_substr' ) ? mb_substr( $audience, 0, 60, 'UTF-8' ) : substr( $audience, 0, 60 ),
            'hub'          => $hub,
            'search_query' => function_exists( 'mb_substr' ) ? mb_substr( $search_query, 0, 200, 'UTF-8' ) : substr( $search_query, 0, 200 ),
        );
    }

    /**
     * Audience names already on live topics, sent back so the planner reuses them and the filter's
     * options don't drift between batches.
     */
    public static function collect_audience_names( $queue ) {
        $names = array();
        foreach ( (array) $queue as $row ) {
            $status = isset( $row['status'] ) ? $row['status'] : '';
            $name   = isset( $row['audience'] ) ? trim( (string) $row['audience'] ) : '';
            if ( '' === $name || ! in_array( $status, array( 'queued', 'approved', 'reserve' ), true ) ) {
                continue;
            }
            $key = strtolower( $name );
            if ( ! isset( $names[ $key ] ) ) {
                $names[ $key ] = $name;
            }
        }
        return array_slice( array_values( $names ), 0, 50 );
    }

    /**
     * Existing-content items for the topic planner. It treats pages (any non-post type) as hubs to
     * link posts back to, so it needs the type and an excerpt (a bare title like "Pest Control" is
     * ambiguous).
     */
    public static function topic_existing_payload( $candidates ) {
        $existing = array();
        foreach ( (array) $candidates as $item ) {
            $existing[] = array(
                'title'   => $item['title'],
                'url'     => $item['url'],
                'type'    => isset( $item['type'] ) ? $item['type'] : 'post',
                'excerpt' => isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '',
            );
        }
        return $existing;
    }

    /** Shared request context for the middleware's stateless topic suggester. */
    private static function build_topic_request_args( $blog_settings, $queue ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        $existing = self::topic_existing_payload( self::get_existing_content_candidates() );

        $previous = array();
        foreach ( $queue as $topic ) {
            // SUPERSEDED rows are excluded: the owner never saw them, and deduping against them
            // starves every batch. Everything the owner saw and the live reserve still dedup.
            if ( isset( $topic['status'] ) && 'superseded' === $topic['status'] ) {
                continue;
            }
            $previous[] = array(
                'topic'   => isset( $topic['topic'] ) ? $topic['topic'] : '',
                'keyword' => isset( $topic['keyword'] ) ? $topic['keyword'] : '',
            );
        }
        // The middleware rejects previous_topics above 50 entries; send the newest 50.
        if ( count( $previous ) > 50 ) {
            $previous = array_slice( $previous, -50 );
        }

        return array(
            'business_context' => array(
                'name'        => isset( $settings['business_name'] ) ? $settings['business_name'] : '',
                'description' => self::get_content_business_description(),
            ),
            'existing_content' => $existing,
            'existing_titles'  => self::get_all_published_titles( 200 ),
            'previous_topics'  => $previous,
            // The site's own Google searches via Site Kit; empty without it.
            'search_demand'    => SiteStaffr_Google_Searches::rows_for_request(),
            'preferences'      => array(
                'tone'           => isset( $blog_settings['tone'] ) ? $blog_settings['tone'] : 'professional',
                'language'       => isset( $blog_settings['language'] ) ? $blog_settings['language'] : 'en',
                'audience_names' => self::collect_audience_names( $queue ),
            ),
        );
    }

    /**
     * One on-demand topic suggestion for the New Post form (free).
     *
     * Consumes a reserve topic when one is available, else asks the middleware for one (re-rolls,
     * empty reservoir). Never touches the visible slate. `$extra_previous` is the topics already
     * shown in the form, so a re-roll doesn't repeat them.
     *
     * @return array|WP_Error { topic, keyword, rationale } or error.
     */
    public static function suggest_single_topic( $extra_previous = array() ) {
        self::maybe_reset_budgets();
        $blog_settings = self::get_settings();

        // Skip reserve topics the caller has already seen.
        $seen = array();
        foreach ( (array) $extra_previous as $prev ) {
            if ( ! empty( $prev['topic'] ) ) {
                $seen[ strtolower( trim( (string) $prev['topic'] ) ) ] = true;
            }
        }
        $queue = self::get_topic_queue();
        foreach ( $queue as &$topic ) {
            if ( isset( $topic['status'] ) && 'reserve' === $topic['status']
                && ! isset( $seen[ strtolower( trim( (string) $topic['topic'] ) ) ] ) ) {
                $topic['status']  = 'used';
                $topic['used_at'] = current_time( 'mysql' );
                $drawn            = $topic;
                unset( $topic );
                self::save_topic_queue( $queue );
                return array(
                    'topic'     => sanitize_text_field( $drawn['topic'] ),
                    'keyword'   => isset( $drawn['keyword'] ) ? sanitize_text_field( $drawn['keyword'] ) : '',
                    'rationale' => isset( $drawn['rationale'] ) ? sanitize_text_field( $drawn['rationale'] ) : '',
                );
            }
        }
        unset( $topic );

        $args          = self::build_topic_request_args( $blog_settings, self::get_topic_queue() );
        $args['count'] = 1;
        if ( ! empty( $extra_previous ) ) {
            $args['previous_topics'] = array_merge( $args['previous_topics'], $extra_previous );
        }

        $ai_client = new SiteStaffr_AI_Client();
        $topics    = $ai_client->suggest_blog_topics( $args );
        if ( is_wp_error( $topics ) ) {
            return $topics;
        }
        if ( empty( $topics[0]['topic'] ) ) {
            return new WP_Error( 'topic_suggest_empty', __( 'The AI did not return a topic. Please try again.', 'sitestaffr' ) );
        }

        // topic_budget_used is written by sync_topic_budget_from_middleware(); no local increment.
        return array(
            'topic'     => sanitize_text_field( $topics[0]['topic'] ),
            'keyword'   => isset( $topics[0]['keyword'] ) ? sanitize_text_field( $topics[0]['keyword'] ) : '',
            'rationale' => isset( $topics[0]['rationale'] ) ? sanitize_text_field( $topics[0]['rationale'] ) : '',
        );
    }

    /**
     * Sync the post counter and billing-cycle reset date from a middleware budget snapshot
     * ({ limit, used, resets_at }).
     *
     * The middleware is the source of truth and this is the ONLY writer of `post_budget_used`;
     * there is no local metering, so no double-count. `resets_at` replaces the cold-start "first of
     * next month" fallback with the real renewal. Display only; the cap is enforced server-side.
     */
    public static function sync_budget_from_middleware( $budget ) {
        if ( ! is_array( $budget ) ) {
            return;
        }

        $blog_settings = self::get_settings();
        $dirty         = false;

        if ( isset( $budget['used'] ) && is_numeric( $budget['used'] ) ) {
            $used = max( 0, (int) $budget['used'] );
            if ( $used !== (int) $blog_settings['post_budget_used'] ) {
                $blog_settings['post_budget_used'] = $used;
                $dirty                             = true;
            }
        }

        // Effective limit (plan + manual grant), so get_settings() surfaces the granted total.
        if ( isset( $budget['limit'] ) && is_numeric( $budget['limit'] ) ) {
            $synced_limit = max( 0, (int) $budget['limit'] );
            if ( $synced_limit !== (int) $blog_settings['post_budget_synced'] ) {
                $blog_settings['post_budget_synced'] = $synced_limit;
                $dirty                               = true;
            }
        }

        if ( isset( $budget['resets_at'] ) && is_string( $budget['resets_at'] ) ) {
            $resets_ts = strtotime( $budget['resets_at'] );
            if ( false !== $resets_ts && $resets_ts > time() ) {
                $resets_iso = gmdate( 'Y-m-d\TH:i:s\Z', $resets_ts );
                if ( $resets_iso !== $blog_settings['budget_reset_date'] ) {
                    $blog_settings['budget_reset_date'] = $resets_iso;
                    $dirty                              = true;
                }
            }
        }

        if ( $dirty ) {
            self::save_settings( $blog_settings );
        }
    }

    /**
     * Sync the topic counter + effective limit from a middleware budget snapshot (the ONLY writer
     * of topic_budget_used).
     *
     * `topics_budget` on each /topics/suggest response: null means the site is exempt (unlimited);
     * an array is { limit, used, resets_at }.
     */
    public static function sync_topic_budget_from_middleware( $topics ) {
        $blog_settings = self::get_settings();
        $dirty         = false;

        if ( null === $topics ) {
            if ( empty( $blog_settings['topic_unlimited'] ) ) {
                $blog_settings['topic_unlimited'] = true;
                $dirty                            = true;
            }
        } elseif ( is_array( $topics ) ) {
            if ( ! empty( $blog_settings['topic_unlimited'] ) ) {
                $blog_settings['topic_unlimited'] = false;
                $dirty                            = true;
            }
            if ( isset( $topics['used'] ) && is_numeric( $topics['used'] ) ) {
                $used = max( 0, (int) $topics['used'] );
                if ( $used !== (int) $blog_settings['topic_budget_used'] ) {
                    $blog_settings['topic_budget_used'] = $used;
                    $dirty                              = true;
                }
            }
            if ( isset( $topics['limit'] ) && is_numeric( $topics['limit'] ) ) {
                $limit = max( 0, (int) $topics['limit'] );
                if ( $limit !== (int) $blog_settings['topic_budget_synced'] ) {
                    $blog_settings['topic_budget_synced'] = $limit;
                    $dirty                                = true;
                }
            }
            if ( isset( $topics['resets_at'] ) && is_string( $topics['resets_at'] ) ) {
                $resets_ts = strtotime( $topics['resets_at'] );
                if ( false !== $resets_ts && $resets_ts > time() ) {
                    $resets_iso = gmdate( 'Y-m-d\TH:i:s\Z', $resets_ts );
                    if ( $resets_iso !== $blog_settings['budget_reset_date'] ) {
                        $blog_settings['budget_reset_date'] = $resets_iso;
                        $dirty                              = true;
                    }
                }
            }
        } else {
            return;
        }

        if ( $dirty ) {
            self::save_settings( $blog_settings );
        }
    }

    /**
     * Reset monthly budgets when the stored reset date has passed.
     *
     * The date is the billing renewal once the middleware supplies one; "first day of next month"
     * is only the cold-start fallback.
     */
    public static function maybe_reset_budgets() {
        $blog_settings = self::get_settings();
        $reset_date    = isset( $blog_settings['budget_reset_date'] ) ? $blog_settings['budget_reset_date'] : '';

        if ( '' === $reset_date || strtotime( $reset_date ) <= time() ) {
            $blog_settings['post_budget_used']  = ( '' === $reset_date ) ? (int) ( isset( $blog_settings['post_budget_used'] ) ? $blog_settings['post_budget_used'] : 0 ) : 0;
            $blog_settings['topic_budget_used'] = ( '' === $reset_date ) ? (int) ( isset( $blog_settings['topic_budget_used'] ) ? $blog_settings['topic_budget_used'] : 0 ) : 0;
            $blog_settings['budget_reset_date'] = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( 'first day of next month midnight' ) );
            self::save_settings( $blog_settings );
        }
    }

    /**
     * Next autopilot due timestamp (UTC) strictly after `$after_ts` (default now). Days/time are
     * interpreted in America/New_York per product rule.
     *
     * @return int|null UTC timestamp or null when no valid schedule.
     */
    public static function get_next_due_timestamp( $blog_settings, $after_ts = null ) {
        $days = isset( $blog_settings['schedule_days'] ) && is_array( $blog_settings['schedule_days'] ) && ! empty( $blog_settings['schedule_days'] )
            ? $blog_settings['schedule_days']
            : array( 'tuesday', 'thursday' );
        $time = isset( $blog_settings['schedule_time'] ) && preg_match( '/^\d{2}:\d{2}$/', (string) $blog_settings['schedule_time'] )
            ? $blog_settings['schedule_time']
            : '09:00';

        $after_ts = null === $after_ts ? time() : (int) $after_ts;

        try {
            $tz = new DateTimeZone( 'America/New_York' );
        } catch ( Exception $e ) {
            return null;
        }

        $valid_days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
        $days       = array_values( array_intersect( array_map( 'strtolower', $days ), $valid_days ) );
        if ( empty( $days ) ) {
            $days = array( 'tuesday', 'thursday' );
        }

        $cursor = new DateTimeImmutable( '@' . $after_ts );
        $cursor = $cursor->setTimezone( $tz );

        for ( $offset = 0; $offset <= 7; $offset++ ) {
            $candidate = $cursor->add( new DateInterval( 'P' . $offset . 'D' ) );
            $candidate = $candidate->setTime( (int) substr( $time, 0, 2 ), (int) substr( $time, 3, 2 ), 0 );
            if ( $candidate->getTimestamp() <= $after_ts ) {
                continue;
            }
            if ( in_array( strtolower( $candidate->format( 'l' ) ), $days, true ) ) {
                return $candidate->getTimestamp();
            }
        }

        return null;
    }

    public static function reschedule_autopilot() {
        wp_clear_scheduled_hook( 'sitestaffr_blog_autopilot_tick' );

        $blog_settings = self::get_settings();
        if ( empty( $blog_settings['autopilot_enabled'] ) || ! self::is_autopilot_allowed() ) {
            return;
        }

        $next = self::get_next_due_timestamp( $blog_settings );
        if ( $next ) {
            wp_schedule_single_event( $next, 'sitestaffr_blog_autopilot_tick' );
        }
    }

    /**
     * Pull-delivery poller: import posts whose middleware push could not land (host
     * bot-protection).
     *
     * Runs every 5 minutes via WP-Cron; a silent no-op when nothing is parked or the site token is
     * missing (fail-closed). ACK deletes the parked payload middleware-side.
     */
    public static function pickup_poll() {
        // Re-entrancy guard, same pattern as the autopilot tick.
        if ( get_transient( 'sitestaffr_pickup_poll_lock' ) ) {
            return;
        }
        set_transient( 'sitestaffr_pickup_poll_lock', 1, 4 * MINUTE_IN_SECONDS );

        try {
            $client  = new SiteStaffr_AI_Client();
            $pending = $client->get_pending_deliveries();
            if ( is_wp_error( $pending ) || empty( $pending ) ) {
                return;
            }

            foreach ( $pending as $job ) {
                if ( empty( $job['payload'] ) || ! is_array( $job['payload'] ) || empty( $job['job_id'] ) ) {
                    continue;
                }

                $result = self::import_delivered_post( $job['payload'] );
                if ( is_wp_error( $result ) ) {
                    SiteStaffr_Logger::legacy( 'SiteStaffr Blog: pickup import failed for ' . sanitize_text_field( $job['job_id'] ) . ' — ' . $result->get_error_message() );
                    continue;
                }

                $client->ack_delivery( sanitize_text_field( $job['job_id'] ) );
            }
        } finally {
            delete_transient( 'sitestaffr_pickup_poll_lock' );
        }
    }

    /**
     * Fail job rows stuck 'generating' past the timeout.
     *
     * A middleware deploy or crash mid-generation kills the pipeline silently, leaving the row
     * 'generating' forever. Safe with late deliveries: the import path finds the row by job_id and
     * completes it, so a surviving payload still self-heals a swept row.
     */
    public static function sweep_stuck_jobs() {
        global $wpdb;

        $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - 30 * MINUTE_IN_SECONDS );

        // Read the doomed rows BEFORE failing them: an autopilot row's topic was popped when
        // generation started, and a row that produced no post must give that topic back.
        $stuck = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sitestaffr_blog_posts WHERE status = 'generating' AND created_at < %s",
                $cutoff
            )
        );

        $swept = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}sitestaffr_blog_posts SET status = 'failed' WHERE status = 'generating' AND created_at < %s",
                $cutoff
            )
        );

        if ( $swept ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Blog: stuck-job sweep failed ' . (int) $swept . ' generation(s) older than 30 minutes.' );
        }

        if ( is_array( $stuck ) ) {
            foreach ( $stuck as $row ) {
                self::restore_topic_for_job( $row );
            }
        }

        return (int) $swept;
    }

    /**
     * Recover autopilot generations the middleware reports as interrupted.
     *
     * The 30-minute sweep is the backstop; this is the fast path (the middleware's SIGTERM handler
     * marks in-flight jobs failed + retryable within seconds of a deploy).
     *
     * Only `retryable` failures give the topic back. A genuine generation failure must NOT return
     * to the queue, or autopilot would retry it forever.
     */
    public static function recover_interrupted_jobs() {
        global $wpdb;

        $generating = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}sitestaffr_blog_posts WHERE status = 'generating' LIMIT 20"
        );

        if ( empty( $generating ) ) {
            return 0;
        }

        $client    = new SiteStaffr_AI_Client();
        $recovered = 0;

        foreach ( $generating as $row ) {
            if ( empty( $row->job_id ) ) {
                continue;
            }

            $status = $client->get_blog_status( $row->job_id );
            // A transport error is not evidence of anything; leave the row for the 30-minute sweep
            // rather than failing it on a flaky call.
            if ( is_wp_error( $status ) || ! is_array( $status ) ) {
                continue;
            }
            if ( ! isset( $status['status'] ) || 'failed' !== $status['status'] ) {
                continue;
            }

            self::update_job( (int) $row->id, 'failed', array(
                'response_payload' => wp_json_encode( $status ),
                'completed_at'     => current_time( 'mysql' ),
            ) );

            if ( ! empty( $status['retryable'] ) && self::restore_topic_for_job( $row ) ) {
                $recovered++;
            }
        }

        if ( $recovered ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Blog: returned ' . (int) $recovered . ' interrupted topic(s) to the queue for retry.' );
        }

        return $recovered;
    }

    /**
     * Put an interrupted autopilot job's topic back on the queue.
     *
     * Autopilot consumes a topic the moment generation starts, so a generation that dies would lose
     * the post. Capped at one retry: an uncapped return could loop.
     */
    private static function restore_topic_for_job( $row ) {
        if ( empty( $row->request_payload ) ) {
            return false;
        }

        $payload = json_decode( $row->request_payload, true );
        if ( ! is_array( $payload ) || empty( $payload['autopilot'] ) ) {
            // Manual generations don't consume a queue topic.
            return false;
        }

        $topic_id    = isset( $payload['topic_id'] ) ? (string) $payload['topic_id'] : '';
        $topic_title = isset( $payload['topic'] ) ? (string) $payload['topic'] : '';

        $queue    = self::get_topic_queue();
        $restored = false;

        foreach ( $queue as &$entry ) {
            // Prefer the recorded id; fall back to the title for rows created before topic_id was
            // stored.
            $matches = ( '' !== $topic_id && isset( $entry['id'] ) && $entry['id'] === $topic_id )
                || ( '' === $topic_id && '' !== $topic_title && isset( $entry['topic'] ) && $entry['topic'] === $topic_title );

            if ( ! $matches ) {
                continue;
            }
            // Only a consumed topic can be given back; otherwise something else restored it.
            if ( ! isset( $entry['status'] ) || 'used' !== $entry['status'] ) {
                break;
            }

            $retries = isset( $entry['retry_count'] ) ? (int) $entry['retry_count'] : 0;
            if ( $retries >= 1 ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Blog: topic already retried once after an interruption, leaving it consumed.' );
                break;
            }

            $entry['status']      = 'approved';
            $entry['retry_count'] = $retries + 1;
            unset( $entry['used_at'] );
            $restored = true;
            break;
        }
        unset( $entry );

        if ( $restored ) {
            self::save_topic_queue( $queue );
        }

        return $restored;
    }

    /**
     * Autopilot cron tick: generate the next scheduled post.
     *
     * The finished post arrives via the signed webhook, which publishes or drafts per this job's
     * stored autopilot flag.
     */
    public static function run_autopilot_tick() {
        // Re-entrancy guard: WP-Cron can fire concurrently under traffic.
        if ( get_transient( 'sitestaffr_autopilot_lock' ) ) {
            return;
        }
        set_transient( 'sitestaffr_autopilot_lock', 1, 10 * MINUTE_IN_SECONDS );

        try {
            $blog_settings = self::get_settings();
            if ( empty( $blog_settings['autopilot_enabled'] ) ) {
                return;
            }

            // Plan changed since autopilot was enabled (e.g. downgrade): stop quietly; the next
            // Settings save clears the stored flag.
            if ( ! self::is_autopilot_allowed() ) {
                return;
            }

            self::maybe_reset_budgets();
            $blog_settings = self::get_settings();

            $post_budget = isset( $blog_settings['post_budget'] ) ? (int) $blog_settings['post_budget'] : 8;
            $post_used   = isset( $blog_settings['post_budget_used'] ) ? (int) $blog_settings['post_budget_used'] : 0;
            if ( $post_budget > 0 && $post_used >= $post_budget ) {
                SiteStaffr_Logger::legacy( 'Blog Autopilot: monthly post budget exhausted (' . $post_used . '/' . $post_budget . '), skipping slot.' );
                return;
            }

            self::replenish_topics();

            $topic = self::pop_next_approved_topic();
            if ( ! $topic ) {
                SiteStaffr_Logger::legacy( 'Blog Autopilot: no approved topics available, skipping slot.' );
                return;
            }

            $preferences = array(
                'tone'              => isset( $blog_settings['tone'] ) ? $blog_settings['tone'] : 'professional',
                'word_count_target' => isset( $blog_settings['word_count_target'] ) ? (int) $blog_settings['word_count_target'] : 1500,
                'language'          => isset( $blog_settings['language'] ) ? $blog_settings['language'] : 'en',
                'image_generation'  => ! empty( $blog_settings['image_generation'] ),
            );

            $payload = self::build_generation_payload( $topic['topic'], $topic['keyword'], $preferences, isset( $topic['hub'] ) ? $topic['hub'] : '' );

            $ai_client = new SiteStaffr_AI_Client();
            $result    = $ai_client->generate_blog_post( $payload );

            if ( is_wp_error( $result ) || empty( $result['job_id'] ) ) {
                self::update_topic_status( $topic['id'], 'approved' );
                SiteStaffr_Logger::legacy( 'Blog Autopilot: generation request failed: ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'no job ID' ) );
                return;
            }

            // The autopilot flag lives in OUR row (the webhook reads it to decide draft vs
            // publish); topic_id lets an interrupted generation put THIS topic back rather than
            // matching on title text.
            self::create_job( sanitize_text_field( $result['job_id'] ), $topic['topic'], $topic['keyword'], array(
                'topic'       => $topic['topic'],
                'topic_id'    => isset( $topic['id'] ) ? $topic['id'] : '',
                'keyword'     => $topic['keyword'],
                'preferences' => $preferences,
                'autopilot'   => true,
            ) );

            // The topic left the queue, so refill one-for-one (same as a skip).
            self::replace_consumed_topic();
        } finally {
            delete_transient( 'sitestaffr_autopilot_lock' );
            self::reschedule_autopilot();
        }
    }

    /**
     * Spacing styles for generated FAQ sections: most themes render the .sitestaffr-blog-faq
     * dl/dt/dd with no margins. Inline on a dummy handle, only on singular views containing it.
     */
    public static function enqueue_faq_styles() {
        if ( ! is_singular( 'post' ) ) {
            return;
        }

        $post = get_post();
        if ( ! $post || false === strpos( (string) $post->post_content, 'sitestaffr-blog-faq' ) ) {
            return;
        }

        wp_register_style( 'sitestaffr-blog-faq', false, array(), SITESTAFFR_VERSION );
        wp_enqueue_style( 'sitestaffr-blog-faq' );
        wp_add_inline_style( 'sitestaffr-blog-faq', self::faq_styles() );
    }

    /** Shared FAQ spacing rules (front end and admin preview); $scope prefixes the selectors. */
    public static function faq_styles( $scope = '' ) {
        $s = $scope ? rtrim( $scope ) . ' ' : '';
        return "
{$s}dl.sitestaffr-blog-faq { margin: 1.5em 0; }
{$s}dl.sitestaffr-blog-faq dt { font-weight: 600; font-size: 1.05em; line-height: 1.4; margin: 1.6em 0 0.5em; }
{$s}dl.sitestaffr-blog-faq dt:first-child { margin-top: 0; }
{$s}dl.sitestaffr-blog-faq dd { margin: 0 0 1.4em; padding: 0 0 1.4em; border-bottom: 1px solid rgba(0, 0, 0, 0.08); }
{$s}dl.sitestaffr-blog-faq dd:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }
{$s}dl.sitestaffr-blog-faq dd p { margin: 0 0 0.75em; }
{$s}dl.sitestaffr-blog-faq dd p:last-child { margin-bottom: 0; }
";
    }

    /**
     * Monthly post budget per plan. DISPLAY values only: the middleware enforces the same limits
     * (Firestore is entitlement truth; WordPress is a display cache).
     */
    public static function get_plan_post_budget() {
        $limits = array(
            'trial'    => 1,
            'starter'  => 2,
            'business' => 4,
            'pro'      => 8,
        );

        $plan = self::get_plan_name();
        return isset( $limits[ $plan ] ) ? $limits[ $plan ] : $limits['starter'];
    }

    public static function get_plan_name() {
        if ( ! class_exists( 'SiteStaffr_Billing_State' ) ) {
            return 'starter';
        }
        $cache = SiteStaffr_Billing_State::get_cache();
        $plan  = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : 'starter';
        return in_array( $plan, array( 'trial', 'starter', 'business', 'pro' ), true ) ? $plan : 'starter';
    }

    /**
     * Whether the cached plan includes Autopilot (Business and Pro). Other plans never see it
     * locked, grayed out, or with upgrade copy (WP.org guideline 5): it is simply not rendered.
     */
    public static function is_autopilot_allowed() {
        return in_array( self::get_plan_name(), array( 'business', 'pro' ), true );
    }

    /** Longest edge (px) the logo is downscaled to before base64 encoding. */
    const LOGO_MAX_EDGE = 512;

    /** Brand-color swatch cap: past roughly five the image model stops honoring the palette. The middleware caps at five too. */
    const MAX_BRAND_COLORS = SiteStaffr_Brand::MAX_COLORS;

    /**
     * Featured-image style presets.
     *
     * ONE AXIS: every preset varies the rendering MEDIUM, never the SUBJECT (whether people
     * appear); that is content direction, carried by the Image direction box.
     *
     * Only the KEY is stored and sent. The style text lives in the middleware
     * (services/blog-image-generator.js) and is injected into the image prompt verbatim, which
     * makes a preset reproducible across posts.
     */
    public static function get_image_style_options() {
        return array(
            'photographic' => __( 'Photographic', 'sitestaffr' ),
            'cinematic'    => __( 'Cinematic', 'sitestaffr' ),
            'illustration' => __( 'Editorial Illustration', 'sitestaffr' ),
            'render3d'     => __( 'Clean 3D Render', 'sitestaffr' ),
            'abstract'     => __( 'Abstract Minimal', 'sitestaffr' ),
        );
    }

    /** "Best for" hint per style preset (hover preview). Keys must match get_image_style_options(). */
    public static function get_image_style_hints() {
        return array(
            'photographic' => __( 'Local services, medical, legal — trust-focused', 'sitestaffr' ),
            'cinematic'    => __( 'Mood and atmosphere; premium brands', 'sitestaffr' ),
            'illustration' => __( 'Best all-rounder — professional and flexible', 'sitestaffr' ),
            'render3d'     => __( 'SaaS, AI, tech and modern brands', 'sitestaffr' ),
            'abstract'     => __( 'Brand-forward; when there is no obvious subject', 'sitestaffr' ),
        );
    }

    /**
     * Featured-image aspect ratios, stored as the literal size string. All satisfy gpt-image-2's
     * constraints: edges multiples of 16, ratio under 3:1, 655,360 to 8,294,400 total pixels.
     */
    public static function get_image_aspect_ratio_options() {
        return array(
            // Default: the crop most WordPress themes apply to a featured image.
            '1536x864'  => __( 'Wide 16:9 — 1536 x 864', 'sitestaffr' ),
            '1536x1024' => __( 'Landscape 3:2 — 1536 x 1024', 'sitestaffr' ),
            '1024x1024' => __( 'Square 1:1 — 1024 x 1024', 'sitestaffr' ),
            '1024x1280' => __( 'Tall 4:5 — 1024 x 1280', 'sitestaffr' ),
            '1024x1536' => __( 'Portrait 2:3 — 1024 x 1536', 'sitestaffr' ),
        );
    }

    /**
     * Which swatch the middleware is told to build the image on.
     *
     * Three states must stay distinct:
     *   key absent -> site has not saved since this shipped; keep positional behavior.
     *   ''         -> the owner chose Balanced.
     *   a hex      -> the owner chose that color.
     *
     * The key is deliberately NOT in get_settings()'s defaults: wp_parse_args would fill a missing
     * key with '' and silently flip every existing site to balanced. Leaving it out lets
     * array_key_exists() tell "never saved" from "explicitly balanced", so no migration is needed.
     *
     * A hex no longer among the swatches was deleted after being marked; fall back to positional.
     *
     * @return string Hex to lead with, or '' for a balanced palette.
     */
    public static function resolve_brand_color_primary( $blog_settings, $colors ) {
        if ( empty( $colors ) ) {
            return '';
        }
        if ( ! array_key_exists( 'image_brand_color_primary', $blog_settings ) ) {
            return $colors[0];
        }

        $raw = trim( (string) $blog_settings['image_brand_color_primary'] );
        if ( '' === $raw ) {
            return '';
        }

        $primary = sanitize_hex_color( strtolower( $raw ) );

        return ( $primary && in_array( $primary, $colors, true ) ) ? $primary : $colors[0];
    }

    /** The swatches images are painted with: the brand's (Settings -> Brand), or the blog's own when chosen. */
    public static function image_palette( $blog_settings ) {
        if ( 'brand' === SiteStaffr_Brand::blog_colors_source( $blog_settings ) ) {
            return SiteStaffr_Brand::colors();
        }

        return isset( $blog_settings['image_brand_colors'] ) && is_array( $blog_settings['image_brand_colors'] )
            ? array_values( $blog_settings['image_brand_colors'] )
            : array();
    }

    /**
     * Attachment ID of the logo to send with image generation: an explicit override (the Replace
     * button in Blog Agent settings) wins, then the brand logo, the Customizer logo, the site icon.
     *
     * @return int Attachment ID, or 0 when the site has no usable logo.
     */
    public static function resolve_logo_attachment_id( $override_id = 0 ) {
        $candidates = array_merge( array( (int) $override_id ), SiteStaffr_Brand::logo_candidates() );

        foreach ( $candidates as $candidate ) {
            if ( $candidate > 0 && self::is_usable_logo_attachment( $candidate ) ) {
                return $candidate;
            }
        }

        return 0;
    }

    /**
     * Whether an attachment is a raster image the image editor can resize. SVG is excluded:
     * WP_Image_Editor cannot rasterize it and the image API will not accept it.
     */
    private static function is_usable_logo_attachment( $attachment_id ) {
        if ( 'attachment' !== get_post_type( $attachment_id ) ) {
            return false;
        }
        $mime = get_post_mime_type( $attachment_id );
        return in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true );
    }

    /**
     * The site's logo, downscaled and base64-encoded for the generation request.
     *
     * Sent under `preferences`, NOT signed business_info: that channel is for identity-bearing
     * fields, and a base64 blob would bloat the signed payload for no security benefit. No logo_url
     * is offered: the middleware fetching arbitrary customer sites is an SSRF surface.
     *
     * @return string data:image/<type>;base64,<data>, or '' when unavailable.
     */
    public static function get_logo_data_url( $override_id = 0 ) {
        $attachment_id = self::resolve_logo_attachment_id( $override_id );
        if ( ! $attachment_id ) {
            return '';
        }

        $path = get_attached_file( $attachment_id );
        if ( ! $path || ! file_exists( $path ) ) {
            return '';
        }

        // wp_tempnam() lives in wp-admin/includes/file.php, which is NOT loaded during WP-Cron, where
        // the autopilot tick runs. Without this the logo toggle fatals on every scheduled post.
        self::load_media_dependencies();

        $editor = wp_get_image_editor( $path );
        if ( is_wp_error( $editor ) ) {
            return '';
        }

        // Longest edge only (false = no crop) so a wide wordmark keeps its proportions.
        $editor->resize( self::LOGO_MAX_EDGE, self::LOGO_MAX_EDGE, false );

        $saved = $editor->save( wp_tempnam( 'sitestaffr-logo' ) . '.png', 'image/png' );
        if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
            return '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- reading back bytes this method just wrote to a WP temp file.
        $bytes = file_get_contents( $saved['path'] );
        wp_delete_file( $saved['path'] );

        if ( false === $bytes || '' === $bytes ) {
            return '';
        }

        return 'data:image/png;base64,' . base64_encode( $bytes );
    }

    /** Budgets are derived from the cached plan on every read; only the used counters persist. */
    public static function get_settings() {
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $defaults = array(
            'tone'               => 'professional',
            'word_count_target'  => 1500,
            'language'           => get_locale(),
            'autopilot_enabled'  => false,
            'auto_publish'       => true,
            'review_by_email'    => false,
            'image_generation'   => false,
            'image_style'          => 'photographic',
            'image_aspect_ratio'     => '1536x864',
            'image_direction'        => '',
            'image_use_brand_colors' => false,
            // The blog's OWN swatches, used only when image_colors_source is 'custom'. That key is
            // deliberately NOT defaulted: SiteStaffr_Brand::blog_colors_source() decides from these.
            'image_brand_colors'     => SiteStaffr_Brand::colors(),
            'image_use_logo'         => false,
            'image_logo_id'          => 0,
            'schedule_days'      => array( 'tuesday', 'thursday' ),
            'schedule_time'      => '09:00',
            'schedule_timezone'  => 'America/New_York',
            'post_budget_used'    => 0,
            'topic_budget_used'   => 0,
            'post_budget_synced'  => 0,
            'topic_budget_synced' => 0,
            'topic_unlimited'     => false,
            'budget_reset_date'   => '',
            'next_due_at'         => '',
        );

        $blog_settings = wp_parse_args(
            isset( $settings['blog_agent'] ) ? $settings['blog_agent'] : array(),
            $defaults
        );

        // post_budget is the EFFECTIVE limit (plan + manual grant) synced from the middleware; fall
        // back to the plan limit before the first sync. Topics work the same way (3x posts
        // fallback); topic_unlimited (exempt sites) means no cap.
        $plan_budget                    = self::get_plan_post_budget();
        $synced_budget                  = (int) $blog_settings['post_budget_synced'];
        $blog_settings['post_budget']   = $synced_budget > 0 ? $synced_budget : $plan_budget;
        $synced_topic                   = (int) $blog_settings['topic_budget_synced'];
        $blog_settings['topic_budget']  = $synced_topic > 0 ? $synced_topic : 3 * $plan_budget;

        self::$loaded_settings = $blog_settings;

        return $blog_settings;
    }

    /** The settings as the last get_settings() returned them: what save_settings() diffs against. */
    private static $loaded_settings = null;

    /**
     * Save the Blog Agent settings, writing only the keys this caller changed.
     *
     * A caller reads the settings, may wait a minute on the middleware, then saves. Writing the
     * whole array back would undo anything saved meanwhile (Autopilot switched off, #402), so the
     * stored copy is re-read uncached and only the keys that differ from what the caller loaded
     * are applied to it.
     */
    public static function save_settings( $blog_settings ) {
        // The settings option is autoloaded and cached for the whole request: drop both caches.
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'sitestaffr_settings', 'options' );
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $merged = $blog_settings;
        if ( is_array( self::$loaded_settings ) && isset( $settings['blog_agent'] ) && is_array( $settings['blog_agent'] ) ) {
            $loaded = self::$loaded_settings;
            $merged = $settings['blog_agent'];
            foreach ( $blog_settings as $key => $value ) {
                if ( ! array_key_exists( $key, $loaded ) || $loaded[ $key ] !== $value ) {
                    $merged[ $key ] = $value;
                }
            }
            foreach ( array_keys( $loaded ) as $key ) {
                if ( ! array_key_exists( $key, $blog_settings ) ) {
                    unset( $merged[ $key ] );
                }
            }
        }

        $settings['blog_agent'] = $merged;
        $saved                  = update_option( 'sitestaffr_settings', $settings );

        // The caller's copy now matches storage for the keys it owns; later saves diff from here.
        self::$loaded_settings = $blog_settings;
        return $saved;
    }
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
