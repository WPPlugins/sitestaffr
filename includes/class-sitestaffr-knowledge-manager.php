<?php
/**
 * Database operations for RAG knowledge chunks and embeddings.
 *
 * @since 1.7.0
 */
class SiteStaffr_Knowledge_Manager {

    /**
     * Page cards live in the same table as content chunks but are a SEPARATE
     * retrieval lane: they say where a page is, never what it says. Every
     * content query excludes them and every card query requires them, so the
     * separation is enforced in SQL rather than by convention.
     *
     * The `source` column is VARCHAR(10); this value must stay within it.
     */
    const SOURCE_PAGE_CARD = 'page_card';

    /**
     * Post meta holding the hash of the content last indexed for a post.
     *
     * Exists because `post_modified` is not a reliable change signal: page builders
     * that keep content outside `post_content` (Slider Revolution) never move it, so
     * a page could drift arbitrarily far from what the agent had read while the
     * Knowledge screen kept reporting `Synced`.
     *
     * Written only when a sync COMPLETES, and deleted with the post by WordPress.
     */
    const CONTENT_HASH_META = '_sitestaffr_content_hash';

    /**
     * Card scoring weights. Kept together because they are calibrated against
     * each other and against the middleware's 0.35 card floor.
     *
     * Live reference cosines from the 2026-08-12 incident: 0.427 top, 0.350
     * tenth. A full word overlap must be able to clear the floor for a card with
     * no embedding, without a partial overlap outranking a real semantic match.
     */
    const CARD_KEYWORD_WEIGHT = 0.5;
    /** A title phrase found in the question is the strongest navigation signal. */
    const CARD_TITLE_SCORE    = 0.9;
    /** Words allowed between the title's first and last token in the question. */
    const CARD_TITLE_SLACK    = 2;

    const SIMILARITY_THRESHOLD = 0.20;
    const MAX_RESULTS          = 5;

    /**
     * Diagnostic: populated by search_hybrid() with top 10 vector-pass and top 10 keyword-pass
     * results (id, chunk_title, score/rank) before fusion. Read by REST handler to attach to
     * the response for debugging retrieval mismatches. TEMPORARY — remove once root cause found.
     */
    public static $last_debug_passes = null;

    /**
     * Save chunks with embeddings for a post.
     * Deletes existing chunks for the post first (re-sync).
     *
     * @param int   $post_id WordPress post ID.
     * @param array $chunks  Array of arrays with keys: post_title, post_type, chunk_index, text, embedding.
     * @return int Number of chunks inserted.
     */
    public static function save_chunks( $post_id, $chunks ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // Delete existing CONTENT chunks for this post. Page cards share this
        // table under source='page_card' and belong to a different lifecycle
        // (publish/update/trash), so a content re-sync must not touch them —
        // it used to delete by post_id alone and silently wiped the card.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare(
            'DELETE FROM %i WHERE post_id = %d AND source != %s',
            $table, $post_id, self::SOURCE_PAGE_CARD
        ) );

        $inserted = 0;
        foreach ( $chunks as $chunk ) {
            $embedding_binary = isset( $chunk['embedding'] ) ? self::vector_to_binary( $chunk['embedding'] ) : null;

            // Use UNHEX() for binary embedding — wpdb %s escaping corrupts raw binary.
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

        // Update post meta with sync timestamp.
        update_post_meta( $post_id, '_sitestaffr_knowledge_synced', current_time( 'mysql' ) );

        return $inserted;
    }

    /**
     * Insert a single chunk with its embedding.
     * Does NOT delete existing chunks — caller is responsible for cleanup.
     *
     * @param int   $post_id WordPress post ID.
     * @param array $chunk   Array with keys: post_title, post_type, chunk_index, text, embedding.
     * @return bool True on success.
     */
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

    /**
     * Delete auto-synced chunks for a post. Manual chunks are preserved.
     *
     * @param int $post_id WordPress post ID.
     * @return int|false Number of rows deleted or false on error.
     */
    public static function delete_post_chunks( $post_id ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        // Only delete auto-synced chunks. Manual chunks are preserved.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE post_id = %d AND source = 'auto'",
                $table,
                $post_id
            )
        );
        // Only clear the synced meta if no CONTENT chunks remain (auto or manual).
        // A page card is not content and must not keep a page reading as Synced
        // after its content was removed — the Manage-pages list shows that meta.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $remaining = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE post_id = %d AND source != %s',
                $table,
                $post_id,
                self::SOURCE_PAGE_CARD
            )
        );
        if ( 0 === (int) $remaining ) {
            delete_post_meta( $post_id, '_sitestaffr_knowledge_synced' );
        }
        return $result;
    }

    /**
     * Search for chunks similar to a query embedding.
     *
     * @param array $query_embedding Float array (1536 dimensions).
     * @return array Matched chunks with relevance_score, sorted by relevance.
     */
    public static function search( $query_embedding, $max_results = null, $post_id = null ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // Phase 1: Load only IDs and embeddings for similarity computation.
        // Avoids loading chunk_text (LONGTEXT) for every row — only fetched for top results.
        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE post_id = %d AND embedding IS NOT NULL AND source != %s', $table, $post_id, self::SOURCE_PAGE_CARD )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE embedding IS NOT NULL AND source != %s', $table, self::SOURCE_PAGE_CARD )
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

        // Sort by relevance descending and take top N.
        usort( $scored, function ( $a, $b ) {
            return $b['score'] <=> $a['score'];
        } );

        if ( empty( $scored ) ) {
            return array();
        }

        $limit = $max_results ? intval( $max_results ) : self::MAX_RESULTS;

        // Fetch a larger candidate pool for deduplication (3× limit).
        // Multiple pages often have overlapping content — without dedup, duplicate
        // chunks eat all result slots and crowd out genuinely different answers.
        $candidate_count = min( count( $scored ), $limit * 3 );
        $candidates      = array_slice( $scored, 0, $candidate_count );
        unset( $scored ); // Free embeddings for non-candidate chunks.

        // Phase 2: Load full data for the candidate pool.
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

        // Build lookup by id for ordered iteration.
        $detail_map = array();
        foreach ( $detail_rows as $row ) {
            $detail_map[ intval( $row->id ) ] = $row;
        }

        // Phase 3: Embedding-based deduplication — skip chunks that are semantically
        // redundant with an already-selected result. Uses cosine similarity between
        // candidate embeddings (> 0.85 = near-duplicate). Handles both exact copies
        // across pages AND semantically similar but differently-worded content
        // (e.g., 20 medical pages all describing the same procedure differently).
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

            // Compare this candidate's embedding against all already-selected embeddings.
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
     * Vector top-K (ordered by cosine) comes first; keyword hits not already in the
     * vector set are appended in keyword rank order. This avoids RRF's failure mode
     * where a strong vector hit gets displaced by weaker chunks that happen to appear
     * in both lists.
     *
     * When $query_text is empty, falls back to pure vector search.
     * When FULLTEXT index is unavailable (older MySQL), falls back to LIKE tokens.
     *
     * @param array  $query_embedding Vector of floats.
     * @param string $query_text      Raw visitor query text for keyword matching.
     * @param int|null $max_results   Max results to return.
     * @return array
     */
    public static function search_hybrid( $query_embedding, $query_text, $max_results = null, $post_id = null ) {
        if ( empty( $query_text ) || ! is_string( $query_text ) ) {
            return self::search( $query_embedding, $max_results, $post_id );
        }

        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();
        $limit = $max_results ? intval( $max_results ) : self::MAX_RESULTS;
        $per_pass_k = 30;

        // --- Vector pass: reuse embedding-only load + cosine scoring. ---
        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE post_id = %d AND embedding IS NOT NULL AND source != %s', $table, $post_id, self::SOURCE_PAGE_CARD )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, embedding FROM %i WHERE embedding IS NOT NULL AND source != %s', $table, self::SOURCE_PAGE_CARD )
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

        // --- Keyword pass: MySQL FULLTEXT; fallback to LIKE tokens if FT unavailable. ---
        $keyword_top = self::keyword_search( $query_text, $per_pass_k, $post_id );

        // --- Union fusion: vector order preserved, keyword-only appended for recall. ---
        // Why not RRF: RRF rewards any chunk appearing in both lists, which can displace
        // a strong vector hit with weaker chunks that share a common keyword. Union-append
        // guarantees vector's top picks stay on top; keyword's role is to surface chunks
        // vector missed, not to re-rank the ones vector found.
        $score_map     = array(); // id => cosine score
        $embedding_map = array(); // id => embedding vector (for dedup)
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

        // Take 3× limit as candidate pool for semantic dedup.
        $candidate_ids = array_slice( $ordered_ids, 0, $limit * 3 );

        // Fetch embeddings for keyword-only ids we don't have cached; compute their cosine
        // so dedup and relevance_score work consistently across vector + keyword-only.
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

        // Semantic dedup. Threshold tightened to 0.95 (vs 0.85 for vector-only search)
        // because sibling chunks on a single page (e.g. multiple pricing options that
        // share a template) cluster ~0.88-0.93 cosine and were being collapsed into one.
        // 0.95 still catches true cross-page boilerplate duplicates (which run 0.97-1.0).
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

        // Diagnostic: capture pre-fusion top 10 of each pass so we can see which half
        // surfaced (or missed) a given chunk. Temporary — remove once retrieval bug is solved.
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

    /**
     * Keyword pass for hybrid search. Returns array of chunk ids in relevance order.
     * Tries FULLTEXT NATURAL LANGUAGE MODE first; falls back to tokenized LIKE if FT index is missing.
     *
     * @param string $query_text
     * @param int    $limit
     * @return int[]
     */
    private static function keyword_search( $query_text, $limit, $post_id = null ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        $cleaned = trim( preg_replace( '/\s+/', ' ', $query_text ) );
        if ( strlen( $cleaned ) < 2 ) return array();

        // Try FULLTEXT first. Silently swallow errors (missing index, wrong engine, etc.).
        $suppress_previous = $wpdb->suppress_errors( true );
        if ( $post_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id FROM %i
                 WHERE post_id = %d AND source != %s AND MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
                 ORDER BY MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
                 LIMIT %d',
                    $table, $post_id, self::SOURCE_PAGE_CARD, $cleaned, $cleaned, $limit
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id FROM %i
                 WHERE source != %s AND MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
                 ORDER BY MATCH(chunk_title, chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
                 LIMIT %d',
                    $table, self::SOURCE_PAGE_CARD, $cleaned, $cleaned, $limit
                )
            );
        }
        $wpdb->suppress_errors( $suppress_previous );

        if ( is_array( $rows ) && ! empty( $rows ) ) {
            return array_map( function ( $r ) { return intval( $r->id ); }, $rows );
        }

        // Fallback: tokenized LIKE. Slow but always works. Score by term-hit count.
        $tokens = array_filter( preg_split( '/\W+/', mb_strtolower( $cleaned ) ), function ( $t ) {
            return strlen( $t ) >= 3;
        } );
        $tokens = array_slice( array_values( array_unique( $tokens ) ), 0, 6 );
        if ( empty( $tokens ) ) return array();

        // ⚠️ Values go in the order the placeholders appear in the SQL: the LIKE terms (in the
        // SELECT), then the table, then the WHERE values, then the limit. They were collected as
        // table, source, terms, so the table name was bound to the first LIKE and a search term
        // became the table ("Table '%tek%' doesn't exist", sandbox 2026-10-13). Every search
        // that fell back here came back empty from 1.42.0 on.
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
            $where_clause = 'WHERE post_id = %d AND source != %s HAVING hits > 0';
            $params[]     = $post_id;
        } else {
            $where_clause = 'WHERE source != %s HAVING hits > 0';
        }
        $params[] = self::SOURCE_PAGE_CARD;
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
     * Search for chunks relevant to a specific post (by post_id).
     * Used at session start to get current-page context.
     *
     * @param int $post_id WordPress post ID.
     * @param int $limit   Max chunks to return.
     * @return array Chunks for the given post.
     */
    public static function get_chunks_for_post( $post_id, $limit = 8 ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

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

    /**
     * Check if any knowledge chunks exist in the database.
     *
     * @return bool True if at least one chunk exists.
     */
    public static function has_knowledge() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) );
    }

    /**
     * Get all synced chunk text, grouped by page title.
     *
     * Returns a flat string suitable for sending to the AI model:
     * PAGE: Home
     * [chunk text]
     * [chunk text]
     *
     * PAGE: About
     * [chunk text]
     *
     * @since 1.14.0
     * @return string Concatenated chunk text organized by page, or empty string.
     */
    public static function get_all_synced_chunks_as_text() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT post_title, chunk_text FROM %i WHERE chunk_text IS NOT NULL AND source != %s ORDER BY post_title ASC, chunk_index ASC',
                $table,
                self::SOURCE_PAGE_CARD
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

    /**
     * Relative permalink for a chunk's source post, or null when unresolvable
     * (e.g. manually added chunks without a real post).
     *
     * Lets the AI answer "where can I find X?" with the actual page link.
     *
     * @param int $post_id Source post ID.
     * @return string|null Site-relative URL.
     */
    private static function get_chunk_url( $post_id ) {
        if ( $post_id <= 0 ) {
            return null;
        }
        $permalink = get_permalink( $post_id );
        return $permalink ? wp_make_link_relative( $permalink ) : null;
    }

    /**
     * Retrieve page cards for this turn — the navigation lane.
     *
     * Deliberately separate from search()/search_hybrid(): cards say WHERE a
     * page is, never what it says, and must never compete with content chunks
     * for answer space. Hybrid like the content lane, with a keyword floor so a
     * card whose embedding failed is still reachable by its own words.
     *
     * @param array  $query_embedding Query vector.
     * @param string $query_text      Raw visitor text.
     * @param int    $limit           Max cards to return.
     * @return array List of { post_id, title, url, summary, relevance_score }.
     */
    public static function search_cards( $query_embedding, $query_text, $limit = 3 ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT id, post_id, post_title, chunk_text, embedding FROM %i WHERE source = %s',
            $table, self::SOURCE_PAGE_CARD
        ) );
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

            // Keyword floor: a card with no vector, or a weak one, is still
            // reachable when its own words appear in the question.
            //
            // Matching is on WHOLE WORDS. It used to be strpos, so a one-word
            // question like "cat" scored any card containing that substring —
            // "Locations" — at 0.6, well clear of the middleware's floor.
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

            // Title match — the strongest navigation signal there is, and one
            // that body-token overlap actively buries.
            //
            // A visitor asking "do you have before and after pictures so I can
            // see?" against a page titled "Before & After" is unambiguous, yet
            // it scored 0.225 and fell under the floor: only 3 of 8 query tokens
            // appear in the card, because the card says "photographs" and the
            // visitor said "pictures". Averaging across the body punishes a card
            // for the words the visitor happened not to use.
            //
            // Requires at least TWO meaningful title tokens, so a generic
            // one-word title cannot ride this path — otherwise "tell me about
            // your pricing" would link the About page.
            $title_tokens = array_values( array_filter(
                preg_split( '/\W+/', mb_strtolower( (string) $row->post_title ) ),
                function ( $t ) {
                    return strlen( $t ) >= 3;
                }
            ) );
            if ( count( $title_tokens ) >= 2 && ! empty( $tokens ) ) {
                // The title's words must appear TOGETHER, as a phrase, not merely
                // somewhere in the sentence.
                //
                // "all title tokens present" is trivially satisfied by any
                // two-word title built from common words. It scored
                // "Before & After" 0.9 on "how long before I can exercise, and
                // what should I do after my treatment?" — where before and after
                // are ordinary prepositions eight words apart — while the page
                // that actually answered it scored 0.30 and fell under the floor.
                // Requiring a tight span keeps "before and after pictures" and
                // rejects a sentence that merely happens to contain both words.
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

            // Stored as "Title — sentence"; the block renders the title itself,
            // so hand back the sentence alone or it reads twice.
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

    /**
     * Get all published pages and posts as a lightweight directory.
     *
     * Used by Page Expert Mode to give the AI a navigation map.
     * Cached as a transient (1 hour) and cleared on post save.
     *
     * @param int $limit Max pages to return. Default 100.
     * @return array Array of [ 'title' => string, 'url' => string ].
     */
    public static function get_site_pages( $limit = 100 ) {
        $cache_key = 'sitestaffr_site_pages';
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }

        $public_types    = get_post_types( array( 'public' => true ), 'names' );
        $queryable_types = get_post_types( array( 'publicly_queryable' => true ), 'names' );
        $ui_types        = get_post_types( array( 'show_ui' => true ), 'names' );
        $all_types       = array_unique( array_merge( array_values( $public_types ), array_values( $queryable_types ), array_values( $ui_types ) ) );
        $all_types       = array_diff( $all_types, array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' ) );

        $posts = get_posts( array(
            'post_type'      => array_values( $all_types ),
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ) );

        $pages = array();
        foreach ( $posts as $post_id ) {
            $pages[] = array(
                'title' => get_the_title( $post_id ),
                'url'   => wp_make_link_relative( get_permalink( $post_id ) ),
            );
        }

        // Never cache an empty directory. The middleware treats "no sitePages" as
        // "this site cannot link at all" and switches the AI to a prompt that says
        // "You have NO page URLs in your context - name the page in plain words".
        // So one empty result, from a transient race or a query that ran before the
        // post types were registered, silently disables every page link on the site
        // for a full hour, and nothing reports it. An empty directory is far more
        // likely to be a bad moment than the truth: a site with no published posts
        // has nothing for the AI to link to anyway, and re-running this query costs
        // one indexed lookup.
        if ( ! empty( $pages ) ) {
            set_transient( $cache_key, $pages, HOUR_IN_SECONDS );
        }
        return $pages;
    }

    /**
     * Clear the site pages cache.
     *
     * Hooked to save_post to keep the directory fresh.
     */
    public static function clear_site_pages_cache() {
        delete_transient( 'sitestaffr_site_pages' );
    }

    /**
     * Narrow a list of post IDs to those the agent has not read a current copy of.
     *
     * A post qualifies when it has no synced chunks at all, or when it changed
     * after its newest chunk was stored. Page-card rows are excluded: a card is
     * a directory entry written for every published page, so counting it as a
     * sync would report an entire site as indexed the moment the directory was
     * built.
     *
     * The timestamp is not sufficient on its own. Page builders that store content
     * outside `post_content` (Slider Revolution) never touch `post_modified`, so an
     * edit made inside one used to be invisible here — the Knowledge screen kept
     * reporting `Synced` while the live page drifted away from what was indexed.
     * A bounded content-hash pass covers that; see verify_by_content_hash().
     *
     * @since 1.42.10
     * @since 1.42.12 content-hash verification for page-builder edits
     * @param int[] $post_ids Candidate post IDs.
     * @return int[] The subset needing an index pass, order preserved.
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

        // Anything the timestamp calls current still has to prove it. Whatever fails
        // that check rejoins the list of posts needing an index pass.
        foreach ( self::verify_by_content_hash( $current ) as $drifted_id ) {
            unset( $current[ $drifted_id ] );
        }

        return array_values( array_filter( $post_ids, function ( $id ) use ( $current ) {
            return ! isset( $current[ $id ] );
        } ) );
    }

    /**
     * Content hash of what the agent would actually read from a post.
     *
     * Hashes the SAME extraction the chunker indexes (`the_content` rendered, stripped
     * to text), because the whole point is to notice content that changed without
     * `post_modified` moving. Rendering is local PHP with no API cost; the expensive
     * half of a sync is the embedding call, and that still only happens when this
     * hash says something actually changed.
     *
     * @since 1.42.12
     * @param int $post_id Post to hash.
     * @return string 32-char hash, or '' when there is nothing to hash.
     */
    public static function compute_content_hash( $post_id ) {
        if ( ! class_exists( 'SiteStaffr_Content_Chunker' ) ) {
            return '';
        }

        $text = SiteStaffr_Content_Chunker::extract_content( (int) $post_id );
        $text = is_string( $text ) ? trim( $text ) : '';

        return '' === $text ? '' : md5( $text );
    }

    /**
     * Record the content hash for a post whose sync just COMPLETED.
     *
     * Deliberately not called when chunks are merely staged. A hash written for content
     * that was never indexed would suppress the next detection — the post would look
     * verified while the agent had never read it.
     *
     * @since 1.42.12
     * @param int $post_id Post that finished syncing.
     * @return void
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
     * Bounded on purpose. The cheap timestamp check runs over every candidate; this one
     * renders each page, so running it across a 100-page site on every pass would make a
     * routine update noticeably slower for a problem that affects a minority of pages.
     * Oldest-verified-first means successive runs rotate through the whole site instead
     * of re-checking the same head of the list forever.
     *
     * A post with NO stored hash is backfilled and treated as current. The alternative —
     * calling it stale — would re-embed every page on every existing site the first time
     * this ships, which is real money for a change that is supposed to save it.
     *
     * @since 1.42.12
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
         * @since 1.42.12
         * @param int $limit Number of posts to verify per pass.
         */
        $limit = (int) apply_filters( 'sitestaffr_content_hash_verify_limit', 25 );
        if ( $limit <= 0 ) {
            return array();
        }

        asort( $current ); // Oldest last_synced first, so the pass rotates.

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

    /**
     * Get knowledge sync stats.
     *
     * @return array Stats with keys: total_chunks, total_posts, last_synced.
     */
    public static function get_stats() {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // Page cards are a directory, not synced website content. Counting them
        // here would report every published page as synced and make the
        // "Nothing synced" empty state unreachable after a backfill.
        $total_chunks = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source != %s', $table, self::SOURCE_PAGE_CARD ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $total_posts = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i WHERE source != %s', $table, self::SOURCE_PAGE_CARD ) );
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
     *
     * @param int $limit Max rows.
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

    /**
     * Cosine similarity between two vectors.
     *
     * @param array $a Vector A.
     * @param array $b Vector B.
     * @return float Similarity score between -1 and 1.
     */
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

    /**
     * Convert float array to binary for storage.
     *
     * @param array $vector Array of floats.
     * @return string Binary string.
     */
    public static function vector_to_binary( $vector ) {
        return pack( 'f*', ...$vector );
    }

    /**
     * Convert binary back to float array.
     *
     * @param string $binary Binary string from DB.
     * @return array Array of floats.
     */
    public static function binary_to_vector( $binary ) {
        if ( empty( $binary ) ) {
            return array();
        }
        return array_values( unpack( 'f*', $binary ) );
    }

    /**
     * Increment hit_count for chunks returned in search results.
     *
     * @since 2.0.0
     * @param array $chunk_ids Array of chunk ID integers.
     * @return void
     */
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

    /**
     * Get top chunks ranked by search frequency (hot knowledge).
     *
     * @since 2.0.0
     * @param int   $limit     Maximum chunks to return.
     * @param array $exclude   Optional array of chunk IDs to exclude (deduplication).
     * @return array Array of associative arrays with id, post_title, chunk_text, hit_count.
     */
    public static function get_hot_chunks( $limit = 5, $exclude = array() ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        $exclude_clause = '';
        $params = array( $table );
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
                "SELECT id, post_title, chunk_text, hit_count FROM %i WHERE hit_count > 0{$exclude_clause} ORDER BY hit_count DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $params
            ),
            ARRAY_A
        );

        return is_array( $results ) ? $results : array();
    }

    /**
     * Count hand-added knowledge entries (source = manual).
     *
     * @return int
     */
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
     * @since 2.0.0
     * @param int    $post_id   WordPress post ID (0 for standalone).
     * @param string $title     Chunk title.
     * @param string $text      Chunk content text.
     * @return int|false Inserted row ID or false on error.
     */
    public static function insert_manual_chunk( $post_id, $title, $text ) {
        global $wpdb;
        $table = SiteStaffr_Database::get_knowledge_table();

        // Determine next chunk_index for this post.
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
     * Delete a specific manual chunk by ID.
     *
     * Only deletes manual-source chunks as a safety guard.
     *
     * @since 2.0.0
     * @param int $chunk_id Chunk ID.
     * @return bool True if deleted.
     */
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
