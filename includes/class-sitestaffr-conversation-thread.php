<?php
/**
 * One conversation across typing and talking (#635).
 *
 * A visitor who switches between text chat and voice has one conversation, saved in parts: each
 * mode ends its own session and saves on its own. The first part that saves is the conversation
 * row. Every later part is folded into that row, so every screen that reads conversations still
 * sees one row per conversation.
 *
 * The parts are recorded in the row's `thread` column as JSON:
 * { "parts": [ { "sid", "mode": "text"|"voice", "turns", "seconds" } ], "pending": 0|1,
 *   "lead_fired": 0|1 }.
 * `pending` means sitestaffr_call_completed has not fired for this conversation yet, because the
 * part that saved ended in a switch and another part is expected. `lead_fired` means it has fired
 * for this conversation as a qualified lead, so two parts saving together cannot both send it.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Conversation_Thread {

	/** WP-Cron hook that completes a conversation whose visitor switched and never came back. */
	const COMPLETE_HOOK = 'sitestaffr_thread_complete';

	/**
	 * A part joins only a conversation that started this recently. A chat lives while the panel is
	 * open, so hours rather than days; the bound keeps an old session id from reopening a
	 * conversation the owner has already read.
	 */
	const HEAD_MAX_AGE = 43200;

	/**
	 * How long a held completion waits for the next part. The fallback is pushed back only when a
	 * part saves, and a text part has no length cap (it ends 10 minutes after its last message),
	 * so this has to outlast a long text chat or the recap and email go out mid-chat.
	 */
	const COMPLETE_DELAY = 7200;

	/** Option: conversation id => when its fallback is due, for sites where WP-Cron does not run. */
	const HELD_OPTION = 'sitestaffr_thread_held';

	/**
	 * Read a stored `thread` value.
	 *
	 * @param mixed $raw The column value.
	 * @return array{parts: array<int, array{sid:string,mode:string,turns:int,seconds:int}>, pending:int}
	 */
	public static function decode( $raw ) {
		$empty  = array(
			'parts'      => array(),
			'pending'    => 0,
			'lead_fired' => 0,
		);
		$thread = ( is_string( $raw ) && '' !== $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $thread ) || empty( $thread['parts'] ) || ! is_array( $thread['parts'] ) ) {
			return $empty;
		}
		$parts = array();
		foreach ( $thread['parts'] as $part ) {
			if ( ! is_array( $part ) || ! isset( $part['sid'] ) ) {
				continue;
			}
			$parts[] = array(
				'sid'     => (string) $part['sid'],
				'mode'    => ( isset( $part['mode'] ) && 'voice' === $part['mode'] ) ? 'voice' : 'text',
				'turns'   => isset( $part['turns'] ) ? max( 0, (int) $part['turns'] ) : 0,
				'seconds' => isset( $part['seconds'] ) ? max( 0, (int) $part['seconds'] ) : 0,
				'row'     => isset( $part['row'] ) ? max( 0, (int) $part['row'] ) : 0,
			);
		}
		return array(
			'parts'      => $parts,
			'pending'    => empty( $thread['pending'] ) ? 0 : 1,
			'lead_fired' => empty( $thread['lead_fired'] ) ? 0 : 1,
		);
	}

	/**
	 * Where the visitor changed mode: transcript position (0-based, the turn the divider goes
	 * before) => the mode switched to.
	 *
	 * @param object $call Conversation row.
	 * @return array<int,string>
	 */
	public static function switches( $call ) {
		$thread   = self::decode( isset( $call->thread ) ? $call->thread : '' );
		$switches = array();
		$offset   = 0;
		$mode     = null;
		foreach ( $thread['parts'] as $part ) {
			if ( 0 === $part['turns'] ) {
				continue;
			}
			if ( null !== $mode && $part['mode'] !== $mode ) {
				$switches[ $offset ] = $part['mode'];
			}
			$mode    = $part['mode'];
			$offset += $part['turns'];
		}
		return $switches;
	}

	/**
	 * The divider's words for a switch.
	 *
	 * @param string $mode 'voice' or 'text'.
	 * @return string
	 */
	public static function switch_label( $mode ) {
		return 'voice' === $mode ? __( 'Switched to voice chat', 'sitestaffr' ) : __( 'Switched to text chat', 'sitestaffr' );
	}

	/**
	 * How long the whole conversation lasted. A conversation that began as voice keeps only its
	 * own voice seconds in call_duration (that column is what voice minutes are summed from), so
	 * the length of the whole chat comes from the parts.
	 *
	 * @param object $call Conversation row.
	 * @return int Seconds.
	 */
	public static function seconds( $call ) {
		$thread = self::decode( isset( $call->thread ) ? $call->thread : '' );
		if ( count( $thread['parts'] ) < 2 ) {
			return isset( $call->call_duration ) ? (int) $call->call_duration : 0;
		}
		return (int) array_sum( array_column( $thread['parts'], 'seconds' ) );
	}

	/**
	 * Whether later parts have been folded into this conversation.
	 *
	 * @param int $call_id Conversation id.
	 * @return bool
	 */
	public static function has_later_parts( $call_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$thread = $wpdb->get_var( $wpdb->prepare( 'SELECT thread FROM %i WHERE id = %d', $wpdb->prefix . 'phoneease_calls', (int) $call_id ) );
		return count( self::decode( $thread )['parts'] ) > 1;
	}

	/**
	 * The conversation a later part names, when this request may add to it.
	 *
	 * ⚠️ `continues` arrives on an unauthenticated endpoint. It is honored only for a live
	 * conversation that started recently on the same device (the sitestaffr_vid cookie, or the
	 * same IP when the conversation has no device id). Anything else returns null and the part saves as
	 * its own conversation. A database without the `thread` column fails the SELECT and returns
	 * null too, so such a site keeps the old behavior.
	 *
	 * @param string $continues  Session id of the conversation's first part.
	 * @param string $visitor_id Device id of this request, '' when none.
	 * @param string $ip_address IP of this request.
	 * @return object|null
	 */
	public static function find_head( $continues, $visitor_id, $ip_address ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$head = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, session_id, service_type, call_duration, started_at, visitor_id, visitor_ip, is_test_call, thread FROM %i WHERE session_id = %s AND deleted_at IS NULL AND purged_at IS NULL LIMIT 1',
				$wpdb->prefix . 'phoneease_calls',
				$continues
			)
		);
		return ( $head && self::may_add_to( $head, $visitor_id, $ip_address ) ) ? $head : null;
	}

	/**
	 * Whether this request may add to or rewrite a saved conversation (#635, #729).
	 *
	 * ⚠️ A session id is not proof of anything: it arrives on an unauthenticated endpoint. Only a
	 * chat conversation (never a form submission) that started recently on the same device may be
	 * changed. The caller excludes conversations in the Trash or deleted for good.
	 *
	 * @param object $row        Row with service_type, started_at, visitor_id and visitor_ip.
	 * @param string $visitor_id Device id of this request, '' when none.
	 * @param string $ip_address IP of this request.
	 * @return bool
	 */
	public static function may_add_to( $row, $visitor_id, $ip_address ) {
		if ( SiteStaffr_Call_Manager::is_form( $row->service_type ) ) {
			return false;
		}
		if ( (int) $row->started_at < time() - self::HEAD_MAX_AGE ) {
			return false;
		}
		// A conversation that has a device id is changed by that device only: the IP comes from
		// request headers, so it stands in only for a conversation that never had a device id.
		$row_device = (string) $row->visitor_id;
		if ( '' !== $row_device ) {
			return hash_equals( $row_device, (string) $visitor_id );
		}
		$row_ip = (string) $row->visitor_ip;
		return '' !== $row_ip && $row_ip === (string) $ip_address;
	}

	/**
	 * Fold a later part into its conversation. The caller holds the conversation's session lock.
	 *
	 * @param object $head Row from find_head().
	 * @param array  $part { sid, mode, transcript, seconds, ended_by, switching, visitor_id,
	 *                       service_type, persona, realtime_usage }.
	 * @return array{call_id:int, fire:bool, pending:bool, is_new:bool}
	 *         fire: this save ends a conversation whose completion was held back.
	 *         pending: completion is still held back after this save.
	 */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	public static function fold( $head, $part ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$turns_table = $wpdb->prefix . 'phoneease_transcripts';
		$head_id     = (int) $head->id;

		$turn_ids = array_map(
			'intval',
			(array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE call_id = %d ORDER BY id ASC', $turns_table, $head_id ) )
		);
		$thread   = self::decode( $head->thread );
		if ( empty( $thread['parts'] ) ) {
			$thread['parts'][] = array(
				'sid'     => (string) $head->session_id,
				'mode'    => 'text' === SiteStaffr_Call_Manager::get_channel_mode( $head->service_type ) ? 'text' : 'voice',
				'turns'   => count( $turn_ids ),
				'seconds' => (int) $head->call_duration,
				'row'     => 0,
			);
		} elseif ( 1 === count( $thread['parts'] ) ) {
			// The first part may have been saved again, with more turns, after its counts were recorded.
			$thread['parts'][0]['turns']   = count( $turn_ids );
			$thread['parts'][0]['seconds'] = (int) $head->call_duration;
		}

		$turns = 0;
		foreach ( $part['transcript'] as $turn ) {
			if ( isset( $turn['role'], $turn['text'] ) ) {
				++$turns;
			}
		}

		$index = null;
		foreach ( $thread['parts'] as $i => $stored ) {
			if ( $stored['sid'] === $part['sid'] ) {
				$index = $i;
			}
		}
		$is_new = null === $index;
		if ( $is_new ) {
			SiteStaffr_Public_Conversation_Usage::insert_transcript_turns( $head_id, $part['transcript'] );
			$thread['parts'][] = array(
				'sid'     => (string) $part['sid'],
				'mode'    => $part['mode'],
				'turns'   => $turns,
				'seconds' => (int) $part['seconds'],
				'row'     => 0,
			);
			$index             = count( $thread['parts'] ) - 1;
		} else {
			// A part saved again (a tab-hide beacon, then the visitor came back and went on). Only
			// the last part can still be growing: an earlier one ended when the visitor switched.
			$is_last = count( $thread['parts'] ) - 1 === $index;
			if ( $is_last && $index > 0 && $turns > $thread['parts'][ $index ]['turns'] ) {
				// The last part's turns are the tail of the transcript, whatever the earlier counts say.
				$offset = max( 0, count( $turn_ids ) - $thread['parts'][ $index ]['turns'] );
				$wpdb->query( 'START TRANSACTION' );
				foreach ( array_slice( $turn_ids, $offset ) as $stale_id ) {
					$wpdb->delete( $turns_table, array( 'id' => $stale_id ), array( '%d' ) );
				}
				SiteStaffr_Public_Conversation_Usage::insert_transcript_turns( $head_id, $part['transcript'] );
				$wpdb->query( 'COMMIT' );
				$thread['parts'][ $index ]['turns'] = $turns;
			}
			$thread['parts'][ $index ]['seconds'] = max( $thread['parts'][ $index ]['seconds'], (int) $part['seconds'] );
		}

		$was_pending       = 1 === $thread['pending'];
		$switching         = ! empty( $part['switching'] );
		$thread['pending'] = ( $was_pending && $switching ) ? 1 : 0;

		$update  = array(
			'is_read' => 0,
			'thread'  => wp_json_encode( $thread ),
		);
		$formats = array( '%d', '%s' );
		if ( count( $thread['parts'] ) - 1 === $index ) {
			$update['ended_by'] = $part['ended_by'];
			$formats[]          = '%s';
		}
		// Voice minutes are summed from call_duration on voice rows, so only a conversation that
		// began as text may carry the whole chat's length there.
		if ( 'text' === $thread['parts'][0]['mode'] ) {
			$update['call_duration'] = (int) array_sum( array_column( $thread['parts'], 'seconds' ) );
			$formats[]               = '%d';
		}
		$usage_row = $head_id;
		if ( 'voice' === $part['mode'] ) {
			$minutes_row                      = self::keep_voice_minutes( $head, $part, $thread['parts'][ $index ]['row'], $thread['parts'][ $index ]['seconds'] );
			$thread['parts'][ $index ]['row'] = $minutes_row;
			$update['thread']                 = wp_json_encode( $thread );
			$usage_row                        = $minutes_row ? $minutes_row : $head_id;
		}
		$wpdb->update( $calls_table, $update, array( 'id' => $head_id ), $formats, array( '%d' ) );
		if ( $is_new && ! empty( $part['realtime_usage'] ) ) {
			SiteStaffr_Public_Conversation_Usage::log_realtime_usage_metadata( $usage_row, $part['realtime_usage'] );
		}

		return array(
			'call_id' => $head_id,
			'fire'    => $was_pending && ! $switching,
			'pending' => 1 === $thread['pending'],
			'is_new'  => $is_new,
		);
	}

	/**
	 * Keep a folded voice part's seconds where voice minutes are summed from: a voice row of its
	 * own, in the state Empty Trash leaves a row in (trashed, purged, no session id, no transcript,
	 * no contact details), so no list shows it and no later save can find it.
	 *
	 * ⚠️ The row is reached by the id recorded in the thread, never by the request's session id:
	 * that id is visitor-supplied and could name someone else's conversation.
	 *
	 * @param object $head    Conversation row.
	 * @param array  $part    The voice part.
	 * @param int    $row_id  The part's minutes row, 0 when it has none yet.
	 * @param int    $seconds The part's length.
	 * @return int Row id, 0 on failure.
	 */
	private static function keep_voice_minutes( $head, $part, $row_id, $seconds ) {
		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$now         = current_time( 'mysql' );

		if ( $row_id ) {
			$wpdb->update( $calls_table, array( 'call_duration' => (int) $seconds ), array( 'id' => (int) $row_id ), array( '%d' ), array( '%d' ) );
			return (int) $row_id;
		}

		$inserted = $wpdb->insert(
			$calls_table,
			array(
				// NOT NULL with no default: strict-mode MySQL rejects an insert that leaves it out.
				'session_id'    => '',
				'service_type'  => (string) $part['service_type'],
				'persona'       => (string) $part['persona'],
				'call_status'   => 'completed',
				'call_duration' => (int) $seconds,
				'started_at'    => time() - (int) $seconds,
				'is_read'       => 1,
				'is_test_call'  => ( ! empty( $head->is_test_call ) || SiteStaffr_Test_Mode::claim_pending( $part['sid'] ) ) ? 1 : 0,
				'created_at'    => $now,
				'deleted_at'    => $now,
				'purged_at'     => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * A conversation's first part ended in a switch: hold its completion back for the next part.
	 *
	 * @param int    $call_id    Conversation id.
	 * @param string $session_id The part's session id.
	 * @param string $mode       'text' or 'voice'.
	 * @param int    $turns      Turns stored.
	 * @param int    $seconds    Part length.
	 * @return bool False when it could not be held (no cron, no `thread` column): complete it now.
	 */
	public static function defer_completion( $call_id, $session_id, $mode, $turns, $seconds ) {
		global $wpdb;
		if ( ! self::schedule_completion( $call_id ) ) {
			return false;
		}
		$thread  = array(
			'parts'   => array(
				array(
					'sid'     => (string) $session_id,
					'mode'    => 'text' === $mode ? 'text' : 'voice',
					'turns'   => (int) $turns,
					'seconds' => (int) $seconds,
				),
			),
			'pending' => 1,
		);
		$updated = $wpdb->update( $wpdb->prefix . 'phoneease_calls', array( 'thread' => wp_json_encode( $thread ) ), array( 'id' => (int) $call_id ), array( '%s' ), array( '%d' ) );
		if ( false === $updated ) {
			self::forget( $call_id );
			return false;
		}
		return true;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Queue (or push back) the fallback that completes a conversation whose next part never saves:
	 * a WP-Cron event, and an entry sweep() reads on sites where WP-Cron does not run.
	 *
	 * @param int $call_id Conversation id.
	 * @return bool
	 */
	public static function schedule_completion( $call_id ) {
		$call_id = (int) $call_id;
		$due     = time() + self::COMPLETE_DELAY;
		wp_clear_scheduled_hook( self::COMPLETE_HOOK, array( $call_id ) );
		if ( true !== wp_schedule_single_event( $due, self::COMPLETE_HOOK, array( $call_id ) ) ) {
			return false;
		}
		self::change_held( $call_id, $due );
		return true;
	}

	/**
	 * Complete every held conversation whose fallback time has passed. Runs after a save's response
	 * and after an admin page is sent, so a site with WP-Cron off or blocked still gets its recap
	 * and email. ⚠️ Slow (AI recap, email): never call it before the response.
	 *
	 * @return void
	 */
	public static function sweep() {
		$held = self::held();
		$now  = time();
		foreach ( $held as $call_id => $due ) {
			if ( (int) $due <= $now ) {
				self::complete_pending( (int) $call_id );
			}
		}
	}

	/**
	 * admin_init: complete what is overdue, after the page has been sent. A completion writes the
	 * AI recap and sends the email, which can take 30 seconds, so it never runs inside the request:
	 * not in admin-ajax.php (admin_init fires there before every visitor request too), and on an
	 * admin page only once the connection is released. A server that cannot release it leaves
	 * the work to the sweep after the next save and to WP-Cron.
	 *
	 * @return void
	 */
	public static function sweep_after_admin_page() {
		if ( wp_doing_ajax() || ! self::overdue() ) {
			return;
		}
		foreach ( array( 'fastcgi_finish_request', 'litespeed_finish_request' ) as $finisher ) {
			if ( function_exists( $finisher ) ) {
				ignore_user_abort( true );
				add_action(
					'shutdown',
					static function () use ( $finisher ) {
						call_user_func( $finisher );
						SiteStaffr_Conversation_Thread::sweep();
					},
					2
				);
				return;
			}
		}
	}

	/** @return bool Whether any held conversation's fallback time has passed. */
	private static function overdue() {
		$held = self::held();
		return ! empty( $held ) && min( $held ) <= time();
	}

	/** @return array<int,int> Conversation id => when its fallback is due. */
	private static function held() {
		$held = get_option( self::HELD_OPTION, array() );
		return is_array( $held ) ? $held : array();
	}

	/**
	 * The conversation is no longer held: drop both fallbacks.
	 *
	 * @param int $call_id Conversation id.
	 * @return void
	 */
	private static function forget( $call_id ) {
		wp_clear_scheduled_hook( self::COMPLETE_HOOK, array( (int) $call_id ) );
		self::change_held( (int) $call_id, null );
	}

	/**
	 * Add, move or drop one held entry. The option is one array shared by every conversation, so
	 * the read and the write happen under a lock and the read skips this request's cached copy:
	 * two saves at once would otherwise each write back the list without the other's entry.
	 *
	 * @param int      $call_id Conversation id.
	 * @param int|null $due     When its fallback is due; null drops the entry.
	 * @return void
	 */
	private static function change_held( $call_id, $due ) {
		$lock = SiteStaffr_Database::lock_session( self::HELD_OPTION );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::HELD_OPTION, 'options' );
		}
		$held = self::held();
		if ( null === $due ) {
			if ( isset( $held[ $call_id ] ) ) {
				unset( $held[ $call_id ] );
				update_option( self::HELD_OPTION, $held, false );
			}
		} else {
			$held[ $call_id ] = (int) $due;
			update_option( self::HELD_OPTION, $held, false );
		}
		SiteStaffr_Database::unlock_session( $lock );
	}

	/**
	 * The work after a part is saved. sitestaffr_call_completed (recap, lead flag, email,
	 * Salesforce) fires once per conversation: at the first part that ends for real, or as soon
	 * as the conversation is a qualified lead, whichever comes first. A lead is never held back.
	 * After that a part only refreshes the recap, as a resumed chat does.
	 *
	 * @param int    $call_id           Conversation id.
	 * @param bool   $fire              This save ends a conversation whose completion was held back.
	 * @param bool   $pending           Completion is held back for a part still to come.
	 * @param array  $contact_fields    Captured contact fields.
	 * @param string $submission_source Submission source.
	 * @return void
	 */
	public static function settle( $call_id, $fire, $pending, $contact_fields, $submission_source ) {
		$call_id  = (int) $call_id;
		$was_lead = self::is_lead( $call_id );
		if ( ! $was_lead ) {
			SiteStaffr_Leads::maybe_flag_qualified_lead( $call_id, 'completed', $contact_fields );
		}
		$lead = self::is_lead( $call_id );
		// ⚠️ Two parts can settle at the same moment (the next part saves while this one's recap is
		// still being written). Each completion is taken under the conversation's lock, so the
		// held one fires once and the conversation fires once as a lead.
		if ( $fire ) {
			// fold() already took the held completion for this save.
			$fire = self::take( $call_id, false, $lead );
		} elseif ( $lead && ( $pending || ! $was_lead ) ) {
			$fire = self::take( $call_id, $pending, true );
			if ( ! $fire && $pending ) {
				return;
			}
		}
		if ( $fire ) {
			self::forget( $call_id );
			do_action( 'sitestaffr_call_completed', $call_id, 'completed', $contact_fields, $submission_source );
			return;
		}
		if ( $pending ) {
			return;
		}
		if ( class_exists( 'SiteStaffr_AI_Summary_Generator' ) ) {
			( new SiteStaffr_AI_Summary_Generator() )->generate_and_store_summary( $call_id, 'completed', $contact_fields, $submission_source );
		}
		SiteStaffr_Leads::maybe_flag_qualified_lead( $call_id, 'completed', $contact_fields );
		// sitestaffr_call_completed does not fire here, so its banned-contact check runs by hand (#647).
		if ( class_exists( 'SiteStaffr_Ban_Manager' ) ) {
			SiteStaffr_Ban_Manager::lock_device_if_contact_banned( $call_id );
		}
		if ( class_exists( 'SiteStaffr_Conversation_Insights' ) ) {
			SiteStaffr_Conversation_Insights::schedule( $call_id, true );
		}
	}

	/**
	 * Cron fallback: the visitor switched and no later part ever saved.
	 *
	 * @param int $call_id Conversation id.
	 * @return void
	 */
	public static function complete_pending( $call_id ) {
		$call_id = (int) $call_id;
		$taken   = self::take( $call_id, true, self::is_lead( $call_id ) );
		self::forget( $call_id );
		if ( ! $taken ) {
			return;
		}
		// What the visitor left was stored on the row when the part saved; the recap reads the
		// captured fields, never the transcript.
		$row    = self::row( $call_id, 'lead_name, lead_phone, lead_email' );
		$fields = $row
			? array(
				'name'  => (string) $row->lead_name,
				'phone' => (string) $row->lead_phone,
				'email' => (string) $row->lead_email,
			)
			: array();
		do_action( 'sitestaffr_call_completed', $call_id, 'completed', $fields, '' );
	}

	/**
	 * Take a completion, under the conversation's lock so a part saving at the same moment cannot
	 * take it too.
	 *
	 * @param int  $call_id Conversation id.
	 * @param bool $held    Take the held-back completion: fails when it is no longer held.
	 * @param bool $lead    The conversation is a qualified lead: fails when it already fired as one.
	 * @return bool True when this call took it and may fire.
	 */
	private static function take( $call_id, $held, $lead ) {
		global $wpdb;
		$row = self::row( $call_id, 'session_id, deleted_at, purged_at' );
		if ( ! $row || ! empty( $row->deleted_at ) || ! empty( $row->purged_at ) ) {
			return false;
		}
		$lock   = SiteStaffr_Database::lock_session( (string) $row->session_id );
		$fresh  = self::row( $call_id );
		$thread = self::decode( $fresh ? $fresh->thread : '' );
		$taken  = ! ( $held && 1 !== $thread['pending'] ) && ! ( $lead && 1 === $thread['lead_fired'] );
		if ( $taken && ! empty( $thread['parts'] ) ) {
			$thread['pending'] = 0;
			if ( $lead ) {
				$thread['lead_fired'] = 1;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->prefix . 'phoneease_calls', array( 'thread' => wp_json_encode( $thread ) ), array( 'id' => $call_id ), array( '%s' ), array( '%d' ) );
		}
		SiteStaffr_Database::unlock_session( $lock );
		return $taken;
	}

	private static function is_lead( $call_id ) {
		$row = self::row( $call_id, 'is_qualified_lead' );
		return $row && 1 === (int) $row->is_qualified_lead;
	}

	/**
	 * @param int    $call_id Conversation id.
	 * @param string $columns Trusted column list.
	 * @return object|null
	 */
	private static function row( $call_id, $columns = 'thread' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $columns is a literal from this class.
		return $wpdb->get_row( $wpdb->prepare( "SELECT {$columns} FROM %i WHERE id = %d", $wpdb->prefix . 'phoneease_calls', (int) $call_id ) );
	}
}
