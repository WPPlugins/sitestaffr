<?php
/**
 * Salesforce integration, plugin side. The middleware is the OAuth client and push
 * engine; this class talks to it over the HMAC channel and records each lead's sync
 * status on the call row.
 *
 * The push runs from one WP-Cron event, so finalizing a conversation is never delayed.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
class SiteStaffr_Salesforce {

	const PUSH_HOOK = 'sitestaffr_sf_push_lead';

	/** Args: ( call_id, attempt ). Separate from PUSH_HOOK so a first push and a retry never collide. */
	const RETRY_HOOK = 'sitestaffr_sf_retry_lead';

	/**
	 * Seconds before each automatic retry of a lead the middleware answered 'queued' for:
	 * 5 min, 30 min, 2 h, 6 h, 24 h. Long enough to outlast a Salesforce outage or an owner's
	 * reconnect the next morning; after that the row offers only the manual Retry.
	 */
	const RETRY_DELAYS = array( 300, 1800, 7200, 21600, 86400 );

	/**
	 * The 'queued' reasons a timer may retry: each says no Lead was created and the middleware
	 * released its claim. Not 'timeout' or no answer (the create may have saved, and a retry after
	 * the claim's 10 minutes would make a second Lead), nor 'in_progress' (the push holding the
	 * claim records its own outcome).
	 */
	const RETRY_REASONS = array( 'transient_error', 'reconnect_required', 'error' );

	const STATUS_TRANSIENT = 'sitestaffr_sf_status';

	/** Lets never-connected sites skip every middleware round-trip. */
	const CONNECTED_FLAG = 'sitestaffr_sf_connected_once';

	/**
	 * @param int    $call_id        Call record ID.
	 * @param string $status         Unused; hook signature parity.
	 * @param array  $contact_fields Function-call contact fields.
	 */
	public static function maybe_push_on_completed( $call_id, $status = '', $contact_fields = array() ) {
		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return;
		}
		// ⚠️ Judged against the FORM this conversation used, not literal field names: a Guided
		// Form collecting `work_email` and `mobile` is a perfect lead, and is_qualified() alone
		// would silently decline to push every one of them.
		// ⚠️ The fields the lead flag judged, not the hook's original array: a name or phone recovered
		// from the transcript can be what makes the conversation a lead, and the two decisions must agree
		// (push_lead() refuses a row that is not flagged, so a mismatch drops the lead silently).
		if ( class_exists( 'SiteStaffr_AI_Summary_Generator' ) ) {
			$contact_fields = SiteStaffr_AI_Summary_Generator::recovered_contact_fields( $call_id, $contact_fields );
		}
		if ( ! class_exists( 'SiteStaffr_Leads' ) || ! SiteStaffr_Leads::qualifies_for_call( $call_id, $contact_fields ) ) {
			return;
		}
		self::schedule_push( $call_id );
	}

	/**
	 * Queue one push on cron. Shared by conversations (above) and forms sent from a page (#466),
	 * which never fire sitestaffr_call_completed.
	 *
	 * @return bool True when a push is queued (or already was).
	 */
	public static function schedule_push( $call_id ) {
		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return false;
		}
		// The local flag, not a live status call: a status-endpoint blip must not drop the push.
		if ( ! get_option( self::CONNECTED_FLAG ) ) {
			return false;
		}
		if ( ! wp_next_scheduled( self::PUSH_HOOK, array( $call_id ) ) ) {
			wp_schedule_single_event( time(), self::PUSH_HOOK, array( $call_id ) );
			if ( function_exists( 'spawn_cron' ) ) {
				spawn_cron();
			}
		}
		return true;
	}

	/**
	 * Mark a lead as kept back from Salesforce (#692): a form lead the spam check could not verify is
	 * not pushed on its own, because in that state anyone can post one. The row then offers the manual
	 * push (see can_repush()). Nothing is written while Salesforce is not connected.
	 */
	public static function hold( $call_id ) {
		$call_id = absint( $call_id );
		if ( ! $call_id || ! get_option( self::CONNECTED_FLAG ) ) {
			return;
		}
		self::store_sync_result( $call_id, 'held', '' );
	}

	/**
	 * Idempotent at the middleware (keyed on session_id). A 'queued' answer whose reason is in
	 * RETRY_REASONS schedules the next automatic retry; any other answer cancels the ones waiting.
	 *
	 * @param int $call_id Call record ID.
	 * @param int $attempt Automatic retries already made (RETRY_HOOK passes it; 0 otherwise).
	 * @return string 'synced'|'queued'|'skipped'|'failed'.
	 */
	public static function push_lead( $call_id, $attempt = 0 ) {
		$call_id = absint( $call_id );
		if ( ! $call_id ) {
			return 'failed';
		}

		$call = self::get_call( $call_id );
		if ( ! $call || empty( $call->is_qualified_lead ) ) {
			self::clear_retries( $call_id );
			return 'skipped';
		}

		$payload  = self::build_lead_payload( $call );
		$response = self::call_middleware( '/api/integrations/salesforce/push-lead', $payload );

		// No answer at all says nothing about Salesforce, so it is 'queued', not 'failed': 'failed'
		// only ever means Salesforce refused the lead. The plugin gives up after 10 s while the
		// middleware may wait 20 s on Salesforce, so the create may still have saved.
		$sync_status = 'queued';
		$reason      = 'no_response';
		$lead_id     = '';
		$error_code  = '';
		if ( is_array( $response ) && ! empty( $response['status'] ) ) {
			$sync_status = sanitize_key( $response['status'] );
			$reason      = isset( $response['reason'] ) ? sanitize_key( $response['reason'] ) : '';
			// Another push holds the claim and will store its own outcome; writing 'queued' now
			// could land after its 'synced'.
			if ( 'queued' === $sync_status && 'in_progress' === $reason ) {
				return $sync_status;
			}
			if ( 'synced' === $sync_status && ! empty( $response['salesforce_lead_id'] ) ) {
				$lead_id = substr( sanitize_text_field( $response['salesforce_lead_id'] ), 0, 32 );
			}
			if ( 'failed' === $sync_status ) {
				$error_code = self::sanitize_error_code( isset( $response['salesforce_error'] ) ? $response['salesforce_error'] : '' );
			}
			// Dead connection: bust the status cache so the admin shows the reconnect nudge.
			if ( 'reconnect_required' === $reason ) {
				delete_transient( self::STATUS_TRANSIENT );
			}
		}

		self::store_sync_result( $call_id, $sync_status, $lead_id, $error_code );

		if ( 'queued' === $sync_status && in_array( $reason, self::RETRY_REASONS, true ) ) {
			self::schedule_retry( $call_id, (int) $attempt );
		} else {
			self::clear_retries( $call_id );
		}
		return $sync_status;
	}

	/**
	 * Schedule the automatic retry after $attempt, unless one is already waiting (a manual
	 * Retry while the timer runs must not start a second chain) or the retries are used up.
	 */
	private static function schedule_retry( $call_id, $attempt ) {
		$delays = self::RETRY_DELAYS;
		if ( $attempt < 0 || $attempt >= count( $delays ) || self::retry_pending( $call_id ) ) {
			return;
		}
		wp_schedule_single_event( time() + $delays[ $attempt ], self::RETRY_HOOK, array( (int) $call_id, $attempt + 1 ) );
	}

	/** Whether an automatic retry is waiting for this lead: the only time "will retry" is true. */
	public static function retry_pending( $call_id ) {
		$call_id = (int) $call_id;
		$count   = count( self::RETRY_DELAYS );
		for ( $next = 1; $next <= $count; $next++ ) {
			if ( wp_next_scheduled( self::RETRY_HOOK, array( $call_id, $next ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function clear_retries( $call_id ) {
		$call_id = (int) $call_id;
		$count   = count( self::RETRY_DELAYS );
		for ( $next = 1; $next <= $count; $next++ ) {
			wp_clear_scheduled_hook( self::RETRY_HOOK, array( $call_id, $next ) );
		}
	}

	/** Salesforce error codes are UPPER_SNAKE; anything else is stored as 'UNKNOWN'. */
	private static function sanitize_error_code( $code ) {
		$code = strtoupper( (string) $code );
		if ( '' === $code || ! preg_match( '/^[A-Z][A-Z0-9_]{0,63}$/', $code ) ) {
			return 'UNKNOWN';
		}
		return $code;
	}

	/**
	 * The plain reason Salesforce refused a lead, from its error code, for "Salesforce refused
	 * this lead: …". Codes not listed here are shown as they are, so the owner can look one up.
	 *
	 * @param string $code Stored salesforce_error.
	 * @return string
	 */
	public static function refusal_reason( $code ) {
		$code = strtoupper( (string) $code );
		switch ( $code ) {
			case 'REQUIRED_FIELD_MISSING':
				return __( 'a field your Salesforce requires on leads was empty.', 'sitestaffr' );
			case 'FIELD_CUSTOM_VALIDATION_EXCEPTION':
				return __( 'one of your Salesforce validation rules blocked it.', 'sitestaffr' );
			case 'DUPLICATES_DETECTED':
			case 'DUPLICATE_VALUE':
				return __( 'your Salesforce duplicate rules matched it to a record you already have.', 'sitestaffr' );
			case 'INVALID_EMAIL_ADDRESS':
				return __( 'the email address was not accepted.', 'sitestaffr' );
			case 'STRING_TOO_LONG':
				return __( 'a value was too long for its Salesforce field.', 'sitestaffr' );
			case 'INVALID_OR_NULL_FOR_RESTRICTED_PICKLIST':
				return __( 'a value is not one of the choices in a Salesforce picklist.', 'sitestaffr' );
			case 'INSUFFICIENT_ACCESS':
			case 'INSUFFICIENT_ACCESS_OR_READONLY':
			case 'INSUFFICIENT_ACCESS_ON_CROSS_REFERENCE_ENTITY':
				return __( 'the Salesforce user you connected is not allowed to create leads.', 'sitestaffr' );
			case 'INVALID_FIELD':
			case 'INVALID_FIELD_FOR_INSERT_UPDATE':
				return __( 'your Salesforce does not accept one of the lead fields we send.', 'sitestaffr' );
			case 'CANNOT_INSERT_UPDATE_ACTIVATE_ENTITY':
				return __( 'an automation on your Salesforce leads, such as a flow or trigger, failed.', 'sitestaffr' );
			case 'API_DISABLED_FOR_ORG':
			case 'API_CURRENTLY_DISABLED':
				return __( 'API access is turned off for your Salesforce.', 'sitestaffr' );
			case '':
			case 'UNKNOWN':
				return __( 'no reason was given.', 'sitestaffr' );
			default:
				/* translators: %s: Salesforce's error code, e.g. "ENTITY_IS_DELETED". */
				return sprintf( __( 'error code %s.', 'sitestaffr' ), $code );
		}
	}

	/**
	 * The one-line Salesforce state of a lead for the Conversations screen, or '' when there is
	 * nothing to say. 'queued' reads "will retry" only while a retry is actually scheduled.
	 *
	 * @param object $call Call row (needs id, salesforce_sync, salesforce_error).
	 * @return string
	 */
	public static function sync_problem_text( $call ) {
		if ( ! is_object( $call ) ) {
			return '';
		}
		$sync = isset( $call->salesforce_sync ) ? (string) $call->salesforce_sync : '';
		if ( 'failed' === $sync ) {
			$code = isset( $call->salesforce_error ) ? (string) $call->salesforce_error : '';
			if ( '' === $code ) {
				// Rows from before the reason was stored.
				return __( 'Salesforce: could not sync', 'sitestaffr' );
			}
			/* translators: %s: the plain reason, e.g. "a field your Salesforce requires on leads was empty." */
			return sprintf( __( 'Salesforce refused this lead: %s', 'sitestaffr' ), self::refusal_reason( $code ) );
		}
		if ( 'queued' === $sync ) {
			return self::retry_pending( isset( $call->id ) ? $call->id : 0 )
				? __( 'Salesforce: will retry', 'sitestaffr' )
				: __( 'Salesforce: not sent yet', 'sitestaffr' );
		}
		if ( 'held' === $sync ) {
			return __( 'Salesforce: not sent (Not verified)', 'sitestaffr' );
		}
		return '';
	}

	/** The Conversations list's chip for a lead Salesforce refused, the reason in its tooltip. */
	public static function refused_chip( $call ) {
		if ( ! is_object( $call ) || ! isset( $call->salesforce_sync ) || 'failed' !== (string) $call->salesforce_sync ) {
			return '';
		}
		return '<span class="sitestaffr-st-sf-refused" title="' . esc_attr( self::sync_problem_text( $call ) ) . '">' . esc_html__( 'Not in Salesforce', 'sitestaffr' ) . '</span>';
	}

	/**
	 * @param object $call Call row (needs id, session_id, lead_*, ai_summary, service_type, started_at).
	 * @return array
	 */
	public static function build_lead_payload( $call ) {
		$settings = get_option( 'sitestaffr_settings', array() );
		$company  = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : '';

		// chat_* is text; 'form' is a form sent from a page (#466); everything else is voice.
		$service = isset( $call->service_type ) ? (string) $call->service_type : '';
		$is_form = class_exists( 'SiteStaffr_Form_Submissions' ) && SiteStaffr_Call_Manager::is_form( $service );
		$channel = $is_form ? 'form' : ( ( 0 === strpos( $service, 'chat' ) ) ? 'text' : 'voice' );

		$summary = isset( $call->ai_summary ) ? stripslashes( (string) $call->ai_summary ) : '';
		// A form recap is a list of answers; one per line reads better in a CRM than one run-on line.
		$recap = $is_form ? SiteStaffr_Form_Submissions::recap_text( $summary ) : wp_strip_all_tags( $summary );

		// The default 30 days: this link lands in a third-party CRM, so no case for longer.
		$transcript_url = '';
		if ( class_exists( 'SiteStaffr_Magic_Link' ) ) {
			$transcript_url = SiteStaffr_Magic_Link::generate_transcript_url( (int) $call->id );
		}

		return array(
			'session_id'    => isset( $call->session_id ) ? (string) $call->session_id : '',
			'name'          => isset( $call->lead_name ) ? (string) $call->lead_name : '',
			'phone'         => isset( $call->lead_phone ) ? (string) $call->lead_phone : '',
			'email'         => isset( $call->lead_email ) ? (string) $call->lead_email : '',
			'lead_interest' => isset( $call->lead_interest ) ? (string) $call->lead_interest : '',
			'company'       => $company,
			'recap'         => $recap,
			'occurred_at'   => self::to_iso_eastern( isset( $call->started_at ) ? $call->started_at : 0 ),
			'channel'       => $channel,
			'transcript_url' => $transcript_url,
		);
	}

	/**
	 * Whether a call row offers a manual push. Includes already-synced leads: the
	 * transcript link expires and nothing else refreshes it, and the push updates the
	 * same Lead rather than duplicating it. 'skipped' and never-attempted rows would
	 * only skip again.
	 *
	 * @param  object $call Call row (needs is_qualified_lead, salesforce_sync).
	 * @return bool
	 */
	public static function can_repush( $call ) {
		if ( ! is_object( $call ) || empty( $call->is_qualified_lead ) ) {
			return false;
		}

		$sync = isset( $call->salesforce_sync ) ? (string) $call->salesforce_sync : '';

		return in_array( $sync, array( 'failed', 'queued', 'synced', 'held' ), true );
	}

	/** The authorize URL the browser redirects to, or '' on failure. */
	public static function get_authorize_url() {
		$response = self::call_middleware( '/api/integrations/salesforce/authorize-url', array() );
		return ( is_array( $response ) && ! empty( $response['authorize_url'] ) )
			? esc_url_raw( $response['authorize_url'] )
			: '';
	}

	/**
	 * Cached connection status: connected, org_name, connected_at, edition_ok,
	 * needs_reconnect.
	 *
	 * @param bool $force Bypass the cache.
	 * @return array
	 */
	public static function get_status( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::STATUS_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = self::call_middleware( '/api/integrations/salesforce/status', array() );
		$status   = array( 'connected' => false );
		if ( is_array( $response ) ) {
			$status = array(
				'connected'       => ! empty( $response['connected'] ),
				'org_name'        => isset( $response['org_name'] ) ? sanitize_text_field( $response['org_name'] ) : '',
				'connected_at'    => isset( $response['connected_at'] ) ? sanitize_text_field( $response['connected_at'] ) : '',
				'edition_ok'      => ! isset( $response['edition_ok'] ) || ! empty( $response['edition_ok'] ),
				'needs_reconnect' => ! empty( $response['needs_reconnect'] ),
			);
			if ( ! empty( $status['connected'] ) && ! get_option( self::CONNECTED_FLAG ) ) {
				update_option( self::CONNECTED_FLAG, 1, false );
			}
		}
		set_transient( self::STATUS_TRANSIENT, $status, 5 * MINUTE_IN_SECONDS );
		return $status;
	}

	/** Revoke and clear at the middleware, and drop the cache. */
	public static function disconnect() {
		$response = self::call_middleware( '/api/integrations/salesforce/disconnect', array() );
		delete_transient( self::STATUS_TRANSIENT );
		delete_option( self::CONNECTED_FLAG );
		return is_array( $response ) && ! empty( $response['disconnected'] );
	}

	/**
	 * Signed POST to a middleware Salesforce endpoint.
	 *
	 * @param string $path Middleware path (leading slash).
	 * @param array  $body Request body (site_token + site_url are added).
	 * @return array|null Decoded body, or null on transport/config failure.
	 */
	private static function call_middleware( $path, $body ) {
		if ( ! class_exists( 'SiteStaffr_Public_Middleware_Client' ) ) {
			return null;
		}
		$api_secret = get_option( 'sitestaffr_site_api_secret', get_option( 'sitestaffr_api_secret', '' ) );
		$preflight  = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $api_secret );
		if ( ! empty( $preflight['missing_api_secret'] ) || ! empty( $preflight['missing_middleware_url'] ) ) {
			return null;
		}

		$body['site_token'] = get_option( 'sitestaffr_site_token', '' );
		$body['site_url']   = esc_url_raw( sitestaffr_canonical_site_url() );

		$endpoint = SiteStaffr_Public_Middleware_Client::build_middleware_endpoint( $preflight['middleware_url'], $path );
		$response = SiteStaffr_Public_Middleware_Client::post_signed_json_with_json_response(
			$endpoint,
			wp_json_encode( $body ),
			$api_secret,
			null,
			'',
			10,
			SiteStaffr_Public_Middleware_Client::extra_headers_json()
		);

		if ( is_wp_error( $response ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Salesforce: middleware call failed — ' . $response->get_error_message() );
			return null;
		}
		$status_code = isset( $response['status_code'] ) ? (int) $response['status_code'] : 0;
		$decoded     = isset( $response['decoded_body'] ) ? $response['decoded_body'] : null;
		if ( 200 !== $status_code || ! is_array( $decoded ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Salesforce: middleware returned status ' . $status_code . ' for ' . $path );
			return null;
		}
		return $decoded;
	}

	/** The error code is cleared on every other outcome, so a later sync never shows an old refusal. */
	private static function store_sync_result( $call_id, $status, $lead_id, $error_code = '' ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$data        = array(
			'salesforce_sync'  => substr( $status, 0, 20 ),
			'salesforce_error' => '' !== $error_code ? $error_code : null,
		);
		$format      = array( '%s', '%s' );
		if ( '' !== $lead_id ) {
			$data['salesforce_lead_id'] = $lead_id;
			$format[]                   = '%s';
		}
		$wpdb->update( $calls_table, $data, array( 'id' => $call_id ), $format, array( '%d' ) );
	}

	private static function get_call( $call_id ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, session_id, service_type, started_at, ai_summary, is_qualified_lead, lead_name, lead_phone, lead_email, lead_interest FROM %i WHERE id = %d',
				$calls_table,
				$call_id
			)
		);
	}

	/** Unix seconds or milliseconds to ISO 8601 in Eastern time. */
	private static function to_iso_eastern( $started_at ) {
		$ts = (int) $started_at;
		if ( $ts > 9999999999 ) {
			$ts = (int) floor( $ts / 1000 );
		}
		if ( $ts <= 0 ) {
			return '';
		}
		try {
			$dt = new DateTime( '@' . $ts );
			$dt->setTimezone( new DateTimeZone( 'America/New_York' ) );
			return $dt->format( 'c' );
		} catch ( Exception $e ) {
			return '';
		}
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
