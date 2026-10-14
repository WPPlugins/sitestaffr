<?php
/**
 * AI Summary Generator.
 *
 * Automatically generates and stores AI summaries when calls complete.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

/**
 * AI Summary Generator class.
 *
 * Hooks into call completion to automatically generate AI summaries
 * and store them in the database for reuse across features.
 *
 * @since      1.0.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @author     SiteStaffr
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table names are internally derived from $wpdb->prefix and values are placeholder-prepared.
class SiteStaffr_AI_Summary_Generator {
    /**
     * Fallback label when middleware does not return a model name.
     *
     * @var string
     */
    const MODEL_FALLBACK = 'middleware-default';

    /**
     * Fence around the disputed-contact notice inside a stored recap.
     *
     * ⚠️ `ai_summary` is parsed as well as read. `SiteStaffr_Leads` takes the lead's interest and
     * name out of the recap's opening lines, so prose added to the top rewrites lead columns that
     * reach the leads viewer, the CSV export and Salesforce. Everything that reads the recap as DATA
     * strips this block first — see `strip_disputed_contact_notice`.
     *
     * HTML comments: invisible in the notification email, and preserved through storage because the
     * recap is written raw and interpolated into the email body unfiltered.
     *
     * @var string
     */
    const DISPUTE_OPEN  = '<!--ss-dispute-->';
    const DISPUTE_CLOSE = '<!--/ss-dispute-->';

    /**
     * DEPRECATED: API Secret constant removed for security (v0.10.101)
     *
     * SECURITY: API secret is now stored in WordPress options table (sitestaffr_api_secret)
     * instead of being hardcoded in source code. This prevents exposure in Git history.
     *
     * Use get_api_secret() method to retrieve the secret from WordPress options.
     *
     * @since 0.9.49
     * @deprecated 0.10.101
     */

    /**
     * Initialize the class and set up hooks.
     *
     * @since    1.0.0
     */
    public function __construct() {
        // NOTE: Hook registration moved to class-sitestaffr.php define_ai_summary_hooks()
        // to prevent duplicate registration. The hook is registered via the loader.

    }

    /**
     * Generate and store AI summary when a call completes.
     *
     * This method is triggered automatically when a call reaches a terminal status.
     * It generates an AI summary and stores it in the database for later use.
     *
     * @since    1.0.0
     * @param    int       $call_id            The call ID from the database.
     * @param    string    $call_status        The final call status.
     * @param    array     $contact_fields     Contact fields captured via function calling.
     * @param    string    $submission_source  Origin of the submission (e.g. 'contact_form' when the free fallback form is used).
     * @param    string    $test_model         Optional AI model for multi-model testing.
     * @return   bool|WP_Error                 True on success, WP_Error on failure.
     */
    public function generate_and_store_summary( $call_id, $call_status = '', $contact_fields = array(), $submission_source = '', $test_model = null ) {
        if ( ! empty( $test_model ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Using test model for call $call_id: $test_model" );
        }

        // Get call data and transcripts
        global $wpdb;
        $calls_table = $wpdb->prefix . 'phoneease_calls';
        $call_data = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT call_duration, started_at, persona FROM $calls_table WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- trusted plugin table name.
                $call_id
            )
        );

        if ( ! $call_data ) {
            $error_msg = "Call record not found for call_id $call_id";
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
            return new WP_Error(
                'call_not_found',
                $error_msg,
                array( 'call_id' => $call_id, 'status' => $call_status )
            );
        }

        // A button that declares the fields it collects gets its recap built straight from them —
        // no AI call, because there is nothing to summarize that the field list does not already
        // say. ⚠️ Keyed on the button DECLARING fields, not on the key `onboarding`: any button
        // can collect a custom set now, and the old check meant only one magic key got a readable
        // recap while everything else fell through to a prose summary of a form-filling exchange.
        //
        // ⚠️ Resolved through SiteStaffr_Buttons::collected_fields(), NOT read off the record.
        // Reading `contact_fields` directly worked only while that was the only place a button's
        // fields lived: once a button points at a Guided Form its own list is superseded, and a
        // migrated button would have produced an EMPTY recap — the exact shape of the twelve
        // boundary bugs this feature keeps setting, one layer further out than the last one.
        $persona         = isset( $call_data->persona ) ? sanitize_key( $call_data->persona ) : 'default';
        $button          = class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::resolve( $persona ) : null;
        $declared_fields = is_array( $button ) ? SiteStaffr_Buttons::collected_fields( $button ) : array();

        // ⚠️ Last chance to catch a value the agent heard and never wrote down. Fills blanks only;
        // it never changes a value that was captured.
        //
        // The collection prompt has said "save it before you confirm" for months, and on
        // 2026-08-30 a real voice call did the opposite: it asked for a business name, heard it,
        // read it back correctly, and the caller hung up during that one turn. Both parties said
        // the value out loud and nothing stored it.
        //
        // ⚠️ This used to sit INSIDE the button-declared branch below, behind
        // `! empty( $declared_fields ) && array_filter( $contact_fields, 'strlen' )`. Two of those
        // conditions excluded a case that needed it: an ordinary floating-widget conversation,
        // which is most of them, and a conversation where the model captured nothing at all —
        // exactly when a backstop is wanted. It belongs here, on the path every conversation takes.
        //
        // ⚠️ Note what this CANNOT do, because it is a trap worth naming: PHP passes arrays by
        // value, so this only updates the local copy used to build the recap below.
        // `SiteStaffr_Leads::maybe_flag_qualified_lead` is a sibling callback on the same
        // `sitestaffr_call_completed` hook and writes `lead_email` from the array the hook
        // dispatched, which this cannot reach. Anything that must appear on the LEAD has to be
        // written through that path, not returned from here.
        $contact_fields = $this->recover_missing_declared_fields(
            $call_id,
            $contact_fields,
            $declared_fields
        );

        if ( ! empty( $declared_fields ) && ! empty( $contact_fields ) && is_array( $contact_fields ) && array_filter( $contact_fields, 'strlen' ) ) {
            $recap_html = $this->build_onboarding_recap_html( $contact_fields, $declared_fields );
            $result = SiteStaffr_Database::update_call_ai_summary( $call_id, $recap_html, '' );
            if ( false !== $result ) {
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Stored onboarding recap for call $call_id" );
                return true;
            }
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: Failed to store onboarding recap for call $call_id" );
            return new WP_Error( 'db_update_failed', "Failed to store onboarding recap for call $call_id" );
        }

        // For free contact form fallback submissions, guarantee captured fields appear
        // in the recap and optionally append an AI summary + follow-up for the message.
        if ( 'contact_form' === $submission_source ) {
            $recap_html = $this->build_contact_form_recap_html( $call_id, $contact_fields, $test_model );
            $result = SiteStaffr_Database::update_call_ai_summary( $call_id, $recap_html, '' );
            if ( false !== $result ) {
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Stored contact form recap for call $call_id" );
                return true;
            }
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: Failed to store contact form recap for call $call_id" );
            return new WP_Error( 'db_update_failed', "Failed to store contact form recap for call $call_id" );
        }

        // Get call transcripts
        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );

        // Return error if no transcripts found (don't silently fail)
        if ( empty( $transcripts ) ) {
            $error_msg = "No transcripts found for call $call_id - cannot generate summary without conversation data";
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
            return new WP_Error(
                'no_transcripts',
                $error_msg,
                array( 'call_id' => $call_id, 'status' => $call_status )
            );
        }

        // =====================================================================
        // COST OPTIMIZATION: Use fallback summary for instant hangup calls
        // =====================================================================
        // Detect calls with no meaningful conversation and skip expensive AI calls.
        // Criteria: duration < 10s OR transcript <= 3 entries OR no caller speech
        //
        // Estimated savings: reduction in recap API costs
        // for test calls, accidental dials, instant hangups, etc.
        $fallback_result = $this->check_instant_hangup_fallback( $call_id, $call_data, $transcripts );
        if ( $fallback_result !== false ) {
            // Instant hangup detected - use fallback summary (skip AI API calls)
            $result = SiteStaffr_Database::update_call_ai_summary(
                $call_id,
                $fallback_result['summary'],
                ''
            );

            if ( $result !== false ) {
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Stored fallback summary for call $call_id - {$fallback_result['reason']}" );
                return true;
            } else {
                $error_msg = "Database update failed for call $call_id - fallback summary generated but not saved";
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
                return new WP_Error(
                    'db_update_failed',
                    $error_msg,
                    array( 'call_id' => $call_id )
                );
            }
        }

        // Validate transcript completeness (ensure both caller AND AI messages exist)
        $validation_result = $this->validate_transcript_completeness( $call_id, $transcripts );
        if ( is_wp_error( $validation_result ) ) {
            // Log warning but continue - partial transcripts better than no summary
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary WARNING: " . $validation_result->get_error_message() );
        }

        // Generate AI summary (pass test model if specified)
        $summary_result = $this->generate_call_summary( $call_id, $transcripts, $test_model, $contact_fields );

        // Check if summary generation failed
        if ( is_wp_error( $summary_result ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: Failed to generate summary for call $call_id - " . $summary_result->get_error_message() );
            return $summary_result;
        }

        // Store in database
        if ( ! empty( $summary_result['summary'] ) ) {
            $result = SiteStaffr_Database::update_call_ai_summary(
                $call_id,
                $summary_result['summary'],
                ''
            );

            if ( $result !== false ) {
                $summary_length = strlen( $summary_result['summary'] );
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary SUCCESS: Stored recap for call $call_id (summary: {$summary_length} chars)" );
                return true;
            } else {
                $error_msg = "Database update failed for call $call_id - summary generated but not saved";
                SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
                return new WP_Error(
                    'db_update_failed',
                    $error_msg,
                    array( 'call_id' => $call_id, 'summary_length' => strlen( $summary_result['summary'] ) )
                );
            }
        } else {
            $error_msg = "Summary generation returned empty result for call $call_id - API may have failed silently";
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
            return new WP_Error(
                'empty_summary',
                $error_msg,
                array( 'call_id' => $call_id )
            );
        }
    }

    /**
     * Generate unified AI recap of call conversation.
     *
     * Uses a single middleware summary request and stores recap HTML in ai_summary.
     *
     * @since    1.0.0
     * @param    int      $call_id         The call ID.
     * @param    array    $transcript      Array of transcript objects.
     * @param    string   $test_model      Optional AI model override for testing.
     * @param    array    $contact_fields  Contact fields captured via function calling.
     * @return   array|WP_Error            Array with 'summary' key data on success, WP_Error on failure.
     */
    public function generate_call_summary( $call_id, $transcript, $test_model = null, $contact_fields = array() ) {
        // Validate transcript exists
        if ( empty( $transcript ) || ! is_array( $transcript ) ) {
            $error_msg = 'No transcript available for summary generation';
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            return new WP_Error(
                'no_transcript',
                $error_msg,
                array( 'call_id' => $call_id )
            );
        }

        // Self-heal registration metadata before authenticated middleware calls.
        $this->maybe_ensure_site_registration();

        $effective_model = $this->resolve_summary_model( $test_model );

        // Format conversation for AI
        $conversation_text = array();
        foreach ( $transcript as $message ) {
            $speaker_label = $message->speaker === 'ai' ? 'AI' : 'Visitor';
            $conversation_text[] = $speaker_label . ': ' . $message->message_text;
        }

        $formatted_conversation = implode( "\n", $conversation_text );

        // Get site token for middleware authentication
        $site_token = get_option( 'sitestaffr_site_token' );
        if ( empty( $site_token ) ) {
            $site_token = wp_generate_password( 32, false );
            update_option( 'sitestaffr_site_token', $site_token );
        }

        // Get business context for AI (required by middleware)
        $settings = get_option( 'sitestaffr_settings', array() );
        // BUG-019 fix: Read business_hours from settings (same as AI client/prompt builder)
        // BUG-025 fix: Validate business hours to prevent corrupt data like "Minutes seconds"
        $business_hours = '';
        if ( isset( $settings['business_hours'] ) && ! empty( $settings['business_hours'] ) ) {
            $hours_lower = strtolower( trim( $settings['business_hours'] ) );
            $corrupt_patterns = array( 'minutes seconds', 'minutes', 'seconds' );

            if ( ! in_array( $hours_lower, $corrupt_patterns, true ) ) {
                $business_hours = $settings['business_hours'];
            } else {
                // Log corruption and skip corrupted hours
                SiteStaffr_Logger::legacy( 'SiteStaffr AI Summary Generator: Corrupt business hours detected and ignored: "' . $settings['business_hours'] . '"' );
                $business_hours = '';
            }
        }

        $business_info = array(
            'business_name'        => isset( $settings['business_name'] ) ? $settings['business_name'] : '',
            'business_hours'       => $business_hours,
            'business_description' => isset( $settings['business_context'] ) ? $settings['business_context'] : '',
            'business_phone'       => isset( $settings['business_phone'] ) ? $settings['business_phone'] : '',
        );

        // Generate recap via middleware summary endpoint.
        $summary_url = rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/v1/summary';
        $summary_prompt = "Generate a conversation recap for the following interaction.\n\nIMPORTANT: Only include contact details (phone, email, address, etc.) that the visitor actually provided. Do NOT include fields with \"Not provided\", \"N/A\", \"Unknown\", or similar placeholders. If a field was not collected, simply omit it entirely.\n\n" . $formatted_conversation;

        $timestamp = time(); // Unix timestamp for replay attack prevention
        $summary_request_body = array(
            'site_token'    => $site_token,
            'site_url'      => sitestaffr_canonical_site_url(),
            'message'       => $summary_prompt,
            'business_info' => $business_info,
            'timestamp'     => $timestamp, // SECURITY: Timestamp for signature validation
        );
        if ( ! empty( $effective_model ) ) {
            $summary_request_body['model'] = $effective_model;
        }

        // Pass authoritative contact fields from function calling (source of truth for recap).
        $has_contact_fields = is_array( $contact_fields ) && array_filter( $contact_fields, 'strlen' );
        if ( $has_contact_fields ) {
            $summary_request_body['contact_fields'] = $contact_fields;
        }

        // SECURITY: Generate HMAC signature for request authentication
		$signature = $this->generate_request_signature( $summary_request_body, $timestamp );

        $start_time = microtime( true );
        $summary_response = wp_remote_post(
            $summary_url,
            array(
                'body'    => wp_json_encode( $summary_request_body ),
                'headers' => array(
                    'Content-Type'          => 'application/json',
                    'X-SiteStaffr-Signature' => $signature,
                    'X-SiteStaffr-Timestamp' => $timestamp,
                ),
                'timeout' => 30,
            )
        );

        $summary_text = '';
        if ( is_wp_error( $summary_response ) ) {
            $error_msg = 'Summary API request failed: ' . $summary_response->get_error_message();
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            return new WP_Error(
                'api_error',
                $error_msg,
                array( 'call_id' => $call_id, 'type' => 'summary_request' )
            );
        }

        $response_code = wp_remote_retrieve_response_code( $summary_response );
        if ( $response_code !== 200 ) {
            $error_msg = "Summary API returned HTTP $response_code";
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            $body = wp_remote_retrieve_body( $summary_response );
            return new WP_Error(
                'api_error',
                $error_msg,
                array( 'call_id' => $call_id, 'http_code' => $response_code, 'body' => $body )
            );
        }

        $body = wp_remote_retrieve_body( $summary_response );
        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $error_msg = 'Failed to parse summary API response JSON: ' . json_last_error_msg();
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            return new WP_Error(
                'json_error',
                $error_msg,
                array( 'call_id' => $call_id, 'body' => substr( $body, 0, 500 ) )
            );
        }

        if ( isset( $data['success'] ) && $data['success'] && isset( $data['ai_response'] ) ) {
            $summary_text = trim( $data['ai_response'] );
            $elapsed = round( ( microtime( true ) - $start_time ) * 1000 );

            // Log token usage for unified recap generation.
            if ( isset( $data['usage'] ) ) {
                $this->log_summary_tokens( $call_id, $data['usage'], 'recap', $elapsed );
            }

            // Strip markdown code blocks if present (AI sometimes wraps text in ```...```)
            $summary_text = $this->strip_markdown_code_block( $summary_text );
            $summary_text = $this->strip_redundant_recap_heading( $summary_text );
            $summary_text = $this->normalize_summary_name_inference( $summary_text, $transcript );
            $summary_text = $this->normalize_emails_to_lowercase( $summary_text );
            $summary_text = $this->sanitize_recap_html( $summary_text );
            // Last, so the notice cannot be stripped or rewritten by the passes above, and so it
            // sits at the top of what the team actually reads.
            $summary_text = self::prepend_disputed_contact_notice(
                $summary_text,
                isset( $data['disputed_fields'] ) ? $data['disputed_fields'] : array()
            );
        } else {
            $error_msg = 'Summary API response missing success/ai_response fields';
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            return new WP_Error(
                'invalid_response',
                $error_msg,
                array( 'call_id' => $call_id, 'data' => $data )
            );
        }

        return array(
            'summary' => $summary_text,
        );
    }

    /**
     * Validate that transcript contains both caller and AI messages.
     *
     * Checks for transcript completeness to detect potential issues like:
     * - Only caller messages (AI responses not stored - BUG-004)
     * - Only AI messages (caller messages missing)
     * - Empty transcript (no conversation data)
     *
     * @since    1.0.0
     * @param    int      $call_id      The call ID for logging.
     * @param    array    $transcript   Array of transcript objects.
     * @return   bool|WP_Error         True if complete, WP_Error if incomplete (non-fatal).
     */
    /**
     * Fill declared fields the agent heard but never saved, from the transcript.
     *
     * ⚠️ Why this is not just a better prompt. The collection instructions have said "SAVE IT
     * BEFORE YOU CONFIRM — the visitor may leave mid-confirmation" for months. On 2026-08-30 a
     * real voice call on sitestaffr.com asked for a business name, heard "Mario's Business,
     * LLC", read it back correctly, and the caller hung up during that one turn. Both parties
     * said the value out loud and nothing stored it. That is the third time on this feature
     * that a rule written as prose has failed, so this round is state instead.
     *
     * Deliberately conservative, and the middleware enforces all three: it never overwrites a
     * field that function calling already captured, it never accepts a value that does not
     * appear in something the VISITOR said (the agent reads every value back, so its own
     * speech is the richest possible source of plausible wrong answers), and a recovered
     * phone or email passes exactly the same format validation as a live-captured one.
     *
     * Failure is silent by design. This is a safety net; a conversation must still save and
     * still produce a recap when it cannot run.
     *
     * ## 2026-09-10 — it also reconciles now, and it runs on every conversation
     *
     * Two limits were removed, because together they excluded the case that matters most.
     *
     * It used to run only for BUTTON-declared fields, gated at the caller on
     * `! empty( $declared_fields )` plus `array_filter( $contact_fields, 'strlen' )` — so an
     * ordinary floating-widget conversation never reached it, and neither did one where the model
     * captured nothing at all, which is precisely when a safety net is wanted.
     *
     * It still only ever fills an EMPTY field. A second change tried to let it CORRECT a captured
     * value too — a voice visitor's email was stored a letter short and confirmed anyway — but the
     * middleware's test for "this value is wrong" proved unsound: it marked correct addresses
     * suspect and let truncated ones through, on any domain spoken as more than one word. Filling a
     * blank and overwriting a detail a human has already been shown are not the same act, and only
     * the first is safe to decide from a string comparison.
     *
     * @since 1.53.8
     * @param int   $call_id         Call being recapped.
     * @param array $contact_fields  Fields captured through function calling.
     * @param array $declared_fields The button's declared field list, or empty for a standard call.
     * @return array Contact fields, with anything recoverable filled in.
     */
    private function recover_missing_declared_fields( $call_id, $contact_fields, $declared_fields ) {
        $contact_fields = is_array( $contact_fields ) ? $contact_fields : array();
        $declared_fields = is_array( $declared_fields ) ? $declared_fields : array();

        // A button's own list when it has one, the standard contact set otherwise. This list bounds
        // which keys a response off the wire may touch at all.
        $allowed = array();
        foreach ( $declared_fields as $field ) {
            if ( is_array( $field ) && ! empty( $field['key'] ) ) {
                $allowed[] = $field['key'];
            }
        }
        if ( empty( $allowed ) ) {
            $allowed = array( 'name', 'phone', 'email' );
        }

        $missing = array();
        foreach ( $allowed as $key ) {
            if ( ! isset( $contact_fields[ $key ] ) || '' === trim( (string) $contact_fields[ $key ] ) ) {
                $missing[] = $key;
            }
        }

        // ⚠️ A button's recap is built from its fields alone, with no AI summary, so a note the
        // visitor asked to pass on to the team reached the business nowhere (Mario's 1.59.1
        // retest, 2026-10-13: "let the team know I'm calling from abroad"). Recovery reads the
        // finished transcript anyway, so for a button it also asks for that note.
        $want_note = ! empty( $declared_fields );

        // Nothing missing and no note to look for means nothing this can do. Returning here
        // also saves the middleware round trip and the extraction call behind it.
        if ( empty( $missing ) && ! $want_note ) {
            return $contact_fields;
        }

        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );
        if ( empty( $transcripts ) ) {
            return $contact_fields;
        }

        $entries = array();
        foreach ( $transcripts as $message ) {
            $text = isset( $message->message_text ) ? trim( (string) $message->message_text ) : '';
            if ( '' === $text ) {
                continue;
            }
            $entries[] = array(
                'role' => ( isset( $message->speaker ) && 'ai' === $message->speaker ) ? 'assistant' : 'visitor',
                'text' => $text,
            );
        }

        // ⚠️ At least one VISITOR turn, not just at least one turn. Recovery reads the visitor's own
        // words and nothing else, so a transcript the visitor never spoke in has no possible answer
        // in it — the middleware reaches the same conclusion and returns `no visitor speech in
        // transcript`, but only after a signed round trip.
        //
        // This matters now that recovery runs on every conversation rather than only on buttons: an
        // instant hangup, where the agent greets and the visitor leaves, is the single most common
        // conversation there is, and it is exactly the class the instant-hangup fallback further up
        // exists to keep off the AI. Without this it would POST its transcript and wait. Checking
        // here keeps that conversation local — it never leaves the site at all, which is also the
        // behavior it had before this change.
        $has_visitor_turn = false;
        foreach ( $entries as $entry ) {
            if ( 'visitor' === $entry['role'] ) {
                $has_visitor_turn = true;
                break;
            }
        }
        if ( ! $has_visitor_turn ) {
            return $contact_fields;
        }

        $site_token = get_option( 'sitestaffr_site_token' );
        if ( empty( $site_token ) ) {
            return $contact_fields;
        }

        $timestamp = time();
        $body      = array(
            'site_token'      => $site_token,
            'site_url'        => sitestaffr_canonical_site_url(),
            'timestamp'       => $timestamp,
            'transcript'      => $entries,
            // ⚠️ The SAME wire shape the live capture path sends, not the internal descriptor.
            // The middleware reads `validate` and `options` off the flat wire object; the
            // descriptor nests options under `settings`, so posting it raw would have left a
            // Choice field unguarded in recovery while it was guarded during the call. One shape
            // crosses every boundary, or the two paths validate differently.
            'declared_fields' => SiteStaffr_Form_Fields::wire( $declared_fields ),
            'contact_fields'  => $contact_fields,
        );
        if ( $want_note ) {
            $body['want_team_note'] = true;
        }

        $response = wp_remote_post(
            rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/v1/summary/recover-fields',
            array(
                'body'    => wp_json_encode( $body ),
                'headers' => array(
                    'Content-Type'           => 'application/json',
                    'X-SiteStaffr-Signature' => $this->generate_request_signature( $body, $timestamp ),
                    'X-SiteStaffr-Timestamp' => $timestamp,
                ),
                // ⚠️ 10s, down from 20. This hook is dispatched synchronously inside the visitor-facing
                // AJAX save, ahead of the summary call's own 30s, and it now runs on every
                // conversation instead of only on buttons. On a host with max_execution_time=30 the
                // old pair could exhaust the budget and kill the request before the recap was stored
                // AND before the notification email went out — losing the lead entirely to protect a
                // field that was empty anyway. A safety net must never cost more than what it saves.
                'timeout' => 10,
            )
        );

        if ( is_wp_error( $response ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr recovery: request failed for call ' . $call_id . ' — ' . $response->get_error_message() );
            return $contact_fields;
        }

        // A non-200 body is not a result. Nothing we serve returns field values alongside an
        // error status, but this function's contract is to not depend on that.
        if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr recovery: non-200 for call ' . $call_id . ' — ignored' );
            return $contact_fields;
        }

        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );
        $applied = self::apply_recovery_response(
            $contact_fields,
            $decoded,
            $missing,
            $allowed
        );

        if ( ! empty( $applied['filled'] ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr recovery: filled ' . implode( ', ', $applied['filled'] ) . ' for call ' . $call_id );
        }

        return $want_note ? self::apply_team_note( $applied['contact_fields'], $decoded ) : $applied['contact_fields'];
    }

    /**
     * Keep the note for the team that recovery found, as `team_note`.
     *
     * Not a form field and never asked for: it rides on the captured fields only so the recap can
     * show it. Plain text, capped. An older middleware sends no `team_note`, which adds nothing.
     *
     * @param array $contact_fields Captured fields.
     * @param mixed $decoded        The recovery response, decoded.
     * @return array
     */
    public static function apply_team_note( $contact_fields, $decoded ) {
        $contact_fields = is_array( $contact_fields ) ? $contact_fields : array();
        $note           = ( is_array( $decoded ) && isset( $decoded['team_note'] ) && is_string( $decoded['team_note'] ) )
            ? sanitize_text_field( function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $decoded['team_note'] ) : strip_tags( $decoded['team_note'] ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
            : '';
        $note = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 300 ) : substr( $note, 0, 300 );
        if ( '' !== $note ) {
            $contact_fields['team_note'] = $note;
        }
        return $contact_fields;
    }

    /**
     * The recap's "Note for the team" row, or '' with no note.
     *
     * @param array $contact_fields Captured fields, possibly with `team_note`.
     * @return string
     */
    public static function recap_note_row( $contact_fields ) {
        $note = ( is_array( $contact_fields ) && isset( $contact_fields['team_note'] ) ) ? trim( (string) $contact_fields['team_note'] ) : '';
        if ( '' === $note ) {
            return '';
        }
        return '<tr><td style="padding:6px 12px 6px 0;font-weight:600;vertical-align:top;">' . esc_html__( 'Note for the team', 'sitestaffr' ) . '</td>'
            . '<td style="padding:6px 0;">' . esc_html( $note ) . '</td></tr>';
    }

    /**
     * Put a dispute notice at the top of the recap.
     *
     * ## Why this is the fix, and why it writes no value
     *
     * Loria Medical, 2026-09-10. A visitor spelled his email, the realtime model stored it a
     * letter short, read that back, was told "that was not correct", re-asked, heard acoustically
     * identical audio, and replied "Thank you for confirming". The team received a recap that read
     * as a clean qualified lead. Mario read it and reasonably concluded capture was fine.
     *
     * **The harm was never the missing letter — it was handing over a disputed value with nothing
     * saying it was disputed.** So this is a notice, not a correction. An earlier attempt replaced
     * the value automatically, and the test behind "this value is wrong" turned out to mark
     * CORRECT addresses suspect and let truncated ones pass on any domain spoken as more than one
     * word. Detecting a dispute and resolving one are different problems; a human resolves the
     * second, and nothing here can corrupt a record because nothing here writes a contact value.
     *
     * ## Why the recap, of all places
     *
     * Because it is the one surface that reaches the reader without a schema change. On
     * `sitestaffr_call_completed`: this runs at priority 5 and writes `ai_summary` to the calls
     * table; `SiteStaffr_Email_Notifications::send_call_notification` runs at priority 10 and reads
     * `$call->ai_summary` back out of the database for its `summary_html`. So a notice placed here
     * arrives in the team's email with no new column and no hook reordering.
     *
     * ## ⚠️ Why the notice is wrapped in markers
     *
     * `ai_summary` is not only read by humans. `SiteStaffr_Leads` parses it: `derive_interest` takes
     * the recap's first narrative sentence as the lead's "What they wanted", and
     * `parse_contact_from_summary` takes the lead's NAME from the first non-empty line. Prepending
     * prose to the recap therefore rewrites two lead columns. Confirmed, before the markers existed:
     *
     *     lead_interest: "Please check the email address before replying."
     *     lead_name:     "Please"
     *
     * and `lead_interest` is what the leads viewer shows, what the CSV exports, and what gets pushed
     * to Salesforce. A feature whose entire purpose is to stop a business acting on a bad contact
     * record was about to corrupt that record itself, one column over.
     *
     * So the notice is fenced in `SS_DISPUTE_OPEN` / `SS_DISPUTE_CLOSE` and both parsers strip the
     * fenced block before they read anything — see `strip_disputed_contact_notice`. The markers are
     * HTML comments, so they are invisible in the email and survive storage; the recap is written to
     * the database raw (`update_call_ai_summary` uses `%s`) and the middleware interpolates it into
     * the email body without filtering.
     *
     * The general lesson, which is the third time this has bitten: before adding to a field, find
     * everything that READS it. "It is just the recap" was true of the surface and false of the data.
     *
     * It still does not try to reach `lead_email`. `SiteStaffr_Leads::maybe_flag_qualified_lead`
     * is a sibling callback at the same priority and PHP passes arrays by value, so that VALUE cannot
     * be influenced from here — see the note in `generate_and_store_summary`. That is about the
     * array; it was never a statement about the row, which is exactly the gap above.
     *
     * Static and WordPress-free apart from `esc_html`, so it can be tested under plain `php`.
     *
     * @param string   $summary_html    The finished recap.
     * @param string[] $disputed_fields Field NAMES from the middleware. Never values.
     * @return string
     */
    public static function prepend_disputed_contact_notice( $summary_html, $disputed_fields ) {
        if ( ! is_array( $disputed_fields ) || empty( $disputed_fields ) ) {
            return (string) $summary_html;
        }

        $labels = array(
            'email' => 'email address',
            'phone' => 'phone number',
            'name'  => 'name',
        );

        $named = array();
        foreach ( $disputed_fields as $field ) {
            // Whitelisted: this arrives over the wire and is rendered into an email.
            if ( is_string( $field ) && isset( $labels[ $field ] ) ) {
                $named[ $field ] = $labels[ $field ];
            }
        }
        if ( empty( $named ) ) {
            return (string) $summary_html;
        }

        // "a, b and c" rather than "a and b and c".
        $values = array_values( $named );
        $last   = array_pop( $values );
        $list   = $values ? implode( ', ', $values ) . ' and ' . $last : $last;
        $noun   = count( $named ) > 1 ? 'these details' : 'this detail';

        // ⚠️ The wording must not claim the recorded value IS wrong. All we know is that the last
        // one the visitor gave is not the one we stored, and deciding which is correct from a string
        // comparison is the unsound step this whole design exists to avoid. It asks for a check and
        // says what was compared. It also does not promise a transcript: the notification email
        // carries the recap and a link, not the conversation.
        $notice = '<p><strong>Please check the ' . esc_html( $list ) . ' before replying.</strong> '
            . 'The last ' . esc_html( $noun ) . ' the visitor gave in the conversation is not what we '
            . 'recorded, so one of the two is wrong. Open the conversation to see what they said.</p>';

        return self::DISPUTE_OPEN . $notice . self::DISPUTE_CLOSE . (string) $summary_html;
    }

    /**
     * Remove a dispute notice from a stored recap.
     *
     * For every consumer that READS `ai_summary` as data rather than showing it to a person. See
     * `prepend_disputed_contact_notice` for what went wrong without it.
     *
     * Tolerant on purpose: an unterminated opening marker takes the rest of the string with it. A
     * recap that somehow lost its closing marker must not leak the notice into a lead column, and
     * losing the tail of a recap is the cheaper failure.
     *
     * @param string $summary_html Stored recap HTML.
     * @return string
     */
    public static function strip_disputed_contact_notice( $summary_html ) {
        $html = (string) $summary_html;
        if ( false === strpos( $html, self::DISPUTE_OPEN ) ) {
            return $html;
        }

        $stripped = preg_replace(
            '/' . preg_quote( self::DISPUTE_OPEN, '/' ) . '.*?' . preg_quote( self::DISPUTE_CLOSE, '/' ) . '/s',
            '',
            $html
        );
        $stripped = null === $stripped ? $html : $stripped;

        $open = strpos( $stripped, self::DISPUTE_OPEN );
        if ( false !== $open ) {
            $stripped = substr( $stripped, 0, $open );
        }

        return trim( $stripped );
    }

    /**
     * Apply a recovery response to the captured fields.
     *
     * Extracted and static so the whitelists can be tested directly. This is the one place in the
     * flow that writes REMOTE input into a lead record, and the failure mode it guards is the one
     * the 2026-08-27 incident produced four times over: a whitelist that silently drops what it
     * does not recognize, or — worse here — admits what it should not.
     *
     * Two whitelists, and BOTH are enforced. `$allowed` bounds which keys this conversation may
     * touch at all; `$missing` narrows that to the ones currently empty. A recovered value must
     * satisfy both, so a response can neither introduce a key nobody declared nor change a detail a
     * human has already been shown.
     *
     * ⚠️ `$allowed` was briefly accepted and then `unset()` — a parameter that documented a guard
     * without being one. It happened to be harmless, because the only production call site derives
     * `$missing` by filtering `$allowed`, so the narrower test implied the wider one. That is an
     * argument about today's caller, not about this function, and the reverted overwrite branch
     * widened exactly this set. Checking both costs one `in_array` and removes the need to re-derive
     * that argument every time somebody edits the caller.
     *
     * @param array      $contact_fields Captured fields.
     * @param array|null $decoded        Decoded response body — untrusted.
     * @param string[]   $missing        Allowed fields that are currently empty.
     * @param string[]   $allowed        Every field this conversation may touch.
     * @return array{contact_fields: array, filled: string[]}
     */
    public static function apply_recovery_response( $contact_fields, $decoded, $missing, $allowed ) {
        $contact_fields = is_array( $contact_fields ) ? $contact_fields : array();
        $filled         = array();

        if ( ! is_array( $decoded ) ) {
            return compact( 'contact_fields', 'filled' );
        }

        $recovered = isset( $decoded['recovered'] ) && is_array( $decoded['recovered'] ) ? $decoded['recovered'] : array();

        foreach ( $recovered as $key => $value ) {
            // Both whitelists. Declared for this conversation, AND currently empty.
            if ( ! in_array( $key, (array) $allowed, true ) ) {
                continue;
            }
            if ( ! in_array( $key, (array) $missing, true ) ) {
                continue;
            }
            // ⚠️ Type-check before casting. `(string) array()` is the literal "Array" in PHP —
            // non-empty, so it sails past the emptiness check below and gets stored as the
            // visitor's contact detail. The middleware would never send that; this function
            // exists precisely so the record does not depend on it.
            if ( ! is_string( $value ) ) {
                continue;
            }
            $value = sanitize_text_field( $value );
            if ( '' === $value ) {
                continue;
            }
            $contact_fields[ $key ] = $value;
            $filled[]               = $key;
        }

        // ⚠️ There is deliberately NO branch that overwrites a field which already holds a value.
        // One existed briefly — the middleware returned `reconciled` for a value it judged
        // mis-heard — and it was removed because the judgement was unsound: the test behind it
        // marked a CORRECT address suspect and let a truncated one pass, on any domain spoken as
        // more than one word. A disputed value is surfaced for a human; it is never replaced here.

        return compact( 'contact_fields', 'filled' );
    }

    private function validate_transcript_completeness( $call_id, $transcript ) {
        if ( empty( $transcript ) || ! is_array( $transcript ) ) {
            return new WP_Error(
                'empty_transcript',
                "Call $call_id has empty transcript array",
                array( 'call_id' => $call_id )
            );
        }

        // Count message types
        $caller_count = 0;
        $ai_count = 0;

        foreach ( $transcript as $message ) {
            if ( ! isset( $message->speaker ) ) {
                continue;
            }

            if ( $message->speaker === 'caller' ) {
                $caller_count++;
            } elseif ( $message->speaker === 'ai' ) {
                $ai_count++;
            }
        }

        // Check for missing AI responses (indicates BUG-004 or similar issue)
        if ( $caller_count > 0 && $ai_count === 0 ) {
            return new WP_Error(
                'incomplete_transcript',
                "Call $call_id has only caller messages ($caller_count), no AI responses - may indicate storage issue",
                array( 'call_id' => $call_id, 'caller_count' => $caller_count, 'ai_count' => 0 )
            );
        }

        // Check for missing caller messages (unusual but possible)
        if ( $ai_count > 0 && $caller_count === 0 ) {
            return new WP_Error(
                'incomplete_transcript',
                "Call $call_id has only AI messages ($ai_count), no caller messages",
                array( 'call_id' => $call_id, 'caller_count' => 0, 'ai_count' => $ai_count )
            );
        }

        // Check for completely empty transcript
        if ( $caller_count === 0 && $ai_count === 0 ) {
            return new WP_Error(
                'empty_transcript',
                "Call $call_id has transcript records but no recognizable messages",
                array( 'call_id' => $call_id, 'total_records' => count( $transcript ) )
            );
        }

        return true;
    }

    /**
     * Get API secret from WordPress options.
     *
     * SECURITY: Retrieves the API secret from WordPress options table.
     * Auto-generates a new secret if one doesn't exist (for edge cases).
     *
     * @since 0.10.101
     * @return string API secret for HMAC signing.
     */
    private function get_api_secret() {
        // SECURITY: Prefer per-site secret (v0.13.72+), fall back to global secret
        // This supports gradual migration from global to per-site secrets

        // Try per-site secret first (registered sites)
        $site_api_secret = get_option( 'sitestaffr_site_api_secret' );
        if ( ! empty( $site_api_secret ) ) {
            return $site_api_secret;
        }

        // Fall back to global secret (backward compatibility)
        $api_secret = get_option( 'sitestaffr_api_secret' );

        // Auto-generate if missing (should not happen after activation, but safety check)
        if ( empty( $api_secret ) ) {
            $api_secret = bin2hex( random_bytes( 32 ) );
            update_option( 'sitestaffr_api_secret', $api_secret );
            SiteStaffr_Logger::legacy( 'SiteStaffr AI Summary Generator: Auto-generated missing API secret (this should not happen - check activation hook)' );
        }

        return $api_secret;
    }

    /**
     * Generate HMAC signature for request authentication.
     *
     * SECURITY: This prevents unauthorized access to the middleware by signing requests.
     * The middleware validates this signature using the same secret.
     *
     * Signature calculation:
     * 1. JSON encode the request body (ensures consistent serialization)
     * 2. Generate HMAC-SHA256 using API secret from WordPress options
     * 3. Encode as base64 for transmission
     *
     * @since 0.9.49
     * @updated 0.10.101 - Use get_api_secret() instead of hardcoded constant
	 * @param array $body      Request body to sign.
	 * @param int   $timestamp Request timestamp used by X-SiteStaffr-Timestamp.
	 * @return string Base64-encoded HMAC signature.
	 */
	private function generate_request_signature( $body, $timestamp ) {
		// JSON encode for consistent string representation
		$payload = wp_json_encode( $body );
		$payload_to_sign = (string) $timestamp . '.' . $payload;

		// Generate HMAC-SHA256 signature using secret from WordPress options
		$signature = hash_hmac( 'sha256', $payload_to_sign, $this->get_api_secret(), true );

        // Encode as base64 for HTTP header transmission
        return base64_encode( $signature );
    }

    /**
     * Prevent inferred caller names in summary text when no explicit name was provided.
     *
     * @since 0.13.82
     * @param string $summary_text Generated summary text.
     * @param array  $transcript   Conversation transcript entries.
     * @return string
     */
    private function normalize_summary_name_inference( $summary_text, $transcript ) {
        if ( empty( $summary_text ) || empty( $transcript ) || ! is_array( $transcript ) ) {
            return $summary_text;
        }

        $caller_name = $this->get_explicit_caller_name( $transcript );
        if ( ! empty( $caller_name ) ) {
            $normalized = trim( $summary_text );
            if ( preg_match( '/^Visitor called\b/u', $normalized ) ) {
                return preg_replace( '/^Visitor called\b/u', $caller_name . ' called', $normalized, 1 );
            }
            return $summary_text;
        }

        if ( $this->caller_explicitly_provided_name( $transcript ) ) {
            return $summary_text;
        }

        $normalized = trim( $summary_text );

        // If no explicit name exists, summary must not start with guessed proper name.
        // Convert "Name called ..." -> "Visitor called ..."
        if ( preg_match( '/^[A-Z][A-Za-z\'-]{1,40}\s+called\b/u', $normalized ) ) {
            $normalized = preg_replace( '/^[A-Z][A-Za-z\'-]{1,40}\s+called\b/u', 'Visitor called', $normalized, 1 );
        }

        return $normalized;
    }

    /**
     * Detect whether caller explicitly stated their name in transcript.
     *
     * @since 0.13.82
     * @param array $transcript Conversation transcript entries.
     * @return bool
     */
    private function caller_explicitly_provided_name( $transcript ) {
        $messages = array_values( is_array( $transcript ) ? $transcript : array() );

        foreach ( $messages as $index => $message ) {
            if ( ! isset( $message->speaker, $message->message_text ) ) {
                continue;
            }

            if ( 'caller' !== $message->speaker ) {
                continue;
            }

            $text = strtolower( trim( $message->message_text ) );
            if ( empty( $text ) ) {
                continue;
            }

            if (
                preg_match( '/\bmy name is\b/', $text ) ||
                preg_match( '/\bthis is\b/', $text ) ||
                preg_match( '/\bi am\b/', $text ) ||
                preg_match( '/\bi\'m\b/', $text )
            ) {
                return true;
            }

            // Accept direct bare-name replies when the AI just asked for name.
            if ( $this->is_plausible_name_only_reply( $text ) && $this->previous_ai_message_requests_name( $messages, $index ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether caller text is a plausible standalone name reply.
     *
     * Examples accepted: "alice", "alice jones", "o'neil".
     * Examples rejected: "yes", "that's it", emails, numbers.
     *
     * @since 0.13.86
     * @param string $text Lowercased caller text.
     * @return bool
     */
    private function is_plausible_name_only_reply( $text ) {
        $normalized = trim( strtolower( (string) $text ) );
        if ( '' === $normalized ) {
            return false;
        }

        // Accept short natural punctuation in direct replies: "Mario?", "Alice."
        $normalized = preg_replace( '/[\\?\\!\\.,;:]+$/', '', $normalized );
        $normalized = trim( $normalized );
        if ( '' === $normalized ) {
            return false;
        }

        // Strip common conversational prefixes.
        $normalized = preg_replace( '/^(it\'s|its|this is)\s+/', '', $normalized );
        $normalized = preg_replace( '/^i\s*am\s+/', '', $normalized );
        $normalized = preg_replace( '/^i\'m\s+/', '', $normalized );
        $normalized = trim( $normalized );

        // Reject obvious non-name replies.
        $invalid_replies = array(
            'yes',
            'yeah',
            'yep',
            'no',
            'nope',
            'that is it',
            "that's it",
            'thats it',
            'n a',
            'na',
            'none',
            'unknown',
            'prefer not',
            'prefer not to say',
        );
        if ( in_array( $normalized, $invalid_replies, true ) ) {
            return false;
        }

        // Reject emails, numbers, or long free-form phrases.
        if ( preg_match( '/@|\d/', $normalized ) ) {
            return false;
        }
        if ( str_word_count( $normalized ) > 3 ) {
            return false;
        }

        // Allow simple first/last names with apostrophes and hyphens.
        return (bool) preg_match( '/^[a-z][a-z\'-]*(?:\s+[a-z][a-z\'-]*){0,2}$/', $normalized );
    }

    /**
     * Check whether the most recent AI turn before a caller reply asked for caller name.
     *
     * @since 0.13.86
     * @param array $messages Transcript entries.
     * @param int   $caller_index Index of caller message in transcript.
     * @return bool
     */
    private function previous_ai_message_requests_name( $messages, $caller_index ) {
        if ( $caller_index <= 0 ) {
            return false;
        }

        // Look back a few turns to find the nearest AI question.
        for ( $i = $caller_index - 1; $i >= 0 && $i >= ( $caller_index - 3 ); $i-- ) {
            $entry = $messages[ $i ];
            if ( ! isset( $entry->speaker, $entry->message_text ) || 'ai' !== $entry->speaker ) {
                continue;
            }

            $ai_text = strtolower( trim( $entry->message_text ) );
            if ( '' === $ai_text ) {
                continue;
            }

            return (
                false !== strpos( $ai_text, 'your name' ) ||
                false !== strpos( $ai_text, 'what name' ) ||
                false !== strpos( $ai_text, 'who am i speaking with' ) ||
                false !== strpos( $ai_text, 'what should i call you' ) ||
                false !== strpos( $ai_text, 'team use for this request' )
            );
        }

        return false;
    }

    /**
     * Extract explicit caller name from transcript when available.
     *
     * @since 0.13.88
     * @param array $transcript Conversation transcript entries.
     * @return string Empty string when no explicit name found.
     */
    private function get_explicit_caller_name( $transcript ) {
        $messages = array_values( is_array( $transcript ) ? $transcript : array() );
        $found_name = '';

        foreach ( $messages as $index => $message ) {
            if ( ! isset( $message->speaker, $message->message_text ) || 'caller' !== $message->speaker ) {
                continue;
            }

            $raw_text = trim( (string) $message->message_text );
            if ( '' === $raw_text ) {
                continue;
            }

            $raw_text_no_punct = preg_replace( '/[\\?\\!\\.,;:]+$/', '', $raw_text );
            $raw_text_no_punct = trim( (string) $raw_text_no_punct );

            if ( preg_match( '/(?:my name is|this is|i am|i\'m)\s+([a-z][a-z\'-]*(?:\s+[a-z][a-z\'-]*){0,2})/i', $raw_text, $matches ) ) {
                $candidate = $this->normalize_caller_name( $matches[1] );
                if ( '' !== $candidate ) {
                    $found_name = $candidate;
                }
                continue;
            }

            $lower_text = strtolower( $raw_text_no_punct );
            if ( $this->is_plausible_name_only_reply( $lower_text ) && $this->previous_ai_message_requests_name( $messages, $index ) ) {
                $candidate = preg_replace( '/^(it\'s|its|this is)\s+/i', '', $raw_text_no_punct );
                $candidate = preg_replace( '/^i\s*am\s+/i', '', $candidate );
                $candidate = preg_replace( '/^i\'m\s+/i', '', $candidate );
                $candidate = $this->normalize_caller_name( $candidate );
                if ( '' !== $candidate ) {
                    $found_name = $candidate;
                }
            }
        }

        return $found_name;
    }

    /**
     * Normalize caller name for recap output.
     *
     * @since 0.13.88
     * @param string $name Candidate name text.
     * @return string
     */
    private function normalize_caller_name( $name ) {
        $normalized = trim( (string) $name );
        $normalized = preg_replace( '/[^A-Za-z\'\-\s]/', '', $normalized );
        $normalized = preg_replace( '/\s+/', ' ', $normalized );
        $normalized = trim( $normalized );

        if ( '' === $normalized ) {
            return '';
        }

        if ( str_word_count( $normalized ) > 3 ) {
            return '';
        }

        return ucwords( strtolower( $normalized ) );
    }

    /**
     * Normalize all email addresses in text to lowercase.
     *
     * @since 0.13.90
     * @param string $text Text that may contain email addresses.
     * @return string
     */
    private function normalize_emails_to_lowercase( $text ) {
        if ( empty( $text ) ) {
            return $text;
        }

        return preg_replace_callback(
            '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i',
            function( $matches ) {
                return strtolower( $matches[0] );
            },
            $text
        );
    }

    /**
     * Sanitize unified recap HTML output.
     *
     * Allows only minimal formatting tags needed by recap rendering.
     *
     * @since 0.14.122
     * @param string $text Recap HTML from AI.
     * @return string
     */
    private function sanitize_recap_html( $text ) {
        if ( empty( $text ) ) {
            return '';
        }

        $allowed_tags = array(
            'strong' => array(),
            'ul'     => array(),
            'li'     => array(),
            'br'     => array(),
            'p'      => array(),
            'a'      => array(
                'href'   => array(),
                'target' => array(),
                'rel'    => array(),
            ),
        );

        return wp_kses( (string) $text, $allowed_tags );
    }

    /**
     * Remove redundant recap headings from model output.
     *
     * Prevents duplicate "Conversation Recap" text inside content when the UI
     * already provides that section title.
     *
     * @since 0.14.138
     * @param string $text Raw recap text.
     * @return string
     */
    private function strip_redundant_recap_heading( $text ) {
        $value = trim( (string) $text );
        if ( '' === $value ) {
            return $value;
        }

        // Remove plain or wrapped leading heading variants once.
        $value = preg_replace(
            '/^\s*(?:<p>\s*)?(?:<strong>\s*)?conversation\s+recap\s*:?(?:\s*<\/strong>)?(?:\s*<\/p>)?\s*/i',
            '',
            $value,
            1
        );

        // Trim leading line break artifacts after heading removal.
        $value = preg_replace( '/^(?:<br\s*\/?>\s*)+/i', '', (string) $value, 1 );

        return trim( (string) $value );
    }

    /**
     * Strip markdown code block wrapper from AI response.
     *
     * AI sometimes returns JSON wrapped in ```json...``` markdown code blocks.
     * This method removes that wrapper to allow proper JSON parsing.
     *
     * @since    0.10.92
     * @param    string    $text    Raw AI response text.
     * @return   string             Clean JSON string without markdown wrapper.
     */
    private function strip_markdown_code_block( $text ) {
        $text = trim( $text );

        // Check if wrapped in ```json ... ``` or ``` ... ```
        if ( preg_match( '/^```(?:json)?\s*\n?(.*?)\n?```$/s', $text, $matches ) ) {
            return trim( $matches[1] );
        }

        return $text;
    }

    /**
     * Check if call qualifies for instant hangup fallback summary.
     *
     * COST OPTIMIZATION: Detect calls with no meaningful conversation and avoid
     * expensive AI API calls for recap generation.
     *
     * Detection criteria (ANY of these triggers fallback):
     * 1. Call duration < 10 seconds (instant hangup)
     * 2. Transcript has <= 3 entries (just greeting + maybe 1-2 empty responses)
     * 3. No caller speech detected (all transcript entries are from AI/system)
     *
     * Estimated savings: ~20-30% reduction in summary API costs for test calls,
     * accidental dials, wrong numbers, and instant hangups.
     *
     * @since 0.11.53
     * @param int    $call_id      The call ID for logging.
     * @param object $call_data    Call record with call_duration and started_at fields.
     * @param array  $transcripts  Array of transcript objects.
     * @return array|false         Array with 'summary' and 'reason' if fallback should be used, false otherwise.
     */
    private function check_instant_hangup_fallback( $call_id, $call_data, $transcripts ) {
        // Get call duration (in seconds)
        $call_duration = isset( $call_data->call_duration ) ? intval( $call_data->call_duration ) : 0;

        // Count transcript entries
        $transcript_count = count( $transcripts );

        // Shared fallback for conversations too short to summarize (rules 1 and 2).
        $empty_conversation_summary = 'Conversation ended right away - no details collected';

        // Check for caller speech, a MEANINGFUL caller message (a real question, not
        // "hi"/"ok"/"yes"), and at least one AI response. A short conversation that is a
        // genuine one-question/one-answer exchange should get a real recap, not the empty
        // "no details collected" fallback.
        $has_caller_speech     = false;
        $has_meaningful_caller = false;
        $has_ai_response       = false;
        foreach ( $transcripts as $entry ) {
            $text = isset( $entry->message_text ) ? trim( (string) $entry->message_text ) : '';
            if ( '' === $text ) {
                continue;
            }
            if ( $entry->speaker === 'caller' ) {
                $has_caller_speech = true;
                if ( str_word_count( $text ) >= 3 || strlen( $text ) > 15 ) {
                    $has_meaningful_caller = true;
                }
            } else {
                // Any non-caller turn with content is an AI/assistant response.
                $has_ai_response = true;
            }
        }

        // A genuine short Q&A: the visitor asked something real and the AI answered.
        // These bypass the instant-hangup / minimal-transcript fallbacks so they get a
        // proper (short) recap. Follow-up gating downstream ensures no follow-up is added
        // when no contact was captured.
        $is_real_qa = $has_meaningful_caller && $has_ai_response;

        // =====================================================================
        // RULE 1: Instant hangup (< 10 seconds) — unless it was a real Q&A
        // =====================================================================
        if ( $call_duration > 0 && $call_duration < 10 && ! $is_real_qa ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id is instant hangup ({$call_duration}s) - using fallback summary (cost optimization)" );
            return array(
                'summary'  => $empty_conversation_summary,
                'reason'   => 'instant hangup (< 10 seconds)',
            );
        }

        // =====================================================================
        // RULE 2: Minimal transcript (≤ 2 entries) — unless it was a real Q&A
        // =====================================================================
        if ( $transcript_count <= 2 && ! $is_real_qa ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id has minimal transcript ({$transcript_count} entries) - using fallback summary (cost optimization)" );
            return array(
                'summary'  => $empty_conversation_summary,
                'reason'   => 'minimal transcript (≤ 2 entries)',
            );
        }

        // =====================================================================
        // RULE 3: No caller speech detected
        // =====================================================================
        if ( ! $has_caller_speech ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id has no caller speech - using fallback summary (cost optimization)" );
            return array(
                'summary'  => 'Visitor left without saying anything',
                'reason'   => 'no visitor speech detected',
            );
        }

        // No fallback conditions met - continue with normal AI summary generation
        return false;
    }

    /**
     * Build recap HTML directly from onboarding contact fields (no AI API call needed).
     *
     * @since 1.4.0
     * @param array $contact_fields  Captured fields.
     * @param array $declared_fields The button's declared field list, in the order it asks.
     * @return string HTML recap.
     */
    private function build_onboarding_recap_html( $contact_fields, $declared_fields = array() ) {
        // The button's own list, in its own order and wording — a fixed map here meant a custom
        // field was captured, stored, and then left out of the recap nobody could see it in.
        $field_labels = array();

        foreach ( (array) $declared_fields as $declared ) {
            $key = isset( $declared['key'] ) ? sanitize_key( $declared['key'] ) : '';
            if ( '' === $key ) {
                continue;
            }

            // The TYPE says what the recap calls this field. Falling back to the label only
            // matters for a descriptor built somewhere that predates the type library — the
            // resolver always supplies one, and one place deciding a field's wording is what
            // stops the card and the recap drifting apart.
            if ( isset( $declared['recap_label'] ) && '' !== $declared['recap_label'] ) {
                $field_labels[ $key ] = (string) $declared['recap_label'];
                continue;
            }

            // Written for the AI to say ("their business name"); trim the possessive for a label.
            $label = isset( $declared['label'] ) && '' !== $declared['label']
                ? preg_replace( '/^(their|your)\s+/i', '', $declared['label'] )
                : str_replace( '_', ' ', $key );

            $field_labels[ $key ] = ucfirst( $label );
        }

        if ( empty( $field_labels ) ) {
            $field_labels = array(
                'name'          => __( 'Contact Name', 'sitestaffr' ),
                'business_name' => __( 'Business Name', 'sitestaffr' ),
                'website_url'   => __( 'Website', 'sitestaffr' ),
                'email'         => __( 'Email', 'sitestaffr' ),
                'phone'         => __( 'Phone', 'sitestaffr' ),
            );
        }

        $rows = '';
        foreach ( $field_labels as $key => $label ) {
            $raw_value = isset( $contact_fields[ $key ] ) ? trim( $contact_fields[ $key ] ) : '';
            if ( '' === $raw_value ) {
                continue;
            }

            // Linkify email and phone values.
            if ( 'email' === $key && is_email( $raw_value ) ) {
                $value_html = '<a href="mailto:' . esc_attr( $raw_value ) . '">' . esc_html( $raw_value ) . '</a>';
            } elseif ( 'phone' === $key ) {
                $clean_phone = preg_replace( '/[^\d+]/', '', $raw_value );
                $value_html  = '<a href="tel:' . esc_attr( $clean_phone ) . '">' . esc_html( $raw_value ) . '</a>';
            } elseif ( 'website_url' === $key || 0 === strpos( $raw_value, 'http' ) ) {
                // Default to https:// if no protocol specified.
                $url_with_scheme = $raw_value;
                if ( ! preg_match( '/^https?:\/\//i', $url_with_scheme ) ) {
                    $url_with_scheme = 'https://' . $url_with_scheme;
                }
                $url = esc_url( $url_with_scheme );
                $value_html = '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $raw_value ) . '</a>';
            } else {
                $value_html = esc_html( $raw_value );
            }

            $rows .= '<tr><td style="padding:6px 12px 6px 0;font-weight:600;vertical-align:top;">' . esc_html( $label ) . '</td>';
            $rows .= '<td style="padding:6px 0;">' . $value_html . '</td></tr>';
        }

        // A note the visitor asked to pass on, on its own line (see apply_team_note()).
        $rows .= self::recap_note_row( $contact_fields );

        if ( '' === $rows ) {
            return '<p>' . esc_html__( 'Onboarding conversation — no fields captured.', 'sitestaffr' ) . '</p>';
        }

        return '<table style="border-collapse:collapse;width:100%;">' . $rows . '</table>';
    }

    /**
     * Build recap for free contact form fallback submissions.
     *
     * Calls the standard AI summary endpoint to get narrative + follow-up for
     * the full conversation transcript. Then injects contact fields (name, email,
     * phone, etc.) as "Key: Value" lines so the shared recap formatter renders
     * them as bullet points — matching the styling of all other recaps.
     *
     * Unknown field keys are rendered with a humanized label so future custom
     * form fields surface automatically without additional code changes.
     *
     * @since 1.14.28
     * @param int         $call_id        Call ID (used for AI summary generation).
     * @param array       $contact_fields Sanitized contact fields from the form.
     * @param string|null $test_model     Optional AI model override.
     * @return string                     Plain-text recap (run through format helper before display).
     */
    private function build_contact_form_recap_html( $call_id, $contact_fields, $test_model = null ) {
        // Known-field label map (order determines display order).
        // 'reason' is the free-form message — excluded from structured fields
        // because the AI narrative covers it.
        $field_labels = array(
            'name'          => 'Name',
            'email'         => 'Email',
            'phone'         => 'Phone',
            'business_name' => 'Business Name',
            'website_url'   => 'Website',
        );
        $message_field_key  = 'reason';
        $excluded_meta_keys = array( $message_field_key );

        // Build "Key: Value" lines for known fields (predictable order).
        $field_lines = array();
        foreach ( $field_labels as $key => $label ) {
            $raw_value = isset( $contact_fields[ $key ] ) ? trim( (string) $contact_fields[ $key ] ) : '';
            if ( '' !== $raw_value ) {
                $field_lines[] = $label . ': ' . $raw_value;
            }
        }

        // Append any extra/custom fields not in the known map.
        if ( is_array( $contact_fields ) ) {
            foreach ( $contact_fields as $key => $raw_value ) {
                if ( isset( $field_labels[ $key ] ) || in_array( $key, $excluded_meta_keys, true ) ) {
                    continue;
                }
                $raw_value = trim( (string) $raw_value );
                if ( '' === $raw_value ) {
                    continue;
                }
                $label = ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) );
                $field_lines[] = $label . ': ' . $raw_value;
            }
        }

        // Generate AI summary from full transcript + contact_fields context.
        $ai_summary = '';
        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );
        if ( ! empty( $transcripts ) ) {
            $summary_result = $this->generate_call_summary( $call_id, $transcripts, $test_model, $contact_fields );
            if ( ! is_wp_error( $summary_result ) && ! empty( $summary_result['summary'] ) ) {
                $ai_summary = trim( (string) $summary_result['summary'] );
            }
        }

        // Inject contact field lines into the AI summary so the shared recap
        // formatter renders them as bullet points alongside any detail lines
        // the AI produced. Fields are inserted right before "Suggested follow-up:"
        // (if present), or appended at the end.
        $combined = $ai_summary;
        if ( ! empty( $field_lines ) ) {
            $injected = implode( "\n", $field_lines );

            // Strip any contact-field lines the AI already included to avoid duplication.
            foreach ( $field_labels as $key => $label ) {
                if ( '' !== $label && false !== stripos( $combined, $label . ':' ) ) {
                    // Remove the matching injected line.
                    $injected = preg_replace( '/^' . preg_quote( $label, '/' ) . ':.*$/mi', '', $injected );
                }
            }
            $injected = trim( preg_replace( '/\n{2,}/', "\n", $injected ) );

            if ( '' !== $injected ) {
                // Insert before the "Suggested follow-up:" line if present.
                $followup_pos = stripos( $combined, 'Suggested follow-up:' );
                if ( false !== $followup_pos ) {
                    $combined = substr( $combined, 0, $followup_pos ) . $injected . "\n" . substr( $combined, $followup_pos );
                } else {
                    $combined = ( '' !== $combined ) ? $combined . "\n" . $injected : $injected;
                }
            }
        }

        $combined = trim( $combined );
        if ( '' === $combined ) {
            return 'Contact form submission — no fields captured.';
        }

        return $combined;
    }

    /**
     * Log token usage for recap generation.
     *
     * Stores token metrics in wp_sitestaffr_ai_metadata table for cost tracking and diagnostics.
     * This enables the SiteStaffr support team to monitor API costs per call.
     *
     * @since 0.11.56
     * @param int    $call_id         Call ID from wp_sitestaffr_calls table.
     * @param array  $usage           Token usage data from API response (contains input_tokens, output_tokens).
     * @param string $operation       Type of operation (for example: 'recap').
     * @param int    $response_time   API response time in milliseconds.
     * @return bool                   True on success, false on failure.
     */
    private function log_summary_tokens( $call_id, $usage, $operation, $response_time = 0 ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_ai_metadata';

        // Extract token counts from usage data
        $input_tokens = isset( $usage['input_tokens'] ) ? intval( $usage['input_tokens'] ) : 0;
        $output_tokens = isset( $usage['output_tokens'] ) ? intval( $usage['output_tokens'] ) : 0;
        $cached_tokens = isset( $usage['cache_read_input_tokens'] ) ? intval( $usage['cache_read_input_tokens'] ) : 0;
        $total_tokens = $input_tokens + $output_tokens + $cached_tokens;

        // Extract model name (fallback to generic label when middleware omits model)
        $model = isset( $usage['model'] ) ? sanitize_text_field( $usage['model'] ) : self::MODEL_FALLBACK;

        $data = array(
            'call_id'              => $call_id,
            'prompt_tokens'        => $input_tokens,
            'completion_tokens'    => $output_tokens,
            'cached_tokens'        => $cached_tokens,
            'total_tokens'         => $total_tokens,
            'model_used'           => $model,
            'operation_type'       => $operation,
            'api_response_time_ms' => $response_time,
            'created_at'           => current_time( 'mysql' ),
        );

        $result = $wpdb->insert(
            $table_name,
            $data,
            array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s' )
        );

        if ( $result === false ) {
            SiteStaffr_Logger::legacy( "SiteStaffr: Failed to log {$operation} tokens for call {$call_id} - " . $wpdb->last_error );
            return false;
        }

        return true;
    }

    /**
     * Resolve optional summary model override.
     *
     * @since 0.13.77
     * @param string|null $requested_model Optional override from diagnostics/testing.
     * @return string
     */
    private function resolve_summary_model( $requested_model = null ) {
        if ( empty( $requested_model ) ) {
            return '';
        }

        $normalized = strtolower( trim( $requested_model ) );
        if ( strpos( $normalized, 'claude-' ) === 0 ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Ignoring deprecated model override '{$requested_model}' and using middleware defaults" );
            return '';
        }

        return $requested_model;
    }

    /**
     * Attempt to refresh site registration when per-site auth metadata is missing.
     *
     * @since 0.13.78
     * @return void
     */
    private function maybe_ensure_site_registration() {
        $site_registered = (bool) get_option( 'sitestaffr_site_registered', false );
        $site_api_secret = get_option( 'sitestaffr_site_api_secret' );

        if ( $site_registered && ! empty( $site_api_secret ) ) {
            return;
        }

        if ( ! class_exists( 'SiteStaffr_Site_Registration' ) ) {
            require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-site-registration.php';
        }

        if ( class_exists( 'SiteStaffr_Site_Registration' ) ) {
            $result = SiteStaffr_Site_Registration::register_site();
            if ( ! $result ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr AI Summary: Site registration refresh failed (continuing with existing credentials)' );
            }
        }
    }

}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
