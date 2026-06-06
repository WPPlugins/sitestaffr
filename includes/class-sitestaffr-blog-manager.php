<?php
/**
 * Blog Agent manager.
 *
 * Handles blog post job CRUD and WordPress draft creation.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @since      1.21.0
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
class SiteStaffr_Blog_Manager {

    /**
     * Get the blog posts table name.
     *
     * @return string
     */
    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sitestaffr_blog_posts';
    }

    /**
     * Create a new blog post job.
     *
     * @param string $job_id  Middleware job identifier.
     * @param string $topic   Blog post topic.
     * @param string $keyword Target keyword.
     * @param array  $request_payload Full request sent to middleware.
     * @return int|false Insert ID on success, false on failure.
     */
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

    /**
     * Update a job's status and response.
     *
     * @param int    $id     Row ID.
     * @param string $status New status (generating|complete|failed).
     * @param array  $data   Optional additional columns to update.
     * @return bool
     */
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

    /**
     * Get a job by row ID.
     *
     * @param int $id Row ID.
     * @return object|null
     */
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

    /**
     * Get a job by middleware job_id.
     *
     * @param string $job_id Middleware job identifier.
     * @return object|null
     */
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

    /**
     * Get all blog post jobs, newest first.
     *
     * @param int $limit Max rows to return.
     * @return array
     */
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

    /**
     * Delete a blog post job row.
     *
     * @param int $id Row ID.
     * @return bool
     */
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
     * Create a WordPress draft post from middleware response.
     *
     * @param int   $job_id_row Row ID in blog_posts table.
     * @param array $post_data  Post data from middleware response['post'].
     * @return int|WP_Error WordPress post ID on success, WP_Error on failure.
     */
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

        // Set categories.
        if ( ! empty( $post_data['categories'] ) && is_array( $post_data['categories'] ) ) {
            $cat_ids = array();
            foreach ( $post_data['categories'] as $cat_name ) {
                $term = term_exists( $cat_name, 'category' );
                if ( ! $term ) {
                    $term = wp_insert_term( $cat_name, 'category' );
                }
                if ( ! is_wp_error( $term ) ) {
                    $cat_ids[] = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
                }
            }
            if ( ! empty( $cat_ids ) ) {
                wp_set_post_categories( $wp_post_id, $cat_ids );
            }
        }

        // Set tags.
        if ( ! empty( $post_data['tags'] ) && is_array( $post_data['tags'] ) ) {
            wp_set_post_tags( $wp_post_id, array_map( 'sanitize_text_field', $post_data['tags'] ) );
        }

        // Apply SEO metadata via detection chain.
        $meta_title = ! empty( $post_data['meta_title'] ) ? sanitize_text_field( $post_data['meta_title'] ) : '';
        $meta_desc  = ! empty( $post_data['meta_description'] ) ? sanitize_text_field( $post_data['meta_description'] ) : '';
        $focus_kw   = ! empty( $post_data['target_keyword'] ) ? sanitize_text_field( $post_data['target_keyword'] ) : '';

        if ( defined( 'WPSEO_VERSION' ) ) {
            // Yoast SEO.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_title', $meta_title );
            }
            if ( $meta_desc ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_metadesc', $meta_desc );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_focuskw', $focus_kw );
            }
        } elseif ( defined( 'RANK_MATH_VERSION' ) ) {
            // RankMath.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, 'rank_math_title', $meta_title );
            }
            if ( $meta_desc ) {
                update_post_meta( $wp_post_id, 'rank_math_description', $meta_desc );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, 'rank_math_focus_keyword', $focus_kw );
            }
        } else {
            // No SEO plugin — store in custom meta as fallback.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_title', $meta_title );
            }
            if ( $meta_desc ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_description', $meta_desc );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_keyword', $focus_kw );
            }
        }

        // Inject schema JSON-LD into post content.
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
                wp_update_post( array(
                    'ID'           => $wp_post_id,
                    'post_content' => get_post_field( 'post_content', $wp_post_id ) . $schema_html,
                ) );
            }
        }

        // Handle featured image.
        if ( ! empty( $post_data['featured_image_url'] ) ) {
            $image_url  = $post_data['featured_image_url'];
            $image_alt  = isset( $post_data['featured_image_alt'] ) ? $post_data['featured_image_alt'] : '';

            if ( 0 === strpos( $image_url, 'data:image/' ) ) {
                // gpt-image models return the PNG inline as a base64 data URL. Decode
                // and attach the bytes directly — there is no remote URL to retry, so
                // no pending meta / cron fallback is needed.
                $image_result = self::attach_featured_image_from_data_url( $wp_post_id, $image_url, $image_alt );
                if ( is_wp_error( $image_result ) ) {
                    error_log( 'SiteStaffr Blog: Featured image decode/attach failed: ' . $image_result->get_error_message() );
                }
            } else {
                // Remote HTTP(S) URL (legacy DALL-E path). Persist the URL before the
                // download attempt so a cron retry can recover if PHP times out
                // mid-download during an AJAX request.
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_url', esc_url_raw( $image_url ) );
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_alt', sanitize_text_field( $image_alt ) );

                $image_result = self::attach_featured_image( $wp_post_id, $image_url, $image_alt );
                if ( is_wp_error( $image_result ) ) {
                    error_log( 'SiteStaffr Blog: Featured image sideload failed: ' . $image_result->get_error_message() );
                    // Pending meta is already stored; schedule cron to retry.
                    wp_schedule_single_event( time() + 30, 'sitestaffr_attach_blog_image', array( $wp_post_id ) );
                } else {
                    // Inline succeeded — remove the pending meta.
                    delete_post_meta( $wp_post_id, '_sitestaffr_pending_image_url' );
                    delete_post_meta( $wp_post_id, '_sitestaffr_pending_image_alt' );
                }
            }
        } elseif ( ! empty( $post_data['featured_image_prompt'] ) ) {
            // Fallback: store prompt for manual image generation later.
            update_post_meta( $wp_post_id, '_sitestaffr_image_prompt', sanitize_textarea_field( $post_data['featured_image_prompt'] ) );
        }
        if ( ! empty( $post_data['featured_image_alt'] ) ) {
            update_post_meta( $wp_post_id, '_sitestaffr_image_alt', sanitize_text_field( $post_data['featured_image_alt'] ) );
        }

        // Update the blog_posts row with the WP post ID.
        self::update_job( $job_id_row, 'complete', array(
            'wp_post_id'   => $wp_post_id,
            'completed_at' => current_time( 'mysql' ),
        ) );

        return $wp_post_id;
    }

    /**
     * Download an image URL and attach as featured image.
     *
     * @param int    $post_id  WordPress post ID.
     * @param string $image_url Remote image URL.
     * @param string $alt_text  Alt text for the image.
     * @return int|WP_Error Attachment ID on success, WP_Error on failure.
     */
    public static function attach_featured_image( $post_id, $image_url, $alt_text = '' ) {
        self::load_media_dependencies();

        $tmp_file = download_url( $image_url, 60 );
        if ( is_wp_error( $tmp_file ) ) {
            return $tmp_file;
        }

        return self::sideload_tmp_file( $post_id, $tmp_file, 'blog-featured-' . $post_id . '.png', $alt_text );
    }

    /**
     * Decode a base64 data URL and attach the bytes as the featured image.
     *
     * Used for gpt-image model output, which the middleware forwards inline as a
     * `data:image/<type>;base64,<data>` URL instead of a remote HTTP URL.
     *
     * @since 1.22.3
     * @param int    $post_id  WordPress post ID.
     * @param string $data_url data:image/<type>;base64,<data> URL.
     * @param string $alt_text Alt text for the image.
     * @return int|WP_Error Attachment ID on success, WP_Error on failure.
     */
    public static function attach_featured_image_from_data_url( $post_id, $data_url, $alt_text = '' ) {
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
        $filename = 'blog-featured-' . $post_id . '.' . ( $ext ? $ext : 'png' );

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

    /**
     * Sideload a local temp file as a post's featured image.
     *
     * Shared by attach_featured_image() (remote download) and
     * attach_featured_image_from_data_url() (decoded inline bytes). Deletes the
     * temp file on failure and sets the thumbnail + alt text on success.
     *
     * @since 1.22.3
     * @param int    $post_id  WordPress post ID.
     * @param string $tmp_file Absolute path to the temp file holding the image.
     * @param string $filename Desired attachment filename (with extension).
     * @param string $alt_text Alt text for the image.
     * @return int|WP_Error Attachment ID on success, WP_Error on failure.
     */
    private static function sideload_tmp_file( $post_id, $tmp_file, $filename, $alt_text = '' ) {
        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp_file,
        );

        $attachment_id = media_handle_sideload( $file_array, $post_id );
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

    /**
     * Load the WordPress admin media/file/image helpers required for sideloading.
     *
     * @since 1.22.3
     */
    private static function load_media_dependencies() {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    /**
     * WP-Cron callback: retry attaching a pending featured image.
     *
     * Scheduled by create_wp_draft() when the inline sideload fails so that a
     * transient network or timeout issue during the AJAX request is recovered
     * automatically on the next cron tick.
     *
     * @since 1.22.2
     * @param int $post_id WordPress post ID.
     */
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
     * Get Blog Agent settings.
     *
     * @return array
     */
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
            'topic_approval'     => 'auto',
            'image_generation'   => false,
            'schedule_days'      => array( 'tuesday', 'thursday' ),
            'schedule_time'      => '09:00',
            'schedule_timezone'  => 'America/New_York',
            'post_budget'        => 8,
            'post_budget_used'   => 0,
            'topic_budget'       => 16,
            'topic_budget_used'  => 0,
            'next_due_at'        => '',
        );

        return wp_parse_args(
            isset( $settings['blog_agent'] ) ? $settings['blog_agent'] : array(),
            $defaults
        );
    }

    /**
     * Save Blog Agent settings.
     *
     * @param array $blog_settings Settings to save.
     * @return bool
     */
    public static function save_settings( $blog_settings ) {
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $settings['blog_agent'] = $blog_settings;
        return update_option( 'sitestaffr_settings', $settings );
    }
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
