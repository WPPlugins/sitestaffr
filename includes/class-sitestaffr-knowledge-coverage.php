<?php
/**
 * How much of the site's PAGES the AI has read, and whether to remind the owner (#300).
 *
 * Setup seeds a starter set of pages, and an owner who never opens Knowledge does not learn
 * that the AI skipped most of the site — its "I don't know" answers then read as the AI being
 * broken. The dashboard's Agent health panel shows a warning row while coverage is low.
 *
 * The bar (Mario, 2026-09-25): fewer than HALF of published pages read AND at least
 * MIN_UNREAD unread. Pages only, never posts: services, pricing and FAQs live on pages, and a
 * blog of 100+ posts would pin the share near zero forever, which turns the reminder into
 * noise. The floor keeps it off small sites, where two unread pages are not a gap.
 *
 * "Read" means the page carries `_sitestaffr_knowledge_synced` — the same test the Knowledge
 * list uses, so a changed-since-sync page counts as read there and here.
 *
 * Dismissal remembers how many pages were unread at the time. The row comes back only if that
 * number grows, and the memory is cleared once coverage clears the bar, so a later drop
 * reminds the owner once more instead of never.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Knowledge_Coverage {

	const MIN_UNREAD     = 5;
	const DISMISS_OPTION = 'sitestaffr_coverage_nudge_dismissed_unread';
	const SYNCED_META    = '_sitestaffr_knowledge_synced';

	/** @return array{read:int,total:int} */
	public static function get_page_coverage() {
		// Pages behind a password are never read, so counting them would leave pages unread for good.
		$query = array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'has_password'           => false,
			// Every language: translation plugins narrow a query to the one the admin is viewing.
			'suppress_filters'       => true,
			'lang'                   => '',
			'fields'                 => 'ids',
			'posts_per_page'         => 1,
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$total = (int) ( new WP_Query( $query ) )->found_posts;
		if ( 0 === $total ) {
			return array( 'read' => 0, 'total' => 0 );
		}

		// `!= ''` joins the meta table, so a page with no row at all is excluded too — the
		// same outcome as the Knowledge list's empty() check.
		$read = new WP_Query( $query + array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => self::SYNCED_META,
					'value'   => '',
					'compare' => '!=',
				),
			),
		) );

		return array(
			'read'  => min( $total, (int) $read->found_posts ),
			'total' => $total,
		);
	}

	public static function is_below_bar( $read, $total ) {
		$read   = max( 0, (int) $read );
		$total  = max( 0, (int) $total );
		$unread = $total - $read;
		return $unread >= self::MIN_UNREAD && ( $read * 2 ) < $total;
	}

	/** @param int|null $dismissed_unread Unread count when last dismissed, or null. */
	public static function should_nudge( $read, $total, $dismissed_unread ) {
		if ( ! self::is_below_bar( $read, $total ) ) {
			return false;
		}
		if ( null === $dismissed_unread ) {
			return true;
		}
		return ( (int) $total - (int) $read ) > (int) $dismissed_unread;
	}

	/** Clears the stored dismissal once coverage has cleared the bar. */
	public static function get_dismissed_unread( $read, $total ) {
		$stored = get_option( self::DISMISS_OPTION, null );
		if ( null === $stored || '' === $stored ) {
			return null;
		}
		if ( ! self::is_below_bar( $read, $total ) ) {
			delete_option( self::DISMISS_OPTION );
			return null;
		}
		return (int) $stored;
	}

	public static function dismiss() {
		$coverage = self::get_page_coverage();
		update_option( self::DISMISS_OPTION, max( 0, $coverage['total'] - $coverage['read'] ), false );
	}
}
