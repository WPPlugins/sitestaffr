<?php
/**
 * Pages whose text is printed by a shared theme template (#825).
 *
 * A theme's page.php can print text by page, and single-{type}.php does so for a custom content
 * type. The editor then holds little or nothing, and the template file alone does not say whether
 * a page has text of its own, so the learning job opens a few of them per run and the answer is
 * remembered here. Everything except check() is free of network calls.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Theme_Text {

	/** Post ID => { ok, hash, key, again }. Not autoloaded. */
	const OPTION = 'sitestaffr_theme_text_checks';

	/** When this site began recording removals, or 0 when it had learned nothing by then. */
	const SINCE_OPTION = 'sitestaffr_theme_text_since';

	/** Same bar as a page written in the editor. */
	const MIN_CHARS = 500;

	const PAGES_PER_RUN = 20;

	/** No new page is opened after this long; the last one may still use its 10 second timeout. */
	const SECONDS_PER_RUN = 60;

	const RECHECK_THIN   = 30 * DAY_IN_SECONDS;
	const RECHECK_FAILED = DAY_IN_SECONDS;

	const MAX_REMEMBERED = 2000;

	/** Whether a shared template could be printing text for this short page. */
	public static function could_draw( $post ) {
		if ( ! SiteStaffr_Knowledge_Manager::is_public_post( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}
		if ( strlen( wp_strip_all_tags( $post->post_content ) ) >= self::MIN_CHARS ) {
			return false;
		}

		// A template chosen for this entry is used ahead of the shared ones.
		$assigned = get_page_template_slug( $post );
		if ( $assigned && 'default' !== $assigned ) {
			return false;
		}

		if ( 'page' !== $post->post_type ) {
			// Blog posts are written in the editor; a short one is just short.
			return 'post' !== $post->post_type && '' !== locate_template( array( 'single-' . $post->post_type . '.php' ) );
		}

		// These two list other content, which is learned from its own pages.
		$listings = array( (int) get_option( 'page_for_posts' ), (int) get_option( 'woocommerce_shop_page_id' ) );

		return ! in_array( (int) $post->ID, $listings, true ) && '' !== locate_template( array( 'page.php' ) );
	}

	/**
	 * Hooked to admin_init, so a new site is noted before it learns anything. Before this, removing
	 * a page left no trace.
	 */
	public static function note_start() {
		if ( false !== get_option( self::SINCE_OPTION ) ) {
			return;
		}
		$stats = SiteStaffr_Knowledge_Manager::get_stats();
		// The hash outlives a removal, so it also finds a site whose owner removed every page.
		$had_pages = ! empty( $stats['total_posts'] ) || get_posts( array(
			'post_type'      => 'any',
			'post_status'    => 'any',
			'meta_key'       => SiteStaffr_Knowledge_Manager::CONTENT_HASH_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- runs once per site.
			'posts_per_page' => 1,
			'fields'         => 'ids',
		) );
		update_option( self::SINCE_OPTION, $had_pages ? time() : 0 );
	}

	/**
	 * Whether the owner may have removed this page before removals were recorded. Nothing can tell
	 * such a page from one never read, so on a site that had already learned pages the older ones
	 * wait for the owner to sync them.
	 */
	public static function may_have_been_removed( $post ) {
		self::note_start();
		$since = (int) get_option( self::SINCE_OPTION );

		return $since > 0 && '' === (string) get_post_meta( $post->ID, '_sitestaffr_knowledge_synced', true )
			&& strtotime( $post->post_date_gmt . ' UTC' ) <= $since;
	}

	/** Whether this page was opened and found to have text of its own. */
	public static function is_confirmed( $post ) {
		$checks = self::all();

		return ! empty( $checks[ (int) $post->ID ]['ok'] ) && self::could_draw( $post );
	}

	/**
	 * The pages one run may open, from the ones could_draw() allows. Pages never opened go first,
	 * so ones that keep failing cannot use up every run. A page the owner synced by hand is already
	 * learned and is left out until it is edited.
	 *
	 * @param WP_Post[] $posts Most important first.
	 * @return WP_Post[]
	 */
	public static function pick( $posts ) {
		$checks = self::all();
		$new    = array();
		$again  = array();

		foreach ( $posts as $post ) {
			$synced = (string) get_post_meta( $post->ID, '_sitestaffr_knowledge_synced', true );
			if ( '' !== $synced && strtotime( $post->post_modified ) <= strtotime( $synced ) ) {
				continue;
			}

			$check = isset( $checks[ (int) $post->ID ] ) ? $checks[ (int) $post->ID ] : null;
			if ( null === $check ) {
				$new[] = $post;
			} elseif ( empty( $check['ok'] ) && ( $check['again'] <= time() || self::version_key( $post ) !== $check['key'] ) ) {
				$again[] = $post;
			}
		}

		return array_slice( array_merge( $new, $again ), 0, self::PAGES_PER_RUN );
	}

	/**
	 * Open the page as a visitor and remember whether it has text of its own. Cron only: this waits
	 * on the network, unless the page was opened in the last few hours.
	 *
	 * @return bool
	 */
	public static function check( $post ) {
		if ( ! self::could_draw( $post ) ) {
			return false;
		}

		// Noted as failed first, so a page that ends the request is not opened again on every run.
		self::remember( $post, false, '', self::RECHECK_FAILED );

		$text = (string) SiteStaffr_Content_Chunker::live_text( $post );
		if ( '' === $text ) {
			return false;
		}

		$words = self::words_without_title( $text, $post->post_title );
		if ( strlen( $words ) < self::MIN_CHARS ) {
			self::remember( $post, false, '', self::RECHECK_THIN );
			return false;
		}

		$hash = md5( $words );
		// A page already learned keeps its place; the copies are what gets refused.
		$twins = self::is_learned( $post ) ? array() : self::twins( $post, $hash );
		foreach ( $twins as $twin ) {
			if ( ! self::is_learned( $twin ) ) {
				self::remember( $twin, false, $hash, self::RECHECK_THIN );
			}
		}

		self::remember( $post, empty( $twins ), $hash, self::RECHECK_THIN );

		return empty( $twins );
	}

	/** Other pages that showed the same words when they were last opened. */
	private static function twins( $post, $hash ) {
		$twins = array();
		foreach ( self::all() as $id => $check ) {
			if ( $hash !== $check['hash'] || (int) $id === (int) $post->ID ) {
				continue;
			}
			$twin = get_post( $id );
			if ( SiteStaffr_Knowledge_Manager::is_public_post( $twin ) && self::version_key( $twin ) === $check['key'] ) {
				$twins[] = $twin;
			}
		}

		return $twins;
	}

	private static function is_learned( $post ) {
		return '' !== (string) get_post_meta( $post->ID, '_sitestaffr_knowledge_synced', true );
	}

	/** Lowercase words only, minus the page's title, which is all that differs between copies. */
	private static function words_without_title( $text, $title ) {
		$words = self::words( $text );
		$title = self::words( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );

		return trim( '' === trim( $title ) ? $words : str_replace( $title, ' ', $words ) );
	}

	private static function words( $text ) {
		return ' ' . trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', mb_strtolower( $text, 'UTF-8' ) ) ) . ' ';
	}

	/** Changes when the page is edited or the theme is switched or updated. */
	private static function version_key( $post ) {
		return md5( $post->post_modified . '|' . get_stylesheet() . '|' . wp_get_theme()->get( 'Version' ) );
	}

	private static function all() {
		$checks = get_option( self::OPTION, array() );

		return is_array( $checks ) ? $checks : array();
	}

	private static function remember( $post, $ok, $hash, $again ) {
		$checks = self::all();
		unset( $checks[ (int) $post->ID ] ); // Written back last, so the oldest answers are dropped first.
		$checks[ (int) $post->ID ] = array(
			'ok'    => $ok ? 1 : 0,
			'hash'  => $hash,
			'key'   => self::version_key( $post ),
			'again' => time() + $again,
		);
		update_option( self::OPTION, array_slice( $checks, -self::MAX_REMEMBERED, null, true ), false );
	}
}
