<?php
/**
 * Shared conversation persistence and usage helpers for public widgets.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Public_Conversation_Usage {

	/** WP-Cron hook for the one retry of a text-usage report that failed during the save (#453). */
	const TEXT_USAGE_RETRY_HOOK = 'sitestaffr_text_usage_retry';

	/**
	 * AJAX handler for saving conversation transcript.
	 *
	 * Saves full WebRTC conversation to database (call record + transcript turns).
	 * Called by browser when conversation ends.
	 *
	 * @since 0.13.49
	 * @param string $ip_address Client IP address resolved by the caller.
	 * @return void
	 */
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
	public static function ajax_save_conversation( $ip_address ) {
		// Security guards: nonce, per-IP rate limit.
		SiteStaffr_Public_Request_Guards::enforce_public_guards( array(
			'nonce_action' => 'sitestaffr_save_conversation',
			'ip'           => $ip_address,
			'rate_limit'   => 20,
		) );

		// Get and validate inputs
		$session_id = SiteStaffr_Public_Request_Guards::get_post_text_field( 'session_id' );
		$duration = SiteStaffr_Public_Request_Guards::get_post_absint( 'duration' );
		$transcript_json = SiteStaffr_Public_Request_Guards::get_post_raw_field( 'transcript' );
		$realtime_usage_json = SiteStaffr_Public_Request_Guards::get_post_raw_field( 'realtime_usage' );
		$channel_source = SiteStaffr_Public_Request_Guards::get_post_key_field( 'channel_source' );
		if ( '' === $channel_source ) {
			$channel_source = 'widget';
		}

		$conversation_mode = SiteStaffr_Public_Request_Guards::get_post_key_field( 'conversation_mode' );
		if ( ! in_array( $conversation_mode, array( 'voice', 'text' ), true ) ) {
			$conversation_mode = 'voice';
		}

		$persona = SiteStaffr_Public_Request_Guards::get_post_key_field( 'persona' );
		if ( '' === $persona ) {
			$persona = 'default';
		}

		$ended_by = self::parse_ended_by_field();

		// The device this chat came from (sitestaffr_vid cookie), '' when it has none.
		$visitor_id = SiteStaffr_Public_Request_Guards::get_visitor_id();

		if ( empty( $session_id ) || empty( $transcript_json ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Missing required fields' );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_missing_required_fields(),
			), 400 );
			return;
		}

		// Parse transcript JSON
		$transcript = json_decode( $transcript_json, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $transcript ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Invalid transcript JSON' );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_invalid_transcript_format(),
			), 400 );
			return;
		}

		// Validate transcript structure
		if ( empty( $transcript ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Empty transcript' );
			wp_send_json_error( array(
				'message' => SiteStaffr_Public_Middleware_Client::msg_transcript_cannot_be_empty(),
			), 400 );
			return;
		}

		$realtime_usage = self::parse_realtime_usage_payload( $realtime_usage_json );

		$contact_fields = self::parse_contact_fields_payload( SiteStaffr_Public_Request_Guards::get_post_raw_field( 'contact_fields' ) );
		$declined_fields = SiteStaffr_Contact_Details::parse_declined( SiteStaffr_Public_Request_Guards::get_post_raw_field( 'declined_fields' ) );

		$submission_source = SiteStaffr_Public_Request_Guards::get_post_key_field( 'submission_source' );
		if ( ! in_array( $submission_source, array( 'contact_form' ), true ) ) {
			$submission_source = '';
		}

		// Conversation source page (which page the widget was opened on). This arrives
		// on an unauthenticated endpoint and is rendered as a link in wp-admin, so it is
		// constrained to this site — the field means "a page of YOUR site", and without
		// the check any visitor could plant an arbitrary outbound link in the admin.
		$source_page_url = esc_url_raw( SiteStaffr_Public_Request_Guards::get_post_text_field( 'page_url' ) );
		if ( '' !== $source_page_url ) {
			$source_host = wp_parse_url( $source_page_url, PHP_URL_HOST );
			$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( ! $source_host || ! $site_host || strtolower( $source_host ) !== strtolower( $site_host ) ) {
				$source_page_url = '';
			}
		}
		$source_page_title = mb_substr( SiteStaffr_Public_Request_Guards::get_post_text_field( 'page_title' ), 0, 255 );

		// Which button (and Guided Form) this started from, for the Usage screen (#599).
		$source_identity = self::source_identity( $channel_source, $persona );

		global $wpdb;
		$calls_table = $wpdb->prefix . 'phoneease_calls';
		$transcripts_table = $wpdb->prefix . 'phoneease_transcripts';

		// #635: a chat that switches between typing and talking saves in parts. `continues` names
		// the conversation's first part, `switching` says this part ended because the visitor
		// changed mode. A part that may join its conversation is folded into that row.
		$continues = SiteStaffr_Public_Request_Guards::get_post_text_field( 'continues' );
		$switching = '1' === SiteStaffr_Public_Request_Guards::get_post_key_field( 'switching' );
		if ( '' !== $continues && $continues !== $session_id ) {
			$head_lock = SiteStaffr_Database::lock_session( $continues );
			$head      = SiteStaffr_Conversation_Thread::find_head( $continues, $visitor_id, $ip_address );
			// ⚠️ A session that already has a row of its own is never folded: the session id is
			// visitor-supplied, and folding would let it stand in for someone else's conversation.
			if ( $head && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE session_id = %s LIMIT 1', $calls_table, $session_id ) ) ) {
				$head = null;
			}
			if ( $head ) {
				if ( 'text' === $conversation_mode ) {
					$part_service_type = ( 'button' === $channel_source ) ? 'chat_button' : 'chat_widget';
				} else {
					$part_service_type = ( 'button' === $channel_source ) ? 'webrtc_button' : 'webrtc_widget';
				}
				$folded = SiteStaffr_Conversation_Thread::fold(
					$head,
					array(
						'sid'            => $session_id,
						'mode'           => $conversation_mode,
						'transcript'     => $transcript,
						'seconds'        => $duration,
						'ended_by'       => $ended_by,
						'switching'      => $switching,
						'visitor_id'     => $visitor_id,
						'service_type'   => $part_service_type,
						'persona'        => $persona,
						'realtime_usage' => $realtime_usage,
					)
				);
				SiteStaffr_Database::unlock_session( $head_lock );

				$call_id = $folded['call_id'];
				self::store_declined_fields( $call_id, $declined_fields );
				$fire    = $folded['fire'];
				$pending = $folded['pending'];
				// Still held back for the next part: push the fallback out, or complete now if it cannot be queued.
				if ( $pending && ! SiteStaffr_Conversation_Thread::schedule_completion( $call_id ) ) {
					$fire    = true;
					$pending = false;
				}
				if ( 'abuse' === $ended_by && $folded['is_new'] ) {
					SiteStaffr_Public_Request_Guards::lock_device_for_abuse( $call_id );
				}

				$steps = array(
					static function () use ( $call_id, $fire, $pending, $contact_fields, $submission_source ) {
						SiteStaffr_Conversation_Thread::settle( $call_id, $fire, $pending, $contact_fields, $submission_source );
						SiteStaffr_Conversation_Thread::sweep();
					},
				);
				if ( 'text' === $conversation_mode ) {
					$steps[] = static function () use ( $session_id, $duration ) {
						self::forward_text_usage( $session_id, $duration );
					};
				}
				self::run_after_response( $steps, $call_id );

				SiteStaffr_Logger::legacy( sprintf(
					'SiteStaffr Save Conversation: Folded %s part into call_id=%d, session_id=%s, duration=%ds, turns=%d',
					$conversation_mode,
					$call_id,
					$session_id,
					$duration,
					count( $transcript )
				) );

				wp_send_json_success( array(
					'call_id' => $call_id,
					'message' => 'Conversation updated',
				) );
				return;
			}
			SiteStaffr_Database::unlock_session( $head_lock );
		}

		// Resume-safe idempotency: the widget lets a visitor keep chatting after a
		// save (tab hidden → beacon save → visitor returns and types again). A
		// re-save of the same session must UPDATE the existing record — never
		// insert a duplicate row, never drop the continuation turns, and never
		// re-send the notification email (a resumed chat used to produce two
		// dashboard records and two lead emails).
		// #531: the lock makes the look-then-insert below one step for this session, so two
		// saves arriving together (tab-close beacon + end-of-chat save) cannot both insert.
		$session_lock = SiteStaffr_Database::lock_session( $session_id );
		$existing     = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, service_type, started_at, visitor_id, visitor_ip, deleted_at, purged_at FROM %i WHERE session_id = %s LIMIT 1',
				$calls_table,
				$session_id
			)
		);
		// A database that has not taken the device id column yet (the insert below retries the same
		// way). ⚠️ A failed lookup must never fall through to the insert: that is the #531 duplicate.
		if ( ! $existing && '' !== $wpdb->last_error ) {
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, service_type, started_at, '' AS visitor_id, visitor_ip, deleted_at, purged_at FROM %i WHERE session_id = %s LIMIT 1",
					$calls_table,
					$session_id
				)
			);
			if ( ! $existing && '' !== $wpdb->last_error ) {
				SiteStaffr_Database::unlock_session( $session_lock );
				SiteStaffr_Logger::error( 'SiteStaffr Save Conversation: could not look up the session - ' . $wpdb->last_error );
				wp_send_json_error( array(
					'message' => 'Database error: could not save call record',
				), SiteStaffr_Public_Middleware_Client::http_500() );
				return;
			}
		}
		if ( $existing ) {
			// #729: anyone who learns a session id could otherwise rewrite that conversation and the
			// lead on it. Refused rather than saved as a new row, so the id never names two rows.
			if ( ! empty( $existing->deleted_at ) || ! empty( $existing->purged_at ) || ! SiteStaffr_Conversation_Thread::may_add_to( $existing, $visitor_id, $ip_address ) ) {
				SiteStaffr_Database::unlock_session( $session_lock );
				SiteStaffr_Logger::warning( sprintf( 'SiteStaffr Save Conversation: Refused a save of call_id=%d from another device, an old session or a deleted conversation', (int) $existing->id ) );
				wp_send_json_error( array(
					'message' => 'This conversation cannot be updated.',
				), 403 );
				return;
			}
			$call_id = (int) $existing->id;
			self::store_declined_fields( $call_id, $declined_fields );

			// Read before the update below overwrites it: a session that already ended for abuse is
			// locked once, so a replayed save cannot keep extending the lock.
			$already_abuse = false;
			if ( 'abuse' === $ended_by ) {
				$stored_ended_by = $wpdb->get_var(
					$wpdb->prepare( 'SELECT ended_by FROM %i WHERE id = %d', $calls_table, $call_id )
				);
				$already_abuse   = 'abuse' === $stored_ended_by;
			}

			// #635: once later parts are folded in, this row's turns and length cover the whole
			// chat, so a repeated save of the first part alone must not rewrite either.
			$has_later_parts = SiteStaffr_Conversation_Thread::has_later_parts( $call_id );

			$update_fields  = array( 'is_read' => 0 );
			$update_formats = array( '%d' );
			if ( ! $has_later_parts ) {
				$update_fields['call_duration'] = $duration;
				$update_formats[]               = '%d';
			}
			if ( null !== $ended_by ) {
				$update_fields['ended_by'] = $ended_by;
				$update_formats[]          = '%s';
			}
			// MW-created voice rows have no page context at insert; fill it on save.
			if ( '' !== $source_page_url ) {
				$update_fields['source_page_url'] = $source_page_url;
				$update_formats[]                 = '%s';
			}
			if ( '' !== $source_page_title ) {
				$update_fields['source_page_title'] = $source_page_title;
				$update_formats[]                   = '%s';
			}
			$wpdb->update( $calls_table, $update_fields, array( 'id' => $call_id ), $update_formats, array( '%d' ) );
			// MW-created voice rows have no device ID either; fill it once, never over a stored one.
			if ( '' !== $visitor_id && empty( $existing->visitor_id ) ) {
				$wpdb->update( $calls_table, array( 'visitor_id' => $visitor_id ), array( 'id' => $call_id ), array( '%s' ), array( '%d' ) );
			}
			// Same for the button identity (the button and its form together), and never over one
			// already stored: a resume must not re-attribute a conversation. Read and written only for
			// a button save, apart from the update above, so a database without the #599 columns
			// still saves everything else.
			if ( null !== $source_identity['button'] ) {
				$stored_button = $wpdb->get_var(
					$wpdb->prepare( 'SELECT source_button FROM ' . $calls_table . ' WHERE id = %d', $call_id )
				);
				if ( empty( $stored_button ) ) {
					$wpdb->update(
						$calls_table,
						array(
							'source_button' => $source_identity['button'],
							'source_form'   => $source_identity['form'],
						),
						array( 'id' => $call_id ),
						array( '%s', '%s' ),
						array( '%d' )
					);
				}
			}

			// Replace the stored turns with the full (longer) transcript. #531: only when it IS longer.
			// A duplicate save (beacon + end-of-chat save) carries the same turns and arrives just as
			// the first save's recap and lead email read them, so rewriting would hand them a
			// half-written transcript; a shorter copy arriving second would cut the longer one. The
			// transaction keeps a real rewrite from ever being read half done.
			$stored_turns = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . $transcripts_table . ' WHERE call_id = %d', $call_id )
			);
			$transcript_errors = 0;
			if ( ! $has_later_parts && count( $transcript ) > $stored_turns ) {
				$wpdb->query( 'START TRANSACTION' );
				$wpdb->delete( $transcripts_table, array( 'call_id' => $call_id ), array( '%d' ) );
				$transcript_errors = self::insert_transcript_turns( $call_id, $transcript );
				$wpdb->query( 'COMMIT' );
			}
			SiteStaffr_Database::unlock_session( $session_lock );

			if ( 'abuse' === $ended_by && ! $already_abuse ) {
				SiteStaffr_Public_Request_Guards::lock_device_for_abuse( $call_id );
			}

			// Refresh the recap and lead flag for the extended conversation, after the response.
			// Deliberately NOT firing sitestaffr_call_completed here: the email
			// notification already went out on the first save.
			$steps = array(
				static function () use ( $call_id, $contact_fields, $submission_source ) {
					if ( class_exists( 'SiteStaffr_AI_Summary_Generator' ) ) {
						( new SiteStaffr_AI_Summary_Generator() )->generate_and_store_summary( $call_id, 'completed', $contact_fields, $submission_source );
					}
					if ( class_exists( 'SiteStaffr_Leads' ) ) {
						SiteStaffr_Leads::maybe_flag_qualified_lead( $call_id, 'completed', $contact_fields );
					}
					// sitestaffr_call_completed does not fire here, so its banned-contact check runs by hand (#647).
					if ( class_exists( 'SiteStaffr_Ban_Manager' ) ) {
						SiteStaffr_Ban_Manager::lock_device_if_contact_banned( $call_id );
					}
					// The extended conversation may have a different topic. Queued for cron, never run here.
					if ( class_exists( 'SiteStaffr_Conversation_Insights' ) ) {
						SiteStaffr_Conversation_Insights::schedule( $call_id, true );
					}
				},
			);
			if ( 'text' === $conversation_mode ) {
				$steps[] = static function () use ( $session_id, $duration ) {
					self::forward_text_usage( $session_id, $duration );
				};
			}
			self::run_after_response( $steps, $call_id );

			SiteStaffr_Logger::legacy( sprintf(
				'SiteStaffr Save Conversation: Updated resumed call_id=%d, session_id=%s, duration=%ds, turns=%d, errors=%d',
				$call_id,
				$session_id,
				$duration,
				count( $transcript ),
				$transcript_errors
			) );

			wp_send_json_success( array(
				'call_id' => $call_id,
				'message' => 'Conversation updated',
			) );
			return;
		}

		// Calculate started_at timestamp (current time - duration)
		$started_at = time() - $duration;
		if ( 'text' === $conversation_mode ) {
			$service_type = ( 'button' === $channel_source ) ? 'chat_button' : 'chat_widget';
		} else {
			$service_type = ( 'button' === $channel_source ) ? 'webrtc_button' : 'webrtc_widget';
		}
		$visitor_ip = ( '0.0.0.0' !== $ip_address && filter_var( $ip_address, FILTER_VALIDATE_IP ) ) ? $ip_address : null;

		// Insert call record
		$call_row     = array(
			'session_id'   => $session_id,
			'service_type' => $service_type,
			'persona'      => $persona,
			'ended_by'     => $ended_by,
			'from_number'  => null,
			'to_number'    => null,
			'visitor_ip'   => $visitor_ip,
			'call_status'  => 'completed',
			'call_duration' => $duration,
			'started_at'   => $started_at,
			'is_read'      => 0,
			'is_test_call' => SiteStaffr_Test_Mode::claim_pending( $session_id ) ? 1 : 0,
			'source_page_url'   => '' !== $source_page_url ? $source_page_url : null,
			'source_page_title' => '' !== $source_page_title ? $source_page_title : null,
			'created_at'   => current_time( 'mysql' ),
		);
		$call_formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' );
		// Device ID: written only when the visitor has one, so a save from a browser without the
		// cookie never names the column.
		$visitor_fields = ( '' !== $visitor_id ) ? array( 'visitor_id' => $visitor_id ) : array();
		// The #599 columns are written only for a button conversation, so a widget save never
		// names them; and a button save on a database that has not taken them yet is retried
		// without them rather than losing the conversation.
		$source_fields = array();
		if ( null !== $source_identity['button'] ) {
			$source_fields = array(
				'source_button' => $source_identity['button'],
				'source_form'   => $source_identity['form'],
			);
		}
		$extra_fields = $visitor_fields + $source_fields;
		$call_result  = $wpdb->insert( $calls_table, $call_row + $extra_fields, array_merge( $call_formats, array_fill( 0, count( $extra_fields ), '%s' ) ) );
		if ( false === $call_result && ! empty( $extra_fields ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: insert with the button/device columns failed, retrying without them - ' . $wpdb->last_error );
			$call_result = $wpdb->insert( $calls_table, $call_row, $call_formats );
		}

		if ( $call_result === false ) {
			SiteStaffr_Database::unlock_session( $session_lock );
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Failed to insert call record - ' . $wpdb->last_error );
			wp_send_json_error( array(
				'message' => 'Database error: could not save call record',
			), SiteStaffr_Public_Middleware_Client::http_500() );
			return;
		}

		$call_id = $wpdb->insert_id;
		self::store_declined_fields( $call_id, $declined_fields );

		if ( 'abuse' === $ended_by ) {
			SiteStaffr_Public_Request_Guards::lock_device_for_abuse( $call_id );
		}

		// Insert transcript turns
		$transcript_errors = self::insert_transcript_turns( $call_id, $transcript );

		$realtime_usage_logged = false;
		if ( ! empty( $realtime_usage ) ) {
			$realtime_usage_logged = self::log_realtime_usage_metadata( $call_id, $realtime_usage );
		}
		// #635: a part that ended because the visitor switched mode waits for the part that follows,
		// so the recap and the email cover the whole chat (a qualified lead is never held back).
		// Marked under the session lock, so the next part cannot fold in between.
		$held = $switching && SiteStaffr_Conversation_Thread::defer_completion( $call_id, $session_id, $conversation_mode, count( $transcript ) - $transcript_errors, $duration );
		SiteStaffr_Database::unlock_session( $session_lock );

		// Log success
		SiteStaffr_Logger::legacy( sprintf(
			'SiteStaffr Save Conversation: Saved call_id=%d, session_id=%s, duration=%ds, turns=%d, errors=%d, realtime_usage_logged=%s',
			$call_id,
			$session_id,
			$duration,
			count( $transcript ),
			$transcript_errors,
			$realtime_usage_logged ? 'yes' : 'no'
		) );

		// Post-call processing (AI summary, lead flag, email notification) and the usage report,
		// after the response.
		$steps = array(
			static function () use ( $call_id, $held, $contact_fields, $submission_source ) {
				if ( $held ) {
					SiteStaffr_Conversation_Thread::settle( $call_id, false, true, $contact_fields, $submission_source );
				} else {
					do_action( 'sitestaffr_call_completed', $call_id, 'completed', $contact_fields, $submission_source );
				}
				SiteStaffr_Conversation_Thread::sweep();
			},
		);
		if ( 'text' === $conversation_mode ) {
			$steps[] = static function () use ( $session_id, $duration ) {
				self::forward_text_usage( $session_id, $duration );
			};
		}
		self::run_after_response( $steps, $call_id );

		wp_send_json_success( array(
			'call_id' => $call_id,
			'message' => 'Conversation saved successfully',
		) );
	}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

	/**
	 * The button and Guided Form a saved conversation started from (#599).
	 *
	 * ⚠️ The key is resolved here, never taken from the request: `persona` is visitor-controlled,
	 * so SiteStaffr_Buttons::resolve_key() reduces it to a button this site has (or 'default').
	 * Only button conversations carry an identity; a widget conversation stores NULL for both.
	 *
	 * @since 1.69.0
	 * @param string $channel_source 'button' or 'widget'.
	 * @param string $persona        Untrusted persona from the request.
	 * @return array{button:?string,form:?string} NULL when there is nothing to record.
	 */
	public static function source_identity( $channel_source, $persona ) {
		$identity = array(
			'button' => null,
			'form'   => null,
		);
		if ( 'button' !== $channel_source || ! class_exists( 'SiteStaffr_Buttons' ) ) {
			return $identity;
		}

		$key = SiteStaffr_Buttons::resolve_key( $persona );
		// resolve_key() falls back to Default for a key the site does not have (tampered, deleted or
		// switched off). That is not the Default button, so it is stored as unknown, and the Usage
		// screen counts it with the buttons not saved by name (security review, #599).
		$asked = sanitize_key( (string) $persona );
		if ( '' === $key || ( SiteStaffr_Buttons::DEFAULT_KEY === $key && '' !== $asked && SiteStaffr_Buttons::DEFAULT_KEY !== $asked ) ) {
			return $identity;
		}
		$identity['button'] = $key;

		$record = SiteStaffr_Buttons::get( $key );
		$form   = is_array( $record ) ? SiteStaffr_Buttons::resolve_form( $record ) : null;
		if ( is_array( $form ) && ! empty( $form['key'] ) ) {
			$identity['form'] = (string) $form['key'];
		}

		return $identity;
	}

	/**
	 * Run a save's follow-up work after the visitor's response has gone out (#453).
	 *
	 * The AI recap (up to 30s), the lead email that reads it, and the usage report all ran
	 * before the save answered, so a slow middleware held the visitor's request open. Where the
	 * server can release the connection early (PHP-FPM, LiteSpeed), the work moves to
	 * `shutdown`, which runs after wp_send_json_*() exits. Elsewhere (mod_php) it runs inline,
	 * as before. ⚠️ Not WP-Cron: the lead email must not wait for the site's next page view, or
	 * never go out on a site with cron disabled.
	 *
	 * @since 1.63.0
	 * @param callable[] $steps   The follow-up work, in order; one failing does not stop the next.
	 * @param int        $call_id Saved call id, for the log.
	 * @return void
	 */
	public static function run_after_response( $steps, $call_id ) {
		$finisher = self::response_finisher();
		if ( null === $finisher ) {
			self::run_follow_up( $steps, $call_id );
			return;
		}

		// Before the response is written, as wp-cron.php does: a visitor who closes the tab
		// mid-response must not abort the script before the work below runs.
		ignore_user_abort( true );

		// Priority 2: core's wp_ob_end_flush_all() runs at 1, so the JSON body is complete
		// when the connection is released.
		add_action(
			'shutdown',
			static function () use ( $steps, $call_id, $finisher ) {
				call_user_func( $finisher );
				self::run_follow_up( $steps, $call_id );
			},
			2
		);
	}

	/**
	 * The function that releases the client connection on this server, if it has one.
	 *
	 * @since 1.63.0
	 * @return string|null
	 */
	private static function response_finisher() {
		foreach ( array( 'fastcgi_finish_request', 'litespeed_finish_request' ) as $finisher ) {
			if ( function_exists( $finisher ) ) {
				return $finisher;
			}
		}
		return null;
	}

	/**
	 * Run follow-up steps with stray output swallowed and each failure logged.
	 *
	 * Output is swallowed because on the inline path it would corrupt the JSON response body.
	 * A failure is caught because after the response nothing would report it otherwise.
	 *
	 * @since 1.63.0
	 * @param callable[] $steps   The follow-up work, in order.
	 * @param int        $call_id Saved call id, for the log.
	 * @return void
	 */
	private static function run_follow_up( $steps, $call_id ) {
		ob_start();
		foreach ( $steps as $step ) {
			try {
				call_user_func( $step );
			} catch ( Throwable $e ) {
				SiteStaffr_Logger::error( sprintf( 'SiteStaffr Save Conversation: Follow-up work failed for call_id=%d: %s', $call_id, $e->getMessage() ) );
			}
		}
		$hook_output = ob_get_clean();
		if ( is_string( $hook_output ) && '' !== trim( $hook_output ) ) {
			SiteStaffr_Logger::legacy(
				sprintf(
					'SiteStaffr Save Conversation: Suppressed %d bytes of unexpected hook output for call_id=%d',
					strlen( $hook_output ),
					$call_id
				)
			);
		}
	}

	/**
	 * Tell the middleware about a saved text chat so its usage log includes it.
	 *
	 * Runs server-side so the sendBeacon save is covered and the signing secret never reaches
	 * the browser. ⚠️ Every text finalize MUST carry channel "text": one that omits it is billed
	 * as voice minutes. Only a text-chat session id (tc_) is forwarded, so a voice session can
	 * never be labelled text (that would skip its deduction). Best-effort: a failure is logged
	 * and never blocks the save; the middleware dedupes a replay by session id.
	 *
	 * #453: the visitor's save waits on this, so it gets a short timeout. A timeout, network
	 * error, 429 or 5xx queues one cron retry with the normal timeout; the dedupe makes a retry
	 * of a report that did land a no-op, so nothing is lost or counted twice.
	 *
	 * @since 1.61.0
	 * @param string $session_id Text chat session id.
	 * @param int    $duration   Chat duration in seconds.
	 * @return void
	 */
	private static function forward_text_usage( $session_id, $duration ) {
		$sent = self::send_text_usage( $session_id, $duration, SiteStaffr_Public_Middleware_Client::timeout_text_usage_inline() );
		if ( 'retry' !== $sent['outcome'] ) {
			return;
		}

		// The id comes from an unauthenticated POST and the retry is stored in the autoloaded cron
		// option, so only an id the middleware would accept is queued (it refuses over 128 chars).
		if ( ! self::is_text_session_id( $session_id ) ) {
			SiteStaffr_Logger::warning( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Text usage retry not queued: malformed session id.' );
			return;
		}

		$args = array( $session_id, (int) $duration );
		if ( wp_next_scheduled( self::TEXT_USAGE_RETRY_HOOK, $args ) ) {
			return;
		}
		$scheduled = wp_schedule_single_event( time() + 60, self::TEXT_USAGE_RETRY_HOOK, $args );
		if ( true !== $scheduled ) {
			SiteStaffr_Logger::error(
				SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Text usage retry could not be scheduled for ' . $session_id . ( is_wp_error( $scheduled ) ? ': ' . $scheduled->get_error_message() : '' ) . '; this chat is not in the usage log.'
			);
		}
	}

	/**
	 * Whether a session id is a text-chat id the middleware would accept (#453).
	 *
	 * The widget makes `tc_<ms>_<base36>`; this allows any id-safe characters up to the
	 * middleware's 128-character limit, so a format tweak in the widget does not lose retries.
	 *
	 * @since 1.63.0
	 * @param mixed $session_id Candidate session id.
	 * @return bool
	 */
	public static function is_text_session_id( $session_id ) {
		return is_string( $session_id ) && 1 === preg_match( '/^tc_[A-Za-z0-9_-]{1,125}$/', $session_id );
	}

	/**
	 * Cron callback: the one retry of a text-usage report that failed during the save (#453).
	 *
	 * Registered with accepted_args 2: with 1, PHP 8 throws ArgumentCountError here.
	 *
	 * @since 1.63.0
	 * @param string $session_id Text chat session id.
	 * @param int    $duration   Chat duration in seconds.
	 * @return void
	 */
	public static function retry_text_usage( $session_id, $duration ) {
		$sent = self::send_text_usage( (string) $session_id, (int) $duration, SiteStaffr_Public_Middleware_Client::timeout_finalize_usage() );
		if ( 'retry' === $sent['outcome'] || 'refused' === $sent['outcome'] ) {
			SiteStaffr_Logger::error(
				SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Text usage retry gave up for ' . $session_id . ': ' . $sent['detail'] . '; this chat is not in the usage log.'
			);
		}
	}

	/**
	 * Send one text-usage report to the middleware.
	 *
	 * @since 1.63.0
	 * @param string $session_id Text chat session id.
	 * @param int    $duration   Chat duration in seconds.
	 * @param int    $timeout    Request timeout in seconds.
	 * @return array{outcome:string,detail:string} outcome is 'sent', 'skipped' (nothing to send),
	 *                                             'refused' (a 4xx a retry would repeat) or 'retry'.
	 */
	private static function send_text_usage( $session_id, $duration, $timeout ) {
		$skipped = array( 'outcome' => 'skipped', 'detail' => '' );
		if ( 0 !== strpos( $session_id, 'tc_' ) ) {
			return $skipped;
		}

		$account_id      = get_option( 'sitestaffr_account_id', '' );
		$installation_id = get_option( 'sitestaffr_installation_id', '' );
		$api_secret      = get_option( 'sitestaffr_site_api_secret' );
		if ( empty( $api_secret ) ) {
			$api_secret = get_option( 'sitestaffr_api_secret' );
		}
		$config = SiteStaffr_Public_Middleware_Client::get_public_preflight_config( $api_secret );
		if ( empty( $account_id ) || empty( $installation_id ) || $config['missing_api_secret'] || $config['missing_middleware_url'] ) {
			return $skipped;
		}

		$payload_json = wp_json_encode(
			SiteStaffr_Public_Middleware_Client::build_finalize_usage_payload(
				$account_id,
				$installation_id,
				$session_id,
				$duration,
				sitestaffr_canonical_site_url(),
				'text'
			)
		);
		if ( false === $payload_json ) {
			return $skipped;
		}

		$operation = SiteStaffr_Public_Middleware_Client::finalize_usage_request( $config['middleware_url'], $payload_json, $config['api_secret'], $timeout );
		if ( ! $operation['ok'] ) {
			$detail = 'request_error' === $operation['result'] ? $operation['error_message'] : $operation['status_body_for_log'];
			// An explicit level: legacy() guesses from keywords and drops "502 - Bad Gateway" to debug.
			SiteStaffr_Logger::warning( SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Text usage not recorded: ' . $detail );
			// A 4xx is a refusal that a retry would only repeat.
			$status = (int) $operation['status_code'];
			$retry  = 'request_error' === $operation['result'] || 0 === $status || 429 === $status || $status >= 500;
			return array( 'outcome' => $retry ? 'retry' : 'refused', 'detail' => $detail );
		}

		// A middleware that ignores `channel` (rolled back past #414) bills the chat as voice
		// minutes and replies without it. Nothing here can undo that, so say it loudly.
		$data = $operation['success_payload'];
		if ( ! is_array( $data ) || ! isset( $data['channel'] ) || 'text' !== $data['channel'] ) {
			SiteStaffr_Logger::error(
				SiteStaffr_Public_Middleware_Client::log_prefix_finalize_usage() . 'Middleware did not confirm channel "text" for ' . $session_id . '; this chat may have been billed as voice minutes.'
			);
		}
		return array( 'outcome' => 'sent', 'detail' => '' );
	}

	/**
	 * Insert transcript turns for a call.
	 *
	 * @since 1.33.1
	 * @param int   $call_id    Saved call ID.
	 * @param array $transcript Parsed transcript turns from the save payload.
	 * @return int Number of turns that failed validation or insertion.
	 */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	public static function insert_transcript_turns( $call_id, $transcript ) {
		global $wpdb;
		$transcripts_table = $wpdb->prefix . 'phoneease_transcripts';

		$transcript_errors = 0;
		foreach ( $transcript as $turn ) {
			// Validate turn structure
			if ( ! isset( $turn['role'] ) || ! isset( $turn['text'] ) ) {
				$transcript_errors++;
				continue;
			}

			// Map role: 'user' -> 'caller', 'assistant' -> 'ai'
			$speaker = ( $turn['role'] === 'user' ) ? 'caller' : 'ai';
			$message_text = sanitize_textarea_field( $turn['text'] );
			// Chunk attribution is only meaningful for AI turns; best-effort (never blocks the save).
			$source_chunks = ( 'ai' === $speaker && isset( $turn['source_chunks'] ) )
				? sitestaffr_sanitize_source_chunks( $turn['source_chunks'] )
				: null;
			$timestamp = isset( $turn['timestamp'] ) ? sanitize_text_field( $turn['timestamp'] ) : current_time( 'mysql' );

			// Convert ISO timestamp to MySQL datetime if needed
			$turn_ts = strtotime( $timestamp );
			if ( $turn_ts !== false ) {
				$timestamp = gmdate( 'Y-m-d H:i:s', $turn_ts );
			} else {
				$timestamp = current_time( 'mysql' );
			}

			$transcript_result = $wpdb->insert(
				$transcripts_table,
				array(
					'call_id'       => $call_id,
					'speaker'       => $speaker,
					'message_text'  => $message_text,
					'source_chunks' => $source_chunks,
					'timestamp'     => $timestamp,
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( $transcript_result === false ) {
				SiteStaffr_Logger::legacy( sprintf(
					'SiteStaffr Save Conversation: Failed to insert transcript turn - %s',
					$wpdb->last_error
				) );
				$transcript_errors++;
			}
		}

		return $transcript_errors;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Read and allowlist the ended_by field from the save payload.
	 *
	 * Ambiguous ends (connection lost, session errors, cap/entitlement contact
	 * forms, unknown) are deliberately null: never guess.
	 *
	 * @since 1.25.0
	 * @return string|null One of ai_ended|visitor_left|timed_out|link_clicked|abuse, or null.
	 */
	public static function parse_ended_by_field() {
		$ended_by = SiteStaffr_Public_Request_Guards::get_post_key_field( 'ended_by' );
		return in_array( $ended_by, array( 'ai_ended', 'visitor_left', 'timed_out', 'link_clicked', 'abuse' ), true ) ? $ended_by : null;
	}

	/**
	 * Parse and sanitize Realtime usage payload from browser.
	 *
	 * @since 0.13.81
	 * @param string $usage_json Raw JSON payload from AJAX body.
	 * @return array Sanitized usage payload (empty array if unavailable/invalid).
	 */
	public static function parse_realtime_usage_payload( $usage_json ) {
		if ( empty( $usage_json ) ) {
			return array();
		}

		$decoded = json_decode( $usage_json, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Invalid realtime_usage payload' );
			return array();
		}

		return array(
			'input_tokens'        => isset( $decoded['input_tokens'] ) ? max( 0, intval( $decoded['input_tokens'] ) ) : 0,
			'output_tokens'       => isset( $decoded['output_tokens'] ) ? max( 0, intval( $decoded['output_tokens'] ) ) : 0,
			'cached_input_tokens' => isset( $decoded['cached_input_tokens'] ) ? max( 0, intval( $decoded['cached_input_tokens'] ) ) : 0,
			'response_count'      => isset( $decoded['response_count'] ) ? max( 0, intval( $decoded['response_count'] ) ) : 0,
			'model'               => isset( $decoded['model'] ) ? sanitize_text_field( $decoded['model'] ) : 'realtime-session',
		);
	}

	/**
	 * Store Realtime conversation usage metrics in AI metadata table.
	 *
	 * @since 0.13.81
	 * @param int   $call_id        Saved call ID.
	 * @param array $realtime_usage Sanitized usage payload.
	 * @return bool True on success, false on failure.
	 */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	public static function log_realtime_usage_metadata( $call_id, $realtime_usage ) {
		global $wpdb;

		if ( empty( $call_id ) || empty( $realtime_usage ) ) {
			return false;
		}

		$table_name = $wpdb->prefix . 'phoneease_ai_metadata';
		$prompt_tokens = isset( $realtime_usage['input_tokens'] ) ? intval( $realtime_usage['input_tokens'] ) : 0;
		$completion_tokens = isset( $realtime_usage['output_tokens'] ) ? intval( $realtime_usage['output_tokens'] ) : 0;
		$cached_tokens = isset( $realtime_usage['cached_input_tokens'] ) ? intval( $realtime_usage['cached_input_tokens'] ) : 0;
		$response_count = isset( $realtime_usage['response_count'] ) ? intval( $realtime_usage['response_count'] ) : 0;

		// Skip zero-token conversation metadata rows when usage was not returned by Realtime events.
		if ( $response_count <= 0 && $prompt_tokens <= 0 && $completion_tokens <= 0 && $cached_tokens <= 0 ) {
			return false;
		}

		$inserted = $wpdb->insert(
			$table_name,
			array(
				'call_id'           => $call_id,
				'prompt_tokens'     => $prompt_tokens,
				'completion_tokens' => $completion_tokens,
				'cached_tokens'     => $cached_tokens,
				'total_tokens'      => $prompt_tokens + $completion_tokens + $cached_tokens,
				'model_used'        => isset( $realtime_usage['model'] ) ? $realtime_usage['model'] : 'realtime-session',
				'operation_type'    => 'conversation',
				'created_at'        => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Save Conversation: Failed to log realtime usage metadata - ' . $wpdb->last_error );
			return false;
		}

		return true;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Note which details the visitor preferred not to give. Written on its own so a database
	 * without the column still saves the conversation; merged with what is stored, so a later
	 * part never erases an earlier one.
	 *
	 * @param int    $call_id  Conversation id.
	 * @param string $declined Comma list from SiteStaffr_Contact_Details::parse_declined().
	 * @return void
	 */
	private static function store_declined_fields( $call_id, $declined ) {
		if ( '' === $declined || empty( $call_id ) ) {
			return;
		}
		global $wpdb;
		$table  = $wpdb->prefix . 'phoneease_calls';
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT declined_fields FROM {$table} WHERE id = %d", (int) $call_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$merged = SiteStaffr_Contact_Details::merge_declined( $stored, $declined );
		if ( $merged === (string) $stored ) {
			return;
		}
		$wpdb->update( $table, array( 'declined_fields' => $merged ), array( 'id' => (int) $call_id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Parse and sanitize contact fields payload from browser.
	 *
	 * The four standard keys plus business_name and website_url are always present, so callers
	 * can read them without testing. ⚠️ **Anything else a BUTTON declared is carried through
	 * too** — a fixed whitelist here silently discarded every custom field a button collected,
	 * which is a value the visitor actually gave and the AI actually captured.
	 *
	 * @since 1.3.3
	 * @param string $json Raw JSON payload from AJAX body.
	 * @return array Sanitized contact fields (empty strings for the standard keys when missing).
	 */
	public static function parse_contact_fields_payload( $json ) {
		$defaults = array(
			'name'          => '',
			'phone'         => '',
			'email'         => '',
			'reason'        => '',
			'business_name' => '',
			'website_url'   => '',
		);

		if ( empty( $json ) ) {
			return $defaults;
		}

		$decoded = json_decode( $json, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
			return $defaults;
		}

		$clean = $defaults;

		foreach ( $decoded as $key => $value ) {
			$key = sanitize_key( $key );

			if ( '' === $key || is_array( $value ) ) {
				continue;
			}

			$clean[ $key ] = sanitize_text_field( (string) $value );
		}

		// A website is stored with a scheme so it can be linked. ⚠️ Only when there is something
		// to give a scheme TO: `'https://' . ''` is the string "https://", which is not empty, so
		// it rendered in the recap as a captured website that nobody ever gave.
		if ( '' !== $clean['website_url'] ) {
			$clean['website_url'] = esc_url_raw(
				preg_match( '/^https?:\/\//i', $clean['website_url'] )
					? $clean['website_url']
					: 'https://' . $clean['website_url']
			);
		}

		return $clean;
	}
}
