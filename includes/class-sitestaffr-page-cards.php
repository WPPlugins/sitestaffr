<?php
/**
 * Page cards — a one-sentence, linkable directory entry per published page.
 *
 * Kept separate from the knowledge manager on purpose: cards have their own
 * lifecycle (publish / update / trash), their own storage lane
 * (source='page_card'), and their own retrieval lane. Folding them into the
 * knowledge manager would give that class another responsibility it does not
 * need.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'SITESTAFFR_PAGE_CARDS_TEST' ) ) {
	exit;
}

class SiteStaffr_Page_Cards {

	/**
	 * Pages that are useless as a destination. Sending a visitor to a
	 * confirmation screen or a cart is worse than sending them nowhere.
	 *
	 * NOTE: `noindex` is deliberately NOT a reason to exclude a page. It means
	 * "do not rank this in Google", not "do not tell people this exists" — the
	 * booking form, the patient dashboard and the login page are commonly
	 * noindex and are exactly what visitors ask for. An earlier draft excluded
	 * them and would have removed the most valuable link on a typical site.
	 *
	 * @return array
	 */
	private static function dead_end_terms() {
		return array(
			'thank you',
			'thankyou',
			'confirmation',
			'order received',
			'cart',
			'checkout',
		);
	}

	/**
	 * Normalise text for whole-word matching.
	 *
	 * Everything that is not a letter or digit becomes a space, so hyphens in
	 * slugs and punctuation in titles ("Thank You!") both reduce to the same
	 * shape. The result is padded so a term can be matched with its own word
	 * boundaries rather than as a bare substring.
	 *
	 * @param string $text Raw title or slug.
	 * @return string
	 */
	private static function normalize( $text ) {
		$lower = strtolower( (string) $text );
		$clean = preg_replace( '/[^a-z0-9]+/', ' ', $lower );
		return ' ' . trim( preg_replace( '/\s+/', ' ', $clean ) ) . ' ';
	}

	/**
	 * Whether a page is a dead end, matched on title AND slug.
	 *
	 * Matching is on whole words, so "Cartilage Repair" and "Descartes" are not
	 * excluded for containing "cart", while "Checkout Counter Advice" is.
	 *
	 * @param string $title Post title.
	 * @param string $slug  Post slug.
	 * @return bool
	 */
	public static function is_dead_end( $title, $slug ) {
		$haystacks = array( self::normalize( $title ), self::normalize( $slug ) );

		foreach ( self::dead_end_terms() as $term ) {
			$needle = self::normalize( $term );
			foreach ( $haystacks as $hay ) {
				if ( false !== strpos( $hay, $needle ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether this post should get a card.
	 *
	 * @param WP_Post|null $post Post object.
	 * @return bool
	 */
	/**
	 * Post types that never get a card.
	 *
	 * Shared by should_card() and get_candidate_ids() so the publish hook and the
	 * backfill cannot disagree. They did: on_post_saved checked only post_status,
	 * so on a block theme every site-editor save minted a card for a wp_block or
	 * wp_navigation whose permalink 404s — handing the model a link to a page
	 * that is not there, which is the failure this feature exists to fix.
	 *
	 * @return array
	 */
	private static function excluded_post_types() {
		return array(
			'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset',
			'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part',
			'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face',
		);
	}

	public static function should_card( $post ) {
		if ( ! $post || ! isset( $post->post_status ) || 'publish' !== $post->post_status ) {
			return false;
		}

		if ( isset( $post->post_type ) && in_array( $post->post_type, self::excluded_post_types(), true ) ) {
			return false;
		}

		// Password-protected: we cannot read the content to summarise it, and
		// the visitor cannot read the page either.
		if ( isset( $post->post_password ) && '' !== $post->post_password ) {
			return false;
		}

		if ( ! self::has_linkable_permalink( $post ) ) {
			return false;
		}

		return ! self::is_dead_end( $post->post_title, $post->post_name );
	}

	/**
	 * Whether this post has a URL worth sending a visitor to.
	 *
	 * The type net above deliberately includes `show_ui` types so real custom
	 * content is covered, and that sweeps in helper post types that exist only to
	 * render a widget on some other page. Synergy Scribes stores its testimonial
	 * sliders in a `carousels` type: real posts, publicly queryable, no rewrite
	 * rule — so get_permalink() returns `/?carousels=case-study`. The agent
	 * offered exactly that to a visitor asking for proof the service works.
	 *
	 * A query-string permalink is the decidable signal, and it covers every such
	 * type without naming any of them. A page a visitor should be sent to has a
	 * clean path; a helper record does not.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	public static function has_linkable_permalink( $post ) {
		// Plain-PHP tests exercise should_card() without WordPress loaded.
		if ( ! function_exists( 'get_permalink' ) ) {
			return true;
		}

		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		// `/?carousels=case-study`, `/?p=41`, `/?post_type=x&p=9` — all ugly
		// fallbacks WordPress emits when a type has no rewrite rule.
		return false === strpos( $url, '?' );
	}

	/**
	 * Every published item that should have a card.
	 *
	 * @return int[] Post IDs.
	 */
	public static function get_candidate_ids() {
		$public_types    = get_post_types( array( 'public' => true ), 'names' );
		$queryable_types = get_post_types( array( 'publicly_queryable' => true ), 'names' );
		$ui_types        = get_post_types( array( 'show_ui' => true ), 'names' );
		$all_types       = array_unique( array_merge( array_values( $public_types ), array_values( $queryable_types ), array_values( $ui_types ) ) );
		$all_types       = array_diff( $all_types, self::excluded_post_types() );

		if ( empty( $all_types ) ) {
			return array();
		}

		$posts = get_posts( array(
			'post_type'              => array_values( $all_types ),
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		) );

		$ids = array();
		foreach ( $posts as $post ) {
			if ( self::should_card( $post ) ) {
				$ids[] = (int) $post->ID;
			}
		}

		return $ids;
	}

	/** Summary length cap. Matches MAX_SUMMARY_CHARS in the middleware generator. */
	const MAX_SUMMARY_CHARS = 200;

	/**
	 * Fallback summary for when the model gives us nothing.
	 *
	 * Trims at a word boundary when one exists. A single token longer than the
	 * cap has no boundary to trim to, so it is truncated — a deliberate,
	 * documented branch rather than a ternary falling through, and the only cut
	 * allowed to land mid-token.
	 *
	 * @param string $text Extracted page prose.
	 * @return string
	 */
	public static function excerpt_fallback( $text ) {
		$clean = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
		if ( strlen( $clean ) <= self::MAX_SUMMARY_CHARS ) {
			return $clean;
		}

		$cut  = substr( $clean, 0, self::MAX_SUMMARY_CHARS );
		$last = strrpos( $cut, ' ' );

		if ( false === $last || $last <= 0 ) {
			return $cut;
		}

		return rtrim( substr( $cut, 0, $last ), " ,;:-" );
	}

	/**
	 * Build a card for one post and store it, replacing any existing card.
	 *
	 * Never throws. Returns false when the post should not have a card — in
	 * which case any existing card is removed, so a page that becomes a dead end
	 * or is unpublished stops being linkable.
	 *
	 * @param int $post_id Post to card.
	 * @return bool Whether a card was written.
	 */
	/**
	 * The title to card this page under.
	 *
	 * A published page is allowed to have an empty title, and one on the first
	 * site to run this had one. The middleware requires a title and answers 400
	 * without it, which did not lose the card — the summary fell back to the
	 * page's own prose — but it did lose the **embedding**, leaving that page
	 * reachable by keyword only and never by meaning. Falling back to the slug
	 * keeps every page in the semantic lane.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	/** Cap on fetched page text handed to the summarizer. */
	const MAX_FETCHED_CHARS = 8000;

	/**
	 * What a visitor actually sees on the page, as plain text.
	 *
	 * Last resort, used only when the database has nothing. Chrome is stripped
	 * first: every page on a site shares its header, nav and footer, so leaving
	 * them in would make every card's text look alike, and cards that look alike
	 * embed alike — which would blunt the exact discrimination this feature
	 * exists to provide.
	 *
	 * Never throws and never blocks a build: any failure returns '' and the
	 * caller falls back to the title, which is what it did before this existed.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Plain text, possibly empty.
	 */
	public static function fetch_rendered_text( $post ) {
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'get_permalink' ) ) {
			return '';
		}

		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$response = wp_remote_get( $url, array(
			'timeout'     => 15,
			'redirection' => 2,
			'user-agent'  => 'SiteStaffr/' . ( defined( 'SITESTAFFR_VERSION' ) ? SITESTAFFR_VERSION : '0' ) . '; page-card',
		) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$html = (string) wp_remote_retrieve_body( $response );
		if ( '' === $html ) {
			return '';
		}

		// Body only, then drop the parts every page shares.
		if ( preg_match( '#<body[^>]*>(.*)</body>#is', $html, $m ) ) {
			$html = $m[1];
		}
		$html = preg_replace( '#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', $html );
		$html = preg_replace( '#<(header|nav|footer)[^>]*>.*?</\1>#is', ' ', $html );

		$text = wp_strip_all_tags( (string) $html );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );

		if ( strlen( $text ) > self::MAX_FETCHED_CHARS ) {
			$text = substr( $text, 0, self::MAX_FETCHED_CHARS );
		}

		return $text;
	}

	/**
	 * How many indexed chunks to read back as card source text.
	 *
	 * Chunks carry a 15% overlap with their neighbour, so consecutive ones
	 * repeat each other's edges. Four is well past what a one-sentence summary
	 * needs and keeps the repetition out of the model's input.
	 */
	const MAX_SOURCE_CHUNKS = 4;

	/**
	 * The page's own indexed content, reassembled as plain prose.
	 *
	 * Only ever content chunks: `get_chunks_for_post()` excludes
	 * source='page_card' in SQL, so a card can never be rebuilt from the
	 * previous card. Without that exclusion a weak summary would feed itself and
	 * harden, instead of being corrected the next time the page is built.
	 *
	 * @param int $post_id Post ID.
	 * @return string Plain text, possibly empty.
	 */
	private static function text_from_chunks( $post_id ) {
		if ( ! class_exists( 'SiteStaffr_Knowledge_Manager' )
			|| ! method_exists( 'SiteStaffr_Knowledge_Manager', 'get_chunks_for_post' ) ) {
			return '';
		}

		$chunks = SiteStaffr_Knowledge_Manager::get_chunks_for_post( (int) $post_id, self::MAX_SOURCE_CHUNKS );
		if ( ! is_array( $chunks ) || empty( $chunks ) ) {
			return '';
		}

		$parts = array();
		foreach ( $chunks as $chunk ) {
			if ( ! is_array( $chunk ) || ! isset( $chunk['content'] ) ) {
				continue;
			}

			$part = self::strip_chunk_prefix( (string) $chunk['content'] );
			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}

		if ( empty( $parts ) ) {
			return '';
		}

		$text = trim( preg_replace( '/\s+/', ' ', implode( ' ', $parts ) ) );

		if ( strlen( $text ) > self::MAX_FETCHED_CHARS ) {
			$text = substr( $text, 0, self::MAX_FETCHED_CHARS );
		}

		return $text;
	}

	/**
	 * Drop the "Page: Title | Section: Heading" line the chunker prepends.
	 *
	 * That prefix is retrieval bookkeeping, not prose. Left in, every builder
	 * page's card would open with its own title and section name — text that is
	 * near-identical across a site, and cards that look alike embed alike.
	 *
	 * @param string $chunk_text Stored chunk text.
	 * @return string
	 */
	private static function strip_chunk_prefix( $chunk_text ) {
		$text = (string) $chunk_text;

		if ( 0 === strpos( $text, 'Page: ' ) ) {
			$break = strpos( $text, "\n" );
			// A prefix with no newline after it means the whole chunk is prefix.
			$text  = ( false === $break ) ? '' : substr( $text, $break + 1 );
		}

		return trim( $text );
	}

	public static function card_title( $post ) {
		$title = trim( (string) $post->post_title );
		if ( '' !== $title ) {
			return $title;
		}

		$slug = trim( (string) $post->post_name );
		if ( '' !== $slug ) {
			return ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		/* translators: %d: post ID, used only when a page has neither title nor slug. */
		return sprintf( __( 'Untitled page %d', 'sitestaffr' ), (int) $post->ID );
	}

	public static function build_and_save( $post_id ) {
		$post = get_post( $post_id );

		if ( ! self::should_card( $post ) ) {
			self::delete_card( $post_id );
			return false;
		}

		$title = self::card_title( $post );

		$text = SiteStaffr_Content_Chunker::extract_content( $post->ID );

		// Page builders (Elementor, Divi, WPBakery, Slider Revolution) keep the
		// page in their own storage and leave post_content empty, so
		// `apply_filters('the_content', ...)` returns nothing outside a real
		// front-end request. synergyscribes.com's "Hire a Scribe" page is 720
		// words to a visitor and 0 to us. The card was then built from the title
		// alone, which embeds badly: "I run a clinic and need someone to take
		// notes during patient visits" scored under the floor, so the agent knew
		// the page's NAME and was not allowed to link it.
		//
		// The site had already solved this for itself: that same page carried
		// four good content chunks, indexed by a knowledge sync — which runs in
		// an admin request, where the builder does render. Cards build on cron,
		// where it often does not. Reading the chunks costs one indexed query and
		// reuses text this site has already vetted, so it comes before going out
		// over the network for the page.
		if ( '' === trim( (string) $text ) ) {
			$text = self::text_from_chunks( $post->ID );
		}

		// Nothing indexed either — the page was never synced. Falling back to
		// what a visitor actually sees fixes the input rather than loosening the
		// floor, which would have let weak matches through everywhere else too.
		if ( '' === trim( (string) $text ) ) {
			$text = self::fetch_rendered_text( $post );
		}

		if ( '' === trim( (string) $text ) ) {
			$text = $title;
		}

		// A middleware failure must never block a sync: fall back to the page's
		// own prose. A card with a weak summary beats no card at all.
		$summary = '';
		$vector  = null;
		if ( class_exists( 'SiteStaffr_REST_API' ) ) {
			$api    = new SiteStaffr_REST_API();
			$result = $api->request_page_card( $title, $text );
			if ( ! is_wp_error( $result ) ) {
				if ( ! empty( $result['summary'] ) ) {
					$summary = $result['summary'];
				}
				if ( ! empty( $result['vector'] ) && is_array( $result['vector'] ) ) {
					$vector = $result['vector'];
				}
			}
		}
		if ( '' === $summary ) {
			$summary = self::excerpt_fallback( $text );
		}

		return self::save_card( $post, $summary, $vector );
	}

	/**
	 * Write the card row, replacing any prior card for this post.
	 *
	 * @param WP_Post    $post    Post object.
	 * @param string     $summary One-sentence description.
	 * @param array|null $vector  Embedding, or null when unavailable.
	 * @return bool
	 */
	private static function save_card( $post, $summary, $vector ) {
		global $wpdb;
		$table = SiteStaffr_Database::get_knowledge_table();

		self::delete_card( $post->ID );

		// Card under the same title the summary was built from, so a titleless
		// page is still nameable in the RELEVANT PAGES block.
		$title = self::card_title( $post );
		$text  = $title . ( '' !== $summary ? ' — ' . $summary : '' );
		$now   = current_time( 'mysql' );

		if ( is_array( $vector ) && ! empty( $vector ) ) {
			$hex = bin2hex( SiteStaffr_Knowledge_Manager::vector_to_binary( $vector ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->query( $wpdb->prepare(
				'INSERT INTO %i (post_id, post_title, post_type, chunk_index, chunk_text, chunk_title, embedding, source, synced_at) VALUES (%d, %s, %s, %d, %s, %s, UNHEX(%s), %s, %s)',
				$table, (int) $post->ID, $title, $post->post_type, 0,
				$text, $title, $hex, SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD, $now
			) );
		} else {
			// No vector: the keyword pass still finds it, because the FULLTEXT
			// index already covers (chunk_title, chunk_text).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->insert( $table, array(
				'post_id'     => (int) $post->ID,
				'post_title'  => $title,
				'post_type'   => $post->post_type,
				'chunk_index' => 0,
				'chunk_text'  => $text,
				'chunk_title' => $title,
				'source'      => SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				'synced_at'   => $now,
			) );
		}

		return (bool) $ok;
	}

	const QUEUE_OPTION    = 'sitestaffr_page_card_queue';
	const CRON_HOOK       = 'sitestaffr_page_card_build';
	const LOCK_TRANSIENT  = 'sitestaffr_page_card_lock';
	const BATCH_SIZE      = 10;
	/** Longer than a full batch of HTTP calls, short enough to self-heal after a fatal. */
	const LOCK_SECONDS    = 900;

	/**
	 * Queue a post for card generation. Idempotent — a page saved five times in
	 * a row must not queue five builds.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function enqueue( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}

		$queue = get_option( self::QUEUE_OPTION, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}

		if ( ! in_array( $post_id, $queue, true ) ) {
			$queue[] = $post_id;
			update_option( self::QUEUE_OPTION, array_values( $queue ), false );
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::CRON_HOOK );
		}
	}

	/**
	 * Drain up to BATCH_SIZE queued posts.
	 *
	 * Runs on cron, never inline, so a large site cannot make an admin page load
	 * wait on a few hundred model calls. The remainder is rescheduled rather
	 * than dropped.
	 *
	 * @return void
	 */
	public static function process_queue() {
		// A lock, because two overlapping cron runs each built the same ten pages:
		// ten duplicate middleware calls, all quota-counted, with two
		// delete-then-insert pairs racing the same row.
		if ( get_transient( self::LOCK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::LOCK_TRANSIENT, 1, self::LOCK_SECONDS );

		try {
			$queue = get_option( self::QUEUE_OPTION, array() );
			if ( ! is_array( $queue ) || empty( $queue ) ) {
				return;
			}

			$batch = array_slice( $queue, 0, self::BATCH_SIZE );

			// Remove each id only AFTER its card is built, and re-read the option
			// each time. The previous version wrote the whole remainder back up
			// front, so an enqueue() landing mid-drain was overwritten and that
			// page never got a card, and a batch cut short by max_execution_time
			// lost every id it had not reached.
			foreach ( $batch as $post_id ) {
				self::build_and_save( (int) $post_id );

				$current = get_option( self::QUEUE_OPTION, array() );
				if ( ! is_array( $current ) ) {
					$current = array();
				}
				$at = array_search( (int) $post_id, $current, true );
				if ( false !== $at ) {
					array_splice( $current, $at, 1 );
					update_option( self::QUEUE_OPTION, array_values( $current ), false );
				}
			}

			$left = get_option( self::QUEUE_OPTION, array() );
			if ( is_array( $left ) && ! empty( $left ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_single_event( time() + 60, self::CRON_HOOK );
			}
		} finally {
			delete_transient( self::LOCK_TRANSIENT );
		}
	}

	/**
	 * Queue a card for every eligible published item.
	 *
	 * This is the one-time backfill and it is the same code path as steady
	 * state, not a separate script — so the thing that runs once against a
	 * whole site is the thing that has been exercised on every publish since.
	 *
	 * @return int Number of pages queued.
	 */
	public static function queue_backfill() {
		$ids = self::get_candidate_ids();
		foreach ( $ids as $id ) {
			self::enqueue( $id );
		}

		self::prune_orphan_cards( $ids );

		return count( $ids );
	}

	/**
	 * Delete cards for anything that is no longer a candidate.
	 *
	 * Rebuilding only touches posts that get queued, so tightening the rules
	 * never removed a card minted under the old ones. When `carousels` records
	 * stopped qualifying, their cards would have sat there and kept offering
	 * `/?carousels=case-study` to visitors forever. A backfill has the full
	 * candidate list in hand and is the one place that can tell the difference
	 * between "not queued yet" and "should not exist".
	 *
	 * @param int[] $candidate_ids Post IDs that should have a card.
	 * @return int Number of cards deleted.
	 */
	public static function prune_orphan_cards( $candidate_ids ) {
		global $wpdb;
		$table = SiteStaffr_Database::get_knowledge_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$carded = $wpdb->get_col( $wpdb->prepare(
			'SELECT DISTINCT post_id FROM %i WHERE source = %s',
			$table, SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD
		) );

		if ( empty( $carded ) ) {
			return 0;
		}

		$keep    = array_map( 'intval', (array) $candidate_ids );
		$deleted = 0;

		foreach ( $carded as $post_id ) {
			if ( ! in_array( (int) $post_id, $keep, true ) ) {
				self::delete_card( (int) $post_id );
				$deleted++;
			}
		}

		return $deleted;
	}

	/** Set once the first backfill has been queued, so it never runs twice. */
	const BOOTSTRAP_OPTION = 'sitestaffr_page_cards_bootstrapped';

	/**
	 * Queue the first backfill automatically, once per site.
	 *
	 * Without this the feature is invisible: every page published from now on is
	 * carded by the save hook, but a site that already had pages when the plugin
	 * updated has none, and stays that way until somebody finds a button they
	 * have never heard of. The one-time case was the manual one and the ongoing
	 * case was automatic, which is exactly backwards.
	 *
	 * Cheap to call on every admin request: one option read once the flag is set.
	 *
	 * @return void
	 */
	/**
	 * Bump when the rules for what deserves a card change.
	 *
	 * A plain "have we bootstrapped?" flag meant a site that had already run one
	 * never re-evaluated, so tightening the rules left the old, wrong cards in
	 * place — the `carousels` records kept offering `/?carousels=case-study`
	 * after they stopped qualifying. Versioning the flag makes a rules change
	 * self-healing on upgrade instead of needing someone to press a button.
	 *
	 * 1: initial backfill.
	 * 2: exclude post types whose permalink is a query string (2026-08-13).
	 * 3: fetch rendered page text when post_content is empty (2026-08-13).
	 */
	const CANDIDATE_RULES_VERSION = 3;

	public static function maybe_bootstrap() {
		if ( (int) get_option( self::BOOTSTRAP_OPTION ) >= self::CANDIDATE_RULES_VERSION ) {
			return;
		}

		// Claim the flag BEFORE queueing. Two overlapping admin requests would
		// otherwise both see a stale flag and both enqueue; enqueue() is
		// idempotent so nothing would break, but the work is pointless.
		update_option( self::BOOTSTRAP_OPTION, self::CANDIDATE_RULES_VERSION, false );

		self::queue_backfill();
	}

	/**
	 * Progress, for the admin screen.
	 *
	 * `total` counts what should have a card, `built` what does. They are counted
	 * independently rather than derived from each other, so a card left behind by
	 * a page that has since been unpublished cannot make progress read as
	 * complete when it is not.
	 *
	 * @return array{total:int,built:int,queued:int,unvectored:int}
	 */
	public static function get_status() {
		global $wpdb;
		$table = SiteStaffr_Database::get_knowledge_table();
		$src   = SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$built = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE source = %s', $table, $src
		) );

		// A card with no embedding is reachable by keyword only, never by
		// meaning — worth surfacing separately rather than counting as done.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unvectored = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE source = %s AND (embedding IS NULL OR embedding = %s)', $table, $src, ''
		) );

		$queue = get_option( self::QUEUE_OPTION, array() );

		return array(
			'total'      => count( self::get_candidate_ids() ),
			'built'      => $built,
			'queued'     => is_array( $queue ) ? count( $queue ) : 0,
			'unvectored' => $unvectored,
		);
	}

	/**
	 * save_post handler.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object.
	 * @return void
	 */
	public static function on_post_saved( $post_id, $post = null ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$post = $post ? $post : get_post( $post_id );

		if ( self::should_card( $post ) ) {
			self::enqueue( $post_id );
		} else {
			// Unpublished, password-protected, or renamed into a dead end — it
			// must stop being linkable rather than linger in the directory.
			self::delete_card( $post_id );
		}
	}

	/**
	 * trash / delete handler.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_post_trashed( $post_id ) {
		self::delete_card( $post_id );
	}

	/**
	 * Remove this post's card, leaving its content chunks untouched.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function delete_card( $post_id ) {
		global $wpdb;
		$table = SiteStaffr_Database::get_knowledge_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare(
			'DELETE FROM %i WHERE post_id = %d AND source = %s',
			$table, (int) $post_id, SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD
		) );
	}
}
