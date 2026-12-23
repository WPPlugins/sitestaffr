<?php
/**
 * The leads app's Everyone tab (plugin #580, round 1 number 3): everyone who left a phone
 * or email, newest first, by day, with search, the Waiting / Followed up filters and the
 * CSV. One entry per conversation, like the CSV, so a person who came back twice shows on
 * both days.
 *
 * Read only. The page that renders it is SiteStaffr_Leads_Page, behind the leads token.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Leads_Everyone {

	/** People per "Show older" step. */
	const PER_PAGE = 30;

	/** Most steps one address may ask for, so a crafted page number cannot read the whole table at once. */
	const MAX_PAGES = 40;

	/** Most rows in one CSV. */
	const CSV_CAP = 5000;

	/** Longest search, in characters. */
	const MAX_QUERY = 64;

	/**
	 * The page's arguments from the address, clamped: an unknown filter is All, the search
	 * is plain text of at most MAX_QUERY characters, the page is 1 to MAX_PAGES.
	 *
	 * @param array $raw Unslashed `filter`, `q` and `page`.
	 * @return array{filter:string,q:string,page:int}
	 */
	public static function normalize_args( array $raw ) {
		$filter = isset( $raw['filter'] ) ? (string) $raw['filter'] : '';
		$q      = isset( $raw['q'] ) ? wp_strip_all_tags( (string) $raw['q'] ) : '';
		$q      = trim( (string) preg_replace( '/\s+/u', ' ', $q ) );
		if ( function_exists( 'mb_substr' ) ) {
			$q = mb_substr( $q, 0, self::MAX_QUERY );
		} else {
			$q = substr( $q, 0, self::MAX_QUERY );
		}
		$page = isset( $raw['page'] ) ? (int) $raw['page'] : 1;

		return array(
			'filter' => in_array( $filter, array( 'waiting', 'followed' ), true ) ? $filter : 'all',
			'q'      => trim( $q ),
			'page'   => max( 1, min( self::MAX_PAGES, $page ) ),
		);
	}

	/**
	 * The WHERE clause and its bound values. User text never enters the SQL string: the
	 * search travels as LIKE-escaped %s parameters.
	 *
	 * @param array    $args        normalize_args() output.
	 * @param callable $esc_like    $wpdb->esc_like (a stand-in in tests).
	 * @param bool     $with_filter false for the counts, which span every filter.
	 * @return array{sql:string,params:array}
	 */
	public static function where_parts( array $args, $esc_like, $with_filter = true ) {
		$sql    = '(is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL AND '
			. SiteStaffr_Call_Manager::waiting_contact_where_fragment();
		$params = array();

		if ( $with_filter && 'waiting' === $args['filter'] ) {
			$sql .= ' AND handled_at IS NULL';
		} elseif ( $with_filter && 'followed' === $args['filter'] ) {
			$sql .= ' AND handled_at IS NOT NULL';
		}

		if ( '' !== $args['q'] ) {
			$like   = '%' . call_user_func( $esc_like, $args['q'] ) . '%';
			$match  = array( 'lead_name LIKE %s', 'lead_email LIKE %s', 'lead_phone LIKE %s' );
			$params = array( $like, $like, $like );

			// "(480) 555" finds 480-555-0142: the phone compared with its punctuation removed.
			$digits = preg_replace( '/\D+/', '', $args['q'] );
			if ( strlen( $digits ) >= 3 ) {
				$match[]  = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(lead_phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', '') LIKE %s";
				$params[] = '%' . $digits . '%';
			}
			$sql .= ' AND (' . implode( ' OR ', $match ) . ')';
		}

		return array(
			'sql'    => $sql,
			'params' => $params,
		);
	}

	/**
	 * The rows for the page: the first `page` steps, and whether there are older ones.
	 *
	 * @param array $args normalize_args() output.
	 * @return array{rows:object[],has_older:bool}
	 */
	public static function rows( array $args ) {
		$limit = (int) $args['page'] * self::PER_PAGE;
		$rows  = self::select( $args, $limit + 1 );

		return array(
			'rows'      => array_slice( $rows, 0, $limit ),
			'has_older' => count( $rows ) > $limit,
		);
	}

	/**
	 * How many match the search under each filter.
	 *
	 * @param array $args normalize_args() output (its filter is ignored).
	 * @return array{all:int,waiting:int,followed:int}
	 */
	public static function counts( array $args ) {
		global $wpdb;

		$where = self::where_parts( $args, array( $wpdb, 'esc_like' ), false );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the clause is built from constants; its values are placeholder-bound.
				"SELECT COUNT(*) AS total, SUM(CASE WHEN handled_at IS NULL THEN 1 ELSE 0 END) AS waiting FROM %i WHERE {$where['sql']}",
				array_merge( array( $wpdb->prefix . 'phoneease_calls' ), $where['params'] )
			)
		);

		$all     = $row ? (int) $row->total : 0;
		$waiting = $row ? (int) $row->waiting : 0;
		return array(
			'all'      => $all,
			'waiting'  => $waiting,
			'followed' => max( 0, $all - $waiting ),
		);
	}

	/**
	 * The CSV for what the page is showing (filter and search), every page of it, up to CSV_CAP.
	 * A cut-off file says so in its last row rather than looking complete.
	 *
	 * @param array $args normalize_args() output.
	 * @return array[] SiteStaffr_Leads::build_csv_rows() rows, header first.
	 */
	public static function csv_rows( array $args ) {
		$rows = self::select( $args, self::CSV_CAP + 1 );
		$cut  = count( $rows ) > self::CSV_CAP;
		$csv  = SiteStaffr_Leads::build_csv_rows( array_slice( $rows, 0, self::CSV_CAP ) );
		if ( $cut ) {
			/* translators: %d: most rows in one file. */
			$csv[] = array( sprintf( __( 'Only the newest %d are in this file. Search or filter to download older ones.', 'sitestaffr' ), self::CSV_CAP ) );
		}
		return $csv;
	}

	/**
	 * Whether a row counts as followed up: the same rule as the Followed up filter and the
	 * Waiting tab (handled_at IS NOT NULL), so a chip never disagrees with its filter.
	 *
	 * @param object $row A calls row.
	 * @return bool
	 */
	public static function is_followed( $row ) {
		return isset( $row->handled_at ) && null !== $row->handled_at;
	}

	/** The matching rows, newest first, at most $limit. */
	private static function select( array $args, $limit ) {
		global $wpdb;

		$where = self::where_parts( $args, array( $wpdb, 'esc_like' ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the clause is built from constants; its values are placeholder-bound.
				"SELECT id, created_at, started_at, service_type, lead_name, lead_phone, lead_email, lead_interest, handled_at, salesforce_sync
				 FROM %i
				 WHERE {$where['sql']}
				 ORDER BY created_at DESC, id DESC
				 LIMIT %d",
				array_merge( array( $wpdb->prefix . 'phoneease_calls' ), $where['params'], array( max( 1, (int) $limit ) ) )
			)
		);

		return (array) $rows;
	}

	/**
	 * When a conversation happened, as a Unix time: started_at (seconds or milliseconds),
	 * else created_at in UTC. The same reading as SiteStaffr_Leads::format_lead_date().
	 *
	 * @param object $row A calls row.
	 * @return int
	 */
	public static function row_ts( $row ) {
		$started = isset( $row->started_at ) ? (int) $row->started_at : 0;
		if ( $started > 9999999999 ) {
			$started = (int) floor( $started / 1000 );
		}
		if ( $started > 0 ) {
			return $started;
		}
		$created = isset( $row->created_at ) ? strtotime( $row->created_at . ' UTC' ) : false;
		return false === $created ? 0 : (int) $created;
	}

	/**
	 * A day heading in Eastern Time: Today, Yesterday, the weekday within six days,
	 * "Oct 3", or "Dec 30, 2025" in another year.
	 *
	 * @param int $ts  Unix time.
	 * @param int $now Unix time (tests pass a fixed one).
	 * @return string
	 */
	public static function day_label( $ts, $now = 0 ) {
		$tz   = new DateTimeZone( 'America/New_York' );
		$then = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		$now  = ( new DateTimeImmutable( '@' . ( $now ? (int) $now : time() ) ) )->setTimezone( $tz );
		$day  = $then->format( 'Y-m-d' );

		if ( $now->format( 'Y-m-d' ) === $day ) {
			return __( 'Today', 'sitestaffr' );
		}
		if ( $now->modify( '-1 day' )->format( 'Y-m-d' ) === $day ) {
			return __( 'Yesterday', 'sitestaffr' );
		}
		if ( $now->getTimestamp() - $then->getTimestamp() < 6 * DAY_IN_SECONDS ) {
			return $then->format( 'l' );
		}
		return $then->format( $then->format( 'Y' ) === $now->format( 'Y' ) ? 'M j' : 'M j, Y' );
	}

	/** "8:05 AM" in Eastern Time, like the rest of the leads app. */
	public static function time_of_day( $ts ) {
		return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'g:i A' );
	}

	/**
	 * Rows under their day heading, in the order given (newest first).
	 *
	 * @param object[] $rows Calls rows.
	 * @param int      $now  Unix time.
	 * @return array<string,object[]>
	 */
	public static function by_day( array $rows, $now = 0 ) {
		$days = array();
		foreach ( $rows as $row ) {
			$days[ self::day_label( self::row_ts( $row ), $now ) ][] = $row;
		}
		return $days;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
