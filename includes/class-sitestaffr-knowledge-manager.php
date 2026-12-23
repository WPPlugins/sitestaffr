<?php
/**
 * Database operations for RAG knowledge chunks and embeddings.
 */
class SiteStaffr_Knowledge_Manager {

    /**
     * Page cards share the chunks table but are a SEPARATE retrieval lane: they say where a
     * page is, never what it says. Content queries exclude them and card queries require
     * them, enforced in SQL. The `source` column is VARCHAR(10); keep this within it.
     */
    const SOURCE_PAGE_CARD = 'page_card';

    /**
     * Post meta holding the hash of the content last indexed for a post. `post_modified` is
     * not a reliable change signal: page builders that keep content outside `post_content`
     * (Slider Revolution) never move it. Written only when a sync COMPLETES.
     */
    const CONTENT_HASH_META = '_sitestaffr_content_hash';

    /**
     * Post meta on a page that was forgotten when it came down, so the Dashboard can say it needs
     * reading again once it is back: with no passages left, nothing else records that it was read.
     */
    const TAKEN_DOWN_META = '_sitestaffr_knowledge_taken_down';

    /** Post meta on a page the owner removed from Knowledge. Automatic runs leave it alone until the owner syncs it. */
    const REMOVED_META = '_sitestaffr_knowledge_removed';

    /**
     * Card scoring weights, calibrated against each other and the middleware's 0.35 card
     * floor: a full word overlap must clear the floor for a card with no embedding, without
     * a partial overlap outranking a real semantic match.
     */
    const CARD_KEYWORD_WEIGHT = 0.5;
    /** A title phrase found in the question is the strongest navigation signal. */
    const CARD_TITLE_SCORE    = 0.9;
    /** Words allowed between the title's first and last token in the question. */
    const CARD_TITLE_SLACK    = 2;

    const SIMILARITY_THRESHOLD = 0.20;
    const MAX_RESULTS          = 5;

    /**
     * SQL condition for passages an answer may use: the owner's standalone facts (post 0), and
     * pages a visitor can open. Its one placeholder is $wpdb->posts.
     *
     * EXISTS, not a join: the outer queries use bare column names, and `id` is a column of both.
     */
    const PUBLIC_SQL = "( post_id = 0 OR EXISTS ( SELECT 1 FROM %i p WHERE p.ID = post_id AND p.post_status = 'publish' AND p.post_password = '' ) )";

    /**
     * Diagnostic: search_hybrid() fills this with the top 10 of each pass before fusion; the
     * REST handler attaches it to the response. TEMPORARY, remove once the retrieval bug is found.
     */
    public static $last_debug_passes = null;

    /** Replace a post's chunks with new ones (re-sync). Returns the number inserted. */
    public static function save_chunks( $post_id, $chunks ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // Delete CONTENT chunks only: page cards have their own lifecycle (publish/update/trash).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare(
            'DELETE FROM %i WHERE post_id = %d AND source != %s',
            $table, $post_id, self::SOURCE_PAGE_CARD
        ) );

        $inserted = 0;
        foreach ( $chunks as $chunk ) {
            $embedding_binary = isset( $chunk['embedding'] ) ? self::vector_to_binary( $chunk['embedding'] ) : null;

            // UNHEX(): wpdb %s escaping corrupts raw binary.
            $embedding_hex = bin2hex( $embedding_binary );
            $chunk_title   = isset( $chunk['chunk_title'] ) && $chunk['chunk_title'] !== '' ? sanitize_text_field( $chunk['chunk_title'] ) : '';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->query(
                $wpdb->prepare(
                    'INSERT INTO %i (post_id, post_title, post_type, chunk_index, chunk_text, chunk_title, embedding, synced_at) VALUES (%d, %s, %s, %d, %s, %s, UNHEX(%s), %s)',
                    $table,
                    $post_id,
                    sanitize_text_field( $chunk['post_title'] ),
                    sanitize_key( $chunk['post_type'] ),
                    intval( $chunk['chunk_index'] ),
                    $chunk['text'],
                    $chunk_title,
                    $embedding_hex,
                    current_time( 'mysql' )
                )
            );

            if ( false !== $result ) {
                ++$inserted;
            }
        }

        update_post_meta( $post_id, '_sitestaffr_knowledge_synced', current_time( 'mysql' ) );

        return $inserted;
    }

    /** Insert one chunk. Does NOT delete existing chunks; the caller cleans up. */
    public static function insert_chunk( $post_id, $chunk ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        $embedding_binary = ! empty( $chunk['embedding'] ) ? self::vector_to_binary( $chunk['embedding'] ) : null;
        $source           = isset( $chunk['source'] ) ? $chunk['source'] : 'auto';
        $chunk_title      = isset( $chunk['chunk_title'] ) && $chunk['chunk_title'] !== '' ? sanitize_text_field( $chunk['chunk_title'] ) : '';

        if ( null !== $embedding_binary ) {
            $embedding_hex = bin2hex( $embedding_binary );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->query(
                $wpdb->prepare(
                    'INSERT INTO %i (post_id, post_title, post_type, chunk_index, chunk_text, chunk_title, embedding, source, synced_at) VALUES (%d, %s, %s, %d, %s, %s, UNHEX(%s), %s, %s)',
                    $table,
                    $post_id,
                    sanitize_text_field( $chunk['post_title'] ),
                    sanitize_key( $chunk['post_type'] ),
                    intval( $chunk['chunk_index'] ),
                    $chunk['text'],
                    $chunk_title,
                    $embedding_hex,
                    $source,
                    current_time( 'mysql' )
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->query(
                $wpdb->prepare(
                    'INSERT INTO %i (post_id, post_title, post_type, chunk_index, chunk_text, chunk_title, source, synced_at) VALUES (%d, %s, %s, %d, %s, %s, %s, %s)',
                    $table,
                    $post_id,
                    sanitize_text_field( $chunk['post_title'] ),
                    sanitize_key( $chunk['post_type'] ),
                    intval( $chunk['chunk_index'] ),
                    $chunk['text'],
                    $chunk_title,
                    $source,
                    current_time( 'mysql' )
                )
            );
        }

        return false !== $result;
    }

    /** Delete auto-synced chunks for a post. Manual chunks are preserved, and so is all of post 0. */
    public static function delete_post_chunks( $post_id ) {
        if ( (int) $post_id <= 0 ) {
            return 0;
        }
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE post_id = %d AND source = 'auto'",
                $table,
                $post_id
            )
        );
        // Clear the synced meta only if no CONTENT chunks remain; a page card must not keep a
        // page reading as Synced.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $remaining = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE post_id = %d AND source != %s',
                $table,
                $post_id,
                self::SOURCE_PAGE_CARD
            )
        );
        if ( null !== $remaining && 0 === (int) $remaining ) {
            delete_post_meta( $post_id, '_sitestaffr_knowledge_synced' );
        }
        return $result;
    }

    /** The owner removed this page from Knowledge. */
    public static function remove_for_owner( $post_id ) {
        update_post_meta( $post_id, self::REMOVED_META, 1 );
        // Stops a sync that is part way through this page.
        delete_transient( 'sitestaffr_sync_' . $post_id );
        self::delete_post_chunks( $post_id );
        delete_post_meta( $post_id, self::TAKEN_DOWN_META );
    }

    /** @param bool $fresh Read past this request's cache, for a check after slow work. */
    public static function was_removed_by_owner( $post_id, $fresh = false ) {
        if ( $fresh ) {
            wp_cache_delete( $post_id, 'post_meta' );
        }
        return '' !== (string) get_post_meta( $post_id, self::REMOVED_META, true );
    }

    /** Whether visitors can open this page: published, with no password. */
    public static function is_public_post( $post ) {
        return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password;
    }

    /**
     * Whether a visitor can open this page: is_public_post(), and of a type that has pages.
     *
     * Not for deciding what to forget: an owner may have the assistant read a type with no pages
     * of its own, such as FAQs a shortcode shows.
     */
    public static function is_public_page( $post ) {
        return self::is_public_post( $post ) && self::is_open_type( $post->post_type );
    }

    /** The title of the page the browser says the visitor is on, or '' when they could not be on it. */
    public static function get_visitor_page_title( $post_id ) {
        // get_post( 0 ) is the current global post, not nothing.
        return (int) $post_id > 0 && self::is_public_page( get_post( $post_id ) ) ? get_the_title( $post_id ) : '';
    }

    /**
     * Whether visitors can open this content type's pages. Never go by show_ui: it means "has a
     * screen in wp-admin", which a shop's coupons do, with the code as the title (#875).
     *
     * WordPress also calls page builder templates viewable, but the builder turns visitors away. Those
     * are hidden from search and have no address of their own; a real page type is not both.
     */
    public static function is_open_type( $type ) {
        if ( ! is_post_type_viewable( $type ) ) {
            return false;
        }
        $object = get_post_type_object( $type );
        return $object->_builtin || ! $object->exclude_from_search || false !== $object->rewrite || self::type_has_own_address( $type );
    }

    /**
     * Whether the assistant may read this without the owner choosing it. Something it already reads
     * may be the owner's choice, so that is kept up to date.
     */
    public static function may_read_unasked( $post ) {
        return self::is_open_type( $post->post_type ) || get_post_meta( $post->ID, '_sitestaffr_knowledge_synced', true );
    }

    /** Content types with pages a visitor can open. */
    public static function get_viewable_post_types() {
        return array_values( array_diff(
            array_filter( get_post_types(), array( __CLASS__, 'is_open_type' ) ),
            array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' )
        ) );
    }

    /**
     * Viewable types minus helpers whose only address is a query string, such as page builder
     * templates. By type, before any query, so they cannot fill a capped list.
     */
    public static function get_listed_post_types() {
        return array_values( array_filter( self::get_viewable_post_types(), array( __CLASS__, 'type_has_own_address' ) ) );
    }

    /**
     * Read from real entries, not the type's settings: some page builders register landing pages
     * without rewrite rules and give them an address through a filter.
     */
    private static function type_has_own_address( $type ) {
        $object = get_post_type_object( $type );
        if ( $object->_builtin ) {
            return true;
        }
        // With plain permalinks every address is a query string, so only the settings can tell.
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            return false !== $object->rewrite;
        }
        $sample = get_posts( array(
            'post_type'      => $type,
            'post_status'    => 'publish',
            // Every language: translation plugins narrow a query to the one being viewed.
            'lang'           => '',
            // More than one: a redirect plugin can give a single entry an odd address.
            'posts_per_page' => 3,
            'fields'         => 'ids',
        ) );
        foreach ( $sample as $post_id ) {
            parse_str( (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_QUERY ), $query );
            if ( ! isset( $query['p'] ) && ! isset( $query['post_type'] ) && ! ( $object->query_var && isset( $query[ $object->query_var ] ) ) ) {
                return true;
            }
        }
        return empty( $sample );
    }

    /**
     * Remove what was learned from a page the owner just took down. Hooked to save_post, which
     * covers trash, draft, private, scheduled and password, one page or many.
     *
     * Read again, not taken from the hook: another plugin can publish the page inside the same save.
     * A page that cannot be read removes nothing, since that can be a failed lookup.
     */
    public static function on_post_saved( $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post || 'revision' === $post->post_type || self::is_public_post( $post ) ) {
            return;
        }
        // Stops a sync that is part way through this page.
        delete_transient( 'sitestaffr_sync_' . $post_id );
        if ( self::delete_post_chunks( $post_id ) > 0 ) {
            update_post_meta( $post_id, self::TAKEN_DOWN_META, 1 );
        }
    }

    /** Hooked to deleted_post, which also fires for each of a page's revisions. */
    public static function on_post_deleted( $post_id, $post = null ) {
        if ( ! $post instanceof WP_Post || 'revision' !== $post->post_type ) {
            self::delete_post_chunks( $post_id );
        }
    }

    /** Chunks similar to a query embedding, sorted by relevance. */
    public static function search( $query_embedding, $max_results = null, $post_id = null ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // IDs and embeddings only; chunk_text (LONGTEXT) is fetched for the top results.
        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE post_id = %d AND embedding IS NOT NULL AND source != %s AND ' . self::PUBLIC_SQL, $table, $post_id, self::SOURCE_PAGE_CARD, $wpdb->posts )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE embedding IS NOT NULL AND source != %s AND ' . self::PUBLIC_SQL, $table, self::SOURCE_PAGE_CARD, $wpdb->posts )
            );
        }

        if ( empty( $rows ) ) {
            return array();
        }

        $scored = array();
        foreach ( $rows as $row ) {
            $stored_embedding = self::binary_to_vector( $row->embedding );
            if ( empty( $stored_embedding ) ) {
                continue;
            }

            $score = self::cosine_similarity( $query_embedding, $stored_embedding );
            if ( $score >= self::SIMILARITY_THRESHOLD ) {
                $scored[] = array(
                    'id'        => intval( $row->id ),
                    'score'     => round( $score, 4 ),
                    'embedding' => $stored_embedding,
                );
            }
        }

        usort( $scored, function ( $a, $b ) {
            return $b['score'] <=> $a['score'];
        } );

        if ( empty( $scored ) ) {
            return array();
        }

        $limit = $max_results ? intval( $max_results ) : self::MAX_RESULTS;

        // 3x pool for dedup: overlapping pages would otherwise fill every result slot.
        $candidate_count = min( count( $scored ), $limit * 3 );
        $candidates      = array_slice( $scored, 0, $candidate_count );
        unset( $scored );

        $candidate_ids = array_column( $candidates, 'id' );
        $score_map     = array_column( $candidates, 'score', 'id' );
        $placeholders  = implode( ',', array_fill( 0, count( $candidate_ids ), '%d' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a dynamic list of %d tokens built from array_fill; count matches candidate_ids.
        $detail_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, post_id, post_title, chunk_title, chunk_text FROM %i WHERE id IN ({$placeholders})",
                array_merge( array( $table ), $candidate_ids )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $detail_map = array();
        foreach ( $detail_rows as $row ) {
            $detail_map[ intval( $row->id ) ] = $row;
        }

        // Skip chunks redundant with an already-selected result (exact copies and rewordings).
        $dedup_threshold    = 0.85;
        $results            = array();
        $selected_embeddings = array();
        foreach ( $candidates as $candidate ) {
            if ( count( $results ) >= $limit ) {
                break;
            }
            $cid = $candidate['id'];
            if ( ! isset( $detail_map[ $cid ] ) ) {
                continue;
            }

            $is_dup = false;
            foreach ( $selected_embeddings as $selected_emb ) {
                if ( self::cosine_similarity( $candidate['embedding'], $selected_emb ) >= $dedup_threshold ) {
                    $is_dup = true;
                    break;
                }
            }
            if ( $is_dup ) {
                continue;
            }

            $selected_embeddings[] = $candidate['embedding'];
            $row = $detail_map[ $cid ];
            $results[] = array(
                'id'              => $cid,
                'post_id'         => intval( $row->post_id ),
                'post_title'      => $row->post_title,
                'chunk_title'     => ! empty( $row->chunk_title ) ? $row->chunk_title : null,
                'content'         => $row->chunk_text,
                'relevance_score' => $score_map[ $cid ],
                'url'             => self::get_chunk_url( intval( $row->post_id ) ),
            );
        }

        return $results;
    }

    /**
     * Hybrid search: vector ranking preserved, keyword used for recall only.
     *
     * Vector top-K comes first; keyword hits not already in it are appended in keyword rank
     * order. Falls back to pure vector search when $query_text is empty.
     */
    public static function search_hybrid( $query_embedding, $query_text, $max_results = null, $post_id = null ) {
        if ( empty( $query_text ) || ! is_string( $query_text ) ) {
            return self::search( $query_embedding, $max_results, $post_id );
        }

        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        $limit = $max_results ? intval( $max_results ) : self::MAX_RESULTS;
        $per_pass_k = 30;

        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE post_id = %d AND embedding IS NOT NULL AND source != %s AND ' . self::PUBLIC_SQL, $table, $post_id, self::SOURCE_PAGE_CARD, $wpdb->posts )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE embedding IS NOT NULL AND source != %s AND ' . self::PUBLIC_SQL, $table, self::SOURCE_PAGE_CARD, $wpdb->posts )
            );
        }
        $vector_scored = array();
        foreach ( $rows as $row ) {
            $stored = self::binary_to_vector( $row->embedding );
            if ( empty( $stored ) ) continue;
            $score = self::cosine_similarity( $query_embedding, $stored );
            if ( $score >= self::SIMILARITY_THRESHOLD ) {
                $vector_scored[] = array(
                    'id'        => intval( $row->id ),
                    'score'     => round( $score, 4 ),
                    'embedding' => $stored,
                );
            }
        }
        usort( $vector_scored, function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
        $vector_top = array_slice( $vector_scored, 0, $per_pass_k );

        $keyword_top = self::keyword_search( $query_text, $per_pass_k, $post_id );

        // Union fusion, not RRF: RRF can displace a strong vector hit with weaker chunks that share
        // a common keyword. Keyword hits only surface what vector missed; they never re-rank vector's picks.
        $score_map     = array(); // id => cosine score
        $embedding_map = array(); // id => embedding (for dedup)
        foreach ( $vector_top as $cand ) {
            $score_map[ $cand['id'] ]     = $cand['score'];
            $embedding_map[ $cand['id'] ] = $cand['embedding'];
        }
        $keyword_only_ids = array();
        foreach ( $keyword_top as $kid ) {
            if ( ! isset( $score_map[ $kid ] ) ) {
                $keyword_only_ids[] = $kid;
            }
        }
        $ordered_ids = array_merge( array_column( $vector_top, 'id' ), $keyword_only_ids );
        if ( empty( $ordered_ids ) ) {
            return array();
        }

        $candidate_ids = array_slice( $ordered_ids, 0, $limit * 3 );

        // Keyword-only ids need an embedding and cosine so dedup and relevance_score stay consistent.
        $missing_ids = array_values( array_filter( $candidate_ids, function ( $id ) use ( $embedding_map ) {
            return ! isset( $embedding_map[ $id ] );
        } ) );
        if ( ! empty( $missing_ids ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $missing_ids ), '%d' ) );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $emb_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, embedding FROM %i WHERE id IN ({$placeholders})",
                    array_merge( array( $table ), $missing_ids )
                )
            );
            // phpcs:enable
            foreach ( $emb_rows as $er ) {
                $id  = intval( $er->id );
                $emb = self::binary_to_vector( $er->embedding );
                $embedding_map[ $id ] = $emb;
                if ( ! isset( $score_map[ $id ] ) && ! empty( $emb ) ) {
                    $score_map[ $id ] = round( self::cosine_similarity( $query_embedding, $emb ), 4 );
                }
            }
        }

        $placeholders = implode( ',', array_fill( 0, count( $candidate_ids ), '%d' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $detail_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, post_id, post_title, chunk_title, chunk_text FROM %i WHERE id IN ({$placeholders})",
                array_merge( array( $table ), $candidate_ids )
            )
        );
        // phpcs:enable
        $detail_map = array();
        foreach ( $detail_rows as $row ) {
            $detail_map[ intval( $row->id ) ] = $row;
        }

        // 0.95, not the 0.85 of vector-only search: sibling chunks on one page (e.g. pricing
        // options sharing a template) cluster ~0.88-0.93 and must not collapse into one.
        $dedup_threshold = 0.95;
        $results = array();
        $selected_embeddings = array();
        foreach ( $candidate_ids as $cid ) {
            if ( count( $results ) >= $limit ) break;
            if ( ! isset( $detail_map[ $cid ] ) ) continue;
            $emb = isset( $embedding_map[ $cid ] ) ? $embedding_map[ $cid ] : null;
            if ( $emb ) {
                $is_dup = false;
                foreach ( $selected_embeddings as $sel ) {
                    if ( self::cosine_similarity( $emb, $sel ) >= $dedup_threshold ) {
                        $is_dup = true;
                        break;
                    }
                }
                if ( $is_dup ) continue;
                $selected_embeddings[] = $emb;
            }
            $row       = $detail_map[ $cid ];
            $cos       = isset( $score_map[ $cid ] ) ? $score_map[ $cid ] : 0.0;
            $results[] = array(
                'id'              => $cid,
                'post_id'         => intval( $row->post_id ),
                'post_title'      => $row->post_title,
                'chunk_title'     => ! empty( $row->chunk_title ) ? $row->chunk_title : null,
                'content'         => $row->chunk_text,
                'relevance_score' => $cos,
                'vector_score'    => $cos,
                'url'             => self::get_chunk_url( intval( $row->post_id ) ),
            );
        }

        // Diagnostic (temporary): pre-fusion top 10 of each pass; see $last_debug_passes.
        $debug_v_ids = array_slice( array_column( $vector_top, 'id' ), 0, 10 );
        $debug_k_ids = array_slice( $keyword_top, 0, 10 );
        $debug_all_ids = array_values( array_unique( array_merge( $debug_v_ids, $debug_k_ids ) ) );
        $debug_title_map = array();
        if ( ! empty( $debug_all_ids ) ) {
            $ph = implode( ',', array_fill( 0, count( $debug_all_ids ), '%d' ) );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $drows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, chunk_title FROM %i WHERE id IN ({$ph})",
                    array_merge( array( $table ), $debug_all_ids )
                )
            );
            // phpcs:enable
            foreach ( $drows as $dr ) {
                $debug_title_map[ intval( $dr->id ) ] = $dr->chunk_title;
            }
        }
        $debug_vector = array();
        foreach ( array_slice( $vector_top, 0, 10 ) as $i => $cand ) {
            $id = $cand['id'];
            $debug_vector[] = array(
                'rank'   => $i + 1,
                'id'     => $id,
                'title'  => isset( $debug_title_map[ $id ] ) ? $debug_title_map[ $id ] : null,
                'cosine' => $cand['score'],
            );
        }
        $debug_keyword = array();
        foreach ( $debug_k_ids as $i => $kid ) {
            $debug_keyword[] = array(
                'rank'  => $i + 1,
                'id'    => $kid,
                'title' => isset( $debug_title_map[ $kid ] ) ? $debug_title_map[ $kid ] : null,
            );
        }
        self::$last_debug_passes = array(
            'vector_top_n'  => count( $vector_top ),
            'keyword_top_n' => count( $keyword_top ),
            'vector'        => $debug_vector,
            'keyword'       => $debug_keyword,
        );

        return $results;
    }

    /** Keyword pass for hybrid search: chunk ids in relevance order. FULLTEXT, else tokenized LIKE. */
    private static function keyword_search( $query_text, $limit, $post_id = null ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        $cleaned = trim( preg_replace( '/\s+/', ' ', $query_text ) );
        if ( strlen( $cleaned ) < 2 ) return array();

        // FULLTEXT may be unavailable (missing index, wrong engine); swallow the error and fall back.
        $suppress_previous = $wpdb->suppress_errors( true );
        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id FROM %i
                 WHERE post_id = %d AND source != %s AND ' . self::PUBLIC_SQL . ' AND MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
                 ORDER BY MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
                 LIMIT %d',
                    $table, $post_id, self::SOURCE_PAGE_CARD, $wpdb->posts, $cleaned, $cleaned, $limit
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id FROM %i
                 WHERE source != %s AND ' . self::PUBLIC_SQL . ' AND MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
                 ORDER BY MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
                 LIMIT %d',
                    $table, self::SOURCE_PAGE_CARD, $wpdb->posts, $cleaned, $cleaned, $limit
                )
            );
        }
        $wpdb->suppress_errors( $suppress_previous );

        if ( is_array( $rows ) && ! empty( $rows ) ) {
            return array_map( function ( $r ) { return intval( $r->id ); }, $rows );
        }

        $tokens = array_filter( preg_split( '/\W+/', mb_strtolower( $cleaned ) ), function ( $t ) {
            return strlen( $t ) >= 3;
        } );
        $tokens = array_slice( array_values( array_unique( $tokens ) ), 0, 6 );
        if ( empty( $tokens ) ) return array();

        // ⚠️ Bind values in the order the placeholders appear in the SQL: LIKE terms (SELECT),
        // table, WHERE values, limit. Any other order binds a search term as the table name.
        $score_sql = array();
        $params    = array();
        foreach ( $tokens as $t ) {
            $like = '%' . $wpdb->esc_like( $t ) . '%';
            $score_sql[] = '(CASE WHEN LOWER(CONCAT_WS(" ", chunk_title, chunk_text)) LIKE %s THEN 1 ELSE 0 END)';
            $params[] = $like;
        }
        $score_expr = '(' . implode( ' + ', $score_sql ) . ')';

        $params[] = $table;
        if ( $post_id ) {
            $where_clause = 'WHERE post_id = %d AND source != %s AND ' . self::PUBLIC_SQL . ' HAVING hits > 0';
            $params[]     = $post_id;
        } else {
            $where_clause = 'WHERE source != %s AND ' . self::PUBLIC_SQL . ' HAVING hits > 0';
        }
        $params[] = self::SOURCE_PAGE_CARD;
        $params[] = $wpdb->posts;
        $params[] = $limit;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, {$score_expr} AS hits FROM %i {$where_clause} ORDER BY hits DESC LIMIT %d",
                $params
            )
        );
        // phpcs:enable
        if ( ! is_array( $rows ) ) return array();
        return array_map( function ( $r ) { return intval( $r->id ); }, $rows );
    }

    /**
     * Chunks for a specific post; used at session start for current-page context.
     *
     * The browser names the page, so one a visitor cannot open returns nothing. $any_status is for
     * the owner's own Knowledge screen.
     */
    public static function get_chunks_for_post( $post_id, $limit = 8, $any_status = false ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        if ( ! $any_status && (int) $post_id > 0 && ! self::is_public_page( get_post( $post_id ) ) ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, post_id, post_title, chunk_title, chunk_text, source, hit_count FROM %i WHERE post_id = %d AND source != %s ORDER BY chunk_index ASC LIMIT %d',
                $table,
                $post_id,
                self::SOURCE_PAGE_CARD,
                $limit
            )
        );

        if ( empty( $rows ) ) {
            return array();
        }

        $chunks = array();
        foreach ( $rows as $row ) {
            $chunks[] = array(
                'id'          => intval( $row->id ),
                'post_id'     => intval( $row->post_id ),
                'post_title'  => $row->post_title,
                'chunk_title' => ! empty( $row->chunk_title ) ? $row->chunk_title : null,
                'content'     => $row->chunk_text,
                'source'      => $row->source,
                'hit_count'   => intval( $row->hit_count ),
            );
        }

        return $chunks;
    }

    /** Whether any knowledge chunks exist. */
    public static function has_knowledge() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) );
    }

    /** All synced chunk text grouped by page ("PAGE: Home" then its chunks), for the AI model. */
    public static function get_all_synced_chunks_as_text() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT post_title, chunk_text FROM %i WHERE chunk_text IS NOT NULL AND source != %s AND ' . self::PUBLIC_SQL . ' ORDER BY post_title ASC, chunk_index ASC',
                $table,
                self::SOURCE_PAGE_CARD,
                $wpdb->posts
            )
        );

        if ( empty( $rows ) ) {
            return '';
        }

        $output        = '';
        $current_title = null;
        foreach ( $rows as $row ) {
            if ( $row->post_title !== $current_title ) {
                if ( null !== $current_title ) {
                    $output .= "\n";
                }
                $output       .= 'PAGE: ' . $row->post_title . "\n";
                $current_title = $row->post_title;
            }
            $output .= $row->chunk_text . "\n";
        }

        return $output;
    }

    /** Relative permalink for a chunk's source post, or null when there is none a visitor can open. */
    private static function get_chunk_url( $post_id ) {
        if ( $post_id <= 0 || ! self::is_open_type( get_post_type( $post_id ) ) ) {
            return null;
        }
        $permalink = get_permalink( $post_id );
        return $permalink ? wp_make_link_relative( $permalink ) : null;
    }

    /**
     * Retrieve page cards for this turn, the navigation lane.
     *
     * Kept apart from search()/search_hybrid() so cards never compete with content chunks for
     * answer space. A keyword floor keeps a card whose embedding failed reachable.
     */
    public static function search_cards( $query_embedding, $query_text, $limit = 3 ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT id, post_id, post_title, post_type, chunk_text, embedding FROM %i WHERE source = %s AND ' . self::PUBLIC_SQL,
            $table, self::SOURCE_PAGE_CARD, $wpdb->posts
        ) );
        $rows = array_filter( (array) $rows, function ( $row ) { return is_post_type_viewable( $row->post_type ); } );
        if ( empty( $rows ) ) {
            return array();
        }

        $cleaned = trim( preg_replace( '/\s+/', ' ', (string) $query_text ) );
        $tokens  = array_filter( preg_split( '/\W+/', mb_strtolower( $cleaned ) ), function ( $t ) {
            return strlen( $t ) >= 3;
        } );

        $scored = array();
        foreach ( $rows as $row ) {
            $score = 0.0;

            if ( ! empty( $row->embedding ) ) {
                $vec = self::binary_to_vector( $row->embedding );
                if ( ! empty( $vec ) ) {
                    $score = self::cosine_similarity( $query_embedding, $vec );
                }
            }

            // Keyword floor. Matches WHOLE WORDS: a substring match scores "cat" against
            // "Locations", clearing the middleware's floor.
            if ( ! empty( $tokens ) ) {
                $hay  = ' ' . preg_replace( '/[^a-z0-9]+/', ' ', mb_strtolower( $row->post_title . ' ' . $row->chunk_text ) ) . ' ';
                $hay  = preg_replace( '/\s+/', ' ', $hay );
                $hits = 0;
                foreach ( $tokens as $t ) {
                    if ( false !== strpos( $hay, ' ' . $t . ' ' ) ) {
                        $hits++;
                    }
                }
                $keyword_score = $hits / max( 1, count( $tokens ) );
                $score         = max( $score, $keyword_score * self::CARD_KEYWORD_WEIGHT );
            }

            // Title match: the strongest navigation signal, which body-token averaging buries
            // (the visitor says "pictures", the card says "photographs").
            // Needs at least TWO meaningful title tokens, so a generic one-word title cannot
            // ride this path ("tell me about your pricing" would link the About page).
            $title_tokens = array_values( array_filter(
                preg_split( '/\W+/', mb_strtolower( (string) $row->post_title ) ),
                function ( $t ) {
                    return strlen( $t ) >= 3;
                }
            ) );
            if ( count( $title_tokens ) >= 2 && ! empty( $tokens ) ) {
                // The title's words must appear TOGETHER as a phrase: "all tokens present" is trivially
                // met by a title of common words ("Before & After" matching any sentence using both).
                $positions = array();
                foreach ( $title_tokens as $tt ) {
                    $at = array_search( $tt, $tokens, true );
                    if ( false === $at ) {
                        $positions = array();
                        break;
                    }
                    $positions[] = (int) $at;
                }

                if ( ! empty( $positions ) ) {
                    $span = max( $positions ) - min( $positions );
                    if ( $span <= count( $title_tokens ) + self::CARD_TITLE_SLACK ) {
                        $score = max( $score, self::CARD_TITLE_SCORE );
                    }
                }
            }

            // Stored as "Title — sentence"; the block renders the title, so return the sentence only.
            $summary = $row->chunk_text;
            $dash    = strpos( $summary, ' — ' );
            if ( false !== $dash ) {
                $summary = substr( $summary, $dash + strlen( ' — ' ) );
            }

            $scored[] = array(
                'post_id'         => (int) $row->post_id,
                'title'           => $row->post_title,
                'url'             => self::get_chunk_url( (int) $row->post_id ),
                'summary'         => $summary,
                'relevance_score' => (float) $score,
            );
        }

        usort( $scored, function ( $a, $b ) {
            if ( $a['relevance_score'] === $b['relevance_score'] ) {
                return 0;
            }
            return ( $a['relevance_score'] < $b['relevance_score'] ) ? 1 : -1;
        } );

        return array_slice( $scored, 0, max( 1, (int) $limit ) );
    }

    /** Rename it when the rules for the list change, so an updated site does not serve the old list. */
    const SITE_PAGES_CACHE = 'sitestaffr_site_pages_v3';

    /**
     * Pages a visitor can open, as a lightweight navigation map for the assistant.
     * Cached as a transient (1 hour) and cleared on post save.
     *
     * One list per visitor language: the cap would let one language crowd the others out of a shared one.
     */
    public static function get_site_pages( $limit = 100 ) {
        $lang   = class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::polylang_slug() : '';
        $cached = get_transient( self::site_pages_key( $lang ) );
        if ( false !== $cached ) {
            return $cached;
        }

        $query = array(
            'post_type'      => self::get_listed_post_types(),
            'post_status'    => 'publish',
            'has_password'   => false,
            // Narrowed below instead: Polylang's own filter also drops content that has no language.
            'lang'           => '',
            'posts_per_page' => $limit,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'fields'         => 'ids',
        );
        $posts = '' === $lang ? array() : get_posts( $query + array(
            'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- once an hour per language.
                // Nested: Polylang narrows a query whose top level is OR to the language alone.
                array(
                    'relation' => 'OR',
                    array( 'taxonomy' => 'language', 'field' => 'slug', 'terms' => $lang ),
                    array( 'taxonomy' => 'language', 'operator' => 'NOT EXISTS' ),
                ),
            ),
        ) );
        if ( empty( $posts ) ) {
            $posts = get_posts( $query );
        }

        $pages = array();
        foreach ( $posts as $post_id ) {
            $pages[] = array(
                'title' => get_the_title( $post_id ),
                'url'   => wp_make_link_relative( get_permalink( $post_id ) ),
            );
        }

        // Never cache an empty directory: the middleware reads "no sitePages" as "this site cannot
        // link at all" and drops page URLs from the prompt, so one empty result (e.g. a query run
        // before post types registered) would disable every page link for an hour.
        if ( ! empty( $pages ) ) {
            set_transient( self::site_pages_key( $lang ), $pages, HOUR_IN_SECONDS );
        }
        return $pages;
    }

    private static function site_pages_key( $lang ) {
        return self::SITE_PAGES_CACHE . ( '' === $lang ? '' : '_' . $lang );
    }

    /** Clear the site pages cache, every language. Hooked to save_post and deleted_post. */
    public static function clear_site_pages_cache() {
        $langs = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
        foreach ( array_merge( array( '' ), $langs ) as $lang ) {
            delete_transient( self::site_pages_key( $lang ) );
        }
    }

    /**
     * Narrow a list of post IDs to those the agent has not read a current copy of: no synced
     * chunks, or changed after the newest chunk. Page-card rows are excluded, since a card exists
     * for every published page and would report a whole site as indexed.
     *
     * The timestamp alone misses page builders that never move `post_modified`; a bounded
     * content-hash pass covers that (see verify_by_content_hash()).
     */
    public static function filter_post_ids_needing_index( $post_ids ) {
        global $wpdb;

        $post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );
        if ( empty( $post_ids ) ) {
            return array();
        }

        $table        = SiteStaffr_Database::get_knowledge_table();
        $placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin-owned table with no core API; the caller caches the result.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders, built from a count of intval-mapped IDs; every value is passed to prepare().
                "SELECT k.post_id, MAX(k.synced_at) AS last_synced, p.post_modified
                 FROM %i k
                 INNER JOIN %i p ON p.ID = k.post_id
                 WHERE k.post_id IN ({$placeholders})
                 AND k.source != %s
                 GROUP BY k.post_id, p.post_modified",
                array_merge( array( $table, $wpdb->posts ), $post_ids, array( self::SOURCE_PAGE_CARD ) )
            )
        );

        $current = array();
        foreach ( (array) $rows as $row ) {
            if ( strtotime( (string) $row->post_modified ) <= strtotime( (string) $row->last_synced ) ) {
                $current[ (int) $row->post_id ] = (string) $row->last_synced;
            }
        }

        // Anything the timestamp calls current still has to prove it; failures rejoin the list.
        foreach ( self::verify_by_content_hash( $current ) as $drifted_id ) {
            unset( $current[ $drifted_id ] );
        }

        return array_values( array_filter( $post_ids, function ( $id ) use ( $current ) {
            return ! isset( $current[ $id ] );
        } ) );
    }

    /**
     * Content hash of what the agent would actually read from a post: the SAME extraction the
     * chunker indexes. Rendering costs no API call; embedding only happens when the hash changes.
     */
    public static function compute_content_hash( $post_id ) {
        if ( ! class_exists( 'SiteStaffr_Content_Chunker' ) ) {
            return '';
        }

        $text = SiteStaffr_Content_Chunker::extract_content( (int) $post_id, false );
        $text = is_string( $text ) ? trim( $text ) : '';

        return '' === $text ? '' : md5( $text );
    }

    /**
     * Record the content hash for a post whose sync just COMPLETED. Never call this when chunks
     * are merely staged: a hash for unindexed content would make the post look verified.
     */
    public static function record_content_hash( $post_id ) {
        $hash = self::compute_content_hash( $post_id );
        if ( '' !== $hash ) {
            update_post_meta( (int) $post_id, self::CONTENT_HASH_META, $hash );
        }
    }

    /**
     * Re-read a bounded slice of the "current" posts and report which ones drifted.
     *
     * Bounded because it renders each page; oldest-verified-first rotates through the site.
     * A post with NO stored hash is backfilled and treated as current, otherwise every page
     * on every existing site would be re-embedded.
     *
     * @param array<int,string> $current post_id => last_synced, posts the timestamp calls current.
     * @return int[] Post IDs whose stored content hash no longer matches.
     */
    private static function verify_by_content_hash( $current ) {
        if ( empty( $current ) ) {
            return array();
        }

        /**
         * Cap on how many pages one pass will re-read.
         *
         * @param int $limit Number of posts to verify per pass.
         */
        $limit = (int) apply_filters( 'sitestaffr_content_hash_verify_limit', 25 );
        if ( $limit <= 0 ) {
            return array();
        }

        asort( $current ); // Oldest first, so the pass rotates.

        $drifted = array();
        $checked = 0;

        foreach ( array_keys( $current ) as $post_id ) {
            if ( $checked >= $limit ) {
                break;
            }
            ++$checked;

            $hash = self::compute_content_hash( $post_id );
            if ( '' === $hash ) {
                continue;
            }

            $stored = (string) get_post_meta( $post_id, self::CONTENT_HASH_META, true );

            if ( '' === $stored ) {
                update_post_meta( $post_id, self::CONTENT_HASH_META, $hash );
                continue;
            }

            if ( ! hash_equals( $stored, $hash ) ) {
                $drifted[] = (int) $post_id;
            }
        }

        return $drifted;
    }

    /** Knowledge sync stats: total_chunks, total_posts, last_synced. */
    public static function get_stats() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // Page cards are a directory, not synced content; counting them would make the
        // "Nothing synced" empty state unreachable.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_chunks = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source != %s', $table, self::SOURCE_PAGE_CARD ) );
        // Hand-added facts (post_id 0) are not pages; they still count as chunks above.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_posts = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i WHERE source != %s AND post_id != 0', $table, self::SOURCE_PAGE_CARD ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $last_synced = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(synced_at) FROM %i WHERE source != %s', $table, self::SOURCE_PAGE_CARD ) );

        return array(
            'total_chunks' => $total_chunks,
            'total_posts'  => $total_posts,
            'last_synced'  => $last_synced,
        );
    }

    /**
     * Top knowledge sections by retrieval hit count.
     * @return array<int,array{post_title:string,chunk_title:string,hit_count:int}>
     */
    public static function get_top_chunks( $limit = 5 ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        $limit = max( 1, absint( $limit ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT post_title, chunk_title, hit_count FROM %i
                 WHERE hit_count > 0
                 ORDER BY hit_count DESC
                 LIMIT %d',
                $table,
                $limit
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /** Cosine similarity between two vectors (-1 to 1). */
    public static function cosine_similarity( $a, $b ) {
        $dot    = 0.0;
        $norm_a = 0.0;
        $norm_b = 0.0;
        $count  = min( count( $a ), count( $b ) );

        for ( $i = 0; $i < $count; $i++ ) {
            $dot    += $a[ $i ] * $b[ $i ];
            $norm_a += $a[ $i ] * $a[ $i ];
            $norm_b += $b[ $i ] * $b[ $i ];
        }

        $denominator = sqrt( $norm_a ) * sqrt( $norm_b );
        if ( $denominator < 1e-10 ) {
            return 0.0;
        }

        return $dot / $denominator;
    }

    /** Pack a float array into binary for storage. */
    public static function vector_to_binary( $vector ) {
        return pack( 'f*', ...$vector );
    }

    /** Unpack binary back into a float array. */
    public static function binary_to_vector( $binary ) {
        if ( empty( $binary ) ) {
            return array();
        }
        return array_values( unpack( 'f*', $binary ) );
    }

    /** Increment hit_count for chunks returned in search results. */
    public static function increment_hit_counts( $chunk_ids ) {
        if ( empty( $chunk_ids ) ) {
            return;
        }
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        $ids = array_map( 'intval', $chunk_ids );
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET hit_count = hit_count + 1 WHERE id IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are safe %d fill
                array_merge( array( $table ), $ids )
            )
        );
    }

    /** Top chunks ranked by search frequency (hot knowledge). */
    public static function get_hot_chunks( $limit = 5, $exclude = array() ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        $exclude_clause = '';
        $params = array( $table, $wpdb->posts );
        if ( ! empty( $exclude ) ) {
            $exclude_ids = array_map( 'intval', $exclude );
            $placeholders = implode( ',', array_fill( 0, count( $exclude_ids ), '%d' ) );
            $exclude_clause = " AND id NOT IN ($placeholders)"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $params = array_merge( $params, $exclude_ids );
        }
        $params[] = $limit;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $results = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $wpdb->prepare(
                "SELECT id, post_title, chunk_text, hit_count FROM %i WHERE hit_count > 0 AND " . self::PUBLIC_SQL . "{$exclude_clause} ORDER BY hit_count DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $params
            ),
            ARRAY_A
        );

        return is_array( $results ) ? $results : array();
    }

    /** Count hand-added knowledge entries (source = manual). */
    public static function count_manual_chunks() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', $table, 'manual' )
        );
    }

    /**
     * Insert a manual knowledge chunk.
     *
     * @param int $post_id WordPress post ID (0 for standalone).
     * @return int|false Inserted row ID or false on error.
     */
    public static function insert_manual_chunk( $post_id, $title, $text ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $max_index = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT MAX(chunk_index) FROM %i WHERE post_id = %d',
                $table,
                $post_id
            )
        );
        $next_index = is_null( $max_index ) ? 0 : ( (int) $max_index + 1 );

        $post_type = 'manual';
        if ( $post_id > 0 ) {
            $post = get_post( $post_id );
            $post_type = $post ? $post->post_type : 'manual';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert(
            $table,
            array(
                'post_id'     => $post_id,
                'post_title'  => $title,
                'post_type'   => $post_type,
                'chunk_index' => $next_index,
                'chunk_text'  => $text,
                'embedding'   => null,
                'source'      => 'manual',
                'hit_count'   => 0,
                'synced_at'   => current_time( 'mysql', true ),
            ),
            array( '%d', '%s', '%s', '%d', '%s', null, '%s', '%d', '%s' )
        );

        return false !== $result ? $wpdb->insert_id : false;
    }

    /**
     * The standalone facts the owner added (post 0, source manual), newest first.
     *
     * @since 1.73.1
     * @param int $limit Most rows.
     * @return array<int,array{id:int,post_title:string,content:string}>
     */
    public static function get_manual_facts( $limit ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, post_title, chunk_text FROM %i WHERE post_id = 0 AND source = %s ORDER BY id DESC LIMIT %d',
                $table,
                'manual',
                (int) $limit
            )
        );
        $out = array();
        foreach ( (array) $rows as $row ) {
            $out[] = array(
                'id'         => (int) $row->id,
                'post_title' => (string) $row->post_title,
                'content'    => (string) $row->chunk_text,
            );
        }
        return $out;
    }

    /**
     * How many standalone facts there are, however many get_manual_facts() lists.
     *
     * @since 1.73.1
     * @return int
     */
    public static function count_manual_facts() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_id = 0 AND source = %s', $table, 'manual' )
        );
    }

    /**
     * One standalone fact by id; null when that id is not one (a page's chunk, or gone).
     *
     * @since 1.73.1
     * @param int $chunk_id Id.
     * @return array{id:int,post_title:string,content:string}|null
     */
    public static function get_manual_fact( $chunk_id ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, post_title, chunk_text FROM %i WHERE id = %d AND post_id = 0 AND source = %s',
                $table,
                (int) $chunk_id,
                'manual'
            )
        );
        if ( ! $row ) {
            return null;
        }
        return array(
            'id'         => (int) $row->id,
            'post_title' => (string) $row->post_title,
            'content'    => (string) $row->chunk_text,
        );
    }

    /** Delete a manual chunk by ID; the source guard means auto chunks can never be deleted here. */
    public static function delete_manual_chunk( $chunk_id ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->delete(
            $table,
            array(
                'id'     => $chunk_id,
                'source' => 'manual',
            ),
            array( '%d', '%s' )
        );
        return false !== $result && $result > 0;
    }
}
