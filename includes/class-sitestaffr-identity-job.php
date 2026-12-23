<?php
/**
 * Background Business Identity job. Runs on cron, one page per tick, so it finishes
 * whether or not anyone is watching (closing the wizard tab used to abandon the work).
 * The wizard just polls the status.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Identity_Job {

	const STATE_OPTION = 'sitestaffr_identity_job';
	const TICK_HOOK    = 'sitestaffr_identity_job_tick';

	/** The automatic pass, run after content changes when the owner opted in. */
	const AUTO_HOOK = 'sitestaffr_knowledge_auto_index';

	/** Each save pushes this out again, so a burst of edits produces one run at the end. */
	const AUTO_DEBOUNCE_SECONDS = 300;

	/** Chunks stored per pass. */
	const BATCH_SIZE = 10;

	/** A job with no progress for this long is treated as dead and can be restarted. */
	const STALL_SECONDS = 600;

	/** A page still being opened after this long means its request died. */
	const OPENING_SECONDS = 120;

	/** Never empty: an absent job reads as idle. */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['status'] ) ) {
			return array( 'status' => 'idle' );
		}
		return $state;
	}

	/** In flight and not stalled. */
	public static function is_running() {
		$state = self::get_state();
		if ( ! in_array( $state['status'], array( 'queued', 'syncing', 'generating' ), true ) ) {
			return false;
		}
		$updated = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
		return ( time() - $updated ) < self::STALL_SECONDS;
	}

	/**
	 * Merge and stamp; the stamp is how a stalled job is detected.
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
	 * @param bool   $force  Restart even if a job is already in flight.
	 * @param string $scope  'all' (every page, the wizard's first run) or 'changed'
	 *                       (pages never indexed or edited since their last index).
	 * @param string $target Which identity text the run may write; see sanitize_target().
	 * @return array Job state.
	 */
	public static function start( $force = false, $scope = 'all', $target = 'both' ) {
		if ( ! $force && self::is_running() ) {
			return self::get_state();
		}

		$scope      = ( 'changed' === $scope ) ? 'changed' : 'all';
		$target     = self::sanitize_target( $target );
		$to_check   = array();
		$candidates = self::get_candidates( $scope, $to_check );
		if ( is_wp_error( $candidates ) ) {
			return self::put_state( array(
				'status'     => 'failed',
				'error'      => $candidates->get_error_message(),
				'error_code' => $candidates->get_error_code(),
			) );
		}

		if ( empty( $candidates ) && empty( $to_check ) ) {
			return self::finish_with_nothing( $scope );
		}

		// WHICH text a run writes is the caller's decision, recorded here rather than re-read
		// per tick, because a tick that decided for itself could decide differently mid-run.
		$state = self::put_state( array(
			'status'          => 'queued',
			'identity_target' => $target,
			'refresh_profile' => 'none' !== $target,
			'profile_updated' => false,
			'started_at'      => time(),
			'scope'           => $scope,
			'to_check'        => array_values( $to_check ),
			'check_seconds'   => 0,
			'opening'         => 0,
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

		// Asked for here, not when the job ends, so a job that fails or stalls is covered too. It
		// waits until this job is out of the way.
		SiteStaffr_Embed_Backfill::request();

		return $state;
	}

	private static function finish_with_nothing( $scope ) {
		// Nothing changed is not a failure. Regenerating the profile anyway would spend a
		// generation to say the same thing.
		if ( 'changed' === $scope ) {
			return self::put_state( array(
				'status'      => 'up_to_date',
				'finished_at' => time(),
				'queue'       => array(),
				'to_check'    => array(),
				'total_posts' => 0,
				'posts_done'  => 0,
				'synced'      => 0,
				'skipped'     => 0,
				'current'     => '',
				'error'       => '',
				'error_code'  => '',
			) );
		}

		return self::put_state( array(
			'status'     => 'failed',
			'error'      => __( 'Your website does not have enough text content to learn from yet.', 'sitestaffr' ),
			'error_code' => 'no_content',
		) );
	}

	/**
	 * Open one page whose text may come from a shared theme template (#825). After the last one the
	 * queue is built again, so what was found takes its normal rank and the page cap holds.
	 */
	private static function check_next_page( array $state ) {
		$to_check = $state['to_check'];
		$page     = array_shift( $to_check );
		$post_id  = isset( $page['id'] ) ? (int) $page['id'] : 0;

		// Saved and scheduled first. A page that kills this request must not end the run or be
		// opened again, and scheduling after a slow page would write back an old copy of the cron
		// list, dropping what other requests queued meanwhile.
		self::put_state( array( 'status' => 'syncing', 'to_check' => $to_check, 'opening' => time() ) );
		self::schedule_tick();

		$started = microtime( true );
		$post    = get_post( $post_id );
		if ( $post && ! SiteStaffr_Knowledge_Manager::was_removed_by_owner( $post_id ) ) {
			try {
				SiteStaffr_Theme_Text::check( $post );
			} catch ( \Throwable $e ) {
				SiteStaffr_Logger::warning( 'Theme text check failed: ' . $e->getMessage() );
			}
		}
		$seconds = (float) $state['check_seconds'] + microtime( true ) - $started;

		if ( ! empty( $to_check ) && $seconds < SiteStaffr_Theme_Text::SECONDS_PER_RUN ) {
			self::put_state( array( 'check_seconds' => $seconds, 'opening' => 0 ) );
			return;
		}

		self::build_queue( $state );
	}

	private static function build_queue( array $state ) {
		$queue = self::get_candidates( $state['scope'] );
		if ( is_wp_error( $queue ) ) {
			$queue = $state['queue'];
		}
		if ( empty( $queue ) ) {
			self::finish_with_nothing( $state['scope'] );
			return;
		}

		self::put_state( array(
			'to_check'    => array(),
			'opening'     => 0,
			'queue'       => array_values( $queue ),
			'total_posts' => count( $queue ),
		) );
		self::schedule_tick();
	}

	/** Nudge cron so the work starts now, not on the next visitor's page load. */
	private static function schedule_tick() {
		if ( ! wp_next_scheduled( self::TICK_HOOK ) ) {
			wp_schedule_single_event( time(), self::TICK_HOOK );
		}
		spawn_cron();
	}

	/**
	 * Re-arm an in-flight job whose cron event went missing, on every admin page load.
	 * First-time setup may have no visitors to trigger cron, and some hosts drop WP-Cron
	 * events outright.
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
	 * Clear the daily pass 1.42.10 scheduled. There is no recurring run any more, but an
	 * upgraded site still carries the event.
	 */
	public static function retire_daily_auto_index() {
		$event = wp_get_scheduled_event( self::AUTO_HOOK );

		// Only the recurring event is retired. A pending one-off is a debounced run that an
		// edit just queued; clearing it on every admin page load would stop it ever firing.
		if ( $event && ! empty( $event->schedule ) ) {
			wp_clear_scheduled_hook( self::AUTO_HOOK );
		}
	}

	/**
	 * Which identity text a run may write.
	 *
	 * @return string One of 'both', 'summary', 'profile', 'none'.
	 */
	public static function sanitize_target( $target ) {
		$target = is_string( $target ) ? strtolower( trim( $target ) ) : '';

		return in_array( $target, array( 'both', 'summary', 'profile', 'none' ), true ) ? $target : 'both';
	}

	public static function target_includes( $target, $field ) {
		$target = self::sanitize_target( $target );

		return 'both' === $target || $target === $field;
	}

	/**
	 * Whether the owner asked for the AGENT SUMMARY to be updated without them. Off by
	 * default, deliberately: an update rewrites the owner's own words about their business.
	 *
	 * Falls back to `auto_update_profile` when unset: before 1.42.17 one opt-in covered
	 * both boxes, so the per-box flag inherits (at read time) rather than switching half
	 * of it off on upgrade.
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

	/** Whether the owner asked for the DETAILED PROFILE to be updated without them. */
	public static function auto_profile_updates_enabled() {
		$settings = get_option( 'sitestaffr_settings', array() );

		return is_array( $settings ) && ! empty( $settings['auto_update_profile'] );
	}

	/** The target an unattended run should use, from the two per-box opt-ins. */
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

	public static function auto_updates_enabled() {
		return 'none' !== self::auto_target();
	}

	/**
	 * Content changed: queue an automatic update, if the owner asked for one.
	 *
	 * @param int      $post_id Post that changed.
	 * @param \WP_Post $post    Post object.
	 */
	public static function on_content_changed( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post && 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		// Either box being on is enough to queue; auto_index() decides what it may write.
		if ( ! self::auto_updates_enabled() ) {
			return;
		}

		wp_clear_scheduled_hook( self::AUTO_HOOK );
		wp_schedule_single_event( time() + self::AUTO_DEBOUNCE_SECONDS, self::AUTO_HOOK );
	}

	/** The button's operation, run a few minutes after content changes for owners who opted in. */
	public static function auto_index() {
		/**
		 * Filter whether the automatic update runs.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'sitestaffr_auto_index_enabled', true ) ) {
			return;
		}

		// Re-checked here, not just when queued: the owner may have switched off one or both
		// boxes since their last edit, which changes what this run may write.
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

		// Without a secret the generation step cannot authenticate, and an unattended run
		// would park a red error on the Settings screen of a site that is not connected yet.
		$has_secret = get_option( 'sitestaffr_site_api_secret' ) || get_option( 'sitestaffr_api_secret' );
		if ( ! $has_secret ) {
			return;
		}

		self::start( false, 'changed', $target );
	}

	/** One unit of work: sync the next page or, once the queue is empty, generate the identity. */
	public static function tick() {
		$state = self::get_state();
		if ( ! in_array( $state['status'], array( 'queued', 'syncing', 'generating' ), true ) ) {
			return;
		}

		// Middleware round-trips are slow and this runs unattended; stay inside the 120s
		// ceiling the rest of the plugin uses.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		if ( ! empty( $state['to_check'] ) && is_array( $state['to_check'] ) ) {
			self::check_next_page( $state );
			return;
		}

		// Another request is still opening the last page, and will build the queue from it.
		if ( ! empty( $state['opening'] ) && time() - (int) $state['opening'] < self::OPENING_SECONDS ) {
			wp_schedule_single_event( time() + 30, self::TICK_HOOK );
			return;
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

			// Reading the page can be slow. The cron list this request loaded is old by now, and
			// saving it back would drop what other requests queued meanwhile.
			wp_cache_delete( 'alloptions', 'options' );
			self::schedule_tick();
			return;
		}

		$state = self::get_state();

		// The last page opened ended its request before the queue was built.
		if ( isset( $state['scope'] ) && empty( $state['total_posts'] ) ) {
			self::build_queue( $state );
			return;
		}

		// Indexing is done. Unless the owner opted in, that is the whole job: the prose
		// describing the business is theirs to rewrite.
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

		self::put_state( array( 'status' => 'generating', 'current' => '' ) );

		// State written before 1.42.17 has no target; it came from a run that wrote both.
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
	 * @param string $scope    'all' or 'changed'.
	 * @param array  $to_check Filled with the {id,title} of pages to open before deciding.
	 * @return array|WP_Error List of {id,title}.
	 */
	private static function get_candidates( $scope = 'all', &$to_check = array() ) {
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

		// 'knowledge', not the default 'description'. The description list deliberately drops
		// testimonials, reviews, case studies and results pages, which is exactly backwards
		// for what the agent LEARNS FROM, and it caps at 20.
		$candidates = $admin->get_auto_sync_candidates_for_rest( 'knowledge' );
		$candidates = is_array( $candidates ) ? $candidates : array();

		if ( method_exists( $admin, 'get_theme_text_pages_to_check' ) ) {
			$to_check = $admin->get_theme_text_pages_to_check();
		}

		if ( 'changed' !== $scope || empty( $candidates ) ) {
			return $candidates;
		}

		// Re-embedding an unchanged page costs an API call per chunk, so the recurring path
		// only carries what is new or edited.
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
	 * Chunk and store one post, text only, by calling the REST handlers directly: no HTTP hop, no
	 * logged-in session needed. SiteStaffr_Embed_Backfill adds the embeddings afterwards.
	 *
	 * @return bool Whether the post produced any chunks.
	 */
	private static function sync_post( $post_id ) {
		// The queue was written when the run started; the page may have come down since.
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! SiteStaffr_Knowledge_Manager::is_public_post( $post ) || ! SiteStaffr_Knowledge_Manager::may_read_unasked( $post )
			|| SiteStaffr_Knowledge_Manager::was_removed_by_owner( $post_id ) ) {
			return false;
		}

		// Its text may have gone since it was found, or the theme changed mid-run; the page itself
		// is the only place that says.
		if ( class_exists( 'SiteStaffr_Theme_Text' ) && SiteStaffr_Theme_Text::could_draw( $post )
			&& ( ! SiteStaffr_Content_Chunker::is_theme_drawn( $post )
				|| ( SiteStaffr_Theme_Text::is_confirmed( $post ) && ! SiteStaffr_Theme_Text::check( $post ) ) ) ) {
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
			$embed->set_param( 'automatic', true );

			// The owner can remove the page while it is being read. Their choice wins.
			if ( SiteStaffr_Knowledge_Manager::was_removed_by_owner( $post_id, true ) ) {
				delete_transient( 'sitestaffr_sync_' . $post_id );
				return false;
			}
			$api->knowledge_embed_batch( $embed );

			$done = $end;
		}

		if ( SiteStaffr_Knowledge_Manager::was_removed_by_owner( $post_id, true ) ) {
			SiteStaffr_Knowledge_Manager::delete_post_chunks( $post_id );
			return false;
		}

		return true;
	}
}
