<?php
/**
 * Embeds knowledge passages stored without an embedding.
 *
 * The learning job (SiteStaffr_Identity_Job) stores text only, so setup never waits on
 * embeddings. Search ranks by embedding first, so those pages would come last or never (workspace
 * #361). This fills them in afterwards on cron: one small batch per run, resuming where it stopped.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Embed_Backfill {

	const HOOK         = 'sitestaffr_embed_backfill';
	const STATE_OPTION = 'sitestaffr_embed_backfill';
	const LOCK_OPTION  = 'sitestaffr_embed_backfill_lock';

	/** Changes when someone asks for a new pass; the state records the last one it started. */
	const REQUEST_OPTION = 'sitestaffr_embed_backfill_request';

	/** Passages per run; a run makes one middleware call. */
	const BATCH_SIZE = 20;

	/**
	 * Most passages a UTC day: half the middleware's daily cap (2,000; Free 300), which page cards
	 * and the owner's own syncs share.
	 */
	const DAILY_MAX      = 1000;
	const DAILY_MAX_FREE = 150;

	/** Longer than a run can take (one 60s call), so only a dead run's lock lapses. */
	const LOCK_SECONDS = 600;

	/** Wait after a failure, times the number of failures in a row. */
	const RETRY_SECONDS = 900;

	/** Failures on one passage before it is left text-only until the next pass. */
	const MAX_TRIES        = 4;
	const MAX_TRIES_OUTAGE = 12;

	/**
	 * Look for passages with no embedding, from the start. Any wait or daily count still holds.
	 *
	 * Writes only its own option: run() is the one writer of the state, so neither can undo the other.
	 */
	public static function request() {
		update_option( self::REQUEST_OPTION, uniqid( '', true ), false );
		self::schedule( 60 );
	}

	/**
	 * Start once on a site that has never run it, and put back a dropped cron event. Hooked to
	 * admin_init, and to init for cron requests only, so no visitor's page load does this work.
	 */
	public static function ensure_scheduled() {
		// admin-ajax.php fires admin_init for visitors too.
		if ( ! wp_doing_ajax() && self::is_allowed() && self::is_pending( self::get_state() ) ) {
			self::schedule( 60 );
		}
	}

	/** One batch. */
	public static function run() {
		if ( ! self::is_allowed() || ! self::is_pending( self::get_state() ) ) {
			return;
		}

		// The learning job goes first: setup is waiting on it.
		if ( SiteStaffr_Identity_Job::is_running() ) {
			self::schedule( 120 );
			return;
		}

		$lock = self::claim_lock();
		if ( '' === $lock ) {
			self::schedule( 120 );
			return;
		}

		// Before the call, never after it: WordPress rewrites every cron event from the copy this
		// process read, which would erase one another request queued during a slow call.
		self::schedule( 60 );

		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		try {
			self::run_batch();
		} finally {
			SiteStaffr_Billing_State::claim_option_value( self::LOCK_OPTION, $lock, '' );
		}
	}

	/** Called with the lock held. */
	private static function run_batch() {
		$state   = self::get_state();
		$now     = time();
		$request = self::get_request();

		if ( ! self::is_pending( $state ) || $now < $state['not_before'] ) {
			return;
		}
		if ( $state['request'] !== $request ) {
			$state = array_merge( $state, array(
				'status'       => 'pending',
				'request'      => $request,
				'cursor'       => 0,
				'single_until' => 0,
				'tries'        => 0,
			) );
		}

		$today = gmdate( 'Y-m-d', $now );
		if ( $state['day'] !== $today ) {
			$state['day']  = $today;
			$state['used'] = 0;
		}
		$left = ( SiteStaffr_Billing_State::is_free_plan() ? self::DAILY_MAX_FREE : self::DAILY_MAX ) - $state['used'];
		if ( $left <= 0 ) {
			$state['not_before'] = self::next_day( $now );
			self::put_state( $state );
			return;
		}

		$single = $state['cursor'] < $state['single_until'];
		$rows   = self::rows_without_embedding( $state['cursor'], $single ? 1 : min( self::BATCH_SIZE, $left ) );
		if ( null === $rows ) {
			$state['not_before'] = $now + self::RETRY_SECONDS;
			self::put_state( $state );
			return;
		}
		if ( empty( $rows ) ) {
			$state['status'] = 'done';
			self::put_state( $state );
			return;
		}

		$chunks = array();
		foreach ( $rows as $i => $row ) {
			// The reply echoes chunk_index, so the position here matches a vector to its row: two
			// rows of one post can share a stored index.
			$chunks[] = array(
				'text'        => $row->chunk_text,
				'post_id'     => (int) $row->post_id,
				'chunk_index' => $i,
			);
		}

		// Saved as a failure first: a host that kills PHP during the call would otherwise leave no
		// trace, and the same batch would be sent, and paid for, again and again.
		self::put_state( self::after_failure( $state, new WP_Error( 'interrupted' ), $rows ) );

		$response = SiteStaffr_Manual_Knowledge::call_middleware_embed( array( 'chunks' => $chunks ) );
		self::put_state( is_wp_error( $response )
			? self::after_failure( $state, $response, $rows )
			: self::after_success( $state, $response, $rows ) );
	}

	/** Save the vectors and move past their passages. */
	private static function after_success( $state, $response, $rows ) {
		$vectors = array();
		foreach ( isset( $response['embeddings'] ) ? (array) $response['embeddings'] : array() as $embedding ) {
			if ( isset( $embedding['chunk_index'] ) && ! empty( $embedding['vector'] ) && is_array( $embedding['vector'] ) ) {
				$vectors[ (int) $embedding['chunk_index'] ] = $embedding['vector'];
			}
		}

		$tries          = $state['tries'];
		$state['used'] += count( $rows );
		$state['tries'] = 0;
		foreach ( $rows as $i => $row ) {
			if ( isset( $vectors[ $i ] ) && false === self::save_embedding( $row, $vectors[ $i ] ) ) {
				$state['tries'] = 0 === $i ? $tries + 1 : 1;
				if ( $state['tries'] < self::MAX_TRIES ) {
					$state['single_until'] = max( $state['single_until'], (int) $row->id );
					$state['not_before']   = time() + self::RETRY_SECONDS * $state['tries'];
					break;
				}
				$state['tries'] = 0;
			}
			$state['cursor'] = (int) $row->id;
		}
		return $state;
	}

	/** Wait, narrow the batch to find a bad passage, or give up on one passage. */
	private static function after_failure( $state, $error, $rows ) {
		$now     = time();
		$size    = count( $rows );
		$last_id = (int) $rows[ $size - 1 ]->id;
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

		// Refused before anything was embedded, so nothing is counted.
		if ( 'QUOTA_EXCEEDED' === $error->get_error_code() ) {
			$state['not_before'] = self::next_day( $now );
			return $state;
		}
		if ( 401 === $status || 403 === $status ) {
			$state['not_before'] = $now + DAY_IN_SECONDS;
			return $state;
		}
		if ( 429 === $status ) {
			$state['not_before'] = $now + 5 * MINUTE_IN_SECONDS;
			return $state;
		}

		if ( $size > 1 ) {
			$state['single_until'] = $last_id;
		}
		if ( 400 === $status ) {
			$state['tries'] = 0;
			if ( 1 === $size ) {
				$state['cursor'] = $last_id;
			}
			return $state;
		}

		$state['used']      += $size;
		$state['tries']     += 1;
		$state['not_before'] = $now + self::RETRY_SECONDS * $state['tries'];

		// The service being down says nothing about this passage, so it gets far longer.
		$max_tries = ( 0 === $status || 503 === $status ) ? self::MAX_TRIES_OUTAGE : self::MAX_TRIES;
		if ( 1 === $size && $state['tries'] >= $max_tries ) {
			$state['cursor'] = $last_id;
			$state['tries']  = 0;
		}
		return $state;
	}

	/**
	 * Content passages with no embedding, oldest first. Page cards are a separate lane, and a page
	 * no longer public must not become easier to find.
	 *
	 * @return array|null Null when the database failed, which is not the same as none left.
	 */
	private static function rows_without_embedding( $after_id, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.id, k.post_id, k.chunk_index, k.chunk_text
				 FROM %i k
				 LEFT JOIN %i p ON p.ID = k.post_id
				 WHERE k.id > %d
				 AND ( k.embedding IS NULL OR k.embedding = %s )
				 AND k.source != %s
				 AND k.chunk_text != ''
				 AND ( k.post_id = 0 OR ( p.post_status = 'publish' AND p.post_password = '' ) )
				 ORDER BY k.id ASC
				 LIMIT %d",
				SiteStaffr_Database::get_knowledge_table(),
				$wpdb->posts,
				$after_id,
				'',
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				$limit
			)
		);
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? $rows : null;
	}

	/**
	 * Only the embedding is written. synced_at must not move: it is compared with post_modified to
	 * spot pages edited since they were read.
	 *
	 * @return int|false Rows changed; 0 when the page was read again meanwhile.
	 */
	private static function save_embedding( $row, $vector ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET embedding = UNHEX(%s) WHERE id = %d AND post_id = %d AND chunk_index = %d AND ( embedding IS NULL OR embedding = '' )",
				SiteStaffr_Database::get_knowledge_table(),
				bin2hex( SiteStaffr_Knowledge_Manager::vector_to_binary( $vector ) ),
				(int) $row->id,
				(int) $row->post_id,
				(int) $row->chunk_index
			)
		);
	}

	/** @return string The held lock's value, or '' when another run has it. */
	private static function claim_lock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the cached value can be another request's past.
		$held = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION )
		);
		if ( '' !== $held && (int) $held > time() ) {
			return '';
		}
		$mine = ( time() + self::LOCK_SECONDS ) . '|' . uniqid( '', true );
		return SiteStaffr_Billing_State::claim_option_value( self::LOCK_OPTION, $held, $mine ) ? $mine : '';
	}

	/** Shortly after the caps reset at 00:00 UTC, spread out so sites do not all call at once. */
	private static function next_day( $now ) {
		return ( (int) floor( $now / DAY_IN_SECONDS ) + 1 ) * DAY_IN_SECONDS + wp_rand( 300, HOUR_IN_SECONDS );
	}

	private static function schedule( $delay ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			$state = self::get_state();
			wp_schedule_single_event( max( time() + $delay, $state['not_before'] ), self::HOOK );
		}
	}

	/** Connected, and not switched off with the automatic index. */
	private static function is_allowed() {
		return ( get_option( 'sitestaffr_site_api_secret' ) || get_option( 'sitestaffr_api_secret' ) )
			/** This filter is documented in includes/class-sitestaffr-identity-job.php */
			&& apply_filters( 'sitestaffr_auto_index_enabled', true );
	}

	private static function is_pending( $state ) {
		return 'done' !== $state['status'] || $state['request'] !== self::get_request();
	}

	private static function get_request() {
		wp_cache_delete( self::REQUEST_OPTION, 'options' );
		return (string) get_option( self::REQUEST_OPTION, '' );
	}

	private static function get_state() {
		wp_cache_delete( self::STATE_OPTION, 'options' );
		$state = get_option( self::STATE_OPTION, array() );
		return array_merge(
			array(
				'status'       => 'pending',
				'request'      => '',
				'cursor'       => 0,
				'single_until' => 0,
				'tries'        => 0,
				'not_before'   => 0,
				'day'          => '',
				'used'         => 0,
			),
			is_array( $state ) ? $state : array()
		);
	}

	private static function put_state( $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}
}
