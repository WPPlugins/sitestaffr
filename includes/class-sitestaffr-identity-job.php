<?php
/**
 * Background Business Identity job.
 *
 * Learning the site used to be driven from the browser: the Setup Wizard looped
 * over the REST sync endpoints itself, so closing the tab (or a reload, or a
 * flaky connection) abandoned the work half-done — on a brand-new account, at
 * the worst possible moment. The work now runs on cron, one page per tick, and
 * finishes whether or not anyone is watching. The wizard just polls the status.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Identity_Job {

	const STATE_OPTION = 'sitestaffr_identity_job';
	const TICK_HOOK    = 'sitestaffr_identity_job_tick';

	/** The automatic pass, run after content changes when the owner opted in. */
	const AUTO_HOOK = 'sitestaffr_knowledge_auto_index';

	/**
	 * How long to wait after a content change before running automatically.
	 *
	 * Editing a page is rarely one save — it is several in a row, plus whatever
	 * else gets published in the same sitting. Each save pushes this out again,
	 * so a burst of edits produces one run at the end rather than one per save.
	 */
	const AUTO_DEBOUNCE_SECONDS = 300;

	/** Chunks embedded per middleware call (mirrors the old browser loop). */
	const BATCH_SIZE = 10;

	/** A job with no progress for this long is treated as dead and can be restarted. */
	const STALL_SECONDS = 600;

	/**
	 * Current job state (never null; an absent job reads as idle).
	 *
	 * @return array
	 */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['status'] ) ) {
			return array( 'status' => 'idle' );
		}
		return $state;
	}

	/**
	 * Whether a job is currently in flight (and has not stalled).
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = self::get_state();
		if ( ! in_array( $state['status'], array( 'queued', 'syncing', 'generating' ), true ) ) {
			return false;
		}
		$updated = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
		return ( time() - $updated ) < self::STALL_SECONDS;
	}

	/**
	 * Persist state and stamp it (the stamp is how a stalled job is detected).
	 *
	 * @param array $changes Keys to merge into the current state.
	 * @return array The stored state.
	 */
	private static function put_state( array $changes ) {
		$state               = array_merge( self::get_state(), $changes );
		$state['updated_at'] = time();
		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * Queue the job and start it server-side immediately.
	 *
	 * @param bool   $force Restart even if a job is already in flight.
	 * @param string $scope 'all' — every page the agent should learn from (the
	 *                      wizard's first run). 'changed' — only pages never
	 *                      indexed or edited since their last index.
	 * @return array Job state.
	 */
	public static function start( $force = false, $scope = 'all', $target = 'both' ) {
		if ( ! $force && self::is_running() ) {
			return self::get_state();
		}

		$scope      = ( 'changed' === $scope ) ? 'changed' : 'all';
		$target     = self::sanitize_target( $target );
		$candidates = self::get_candidates( $scope );
		if ( is_wp_error( $candidates ) ) {
			return self::put_state( array(
				'status'     => 'failed',
				'error'      => $candidates->get_error_message(),
				'error_code' => $candidates->get_error_code(),
			) );
		}

		// Nothing changed is a perfectly good outcome, and a distinct one from
		// failure. Regenerating the profile anyway would spend a generation and
		// rewrite prose to say the same thing from the same sources.
		if ( empty( $candidates ) && 'changed' === $scope ) {
			return self::put_state( array(
				'status'      => 'up_to_date',
				'finished_at' => time(),
				'queue'       => array(),
				'total_posts' => 0,
				'posts_done'  => 0,
				'synced'      => 0,
				'skipped'     => 0,
				'current'     => '',
				'error'       => '',
				'error_code'  => '',
			) );
		}

		if ( empty( $candidates ) ) {
			return self::put_state( array(
				'status'     => 'failed',
				'error'      => __( 'Your website does not have enough text content to learn from yet.', 'sitestaffr' ),
				'error_code' => 'no_content',
			) );
		}

		// Reading the site and writing text from it are one operation, not two —
		// that is the whole point of the control the owner pressed. WHICH text it
		// writes is the caller's decision (since 1.42.17 each box is updated from
		// the screen it lives on), and it is recorded here rather than re-read per
		// tick, because a tick that decided this for itself could decide
		// differently mid-run.
		$state = self::put_state( array(
			'status'          => 'queued',
			'identity_target' => $target,
			'refresh_profile' => 'none' !== $target,
			'profile_updated' => false,
			'started_at'      => time(),
			'queue'           => array_values( $candidates ),
			'total_posts'     => count( $candidates ),
			'posts_done'      => 0,
			'synced'          => 0,
			'skipped'         => 0,
			'current'         => '',
			'error'           => '',
			'error_code'      => '',
		) );

		self::schedule_tick();

		return $state;
	}

	/**
	 * Schedule the next tick and nudge cron so the work starts now, not on the
	 * next visitor's page load.
	 *
	 * @return void
	 */
	private static function schedule_tick() {
		if ( ! wp_next_scheduled( self::TICK_HOOK ) ) {
			wp_schedule_single_event( time(), self::TICK_HOOK );
		}
		spawn_cron();
	}

	/**
	 * Self-heal an in-flight job whose cron event went missing.
	 *
	 * This job runs during first-time setup, when a site may have no visitors at
	 * all — and some hosts drop or disable WP-Cron events outright. Every admin
	 * page load re-arms an unfinished job, so the owner clicking around wp-admin
	 * is enough to carry it home; work is never lost, only delayed.
	 *
	 * @return void
	 */
	public static function ensure_scheduled() {
		if ( ! self::is_running() ) {
			return;
		}
		if ( wp_next_scheduled( self::TICK_HOOK ) ) {
			return;
		}
		self::schedule_tick();
	}

	/**
	 * Retire the daily pass that 1.42.10 put on the schedule.
	 *
	 * There is no recurring run any more — updating happens when the owner asks
	 * for it, or when their content changes and they opted in. A site upgraded
	 * from 1.42.10 is still carrying the daily event, so it has to be cleared
	 * rather than merely no longer scheduled.
	 *
	 * @return void
	 */
	public static function retire_daily_auto_index() {
		$event = wp_get_scheduled_event( self::AUTO_HOOK );

		// Only the recurring event is retired. A pending one-off is a debounced
		// run that an edit just queued, and clearing that on every admin page
		// load would mean the automatic update never fires for anyone who keeps
		// wp-admin open while they work.
		if ( $event && ! empty( $event->schedule ) ) {
			wp_clear_scheduled_hook( self::AUTO_HOOK );
		}
	}

	/**
	 * Which identity text a run is allowed to write.
	 *
	 * @since 1.42.17
	 * @param string $target Raw target.
	 * @return string One of 'both', 'summary', 'profile', 'none'.
	 */
	public static function sanitize_target( $target ) {
		$target = is_string( $target ) ? strtolower( trim( $target ) ) : '';

		return in_array( $target, array( 'both', 'summary', 'profile', 'none' ), true ) ? $target : 'both';
	}

	/**
	 * Whether a target includes a given field.
	 *
	 * @since 1.42.17
	 * @param string $target 'both', 'summary', 'profile' or 'none'.
	 * @param string $field  'summary' or 'profile'.
	 * @return bool
	 */
	public static function target_includes( $target, $field ) {
		$target = self::sanitize_target( $target );

		return 'both' === $target || $target === $field;
	}

	/**
	 * Whether the owner asked for the AGENT SUMMARY to be updated without them.
	 *
	 * Off by default, and deliberately so: an update rewrites the owner's own
	 * words about their business, and replacing them unasked is not a feature.
	 *
	 * Falls back to `auto_update_profile` when unset. Before 1.42.17 there was
	 * one opt-in covering both boxes; a site that turned it on asked for both to
	 * be kept current, so the new per-box flag inherits rather than silently
	 * switching half of it off on upgrade. The inheritance is read-time, not a
	 * migration pass — the moment either toggle is saved, both keys exist.
	 *
	 * @since 1.42.17
	 * @return bool
	 */
	public static function auto_summary_updates_enabled() {
		$settings = get_option( 'sitestaffr_settings', array() );
		if ( ! is_array( $settings ) ) {
			return false;
		}
		if ( isset( $settings['auto_update_summary'] ) ) {
			return ! empty( $settings['auto_update_summary'] );
		}

		return ! empty( $settings['auto_update_profile'] );
	}

	/**
	 * Whether the owner asked for the DETAILED PROFILE to be updated without them.
	 *
	 * @since 1.42.10
	 * @return bool
	 */
	public static function auto_profile_updates_enabled() {
		$settings = get_option( 'sitestaffr_settings', array() );

		return is_array( $settings ) && ! empty( $settings['auto_update_profile'] );
	}

	/**
	 * The target an unattended run should use, from the two per-box opt-ins.
	 *
	 * @since 1.42.17
	 * @return string 'both', 'summary', 'profile' or 'none'.
	 */
	public static function auto_target() {
		$summary = self::auto_summary_updates_enabled();
		$profile = self::auto_profile_updates_enabled();

		if ( $summary && $profile ) {
			return 'both';
		}
		if ( $summary ) {
			return 'summary';
		}
		if ( $profile ) {
			return 'profile';
		}

		return 'none';
	}

	/**
	 * Whether ANY automatic update is switched on.
	 *
	 * @since 1.42.17
	 * @return bool
	 */
	public static function auto_updates_enabled() {
		return 'none' !== self::auto_target();
	}

	/**
	 * Content changed: queue an automatic update, if the owner asked for one.
	 *
	 * @since 1.42.11
	 * @param int      $post_id Post that changed.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function on_content_changed( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post && 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		// Either box being on is enough to queue the run; auto_index() decides
		// which of them it is actually allowed to write when it fires.
		if ( ! self::auto_updates_enabled() ) {
			return;
		}

		// Each save pushes the run further out, so one editing session produces
		// one update rather than one per save.
		wp_clear_scheduled_hook( self::AUTO_HOOK );
		wp_schedule_single_event( time() + self::AUTO_DEBOUNCE_SECONDS, self::AUTO_HOOK );
	}

	/**
	 * The automatic update: same operation the button runs, without the button.
	 *
	 * Fires a few minutes after content changes, and only for owners who turned
	 * it on. There is no recurring pass — a site that never changes has nothing
	 * to update, and polling it daily was work nobody asked for.
	 *
	 * @return void
	 */
	public static function auto_index() {
		/**
		 * Filter whether the automatic update runs.
		 *
		 * @since 1.42.10
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'sitestaffr_auto_index_enabled', true ) ) {
			return;
		}

		// Re-checked here, not just when the run was queued: the owner may have
		// switched it off in the minutes between their last edit and this run —
		// including switching off only one of the two boxes, which changes what
		// this run is allowed to write rather than whether it runs at all.
		$target = self::auto_target();
		if ( 'none' === $target ) {
			return;
		}

		// The Free plan's monthly profile allowance is used up: keep reading changed pages, but
		// skip the profile rewrite until the month resets instead of collecting refusals.
		if ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::free_profile_limit_reached() ) {
			$target = 'none';
		}

		if ( self::is_running() ) {
			return;
		}

		// Without a secret the generation step cannot authenticate, and an
		// unattended run would park a red error on the Settings screen of a site
		// that is simply not connected yet.
		$has_secret = get_option( 'sitestaffr_site_api_secret' ) || get_option( 'sitestaffr_api_secret' );
		if ( ! $has_secret ) {
			return;
		}

		self::start( false, 'changed', $target );
	}

	/**
	 * Process one unit of work: sync the next page, or — when the queue is empty —
	 * generate and store the identity.
	 *
	 * @return void
	 */
	public static function tick() {
		$state = self::get_state();
		if ( ! in_array( $state['status'], array( 'queued', 'syncing', 'generating' ), true ) ) {
			return;
		}

		// One page (or one generation) per tick; the middleware round-trips are slow
		// and this runs unattended, so give it room — but stay inside the 120s ceiling
		// the rest of the plugin uses.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$queue = isset( $state['queue'] ) && is_array( $state['queue'] ) ? $state['queue'] : array();

		if ( ! empty( $queue ) ) {
			$post = array_shift( $queue );
			self::put_state( array(
				'status'  => 'syncing',
				'queue'   => $queue,
				'current' => isset( $post['title'] ) ? (string) $post['title'] : '',
			) );

			$synced = self::sync_post( isset( $post['id'] ) ? (int) $post['id'] : 0 );

			$state = self::get_state();
			self::put_state( array(
				'posts_done' => (int) $state['posts_done'] + 1,
				'synced'     => (int) $state['synced'] + ( $synced ? 1 : 0 ),
				'skipped'    => (int) $state['skipped'] + ( $synced ? 0 : 1 ),
			) );

			self::schedule_tick();
			return;
		}

		$state = self::get_state();

		// Indexing is done. Unless the owner opted in, that is the whole job:
		// what the agent KNOWS is now current, and the prose describing the
		// business is theirs to rewrite when they want to.
		if ( empty( $state['refresh_profile'] ) ) {
			SiteStaffr_Admin::clear_needs_index_count_cache();
			self::put_state( array(
				'status'          => 'done',
				'profile_updated' => false,
				'finished_at'     => time(),
				'current'         => '',
				'error'           => '',
				'error_code'      => '',
			) );
			return;
		}

		// Everything is synced — write the identity from what the agent just learned.
		self::put_state( array( 'status' => 'generating', 'current' => '' ) );

		// Legacy state written before 1.42.17 has no target; it came from a run
		// that wrote both, so that is what it still means.
		$target = isset( $state['identity_target'] ) ? self::sanitize_target( $state['identity_target'] ) : 'both';

		$admin  = new SiteStaffr_Admin( 'sitestaffr', SITESTAFFR_VERSION );
		$result = $admin->generate_and_store_business_identity( $target );

		if ( is_wp_error( $result ) ) {
			self::put_state( array(
				'status'     => 'failed',
				'error'      => $result->get_error_message(),
				'error_code' => $result->get_error_code(),
			) );
			return;
		}

		// The agent has read something, so the "pages needing a read" count is now
		// wrong until it is recomputed.
		SiteStaffr_Admin::clear_needs_index_count_cache();

		self::put_state( array(
			'status'          => 'done',
			'profile_updated' => true,
			'finished_at'     => time(),
			'error'           => '',
			'error_code'      => '',
		) );
	}

	/**
	 * Pages the agent should learn from.
	 *
	 * @param string $scope 'all' or 'changed'.
	 * @return array|WP_Error List of {id,title}.
	 */
	private static function get_candidates( $scope = 'all' ) {
		$admin = new SiteStaffr_Admin( 'sitestaffr', SITESTAFFR_VERSION );
		if ( ! method_exists( $admin, 'get_auto_sync_candidates_for_rest' ) ) {
			return new WP_Error( 'unavailable', __( 'Content scan is unavailable.', 'sitestaffr' ) );
		}

		$remaining = null;
		try {
			$remaining = $admin->get_remaining_description_generations();
		} catch ( \Throwable $e ) {
			$remaining = null; // Rate check unavailable — do not block on it.
		}
		if ( null !== $remaining && $remaining <= 0 ) {
			return new WP_Error(
				'scan_rate_limited',
				__( 'You have reached the daily limit for description generations. Please try again tomorrow.', 'sitestaffr' )
			);
		}

		// 'knowledge', not the default 'description'. This job decides what the agent
		// LEARNS FROM, and the description list deliberately drops testimonials, reviews,
		// case studies, before-and-after and results pages — correct when drafting a
		// description, and exactly backwards here, where that is the content visitors ask
		// about most. It also caps at 20, which indexed 11% of the flagship's site.
		$candidates = $admin->get_auto_sync_candidates_for_rest( 'knowledge' );
		$candidates = is_array( $candidates ) ? $candidates : array();

		if ( 'changed' !== $scope || empty( $candidates ) ) {
			return $candidates;
		}

		// Re-embedding a page that has not changed costs an API call per chunk and
		// teaches the agent nothing, so the recurring path only carries what is new
		// or edited. The first run of a site still takes the 'all' path above.
		$needing = SiteStaffr_Knowledge_Manager::filter_post_ids_needing_index(
			wp_list_pluck( $candidates, 'id' )
		);
		if ( empty( $needing ) ) {
			return array();
		}

		$needing = array_flip( array_map( 'intval', $needing ) );

		return array_values( array_filter( $candidates, function ( $c ) use ( $needing ) {
			return isset( $needing[ (int) $c['id'] ] );
		} ) );
	}

	/**
	 * Chunk + embed one post, in-process (the same REST handlers the browser used
	 * to call, invoked directly — no HTTP hop, no logged-in session needed).
	 *
	 * @param int $post_id Post to sync.
	 * @return bool Whether the post produced any embedded chunks.
	 */
	private static function sync_post( $post_id ) {
		if ( $post_id <= 0 ) {
			return false;
		}

		$api = new SiteStaffr_REST_API();

		$prepare = new WP_REST_Request( 'POST', '/sitestaffr/v1/knowledge/prepare' );
		$prepare->set_param( 'post_id', $post_id );
		$prepare_data = $api->knowledge_prepare_sync( $prepare );
		$prepare_body = is_object( $prepare_data ) && method_exists( $prepare_data, 'get_data' )
			? $prepare_data->get_data()
			: array();

		$total = isset( $prepare_body['total'] ) ? (int) $prepare_body['total'] : 0;
		if ( empty( $prepare_body['success'] ) || $total <= 0 ) {
			return false;
		}

		$done = 0;
		while ( $done < $total ) {
			$end     = min( $done + self::BATCH_SIZE, $total );
			$indices = range( $done, $end - 1 );

			$embed = new WP_REST_Request( 'POST', '/sitestaffr/v1/knowledge/embed-batch' );
			$embed->set_param( 'post_id', $post_id );
			$embed->set_param( 'chunk_indices', $indices );
			$embed->set_param( 'is_last', ( $end >= $total ) );
			$embed->set_param( 'text_only', true );
			$api->knowledge_embed_batch( $embed );

			$done = $end;
		}

		return true;
	}
}
