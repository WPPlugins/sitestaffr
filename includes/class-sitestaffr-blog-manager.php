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
     * Get a job by WordPress post ID.
     *
     * @param int $wp_post_id WordPress post ID.
     * @return object|null
     */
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

        // Set categories. Snap returned terms to existing categories first so
        // near-duplicates reuse the site's taxonomy instead of bloating it.
        $cat_ids = array();
        if ( ! empty( $post_data['categories'] ) && is_array( $post_data['categories'] ) ) {
            $existing_cats = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 200 ) );
            $existing_cats = is_wp_error( $existing_cats ) ? array() : $existing_cats;
            foreach ( $post_data['categories'] as $cat_name ) {
                $cat_name = is_string( $cat_name ) ? sanitize_text_field( $cat_name ) : '';
                if ( '' === $cat_name ) {
                    continue;
                }
                // An explicit "Uncategorized" from the middleware is a non-category —
                // skipping it leaves WP's default in place rather than legitimizing it.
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
        // One-time cleanup of the temporary category diagnostic (bug closed 2026-06-12).
        delete_option( 'sitestaffr_blog_category_diag' );

        // Set tags. Snap returned terms to existing tags first for the same
        // reuse-don't-invent behavior.
        if ( ! empty( $post_data['tags'] ) && is_array( $post_data['tags'] ) ) {
            $existing_tags = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'number' => 200 ) );
            $existing_tags = is_wp_error( $existing_tags ) ? array() : $existing_tags;
            $snapped_tags  = array();
            foreach ( $post_data['tags'] as $tag_name ) {
                $snapped_tags[] = sanitize_text_field( self::snapTaxonomy( $tag_name, $existing_tags ) );
            }
            wp_set_post_tags( $wp_post_id, $snapped_tags );
        }

        // Apply SEO metadata via detection chain.
        $meta_title = ! empty( $post_data['meta_title'] ) ? sanitize_text_field( $post_data['meta_title'] ) : '';
        $meta_desc  = ! empty( $post_data['meta_description'] ) ? sanitize_text_field( $post_data['meta_description'] ) : '';
        $focus_kw   = ! empty( $post_data['target_keyword'] ) ? sanitize_text_field( $post_data['target_keyword'] ) : '';

        // Meta description goes through the shared resolver (also used by the
        // no-login review handler) so the Yoast/RankMath/fallback key mapping
        // lives in exactly one place. Title and focus keyword stay inline — they
        // are written only here.
        if ( $meta_desc ) {
            self::set_seo_meta_description( $wp_post_id, $meta_desc );
        }
        if ( defined( 'WPSEO_VERSION' ) ) {
            // Yoast SEO.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_title', $meta_title );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, '_yoast_wpseo_focuskw', $focus_kw );
            }
        } elseif ( defined( 'RANK_MATH_VERSION' ) ) {
            // RankMath.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, 'rank_math_title', $meta_title );
            }
            if ( $focus_kw ) {
                update_post_meta( $wp_post_id, 'rank_math_focus_keyword', $focus_kw );
            }
        } else {
            // No SEO plugin — store in custom meta as fallback.
            if ( $meta_title ) {
                update_post_meta( $wp_post_id, '_sitestaffr_meta_title', $meta_title );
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

            // Keyword-rich filename (image SEO signal) derived from the post slug.
            $image_basename = sanitize_title( ! empty( $post_data['slug'] ) ? $post_data['slug'] : $post_data['title'] );

            if ( 0 === strpos( $image_url, 'data:image/' ) ) {
                // gpt-image models return the PNG inline as a base64 data URL. Decode
                // and attach the bytes directly — there is no remote URL to retry, so
                // no pending meta / cron fallback is needed.
                $image_result = self::attach_featured_image_from_data_url( $wp_post_id, $image_url, $image_alt, $image_basename );
                if ( is_wp_error( $image_result ) ) {
                    error_log( 'SiteStaffr Blog: Featured image decode/attach failed: ' . $image_result->get_error_message() );
                }
            } else {
                // Remote HTTP(S) URL (legacy DALL-E path). Persist the URL before the
                // download attempt so a cron retry can recover if PHP times out
                // mid-download during an AJAX request.
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_url', esc_url_raw( $image_url ) );
                update_post_meta( $wp_post_id, '_sitestaffr_pending_image_alt', sanitize_text_field( $image_alt ) );

                $image_result = self::attach_featured_image( $wp_post_id, $image_url, $image_alt, $image_basename );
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
     * Resolve the post-meta key that holds the SEO meta description for the
     * active SEO plugin (Yoast → RankMath → SiteStaffr fallback).
     *
     * Single source for the detection chain, shared by create_wp_draft() and the
     * no-login review handler so the mapping never drifts.
     *
     * @since 1.28.0
     * @return string Meta key.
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

    /**
     * Read the SEO meta description from the active SEO plugin's key.
     *
     * @since 1.28.0
     * @param int $post_id WordPress post ID.
     * @return string
     */
    public static function get_seo_meta_description( $post_id ) {
        return (string) get_post_meta( (int) $post_id, self::seo_meta_description_key(), true );
    }

    /**
     * Resolve the post-meta key that holds the SEO meta TITLE for the active SEO
     * plugin (Yoast → RankMath → SiteStaffr fallback).
     *
     * @since 1.28.0
     * @return string
     */
    public static function seo_meta_title_key() {
        if ( defined( 'WPSEO_VERSION' ) ) {
            return '_yoast_wpseo_title';
        }
        if ( defined( 'RANK_MATH_VERSION' ) ) {
            return 'rank_math_title';
        }
        return '_sitestaffr_meta_title';
    }

    /**
     * Read the SEO meta title from the active SEO plugin's key.
     *
     * @since 1.28.0
     * @param int $post_id WordPress post ID.
     * @return string
     */
    public static function get_seo_meta_title( $post_id ) {
        return (string) get_post_meta( (int) $post_id, self::seo_meta_title_key(), true );
    }

    /**
     * Write the SEO meta title to the active SEO plugin's key.
     *
     * @since 1.28.0
     * @param int    $post_id WordPress post ID.
     * @param string $title   Meta title.
     * @return void
     */
    public static function set_seo_meta_title( $post_id, $title ) {
        update_post_meta( (int) $post_id, self::seo_meta_title_key(), sanitize_text_field( $title ) );
    }

    /**
     * Write the SEO meta description to the active SEO plugin's key.
     *
     * @since 1.28.0
     * @param int    $post_id WordPress post ID.
     * @param string $desc    Meta description.
     * @return void
     */
    public static function set_seo_meta_description( $post_id, $desc ) {
        update_post_meta( (int) $post_id, self::seo_meta_description_key(), sanitize_text_field( $desc ) );
    }

    /**
     * Conservatively snap a returned taxonomy term to an existing site term.
     *
     * Reuses an existing term only when the returned term is slug/stem/alias
     * equivalent. Matching is deliberately strict so genuinely distinct terms are
     * not merged (for example, Marketing must not collapse into Market).
     *
     * @since 1.23.0
     * @param string           $term_name      Returned category/tag name.
     * @param array<int,mixed> $existing_terms Existing terms.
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

    /**
     * Build conservative match keys for a taxonomy term.
     *
     * @since 1.23.0
     * @param string $name Term name or slug.
     * @return array<int,string> Normalized match keys.
     */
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

        // Conservative stem for common "chatbot(s)" near-duplicates: ai-chatbot
        // can snap to an existing ai-chat term, but generic chatbot does not become
        // ai-chat unless that exact/stem key exists independently.
        if ( substr( $slug, -4 ) === 'bots' && strlen( $slug ) > 4 ) {
            $keys[] = substr( $slug, 0, -4 );
        } elseif ( substr( $slug, -3 ) === 'bot' && strlen( $slug ) > 3 ) {
            $keys[] = substr( $slug, 0, -3 );
        }

        return array_values( array_unique( array_filter( $keys ) ) );
    }

    /**
     * Download an image URL and attach as featured image.
     *
     * @param int    $post_id  WordPress post ID.
     * @param string $image_url Remote image URL.
     * @param string $alt_text  Alt text for the image.
     * @return int|WP_Error Attachment ID on success, WP_Error on failure.
     */
    public static function attach_featured_image( $post_id, $image_url, $alt_text = '', $basename = '' ) {
        self::load_media_dependencies();

        $tmp_file = download_url( $image_url, 60 );
        if ( is_wp_error( $tmp_file ) ) {
            return $tmp_file;
        }

        $filename = ( $basename ? $basename : 'blog-featured-' . $post_id ) . '.png';

        return self::sideload_tmp_file( $post_id, $tmp_file, $filename, $alt_text );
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

        // Third arg becomes the attachment title (media-library SEO signal) —
        // the alt text reads better than a raw filename.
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
     * Assemble the full generation payload from the site's own database.
     *
     * Single source for BOTH manual generation and the autopilot cron tick, so
     * scheduled posts get exactly the same business context, link candidates
     * (with excerpts), and taxonomy as manual ones. Nothing here is persisted
     * outside WordPress.
     *
     * @since 1.24.0
     * @param string $topic       Blog post topic.
     * @param string $keyword     Target keyword.
     * @param array  $preferences tone / word_count_target / language / image_generation.
     * @return array Args for SiteStaffr_AI_Client::generate_blog_post().
     */
    public static function build_generation_payload( $topic, $keyword, $preferences ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        // Brand accent for featured-image style consistency: reuse the widget's
        // configured color so generated images echo the site's palette.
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
                // Never advertise the default category as reusable — the AI takes
                // the reuse instruction literally and returns "Uncategorized"
                // verbatim (the June 12 uncategorized-post root cause).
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
            'business_context' => $business_context,
            'existing_content' => $existing_content,
            'categories'       => $existing_categories,
            'tags'             => $existing_tags,
            'preferences'      => $preferences,
        );
    }

    /**
     * Option key for the cached site-content index.
     *
     * @since 1.29.4
     * @var string
     */
    const CONTENT_INDEX_OPTION = 'sitestaffr_blog_content_index';

    /**
     * Cron hook for the daily content-index rebuild backstop.
     *
     * @since 1.29.4
     * @var string
     */
    const CONTENT_INDEX_CRON = 'sitestaffr_blog_index_rebuild';

    /**
     * Post types that make up the site-content index.
     *
     * Every PUBLIC post type — so the planner can de-dup against (and link to)
     * custom post types like a clinic's procedures, not just core post/page.
     * The exclusion list drops WordPress noise (attachments, menu items,
     * block/template internals) that isn't real published content.
     *
     * @since 1.29.4
     * @return array<int,string> Post-type slugs.
     */
    public static function get_indexable_post_types() {
        $public_types = get_post_types( array( 'public' => true ), 'names' );

        $excluded = array(
            'attachment',
            'revision',
            'nav_menu_item',
            'custom_css',
            'customize_changeset',
            'oembed_cache',
            'user_request',
            'wp_block',
            'wp_template',
            'wp_template_part',
            'wp_global_styles',
            'wp_navigation',
            'wp_font_family',
            'wp_font_face',
        );

        $types = array_values( array_diff( array_values( $public_types ), $excluded ) );

        /**
         * Filter the post types included in the Blog Agent content index.
         *
         * @since 1.29.4
         * @param array $types Post-type slugs.
         */
        return apply_filters( 'sitestaffr_blog_indexable_post_types', $types );
    }

    /**
     * Comprehensive, cached index of ALL published content on the site.
     *
     * One lightweight source of truth ({ title, type, url }, titles-only — no
     * excerpt) covering every public post type, so topic de-dup sees the whole
     * site including CPTs. Cached in a WP option; invalidated on
     * save_post/transition_post_status and rebuilt on a daily cron backstop.
     * Titles never leave the WP DB beyond the title string (content-privacy).
     *
     * @since 1.29.4
     * @return array<int,array{title:string,type:string,url:string}>
     */
    public static function get_published_content_index() {
        $cached = get_option( self::CONTENT_INDEX_OPTION, false );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        return self::rebuild_content_index();
    }

    /**
     * Rebuild and cache the site-content index.
     *
     * @since 1.29.4
     * @param int $limit Max entries (newest first).
     * @return array<int,array{title:string,type:string,url:string}>
     */
    public static function rebuild_content_index( $limit = 500 ) {
        $limit = max( 1, (int) $limit );
        $posts = get_posts(
            array(
                'post_type'      => self::get_indexable_post_types(),
                'post_status'    => 'publish',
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
        return $index;
    }

    /**
     * Invalidate the cached content index.
     *
     * Hooked to save_post / transition_post_status so a publish, edit, or
     * status change re-warms the index on the next read (and the daily cron
     * keeps it fresh as a backstop).
     *
     * @since 1.29.4
     */
    public static function clear_content_index_cache() {
        delete_option( self::CONTENT_INDEX_OPTION );
    }

    /**
     * Build the internal-link candidate list (published content + signals).
     *
     * @since 1.24.0
     * @return array<int,array>
     */
    public static function get_existing_content_candidates() {
        $existing_content = array();
        $posts_pages      = get_posts(
            array(
                'post_type'      => self::get_indexable_post_types(),
                'post_status'    => 'publish',
                'posts_per_page' => 50,
            )
        );

        if ( empty( $posts_pages ) ) {
            return $existing_content;
        }

        $page_ids = wp_list_pluck( $posts_pages, 'ID' );

        // Prime post-meta cache for all IDs in one query so subsequent
        // get_post_meta() calls hit the cache instead of the database.
        update_postmeta_cache( $page_ids );

        // Find which of these pages are parents of published children (any
        // public type — hierarchical CPTs and pages alike).
        global $wpdb;
        $placeholders   = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $raw_parents    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_parent != 0 AND post_parent IN ({$placeholders})", $page_ids ) );
        $parent_ids_map = array_flip( array_map( 'intval', $raw_parents ) );

        foreach ( $posts_pages as $post_obj ) {
            $pid = (int) $post_obj->ID;

            // Check noindex via Yoast SEO and Rank Math (uses primed meta cache).
            $yoast_noindex = (int) get_post_meta( $pid, '_yoast_wpseo_meta-robots-noindex', true );
            $rm_robots     = get_post_meta( $pid, 'rank_math_robots', true );
            $is_noindex    = 1 === $yoast_noindex || ( is_array( $rm_robots ) && in_array( 'noindex', $rm_robots, true ) );

            $stripped_content = wp_strip_all_tags( $post_obj->post_content );
            $word_count       = (int) str_word_count( $stripped_content );

            // Short excerpt so the middleware can rank candidates by topical
            // relevance and the AI can judge section fit (additive payload).
            $excerpt = $post_obj->post_excerpt
                ? wp_strip_all_tags( $post_obj->post_excerpt )
                : $stripped_content;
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
     * Lightweight list of ALL published titles across the site, for topic de-dup.
     *
     * Derived from the comprehensive content index, so it spans EVERY public post
     * type — including custom post types (e.g. a clinic's procedures), which the
     * old post+page-only query missed. get_existing_content_candidates() is capped
     * at the 50 most recent (it carries excerpts for internal-link ranking), so on
     * established sites older content fell outside its window and the planner could
     * re-suggest a topic the site already covers. Titles only; no content leaves
     * the site beyond the title string (content-privacy).
     *
     * @since 1.29.4
     * @param int $limit Max titles to return.
     * @return array<int,string>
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
     * Get the local topic queue (all statuses, newest last).
     *
     * The queue lives entirely in the site's own database — topics are
     * AI-suggested but stored locally so SiteStaffr infrastructure holds no
     * per-site content.
     *
     * @since 1.24.0
     * @return array<int,array>
     */
    public static function get_topic_queue() {
        $blog_settings = self::get_settings();
        $queue         = isset( $blog_settings['topic_queue'] ) && is_array( $blog_settings['topic_queue'] )
            ? $blog_settings['topic_queue']
            : array();
        return array_values( $queue );
    }

    /**
     * Persist the topic queue, trimming history to the newest 50 entries.
     *
     * @since 1.24.0
     * @param array $queue Topic entries.
     */
    private static function save_topic_queue( $queue ) {
        $queue = array_values( $queue );
        if ( count( $queue ) > 50 ) {
            $queue = array_slice( $queue, -50 );
        }
        $blog_settings                = self::get_settings();
        $blog_settings['topic_queue'] = $queue;
        self::save_settings( $blog_settings );
    }

    /**
     * Update one topic's status in the local queue.
     *
     * @since 1.24.0
     * @param string $topic_id Topic UUID.
     * @param string $status   queued|approved|skipped|used.
     * @return bool Whether the topic was found.
     */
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

    /**
     * Edit one topic's title and/or keyword in the local queue.
     *
     * Pure local mutation — never calls the middleware, so it costs no topic
     * credit. Status is preserved, keeping the entry actionable. Lets owners
     * fix wording (title length, keyword phrasing) instead of skipping and
     * burning a credit on a replacement.
     *
     * @since 1.25.0
     * @param string $topic_id Topic UUID.
     * @param string $topic    New title.
     * @param string $keyword  New target keyword.
     * @return bool Whether the topic was found.
     */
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
     * Pop the oldest actionable topic, marking it used.
     *
     * Accepts legacy 'queued' entries (from the removed manual-approval mode)
     * as actionable — Skip is the rejection mechanism.
     *
     * @since 1.24.0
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
     * Mario's model (2026-06-24): show a slate of plan_post_budget topics, where
     * each Skip or post-generation replaces exactly one (the snappy path is
     * replace_consumed_topic). This is the safety net: it fetches only the
     * shortfall, so steady-state it stays one-for-one, but it ALSO self-heals if the
     * queue ever falls below the slate (a failed replacement, an earlier race) —
     * which a one-time seed could not (it would leave the list stuck short for the
     * rest of the cycle). The plan's topic budget (3x posts) is the hard cap; the
     * middleware clamps each fetch to the remaining budget and we stop at the cap.
     *
     * @since 1.24.0
     * @return bool Whether new topics were added.
     */
    public static function replenish_topics() {
        self::maybe_reset_budgets();
        $blog_settings = self::get_settings();

        $actionable = 0;
        foreach ( self::get_topic_queue() as $topic ) {
            if ( isset( $topic['status'] ) && in_array( $topic['status'], array( 'queued', 'approved' ), true ) ) {
                $actionable++;
            }
        }
        $shortfall = self::get_plan_post_budget() - $actionable;
        if ( $shortfall < 1 ) {
            return false;
        }

        // At the cap (server-authoritative; exempt sites are unlimited), don't fetch.
        if ( empty( $blog_settings['topic_unlimited'] )
            && (int) $blog_settings['topic_budget_used'] >= (int) $blog_settings['topic_budget'] ) {
            return false;
        }

        return self::enqueue_topics( $shortfall ) > 0;
    }

    /**
     * Replace exactly ONE consumed topic with a fresh suggestion (1 credit), if the
     * cycle's topic budget allows. A topic is "consumed" when it's skipped OR used
     * to generate a post — either way it leaves the queue, so it's replaced
     * one-for-one. The middleware clamps generation to the remaining budget, so
     * this never overshoots the cap; at the cap it adds nothing (the queue shrinks).
     *
     * @since 1.29.1
     * @return int Topics added (0 or 1).
     */
    public static function replace_consumed_topic() {
        return self::enqueue_topics( 1 );
    }

    /**
     * Fetch up to $count fresh topics from the middleware and append them to the
     * queue. Respects the local cap as a courtesy (the middleware is the real
     * authority and clamps to the remaining budget). The suggest response syncs
     * topic_budget_used, so usage stays server-authoritative.
     *
     * @since 1.29.1
     * @param int $count Topics to request.
     * @return int Topics actually added.
     */
    private static function enqueue_topics( $count ) {
        $count         = (int) $count;
        $blog_settings = self::get_settings();

        if ( empty( $blog_settings['topic_unlimited'] ) ) {
            $remaining = (int) $blog_settings['topic_budget'] - (int) $blog_settings['topic_budget_used'];
            if ( $remaining < 1 ) {
                return 0;
            }
            $count = min( $count, $remaining );
        }
        if ( $count < 1 ) {
            return 0;
        }

        $queue         = self::get_topic_queue();
        $args          = self::build_topic_request_args( $blog_settings, $queue );
        $args['count'] = $count;

        $ai_client = new SiteStaffr_AI_Client();
        $topics    = $ai_client->suggest_blog_topics( $args );
        if ( is_wp_error( $topics ) || empty( $topics ) ) {
            return 0;
        }

        $added = 0;
        foreach ( $topics as $suggestion ) {
            if ( empty( $suggestion['topic'] ) || empty( $suggestion['keyword'] ) ) {
                continue;
            }
            $queue[] = array(
                'id'         => wp_generate_uuid4(),
                'topic'      => sanitize_text_field( $suggestion['topic'] ),
                'keyword'    => sanitize_text_field( $suggestion['keyword'] ),
                'rationale'  => isset( $suggestion['rationale'] ) ? sanitize_text_field( $suggestion['rationale'] ) : '',
                'status'     => 'approved',
                'created_at' => current_time( 'mysql' ),
                'used_at'    => null,
            );
            $added++;
        }
        if ( $added > 0 ) {
            self::save_topic_queue( $queue );
        }

        // topic_budget_used is written by sync_topic_budget_from_middleware() from
        // the suggest response (server-authoritative) — no local increment here.
        return $added;
    }

    /**
     * The business description CONTENT features (blog topics, writing) should use:
     * the rich Business Profile when present, falling back to the lean identity.
     * The lean identity stays reserved for the live receptionist prompt.
     *
     * @since 1.29.0
     * @return string
     */
    private static function get_content_business_description() {
        $settings = get_option( 'sitestaffr_settings', array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        // Storage is split: business_context = SUMMARY, business_profile = BODY only. Recombine the
        // full profile for content features. (Defensively strip a legacy SUMMARY from the body.)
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
     * Shared request context for the middleware's stateless topic suggester.
     *
     * @since 1.24.0
     * @param array $blog_settings Blog settings (tone, language).
     * @param array $queue         Topic queue entries used as previous topics.
     * @return array { business_context, existing_content, previous_topics, preferences }.
     */
    private static function build_topic_request_args( $blog_settings, $queue ) {
        $settings = get_option( 'sitestaffr_settings', array() );

        $existing = array();
        foreach ( self::get_existing_content_candidates() as $item ) {
            $existing[] = array( 'title' => $item['title'], 'url' => $item['url'] );
        }

        $previous = array();
        foreach ( $queue as $topic ) {
            $previous[] = array(
                'topic'   => isset( $topic['topic'] ) ? $topic['topic'] : '',
                'keyword' => isset( $topic['keyword'] ) ? $topic['keyword'] : '',
            );
        }

        return array(
            'business_context' => array(
                'name'        => isset( $settings['business_name'] ) ? $settings['business_name'] : '',
                'description' => self::get_content_business_description(),
            ),
            'existing_content' => $existing,
            'existing_titles'  => self::get_all_published_titles( 200 ),
            'previous_topics'  => $previous,
            'preferences'      => array(
                'tone'     => isset( $blog_settings['tone'] ) ? $blog_settings['tone'] : 'professional',
                'language' => isset( $blog_settings['language'] ) ? $blog_settings['language'] : 'en',
            ),
        );
    }

    /**
     * One on-demand topic suggestion for the New Post form (1 topic credit).
     *
     * Unlike replenish_topics() this never touches the queue — the suggestion
     * goes straight back to the caller to prefill the form fields.
     *
     * @since 1.24.0
     * @param array $extra_previous Topics already shown in the form, so a
     *                              re-roll doesn't repeat them.
     * @return array|WP_Error { topic, keyword, rationale } or error.
     */
    public static function suggest_single_topic( $extra_previous = array() ) {
        self::maybe_reset_budgets();
        $blog_settings = self::get_settings();

        // Topic budget is server-authoritative; exempt sites are unlimited.
        if ( empty( $blog_settings['topic_unlimited'] )
            && (int) $blog_settings['topic_budget_used'] >= (int) $blog_settings['topic_budget'] ) {
            return new WP_Error( 'topic_budget_exhausted', __( 'No topic credits remain this month.', 'sitestaffr' ) );
        }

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

        // topic_budget_used is written by sync_topic_budget_from_middleware() from
        // the suggest response (server-authoritative) — no local increment here.

        return array(
            'topic'     => sanitize_text_field( $topics[0]['topic'] ),
            'keyword'   => isset( $topics[0]['keyword'] ) ? sanitize_text_field( $topics[0]['keyword'] ) : '',
            'rationale' => isset( $topics[0]['rationale'] ) ? sanitize_text_field( $topics[0]['rationale'] ) : '',
        );
    }

    /**
     * Sync the post counter and billing-cycle reset date from a middleware
     * budget snapshot.
     *
     * The middleware is the single source of truth for the blog post count: it
     * enforces the effective limit (plan + manual grant) via countPostsSince and
     * returns the authoritative `used` on every blog response. This is the ONLY
     * writer of `post_budget_used` — the post is no longer metered locally in
     * ajax_blog_receive_post(), so there is no double-count. `resets_at`
     * replaces the cold-start "first of next month" fallback with the customer's
     * real billing renewal. This counter is display only; the cap is enforced
     * server-side regardless.
     *
     * @since 1.24.1
     * @param array $budget { limit, used, resets_at } from a blog API response.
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

        // Effective limit (plan + manual grant) from the middleware. Stored so
        // get_settings() can surface the granted total in the display AND the
        // soft pre-check gate, instead of the bare plan limit.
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
     * Sync the topic counter + effective limit from a middleware budget snapshot.
     *
     * Mirrors sync_budget_from_middleware for topics (server-authoritative since
     * the topic-metering migration). The ONLY writer of topic_budget_used. The
     * middleware sends `topics_budget` on each /topics/suggest response:
     *   - null  → the site is exempt: unlimited topics (no cap, no block).
     *   - array → { limit, used, resets_at } metered values.
     *
     * @since 1.29.0
     * @param array|null $topics The `topics_budget` value from the response.
     */
    public static function sync_topic_budget_from_middleware( $topics ) {
        $blog_settings = self::get_settings();
        $dirty         = false;

        if ( null === $topics ) {
            // Exempt site → unlimited.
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
     * The reset date is the customer's billing renewal once middleware has
     * supplied one (see sync_budget_from_middleware); "first day of next month"
     * is only the cold-start fallback before any response has been seen.
     *
     * @since 1.24.0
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
     * Compute the next autopilot due timestamp (UTC) from the saved schedule.
     *
     * Schedule days/time are interpreted in America/New_York per product rule.
     *
     * @since 1.24.0
     * @param array    $blog_settings Blog settings (schedule_days, schedule_time).
     * @param int|null $after_ts      Find the first slot strictly after this UTC timestamp (default now).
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

    /**
     * (Re)schedule the autopilot cron event to the next due slot.
     *
     * @since 1.24.0
     */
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
     * Autopilot cron tick: generate the next scheduled post.
     *
     * Owns the whole scheduled flow locally: budget reset/check, topic queue
     * replenish + pop, payload assembly, and the generation request. The
     * finished post arrives via the existing signed webhook, which publishes
     * or drafts based on this job's locally stored autopilot flag.
     *
     * @since 1.24.0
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

            // Plan changed since autopilot was enabled (e.g. downgrade): stop
            // quietly; the section disappears from Settings and the next save
            // clears the stored flag.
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

            $payload = self::build_generation_payload( $topic['topic'], $topic['keyword'], $preferences );

            $ai_client = new SiteStaffr_AI_Client();
            $result    = $ai_client->generate_blog_post( $payload );

            if ( is_wp_error( $result ) || empty( $result['job_id'] ) ) {
                // Re-approve the topic so the next slot retries it.
                self::update_topic_status( $topic['id'], 'approved' );
                SiteStaffr_Logger::legacy( 'Blog Autopilot: generation request failed: ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'no job ID' ) );
                return;
            }

            // The autopilot flag lives in OUR row, not the middleware's payload —
            // the webhook reads it from here to decide draft vs publish.
            self::create_job( sanitize_text_field( $result['job_id'] ), $topic['topic'], $topic['keyword'], array(
                'topic'       => $topic['topic'],
                'keyword'     => $topic['keyword'],
                'preferences' => $preferences,
                'autopilot'   => true,
            ) );

            // The topic became a post — it left the queue, so pull a fresh one
            // one-for-one (same as a skip), up to the cycle's topic budget.
            self::replace_consumed_topic();
        } finally {
            delete_transient( 'sitestaffr_autopilot_lock' );
            self::reschedule_autopilot();
        }
    }

    /**
     * Enqueue spacing styles for generated FAQ sections on the front end.
     *
     * Generated posts mark their FAQ list with .sitestaffr-blog-faq; most themes
     * render dl/dt/dd with no margins, so the questions and answers compress
     * into a single block. Inline style on a dummy handle — no extra HTTP
     * request — and only on singular views whose content contains the class.
     *
     * @since 1.23.11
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

    /**
     * Shared FAQ spacing rules (front end and admin preview).
     *
     * @since 1.23.11
     * @param string $scope Optional selector prefix to scope the rules.
     * @return string CSS rules.
     */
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
     * Monthly post budget per plan. DISPLAY values only — the middleware
     * enforces the same limits server-side (Firestore is entitlement truth;
     * WordPress is a display cache). Topic credits are 2x posts.
     *
     * @since 1.24.0
     * @return int Monthly post budget for the cached plan.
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

    /**
     * Cached plan name from billing state.
     *
     * @since 1.24.0
     * @return string trial|starter|business|pro.
     */
    public static function get_plan_name() {
        if ( ! class_exists( 'SiteStaffr_Billing_State' ) ) {
            return 'starter';
        }
        $cache = SiteStaffr_Billing_State::get_cache();
        $plan  = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : 'starter';
        return in_array( $plan, array( 'trial', 'starter', 'business', 'pro' ), true ) ? $plan : 'starter';
    }

    /**
     * Whether the cached plan includes Autopilot (Business and Pro).
     *
     * Mirrors the custom-greeting pattern: the feature is simply not rendered
     * for other plans — never shown locked, grayed out, or with upgrade copy
     * (WP.org guideline 5).
     *
     * @since 1.24.0
     * @return bool
     */
    public static function is_autopilot_allowed() {
        return in_array( self::get_plan_name(), array( 'business', 'pro' ), true );
    }

    /**
     * Get Blog Agent settings.
     *
     * Budgets are derived from the cached plan on every read, so plan changes
     * reflect immediately; only the used counters persist.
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
            'review_by_email'    => false,
            'image_generation'   => false,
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

        // post_budget is the EFFECTIVE limit (plan + any manual grant). The
        // middleware is the source of truth: it returns the effective limit as
        // budget.limit on each blog response, synced into post_budget_synced.
        // Fall back to the plan limit before the first sync. Topics are now
        // server-authoritative too: the middleware returns the effective topic
        // limit (3x posts + grant) synced into topic_budget_synced; before the
        // first sync, fall back to the plan-based 3x. topic_unlimited (exempt
        // sites) means no cap at all.
        $plan_budget                    = self::get_plan_post_budget();
        $synced_budget                  = (int) $blog_settings['post_budget_synced'];
        $blog_settings['post_budget']   = $synced_budget > 0 ? $synced_budget : $plan_budget;
        $synced_topic                   = (int) $blog_settings['topic_budget_synced'];
        $blog_settings['topic_budget']  = $synced_topic > 0 ? $synced_topic : 3 * $plan_budget;

        return $blog_settings;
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
