<?php
/**
 * Conversation insights: topic and unanswered questions per conversation, from the middleware.
 *
 * Never inside the visitor's request: the save only schedules a WP-Cron event, so a slow or failed
 * insights call cannot delay a save, a recap or a lead email.
 *
 * Every path stamps `insights_at`, success or not, so the backfill never retries a failure, an older
 * middleware's 404, or a conversation with nothing to read. Exception: a 429 (daily cap) sets it back
 * to NULL so it is tried again later.
 *
 * A clean reply always stores `ai_unanswered` as a JSON array (`[]` when all answered), so NOT NULL
 * means "analyzed" and the Dashboard says "Nothing to coach" only when somebody checked.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Conversation_Insights {

	const HOOK = 'sitestaffr_conversation_insights';

	const BACKFILL_HOOK = 'sitestaffr_conversation_insights_backfill';

	/** Option set once the backfill has been started, so a later migration does not restart it. */
	const BACKFILL_FLAG = 'sitestaffr_insights_backfill_started';

	const MAX_TOPIC_CHARS    = 80;
	const MAX_QUESTION_CHARS = 200;
	const MAX_QUESTIONS      = 3;
	/** Each business fact sent to the middleware, which caps them at 300 too. */
	const MAX_FACT_CHARS = 300;

	const KNOWN_TOPICS_LIMIT    = 40;
	const KNOWN_QUESTIONS_LIMIT = 40;
	const KNOWN_WINDOW_DAYS     = 90;

	const BACKFILL_BATCH       = 20;
	const BACKFILL_WINDOW_DAYS = 30;
	const BACKFILL_GAP         = 300;
	/** Seconds a batch may spend before it hands the rest to the next one. */
	const BACKFILL_BUDGET = 120;

	/**
	 * Most conversations the backfill ever sends. The middleware alerts at 200 insights a day and
	 * refuses at 500. Live conversations are not counted.
	 */
	const BACKFILL_CAP = 150;

	/** Conversations the backfill has sent so far (toward BACKFILL_CAP). */
	const BACKFILL_COUNT = 'sitestaffr_insights_backfill_count';

	/** After a 429 the backfill resumes this many seconds into the next UTC day (00:05). */
	const BACKFILL_RESUME_OFFSET = 300;

	/** fetch() and run(): the middleware refused with a 429, the site's daily insights cap. */
	const QUOTA_EXCEEDED = 'quota_exceeded';

	/** run(): a request reached the middleware (answered or failed, but not refused for the cap). */
	const SENT = 'sent';

	/**
	 * Queue the insights call for a conversation. Safe to call twice.
	 *
	 * @param bool $refresh True only for a resumed conversation: clears insights_at so run() looks again.
	 *                      Other callers keep run()'s protection against a duplicate paid call.
	 */
	public static function schedule( $call_id, $refresh = false ) {
		global $wpdb;
		$call_id = (int) $call_id;
		if ( $call_id <= 0 ) {
			return;
		}
		if ( true === $refresh ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->prefix . 'phoneease_calls', array( 'insights_at' => null ), array( 'id' => $call_id ), array( '%s' ), array( '%d' ) );
		}
		$args = array( $call_id );
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( time() + 10, self::HOOK, $args );
		}
	}

	/**
	 * Reduce a middleware reply to storable values; anything but a clean `success:true` yields empty values.
	 *
	 * @param mixed $decoded Decoded JSON reply.
	 * @return array{topic:string, unanswered:string[], topic_question?:string} topic_question only when the
	 *         middleware sent one (#672); an older middleware does not.
	 */
	public static function apply_response( $decoded ) {
		$result = array(
			'topic'      => '',
			'unanswered' => array(),
		);
		if ( ! is_array( $decoded ) || true !== ( $decoded['success'] ?? null ) ) {
			return $result;
		}

		$result['topic'] = self::clean_text( $decoded['topic'] ?? null, self::MAX_TOPIC_CHARS );
		if ( array_key_exists( 'topic_question', $decoded ) ) {
			$result['topic_question'] = self::clean_text( $decoded['topic_question'], self::MAX_QUESTION_CHARS );
		}

		$questions = $decoded['unanswered'] ?? null;
		if ( is_array( $questions ) ) {
			$seen = array();
			foreach ( $questions as $question ) {
				$question = self::clean_text( $question, self::MAX_QUESTION_CHARS );
				$key      = mb_strtolower( $question, 'UTF-8' );
				if ( '' === $question || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ]           = true;
				$result['unanswered'][] = $question;
				if ( count( $result['unanswered'] ) >= self::MAX_QUESTIONS ) {
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * Business facts for the insights call: name (falls back to the site title), website, phone, hours.
	 * Corrupt or non-string hours are left out, as in the recap.
	 *
	 * @return array<string,string>
	 */
	public static function business_facts( $settings, $fallback_name, $website ) {
		$settings = is_array( $settings ) ? $settings : array();
		$pick     = function ( $key ) use ( $settings ) {
			return isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ? self::clean_text( $settings[ $key ], self::MAX_FACT_CHARS ) : '';
		};

		$name = $pick( 'business_name' );
		if ( '' === $name ) {
			$name = self::clean_text( $fallback_name, self::MAX_FACT_CHARS );
		}
		$hours = $pick( 'business_hours' );
		if ( in_array( strtolower( $hours ), array( 'minutes seconds', 'minutes', 'seconds' ), true ) ) {
			$hours = '';
		}

		$facts = array(
			'name'    => $name,
			'website' => self::clean_text( $website, self::MAX_FACT_CHARS ),
			'phone'   => $pick( 'business_phone' ),
			'hours'   => $hours,
		);
		return array_filter( $facts, 'strlen' );
	}

	/** Strip markup and control characters, collapse whitespace, cap the length. */
	private static function clean_text( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = preg_replace( '@<(script|style)[^>]*>.*?</\1\s*>@si', '', $value );
		$value = strip_tags( (string) $value );
		$value = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $value );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', (string) $value ) );
		return mb_substr( $value, 0, (int) $max, 'UTF-8' );
	}

	/**
	 * Analyze one conversation. Runs from WP-Cron.
	 *
	 * @return string|null self::SENT when a request reached the middleware, self::QUOTA_EXCEEDED on a 429
	 *                     (insights_at set back to NULL), null when nothing was sent. backfill_batch() reads it.
	 */
	public static function run( $call_id ) {
		global $wpdb;
		$call_id = (int) $call_id;
		if ( $call_id <= 0 ) {
			return;
		}
		$table = $wpdb->prefix . 'phoneease_calls';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, lead_name, is_test_call, minute_quota_exceeded, deleted_at, insights_at, service_type FROM %i WHERE id = %d',
				$table,
				$call_id
			)
		);
		if ( ! $row ) {
			return null;
		}

		// #466: a form sent from a page is not a conversation; it has nothing to analyze.
		if ( isset( $row->service_type ) && SiteStaffr_Call_Manager::is_form( $row->service_type ) ) {
			return null;
		}

		// Already looked at: a duplicate event must not make a second paid call.
		if ( ! empty( $row->insights_at ) ) {
			return null;
		}

		// Stamp first. Whatever happens next, including a fatal inside the HTTP call, this
		// conversation is never picked up by the backfill again. If the stamp cannot be written
		// nothing would stop a retry loop, so there is no call either.
		$stamped = $wpdb->update( $table, array( 'insights_at' => current_time( 'mysql' ) ), array( 'id' => $call_id ), array( '%s' ), array( '%d' ) );
		if ( false === $stamped ) {
			return null;
		}

		if ( ! empty( $row->is_test_call ) || ! empty( $row->minute_quota_exceeded ) || ! empty( $row->deleted_at ) ) {
			return null;
		}

		try {
			$insights = self::fetch( $call_id, $row );
		} catch ( \Throwable $e ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr insights: failed for call ' . $call_id . ' - ' . $e->getMessage() );
			return null;
		}

		// The site hit its daily insights cap. Not looked at after all: clear the stamp so the
		// backfill can try it again on a later day. Stored values are left as they were.
		if ( self::QUOTA_EXCEEDED === $insights ) {
			$wpdb->update( $table, array( 'insights_at' => null ), array( 'id' => $call_id ), array( '%s' ), array( '%d' ) );
			return self::QUOTA_EXCEEDED;
		}
		if ( null === $insights ) {
			return null;
		}
		if ( ! is_array( $insights ) ) {
			return self::SENT;
		}

		// ai_unanswered is always a JSON array. A blank topic leaves the stored one alone.
		$data   = array( 'ai_unanswered' => wp_json_encode( array_values( $insights['unanswered'] ) ) );
		$format = array( '%s' );
		if ( '' !== $insights['topic'] ) {
			$data['ai_topic'] = $insights['topic'];
			$format[]         = '%s';
		}
		$wpdb->update( $table, $data, array( 'id' => $call_id ), $format, array( '%d' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		// The Chat Window's question ideas come from the topics (#615), worded as the middleware asked them (#672).
		if ( isset( $data['ai_topic'] ) && class_exists( 'SiteStaffr_Panel_Questions' ) ) {
			if ( isset( $insights['topic_question'] ) ) {
				SiteStaffr_Panel_Questions::remember( $data['ai_topic'], $insights['topic_question'] );
			}
			SiteStaffr_Panel_Questions::forget();
		}
		return self::SENT;
	}

	/**
	 * Ask the middleware about one conversation.
	 *
	 * @return array{topic:string, unanswered:string[]}|string|false|null Cleaned values on a clean reply;
	 *         self::QUOTA_EXCEEDED on a 429; false when sent but not successful; null when nothing was sent.
	 */
	private static function fetch( $call_id, $row ) {
		$nothing = null;

		$entries = SiteStaffr_AI_Summary_Generator::build_transcript_entries(
			SiteStaffr_Database::get_call_transcripts( $call_id ),
			'agent'
		);
		// A conversation the visitor never spoke in has nothing to read, and never leaves the site.
		if ( ! SiteStaffr_AI_Summary_Generator::has_visitor_turn( $entries ) ) {
			return $nothing;
		}

		$site_token = get_option( 'sitestaffr_site_token' );
		if ( empty( $site_token ) ) {
			return $nothing;
		}

		$timestamp = time();
		$body      = array(
			'site_token'      => $site_token,
			'site_url'        => sitestaffr_canonical_site_url(),
			'timestamp'       => $timestamp,
			'transcript'      => $entries,
			'known_topics'    => self::known_topics( $call_id ),
			'known_questions' => self::known_questions( $call_id ),
		);
		// So the middleware can strip the visitor's own name out of the questions it returns.
		$visitor_name = isset( $row->lead_name ) ? trim( (string) $row->lead_name ) : '';
		if ( '' !== $visitor_name ) {
			$body['visitor_name'] = $visitor_name;
		}
		// So the reader never lists what the agent already knows as unanswered (#473). An older middleware ignores it.
		$facts = self::business_facts( get_option( 'sitestaffr_settings', array() ), get_bloginfo( 'name' ), sitestaffr_canonical_site_url() );
		if ( ! empty( $facts ) ) {
			$body['business_facts'] = $facts;
		}

		$generator = new SiteStaffr_AI_Summary_Generator();
		$response  = wp_remote_post(
			rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/v1/summary/insights',
			array(
				'body'    => wp_json_encode( $body ),
				'headers' => array(
					'Content-Type'           => 'application/json',
					'X-SiteStaffr-Signature' => $generator->generate_request_signature( $body, $timestamp ),
					'X-SiteStaffr-Timestamp' => $timestamp,
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr insights: request failed for call ' . $call_id . ' - ' . $response->get_error_message() );
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr insights: daily insights cap reached, call ' . $call_id . ' will be tried again later' );
			return self::QUOTA_EXCEEDED;
		}
		if ( 200 !== $code ) {
			return false;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) || true !== ( $decoded['success'] ?? null ) ) {
			return false;
		}
		return self::apply_response( $decoded );
	}

	public static function next_utc_day_resume( $now ) {
		return ( intdiv( (int) $now, DAY_IN_SECONDS ) + 1 ) * DAY_IN_SECONDS + self::BACKFILL_RESUME_OFFSET;
	}

	/** Start of the look-back window, in the site-local time `created_at` is written in. */
	private static function window_start( $days ) {
		return wp_date( 'Y-m-d H:i:s', time() - ( (int) $days * DAY_IN_SECONDS ) );
	}

	/** Most frequent topics already in use, so the model reuses a label instead of coining a near-duplicate. */
	private static function known_topics( $call_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'phoneease_calls';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ai_topic FROM %i
				 WHERE ai_topic IS NOT NULL AND ai_topic <> ''
				 AND created_at >= %s AND id <> %d AND deleted_at IS NULL
				 GROUP BY ai_topic ORDER BY COUNT(*) DESC, ai_topic ASC LIMIT %d",
				$table,
				self::window_start( self::KNOWN_WINDOW_DAYS ),
				(int) $call_id,
				self::KNOWN_TOPICS_LIMIT
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_values( array_filter( array_map( 'strval', $rows ), 'strlen' ) );
	}

	/**
	 * Distinct questions already collected, so the model words a repeat the same way. Answered questions
	 * are left out unless asked again afterwards; ones marked "Not needed" are always left out.
	 */
	private static function known_questions( $call_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'phoneease_calls';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ai_unanswered, created_at FROM %i
				 WHERE ai_unanswered IS NOT NULL AND ai_unanswered <> ''
				 AND created_at >= %s AND id <> %d AND deleted_at IS NULL
				 ORDER BY id DESC LIMIT %d",
				$table,
				self::window_start( self::KNOWN_WINDOW_DAYS ),
				(int) $call_id,
				self::KNOWN_QUESTIONS_LIMIT * 5
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$resolved  = SiteStaffr_Coaching::resolved();
		$dismissed = SiteStaffr_Coaching::dismissed();
		$questions = array();
		$seen      = array();
		foreach ( $rows as $row ) {
			$list = json_decode( (string) $row->ai_unanswered, true );
			if ( ! is_array( $list ) ) {
				continue;
			}
			// Newest first, so the first sighting of a question is its newest occurrence.
			$asked_at = date_create( (string) $row->created_at, wp_timezone() );
			$asked_ts = $asked_at ? $asked_at->getTimestamp() : 0;
			foreach ( $list as $question ) {
				if ( ! is_string( $question ) || '' === trim( $question ) ) {
					continue;
				}
				$key = SiteStaffr_Dashboard_Report::question_key( $question );
				if ( '' === $key || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				if ( isset( $dismissed[ $key ] ) ) {
					continue;
				}
				if ( isset( $resolved[ $key ] ) && $resolved[ $key ] >= $asked_ts ) {
					continue;
				}
				$questions[] = $question;
				if ( count( $questions ) >= self::KNOWN_QUESTIONS_LIMIT ) {
					break 2;
				}
			}
		}
		return $questions;
	}

	public static function start_backfill() {
		if ( get_option( self::BACKFILL_FLAG ) ) {
			return;
		}
		update_option( self::BACKFILL_FLAG, 1, false );
		if ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::BACKFILL_HOOK );
		}
	}

	/**
	 * Analyze up to 20 conversations not yet looked at, newest first, from WP-Cron. The next batch is queued
	 * before this one starts; an empty batch ends the chain. Also stops on a 429 (resumes 00:05 UTC the
	 * next day) or once BACKFILL_CAP conversations have been sent.
	 */
	public static function backfill_batch() {
		global $wpdb;
		$sent = max( 0, (int) get_option( self::BACKFILL_COUNT, 0 ) );
		$room = self::BACKFILL_CAP - $sent;
		if ( $room <= 0 ) {
			wp_clear_scheduled_hook( self::BACKFILL_HOOK );
			return;
		}

		$table = $wpdb->prefix . 'phoneease_calls';
		$since = self::window_start( self::BACKFILL_WINDOW_DAYS );
		$where = "insights_at IS NULL AND created_at >= %s AND (is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL AND (service_type IS NULL OR service_type <> 'form')";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE $where ORDER BY created_at DESC, id DESC LIMIT %d",
				$table,
				$since,
				min( self::BACKFILL_BATCH, $room )
			)
		);

		if ( empty( $ids ) ) {
			wp_clear_scheduled_hook( self::BACKFILL_HOOK );
			return;
		}

		// Queue the next batch BEFORE working through this one, so a host timeout or fatal mid-batch cannot stall the backfill.
		if ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time() + self::BACKFILL_GAP, self::BACKFILL_HOOK );
		}

		$started = time();
		foreach ( $ids as $id ) {
			$result = self::run( (int) $id );
			if ( self::QUOTA_EXCEEDED === $result ) {
				// Stop for the day. Replace the queued next batch with one at 00:05 UTC tomorrow.
				wp_clear_scheduled_hook( self::BACKFILL_HOOK );
				wp_schedule_single_event( self::next_utc_day_resume( time() ), self::BACKFILL_HOOK );
				break;
			}
			if ( self::SENT === $result ) {
				// Written per row, so a fatal mid-batch cannot lose count and overshoot the cap.
				update_option( self::BACKFILL_COUNT, ++$sent, false );
				if ( $sent >= self::BACKFILL_CAP ) {
					wp_clear_scheduled_hook( self::BACKFILL_HOOK );
					break;
				}
			}
			if ( time() - $started > self::BACKFILL_BUDGET ) {
				break;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
