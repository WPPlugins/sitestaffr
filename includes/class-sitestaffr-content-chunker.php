<?php
/**
 * Extracts and chunks WordPress post/page content for RAG embedding.
 *
 * Uses recursive character splitting with a 4-level separator hierarchy:
 * headings (h2/h3) -> paragraphs -> sentences -> words.
 * Produces 400-token target chunks with 15% overlap.
 *
 * @since 1.7.0
 */
class SiteStaffr_Content_Chunker {

    const TARGET_CHUNK_TOKENS = 400;
    const MAX_CHUNK_TOKENS    = 500;
    const MIN_CHUNK_TOKENS    = 100;
    const OVERLAP_TOKENS      = 60;
    const CHARS_PER_TOKEN     = 4;

    /**
     * Plain text of a published post, as sync would index it.
     *
     * @param int  $post_id   Post ID.
     * @param bool $may_fetch False for checks that must never wait on the network (the stale-page
     *                        hash runs inline on Settings and in the App): a theme-drawn page with no
     *                        cached live copy then reads as '' and is skipped, not hashed from its
     *                        stored copy, which sync did not index.
     */
    public static function extract_content( $post_id, $may_fetch = true ) {
        $post = get_post( $post_id );
        if ( ! $post || 'publish' !== $post->post_status ) {
            return '';
        }

        $raw = self::get_rendered_post_content( $post, $may_fetch );
        if ( empty( $raw ) ) {
            return '';
        }

        return self::strip_to_text( $raw );
    }

    /**
     * Post content with page-builder shortcodes and blocks rendered.
     *
     * Raw post_content holds shortcode tags or block comments, not text. Runs the_content inside a
     * global $post setup so builders produce the same output visitors see.
     *
     * @since 1.14.17
     */
    private static function get_rendered_post_content( $target_post, $may_fetch = true ) {
        global $post;

        if ( self::is_theme_drawn( $target_post ) ) {
            $live = self::read_live_page( $target_post, $may_fetch, ! self::is_theme_text( $target_post ) );
            if ( null === $live && ! $may_fetch ) {
                return '';
            }
            if ( null !== $live && '' !== $live ) {
                return $live;
            }
        }

        $previous_post = $post;
        $post          = $target_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        setup_postdata( $target_post );

        try {
            $rendered = self::render_the_content( $target_post->post_content );
        } finally {
            $post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            if ( $previous_post ) {
                setup_postdata( $previous_post );
            } else {
                wp_reset_postdata();
            }
        }

        return $rendered;
    }

    /**
     * True when the theme draws this page from a template file of its own.
     *
     * Such a template may never print post_content, which then holds whatever copy was there
     * before the redesign (#700: practice areas the owner had dropped). Only templates that are
     * files in the theme count: a plugin's canvas template such as Elementor's still renders
     * the_content.
     *
     * @since 1.78.4
     */
    public static function is_theme_drawn( $target_post ) {
        $candidates = array();

        $assigned = get_page_template_slug( $target_post );
        if ( $assigned && 'default' !== $assigned ) {
            $candidates[] = $assigned;
        }

        if ( 'page' === $target_post->post_type ) {
            if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $target_post->ID ) {
                $candidates[] = 'front-page.php';
            }
            if ( '' !== (string) $target_post->post_name ) {
                $candidates[] = 'page-' . urldecode( $target_post->post_name ) . '.php';
            }
            $candidates[] = 'page-' . (int) $target_post->ID . '.php';
        }

        $drawn = ( ! empty( $candidates ) && '' !== locate_template( $candidates ) ) || self::is_theme_text( $target_post );

        /**
         * Whether knowledge sync reads this page from the live site instead of its stored content.
         *
         * For themes that pick templates some other way (a template_include filter, say).
         *
         * @since 1.78.4
         * @param bool    $drawn       True when a theme template file draws the page.
         * @param WP_Post $target_post The page being read.
         */
        return (bool) apply_filters( 'sitestaffr_page_drawn_by_theme', $drawn, $target_post );
    }

    /** True when a shared template was seen to print this page's text (#825). */
    private static function is_theme_text( $target_post ) {
        return class_exists( 'SiteStaffr_Theme_Text' ) && SiteStaffr_Theme_Text::is_confirmed( $target_post );
    }

    /**
     * Text of the live page's main region: '' when it could not be read, null when this request may
     * not fetch.
     */
    public static function live_text( $target_post ) {
        $live = self::read_live_page( $target_post, true, false );

        // Spaced first: "<h1>Title</h1><p>Text" would otherwise join into one word.
        return null === $live ? null : self::strip_to_text( str_replace( '<', ' <', $live ) );
    }

    /**
     * The page's main region as an anonymous visitor receives it: HTML, '' when the fetch failed,
     * or null when there is no cached copy and this request may not fetch.
     *
     * Cached, so the hash written right after a sync matches what that sync indexed; a failed
     * fetch is remembered briefly so a host that blocks requests to itself does not pay the
     * timeout on every sync. Never fetches during a visitor's page view (the App included):
     * the fetched page could read itself again.
     *
     * $follow is false for a page chosen without knowing that it has text: a redirect there can end
     * at a sign-in page, whose words would be learned as this page's.
     *
     * @since 1.78.4
     */
    private static function read_live_page( $target_post, $may_fetch, $follow = true ) {
        $key    = 'sitestaffr_live_page_' . md5( $target_post->ID . '|' . $target_post->post_modified . '|' . get_stylesheet() . '|' . wp_get_theme()->get( 'Version' ) );
        $cached = get_transient( $key );
        if ( is_array( $cached ) && isset( $cached['html'] ) ) {
            return (string) $cached['html'];
        }

        $background = is_admin() || wp_doing_ajax() || wp_doing_cron()
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( defined( 'WP_CLI' ) && WP_CLI );
        if ( ! $may_fetch || ! $background ) {
            return null;
        }

        $html = '';
        $url  = (string) get_permalink( $target_post );
        // A plugin can point a page at another site; its words are not this business's.
        if ( ! $follow && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
            return '';
        }

        $response = wp_safe_remote_get(
            $url,
            array(
                'timeout'             => 10,
                'redirection'         => $follow ? 5 : 0,
                'limit_response_size' => 2 * MB_IN_BYTES,
                'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core loopback filter
                'user-agent'          => 'SiteStaffr Knowledge Sync',
            )
        );
        if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
            $html = self::main_region( (string) wp_remote_retrieve_body( $response ) );
        }

        set_transient( $key, array( 'html' => $html ), '' === $html ? 15 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );

        return $html;
    }

    /**
     * Inner HTML of the page's main region with scripts, forms, navigation, comments, sidebars and
     * our widget removed. Comments go because visitors write them: the AI must not repeat them as
     * the business's own facts.
     *
     * No fallback to the whole body: without a main region the result would be menus and footer,
     * which is worse than the stored copy.
     */
    private static function main_region( $html ) {
        if ( '' === trim( $html ) ) {
            return '';
        }

        $doc = new DOMDocument();
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DOMDocument warns on real-world HTML.
        @$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
        $xpath = new DOMXPath( $doc );

        // Noise goes before regions are picked: core's comment markup wraps each comment in an
        // <article>, which would otherwise be read as page content when there is no <main>.
        // Class matches never take out <body> or a wrapper of <main>: a theme whose slug holds
        // "sitestaffr" puts it in the body class (sitestaffr.com does).
        $noise = $xpath->query(
            '//*[self::script or self::style or self::noscript or self::template or self::svg or self::iframe or self::form or self::nav or self::aside'
            . " or @id='comments' or @id='comment-wrap' or @id='respond' or contains(@class, 'comments-area') or contains(@class, 'comment-list') or contains(@class, 'commentlist') or contains(@class, 'comment-respond') or contains(@class, 'comment-body')"
            . " or contains(@class, 'breadcrumb') or contains(@class, 'sitestaffr')]"
            . '[not(self::html or self::body or self::main or .//main)]'
        );
        foreach ( iterator_to_array( $noise ) as $node ) {
            if ( $node->parentNode ) {
                $node->parentNode->removeChild( $node );
            }
        }

        $regions = array();
        foreach ( array( '(//main)[1]', "(//*[@role='main'])[1]", '//article[not(ancestor::article)]' ) as $selector ) {
            $nodes = $xpath->query( $selector );
            if ( $nodes && $nodes->length > 0 ) {
                $regions = iterator_to_array( $nodes );
                break;
            }
        }

        $inner = '';
        foreach ( $regions as $region ) {
            foreach ( $region->childNodes as $child ) {
                $inner .= $doc->saveHTML( $child );
            }
        }

        return strlen( self::strip_to_text( $inner ) ) >= 50 ? $inner : '';
    }

    /**
     * Run content through the_content, discarding anything printed while it renders.
     *
     * Elementor echoes the page's inline CSS (`<style id="elementor-post-N">`) during
     * the_content instead of returning it. Every caller renders inside a REST or AJAX
     * request, so that output landed in the response body ahead of the JSON and the
     * Knowledge screen could not read the reply (#468). Visitors see the
     * echoed CSS, not text, so dropping it loses nothing the agent should learn.
     *
     * Buffers a filter opens and never closes are closed too, even if it throws.
     *
     * @since 1.61.0
     */
    public static function render_the_content( $content ) {
        $level = ob_get_level();
        ob_start();
        try {
            $rendered = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying core filter
        } finally {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
        }

        return is_string( $rendered ) ? $rendered : '';
    }

    private static function strip_to_text( $html ) {
        $text = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );
        $text = preg_replace( '/<style\b[^>]*>.*?<\/style>/is', '', $text );
        $text = wp_strip_all_tags( $text );
        $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
        $text = preg_replace( '/\s+/', ' ', $text );
        return trim( $text );
    }

    private static function clean_fragment( $fragment ) {
        $text = wp_strip_all_tags( $fragment );
        $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
        $text = preg_replace( '/\s+/', ' ', $text );
        return trim( $text );
    }

    /** Returns "Page: Title | Section: Heading\n". */
    private static function build_prefix( $title, $heading ) {
        $prefix = 'Page: ' . $title;
        if ( ! empty( $heading ) ) {
            $prefix .= ' | Section: ' . $heading;
        }
        return $prefix . "\n";
    }

    /** Extract and chunk a post in one call (chunks carry post_id, post_title, post_type, chunk_index, text). */
    public static function process_post( $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return array();
        }

        // Render through the_content so page builders and dynamic blocks expand.
        $html = self::get_rendered_post_content( $post );
        if ( empty( $html ) ) {
            return array();
        }

        $raw_chunks = self::recursive_split( $html, 0 );

        $raw_chunks = array_filter( $raw_chunks, function ( $c ) {
            return ! empty( trim( $c['text'] ) );
        } );
        $raw_chunks = array_values( $raw_chunks );

        if ( empty( $raw_chunks ) ) {
            return array();
        }

        $min_chars = self::MIN_CHUNK_TOKENS * self::CHARS_PER_TOKEN;
        $raw_chunks = self::merge_small_chunks( $raw_chunks, $min_chars );

        $overlap_chars = self::OVERLAP_TOKENS * self::CHARS_PER_TOKEN;
        $raw_chunks = self::apply_overlap( $raw_chunks, $overlap_chars );

        $chunks = array();
        foreach ( $raw_chunks as $index => $rc ) {
            $prefix = self::build_prefix( $post->post_title, $rc['heading'] );
            $chunks[] = array(
                'post_id'     => $post_id,
                'post_title'  => $post->post_title,
                'post_type'   => $post->post_type,
                'chunk_index' => $index,
                'text'        => $prefix . $rc['text'],
            );
        }

        return $chunks;
    }

    /**
     * Recursively split text: level 0 h2-h6 headings (HTML, stripped after split), 1 paragraphs
     * (\n\n), 2 sentences, 3 words. Text is HTML at depth 0, plain text after.
     *
     * @return array Array of ['text' => string, 'heading' => string, 'from_heading' => bool].
     */
    private static function recursive_split( $text, $depth = 0 ) {
        $max_chars = self::MAX_CHUNK_TOKENS * self::CHARS_PER_TOKEN;

        $check_text = ( 0 === $depth ) ? self::html_to_paragraphed_text( $text ) : $text;
        if ( strlen( $check_text ) <= $max_chars ) {
            return array(
                array(
                    'text'         => $check_text,
                    'heading'      => '',
                    'from_heading' => false,
                ),
            );
        }

        if ( 0 === $depth ) {
            return self::split_by_headings( $text, $max_chars );
        }

        // Depth 1+ is plain text: paragraphs, then sentences, then words.
        $separators = array(
            1 => '/\n\s*\n/',
            2 => '/(?<=[.?!])\s+/',
            3 => '/\s+/',
        );

        if ( ! isset( $separators[ $depth ] ) ) {
            // Exhausted all separators — return as-is (hard limit, won't cut mid-word).
            return array(
                array(
                    'text'         => $text,
                    'heading'      => '',
                    'from_heading' => false,
                ),
            );
        }

        $pieces = preg_split( $separators[ $depth ], $text, -1, PREG_SPLIT_NO_EMPTY );

        if ( empty( $pieces ) || count( $pieces ) <= 1 ) {
            return self::recursive_split( $text, $depth + 1 );
        }

        $chunks = array();
        $buffer = '';

        $min_boundary_chars = self::MIN_CHUNK_TOKENS * self::CHARS_PER_TOKEN;

        foreach ( $pieces as $piece ) {
            $piece = trim( $piece );
            if ( empty( $piece ) ) {
                continue;
            }

            // At paragraph level, force a chunk boundary when a new
            // option/package/tier section starts so each pricing option
            // stays in its own chunk instead of straddling boundaries.
            if ( 1 === $depth && ! empty( $buffer ) && strlen( $buffer ) >= $min_boundary_chars && self::is_option_boundary( $piece ) ) {
                $chunks[] = array(
                    'text'         => $buffer,
                    'heading'      => '',
                    'from_heading' => false,
                );
                $buffer = $piece;
                continue;
            }

            $separator = ( 1 === $depth ) ? "\n\n" : ' ';
            $combined  = empty( $buffer ) ? $piece : $buffer . $separator . $piece;

            if ( strlen( $combined ) <= $max_chars ) {
                $buffer = $combined;
                continue;
            }

            if ( ! empty( $buffer ) ) {
                $chunks[] = array(
                    'text'         => $buffer,
                    'heading'      => '',
                    'from_heading' => false,
                );
            }

            if ( strlen( $piece ) > $max_chars ) {
                $sub_chunks = self::recursive_split( $piece, $depth + 1 );
                $chunks     = array_merge( $chunks, $sub_chunks );
                $buffer     = '';
            } else {
                $buffer = $piece;
            }
        }

        if ( ! empty( $buffer ) ) {
            $chunks[] = array(
                'text'         => $buffer,
                'heading'      => '',
                'from_heading' => false,
            );
        }

        return $chunks;
    }

    /**
     * True when a paragraph starts a new option/package/tier ("Option #1", "Plan A"), so each
     * option's header, description and price stay in one chunk.
     */
    private static function is_option_boundary( $text ) {
        $trimmed = trim( $text );
        if ( empty( $trimmed ) ) {
            return false;
        }
        return (bool) preg_match(
            '/^(?:option|package|plan|tier|bundle|level|step|choice)\b\s*#?\s*[\dA-Za-z]/i',
            $trimmed
        );
    }

    /**
     * HTML to plain text keeping paragraph breaks as \n\n; strip_to_text() collapses all
     * whitespace, which would leave the depth-1 splitter nothing to find.
     */
    private static function html_to_paragraphed_text( $html ) {
        $text = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );
        $text = preg_replace( '/<style\b[^>]*>.*?<\/style>/is', '', $text );

        $text = preg_replace( '/<\/(?:p|div|li|tr|blockquote|article|section)>/i', "\n\n", $text );
        $text = preg_replace( '/<br\s*\/?>\s*<br\s*\/?>/i', "\n\n", $text );

        $text = wp_strip_all_tags( $text );
        $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

        // Collapse non-breaking spaces and other invisible whitespace first so
        // the line-blank check below recognizes them as empty.
        $text = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\xA8", "\xE2\x80\xA9" ), ' ', $text );

        $text = preg_replace( '/[^\S\n]+/', ' ', $text );

        // Collapse any run of blank-ish lines (\n with only whitespace between)
        // into a single paragraph break. Catches <p>&nbsp;</p><p>&nbsp;</p>...
        // patterns that page builders emit as vertical padding.
        $text = preg_replace( '/(?:\n[ \t]*){2,}/', "\n\n", $text );

        return trim( $text );
    }

    /** Split HTML by h2-h6 headings and recurse on oversized sections. */
    private static function split_by_headings( $html, $max_chars ) {
        $html = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );
        $html = preg_replace( '/<style\b[^>]*>.*?<\/style>/is', '', $html );

        $parts  = preg_split( '/<h[2-6][^>]*>(.*?)<\/h[2-6]>/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
        $chunks = array();

        for ( $i = 0; $i < count( $parts ); $i++ ) {
            if ( 0 === $i ) {
                $text = self::html_to_paragraphed_text( $parts[0] );
                if ( empty( $text ) ) {
                    continue;
                }
                if ( strlen( $text ) > $max_chars ) {
                    $sub    = self::recursive_split( $text, 1 );
                    $chunks = array_merge( $chunks, $sub );
                } else {
                    $chunks[] = array(
                        'text'         => $text,
                        'heading'      => '',
                        'from_heading' => false,
                    );
                }
            } elseif ( 1 === $i % 2 ) {
                $heading = self::clean_fragment( $parts[ $i ] );
                $body    = isset( $parts[ $i + 1 ] ) ? self::html_to_paragraphed_text( $parts[ $i + 1 ] ) : '';
                ++$i; // Skip the body part (already consumed).

                if ( empty( $heading ) && empty( $body ) ) {
                    continue;
                }

                $labeled = ! empty( $heading ) && ! empty( $body )
                    ? $heading . ': ' . $body
                    : ( ! empty( $body ) ? $body : $heading );

                if ( strlen( $labeled ) > $max_chars ) {
                    $sub = self::recursive_split( $labeled, 1 );
                    foreach ( $sub as &$sc ) {
                        $sc['heading']      = $heading;
                        $sc['from_heading'] = true;
                    }
                    unset( $sc );
                    $chunks = array_merge( $chunks, $sub );
                } else {
                    $chunks[] = array(
                        'text'         => $labeled,
                        'heading'      => $heading,
                        'from_heading' => true,
                    );
                }
            }
        }

        // No headings found — fall through to paragraph splitting.
        if ( empty( $chunks ) ) {
            $text = self::html_to_paragraphed_text( $html );
            if ( ! empty( $text ) ) {
                return self::recursive_split( $text, 1 );
            }
        }

        return $chunks;
    }

    /**
     * Merge chunks under MIN_CHUNK_TOKENS into a neighbor, preferring the previous one. Never
     * merges past MAX_CHUNK_TOKENS, and never merges a chunk that starts an option boundary.
     */
    private static function merge_small_chunks( $chunks, $min_chars ) {
        if ( count( $chunks ) <= 1 ) {
            return $chunks;
        }

        $max_chars = self::MAX_CHUNK_TOKENS * self::CHARS_PER_TOKEN;
        $merged    = array();

        foreach ( $chunks as $chunk ) {
            if ( empty( $merged ) ) {
                $merged[] = $chunk;
                continue;
            }

            $last_idx  = count( $merged ) - 1;
            $separator = "\n\n";

            $is_boundary = self::is_option_boundary( $chunk['text'] );

            if ( strlen( $chunk['text'] ) < $min_chars && ! $is_boundary ) {
                $combined_len = strlen( $merged[ $last_idx ]['text'] ) + strlen( $separator ) + strlen( $chunk['text'] );
                if ( $combined_len <= $max_chars ) {
                    $merged[ $last_idx ]['text'] .= $separator . $chunk['text'];
                    continue;
                }
            }

            if ( strlen( $merged[ $last_idx ]['text'] ) < $min_chars && ! $is_boundary ) {
                $combined_len = strlen( $merged[ $last_idx ]['text'] ) + strlen( $separator ) + strlen( $chunk['text'] );
                if ( $combined_len <= $max_chars ) {
                    $merged[ $last_idx ]['text'] .= $separator . $chunk['text'];
                    if ( empty( $merged[ $last_idx ]['heading'] ) && ! empty( $chunk['heading'] ) ) {
                        $merged[ $last_idx ]['heading']      = $chunk['heading'];
                        $merged[ $last_idx ]['from_heading'] = $chunk['from_heading'];
                    }
                    continue;
                }
            }

            $merged[] = $chunk;
        }

        return $merged;
    }

    /**
     * Prepend the tail of the previous chunk (~overlap_chars, snapped to a sentence, else word,
     * boundary) to the next chunk in the same section.
     */
    private static function apply_overlap( $chunks, $overlap_chars ) {
        if ( count( $chunks ) <= 1 || $overlap_chars <= 0 ) {
            return $chunks;
        }

        for ( $i = 1; $i < count( $chunks ); $i++ ) {
            $prev = $chunks[ $i - 1 ];
            $curr = $chunks[ $i ];

            // Different headings are different topics: no overlap.
            if ( $prev['heading'] !== $curr['heading'] ) {
                continue;
            }

            $prev_text = $prev['text'];
            if ( strlen( $prev_text ) <= $overlap_chars ) {
                continue; // Previous chunk too short to take overlap from.
            }

            $tail = substr( $prev_text, -$overlap_chars );

            $sentence_pos = false;
            foreach ( array( '. ', '? ', '! ' ) as $delim ) {
                $pos = strpos( $tail, $delim );
                if ( false !== $pos ) {
                    if ( false === $sentence_pos || $pos < $sentence_pos ) {
                        $sentence_pos = $pos;
                    }
                }
            }

            if ( false !== $sentence_pos ) {
                $tail = substr( $tail, $sentence_pos + 2 );
            } else {
                $space_pos = strpos( $tail, ' ' );
                if ( false !== $space_pos ) {
                    $tail = substr( $tail, $space_pos + 1 );
                }
            }

            $tail = trim( $tail );
            if ( empty( $tail ) ) {
                continue;
            }

            $chunks[ $i ]['text'] = $tail . ' ' . $curr['text'];
        }

        return $chunks;
    }
}
