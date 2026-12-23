<?php
/**
 * Generates and stores the AI recap when a call completes.
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table names are internally derived from $wpdb->prefix and values are placeholder-prepared.
class SiteStaffr_AI_Summary_Generator {
    /**
     * Label used when the middleware returns no model name.
     *
     * @var string
     */
    const MODEL_FALLBACK = 'middleware-default';

    /**
     * Fence around the disputed-contact notice inside a stored recap.
     *
     * ⚠️ `ai_summary` is parsed as well as read: `SiteStaffr_Leads` takes the lead's interest and
     * name from the recap's opening lines, so unfenced prose at the top rewrites lead columns
     * (leads viewer, CSV export, Salesforce). Everything that reads the recap as DATA strips this
     * block first (`strip_disputed_contact_notice`). HTML comments are invisible in the email and
     * survive storage.
     *
     * @var string
     */
    const DISPUTE_OPEN  = '<!--ss-dispute-->';
    const DISPUTE_CLOSE = '<!--/ss-dispute-->';

    public function __construct() {
        // Hooks are registered in class-sitestaffr.php define_ai_summary_hooks(), not here,
        // to prevent duplicate registration.
    }

    /**
     * Generate and store the AI summary when a call reaches a terminal status.
     *
     * @param int    $call_id           The call ID from the database.
     * @param string $call_status       The final call status.
     * @param array  $contact_fields    Contact fields captured via function calling.
     * @param string $submission_source Origin of the submission ('contact_form' for the free fallback form).
     * @param string $test_model        Optional AI model for multi-model testing.
     * @return bool|WP_Error True on success.
     */
    public function generate_and_store_summary( $call_id, $call_status = '', $contact_fields = array(), $submission_source = '', $test_model = null ) {
        if ( ! empty( $test_model ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Using test model for call $call_id: $test_model" );
        }

        global $wpdb;
        $calls_table = $wpdb->prefix . 'phoneease_calls';
        $call_data = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT call_duration, started_at, persona, service_type FROM $calls_table WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- trusted plugin table name.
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

        // #466: a form sent from a page already has its recap (the answers, built at insert).
        // Nothing here may send it to the AI.
        if ( isset( $call_data->service_type ) && SiteStaffr_Call_Manager::is_form( $call_data->service_type ) ) {
            return new WP_Error(
                'form_submission',
                'Form submissions have no AI recap',
                array( 'call_id' => $call_id )
            );
        }

        // A button that declares the fields it collects gets its recap built from them, with no
        // AI call. ⚠️ Keyed on the button DECLARING fields, not on the key `onboarding`.
        // ⚠️ Resolve through SiteStaffr_Buttons::collected_fields(), not the record: once a button
        // points at a Guided Form its own `contact_fields` is superseded, and reading it would
        // give a migrated button an EMPTY recap.
        $persona        = isset( $call_data->persona ) ? sanitize_key( $call_data->persona ) : 'default';
        $button          = class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::resolve( $persona ) : null;
        $declared_fields = is_array( $button ) ? SiteStaffr_Buttons::collected_fields( $button ) : array();

        // Last chance to catch a value the agent heard and never wrote down. Fills blanks only.
        // Keep it on the path every conversation takes, not inside the button-declared branch below.
        // ⚠️ PHP passes arrays by value, so this updates only the local copy used for the recap.
        // `SiteStaffr_Leads::maybe_flag_qualified_lead` is a sibling callback on
        // `sitestaffr_call_completed` (same priority, registered after this one) and was handed the
        // array the hook dispatched, so a recovered phone never reached the conversation row (#704).
        // The result is therefore handed on through remember_recovered_fields(), which the lead
        // flag reads.
        $contact_fields = $this->recover_missing_declared_fields(
            $call_id,
            $contact_fields,
            $declared_fields
        );
        self::remember_recovered_fields( $call_id, $contact_fields );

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

        // Free contact form fallback: captured fields are guaranteed to appear in the recap.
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

        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );

        if ( empty( $transcripts ) ) {
            $error_msg = "No transcripts found for call $call_id - cannot generate summary without conversation data";
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg" );
            return new WP_Error(
                'no_transcripts',
                $error_msg,
                array( 'call_id' => $call_id, 'status' => $call_status )
            );
        }

        $fallback_result = $this->check_instant_hangup_fallback( $call_id, $call_data, $transcripts );
        if ( $fallback_result !== false ) {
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

        $validation_result = $this->validate_transcript_completeness( $call_id, $transcripts );
        if ( is_wp_error( $validation_result ) ) {
            // Non-fatal: a partial transcript is better than no summary.
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary WARNING: " . $validation_result->get_error_message() );
        }

        $summary_result = $this->generate_call_summary( $call_id, $transcripts, $test_model, $contact_fields );

        if ( is_wp_error( $summary_result ) ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: Failed to generate summary for call $call_id - " . $summary_result->get_error_message() );
            return $summary_result;
        }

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
     * Generate the AI recap of a conversation with one middleware summary request.
     *
     * @param int    $call_id        The call ID.
     * @param array  $transcript     Array of transcript objects.
     * @param string $test_model     Optional AI model override for testing.
     * @param array  $contact_fields Contact fields captured via function calling.
     * @return array|WP_Error Array with a 'summary' key on success.
     */
    public function generate_call_summary( $call_id, $transcript, $test_model = null, $contact_fields = array() ) {
        if ( empty( $transcript ) || ! is_array( $transcript ) ) {
            $error_msg = 'No transcript available for summary generation';
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary ERROR: $error_msg (call $call_id)" );
            return new WP_Error(
                'no_transcript',
                $error_msg,
                array( 'call_id' => $call_id )
            );
        }

        $this->maybe_ensure_site_registration();

        $effective_model = $this->resolve_summary_model( $test_model );

        $conversation_text = array();
        foreach ( $transcript as $message ) {
            $speaker_label = $message->speaker === 'ai' ? 'AI' : 'Visitor';
            $conversation_text[] = $speaker_label . ': ' . $message->message_text;
        }

        $formatted_conversation = implode( "\n", $conversation_text );

        $site_token = get_option( 'sitestaffr_site_token' );
        if ( empty( $site_token ) ) {
            $site_token = wp_generate_password( 32, false );
            update_option( 'sitestaffr_site_token', $site_token );
        }

        // Business context is required by the middleware. Corrupt hours values such as
        // "Minutes seconds" are dropped.
        $settings = get_option( 'sitestaffr_settings', array() );
        $business_hours = '';
        if ( isset( $settings['business_hours'] ) && ! empty( $settings['business_hours'] ) ) {
            $hours_lower = strtolower( trim( $settings['business_hours'] ) );
            $corrupt_patterns = array( 'minutes seconds', 'minutes', 'seconds' );

            if ( ! in_array( $hours_lower, $corrupt_patterns, true ) ) {
                $business_hours = $settings['business_hours'];
            } else {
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

        $summary_url = rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/v1/summary';
        $summary_prompt = "Generate a conversation recap for the following interaction.\n\nIMPORTANT: Only include contact details (phone, email, address, etc.) that the visitor actually provided. Do NOT include fields with \"Not provided\", \"N/A\", \"Unknown\", or similar placeholders. If a field was not collected, simply omit it entirely.\n\n" . $formatted_conversation;

        $timestamp = time(); // Signed with the body, for replay prevention.
        $summary_request_body = array(
            'site_token'    => $site_token,
            'site_url'      => sitestaffr_canonical_site_url(),
            'message'       => $summary_prompt,
            'business_info' => $business_info,
            'timestamp'     => $timestamp,
        );
        if ( ! empty( $effective_model ) ) {
            $summary_request_body['model'] = $effective_model;
        }

        // Function-calling contact fields are the recap's source of truth.
        $has_contact_fields = is_array( $contact_fields ) && array_filter( $contact_fields, 'strlen' );
        if ( $has_contact_fields ) {
            $summary_request_body['contact_fields'] = $contact_fields;
        }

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

            if ( isset( $data['usage'] ) ) {
                $this->log_summary_tokens( $call_id, $data['usage'], 'recap', $elapsed );
            }

            $summary_text = $this->strip_markdown_code_block( $summary_text );
            $summary_text = $this->strip_redundant_recap_heading( $summary_text );
            $summary_text = $this->normalize_summary_name_inference( $summary_text, $transcript );
            $summary_text = $this->normalize_emails_to_lowercase( $summary_text );
            $summary_text = $this->sanitize_recap_html( $summary_text );
            // Last, so the passes above cannot strip or rewrite the notice.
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
     * Contact fields after transcript recovery, by call id, for the rest of this request.
     *
     * @var array<int,array>
     */
    private static $recovered_fields = array();

    /**
     * Keep a call's recovered contact fields for the lead flag, which runs after the recap in the
     * same request. Never persisted: it exists only to carry the value across two callbacks.
     */
    public static function remember_recovered_fields( $call_id, $contact_fields ) {
        self::$recovered_fields[ absint( $call_id ) ] = is_array( $contact_fields ) ? $contact_fields : array();
    }

    /**
     * The contact fields to store on a conversation: the recovered set when the recap step ran for
     * it in this request, else what the save carried. Recovery only fills blanks, so the recovered
     * set is a superset of the original.
     */
    public static function recovered_contact_fields( $call_id, $contact_fields ) {
        $call_id = absint( $call_id );
        return isset( self::$recovered_fields[ $call_id ] ) ? self::$recovered_fields[ $call_id ] : $contact_fields;
    }

    /**
     * Fill declared fields the agent heard but never saved, from the transcript.
     *
     * ⚠️ Not just a better prompt: a visitor can hang up mid-confirmation, so this is state
     * rather than prose. The middleware enforces the limits: it never overwrites a field already
     * captured, never accepts a value absent from what the VISITOR said (the agent reads every
     * value back, so its own speech is the richest source of plausible wrong answers), and holds a
     * recovered phone or email to the same format validation as a live capture.
     *
     * Failure is silent by design: a conversation must still save and get a recap when this cannot
     * run. Runs on every conversation, not only button-declared fields.
     *
     * ⚠️ It only ever fills an EMPTY field. Do not make it CORRECT a captured value: the
     * middleware's "this value is wrong" test proved unsound (it marked correct addresses suspect
     * and let truncated ones through).
     *
     * @param int   $call_id         Call being recapped.
     * @param array $contact_fields  Fields captured through function calling.
     * @param array $declared_fields The button's declared field list, or empty for a standard call.
     * @return array Contact fields, with anything recoverable filled in.
     */
    private function recover_missing_declared_fields( $call_id, $contact_fields, $declared_fields ) {
        $contact_fields = is_array( $contact_fields ) ? $contact_fields : array();
        $declared_fields = is_array( $declared_fields ) ? $declared_fields : array();

        // Bounds which keys a response off the wire may touch at all.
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

        // A button's recap is built from its fields alone, with no AI summary, so a note the visitor
        // asked to pass on would otherwise reach the business nowhere; recovery asks for it too.
        $want_note = ! empty( $declared_fields );

        if ( empty( $missing ) && ! $want_note ) {
            return $contact_fields;
        }

        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );
        if ( empty( $transcripts ) ) {
            return $contact_fields;
        }

        $entries = self::build_transcript_entries( $transcripts );

        // ⚠️ Needs a VISITOR turn, not just any turn: the middleware would reject a visitor-less
        // transcript only after a signed round trip, and an instant hangup (the most common
        // conversation) must stay local.
        if ( ! self::has_visitor_turn( $entries ) ) {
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
            // ⚠️ The wire shape, not the internal descriptor: the middleware reads `validate` and
            // `options` off the flat object, and the descriptor nests options under `settings`, so
            // posting it raw would leave a Choice field unguarded.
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
                // ⚠️ Keep this short: it runs synchronously inside the visitor-facing AJAX save, ahead
                // of the summary call's own 30s. On a host with max_execution_time=30 a longer wait
                // could kill the request before the recap is stored and the email sent.
                'timeout' => 10,
            )
        );

        if ( is_wp_error( $response ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr recovery: request failed for call ' . $call_id . ' — ' . $response->get_error_message() );
            return $contact_fields;
        }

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
     * Turn stored transcript rows into the wire entries the middleware reads, dropping blank
     * turns. Shared by recovery and the conversation insights call.
     *
     * @param array  $transcripts Rows from SiteStaffr_Database::get_call_transcripts().
     * @param string $agent_role  Wire role for the agent's turns: recovery sends `assistant`, the
     *                            insights contract names it `agent`.
     * @return array[] List of array( 'role' => string, 'text' => string ).
     */
    public static function build_transcript_entries( $transcripts, $agent_role = 'assistant' ) {
        $entries = array();
        foreach ( (array) $transcripts as $message ) {
            $text = isset( $message->message_text ) ? trim( (string) $message->message_text ) : '';
            if ( '' === $text ) {
                continue;
            }
            $entries[] = array(
                'role' => ( isset( $message->speaker ) && 'ai' === $message->speaker ) ? $agent_role : 'visitor',
                'text' => $text,
            );
        }
        return $entries;
    }

    public static function has_visitor_turn( $entries ) {
        foreach ( (array) $entries as $entry ) {
            if ( isset( $entry['role'] ) && 'visitor' === $entry['role'] ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Keep the note for the team that recovery found, as `team_note`.
     *
     * Not a form field: it rides on the captured fields only so the recap can show it. Plain
     * text, capped. An older middleware sends no `team_note`, which adds nothing.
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
     * A notice, not a correction: the harm is handing over a disputed contact value with nothing
     * saying so. ⚠️ Nothing here may write a contact value; a human resolves a dispute (an
     * automatic replacement was tried and its "this value is wrong" test marked CORRECT addresses
     * suspect).
     *
     * The recap is the one surface that reaches the reader without a schema change: this runs at
     * priority 5 on `sitestaffr_call_completed` and writes `ai_summary`;
     * `SiteStaffr_Email_Notifications::send_call_notification` runs at priority 10 and reads it
     * back for its `summary_html`.
     *
     * ⚠️ The notice is fenced (`DISPUTE_OPEN` / `DISPUTE_CLOSE`) because `ai_summary` is also
     * parsed: `SiteStaffr_Leads::derive_interest` takes the first narrative sentence as "What they
     * wanted" and `parse_contact_from_summary` takes the lead's NAME from the first non-empty
     * line. Both strip the fence first (`strip_disputed_contact_notice`). The recap is stored raw
     * and the middleware interpolates it into the email body unfiltered, hence HTML comments.
     * Before adding to a field, find everything that READS it.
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

        $values = array_values( $named );
        $last   = array_pop( $values );
        $list   = $values ? implode( ', ', $values ) . ' and ' . $last : $last;
        $noun   = count( $named ) > 1 ? 'these details' : 'this detail';

        // ⚠️ The wording must not claim the recorded value IS wrong (only that the visitor's last
        // one differs), nor promise a transcript: the email carries the recap and a link.
        $notice = '<p><strong>Please check the ' . esc_html( $list ) . ' before replying.</strong> '
            . 'The last ' . esc_html( $noun ) . ' the visitor gave in the conversation is not what we '
            . 'recorded, so one of the two is wrong. Open the conversation to see what they said.</p>';

        return self::DISPUTE_OPEN . $notice . self::DISPUTE_CLOSE . (string) $summary_html;
    }

    /**
     * Remove a dispute notice, for consumers that READ `ai_summary` as data.
     *
     * An unterminated opening marker takes the rest of the string with it: leaking the notice
     * into a lead column is worse than losing the tail of a recap.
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
     * Static so the whitelists can be tested directly. This is the one place that writes REMOTE
     * input into a lead record.
     *
     * Both whitelists are enforced: `$allowed` bounds which keys this conversation may touch;
     * `$missing` narrows that to the ones currently empty. A response can therefore neither
     * introduce an undeclared key nor change a detail a human has already been shown.
     *
     * ⚠️ Do not drop the `$allowed` check because today's caller derives `$missing` by filtering
     * `$allowed`: that is an argument about the caller, not about this function.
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
            if ( ! in_array( $key, (array) $allowed, true ) ) {
                continue;
            }
            if ( ! in_array( $key, (array) $missing, true ) ) {
                continue;
            }
            // ⚠️ Type-check before casting: `(string) array()` is the literal "Array", which passes
            // the emptiness check below and would be stored as the visitor's contact detail.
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

        // ⚠️ Deliberately NO branch overwrites a field that already holds a value: the
        // middleware's "mis-heard" judgement was unsound. A disputed value is surfaced for a human.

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

        if ( $caller_count > 0 && $ai_count === 0 ) {
            return new WP_Error(
                'incomplete_transcript',
                "Call $call_id has only caller messages ($caller_count), no AI responses - may indicate storage issue",
                array( 'call_id' => $call_id, 'caller_count' => $caller_count, 'ai_count' => 0 )
            );
        }

        if ( $ai_count > 0 && $caller_count === 0 ) {
            return new WP_Error(
                'incomplete_transcript',
                "Call $call_id has only AI messages ($ai_count), no caller messages",
                array( 'call_id' => $call_id, 'caller_count' => 0, 'ai_count' => $ai_count )
            );
        }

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
     * The HMAC signing secret. Prefers the per-site secret; the global one is the legacy fallback.
     *
     * @return string
     */
    private function get_api_secret() {
        $site_api_secret = get_option( 'sitestaffr_site_api_secret' );
        if ( ! empty( $site_api_secret ) ) {
            return $site_api_secret;
        }

        $api_secret = get_option( 'sitestaffr_api_secret' );

        // Should not happen after activation.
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
     * The middleware validates this with the same secret, so the signed string
     * (`timestamp.json_body`) must match its format exactly.
     *
	 * @param array $body      Request body to sign.
	 * @param int   $timestamp Request timestamp used by X-SiteStaffr-Timestamp.
	 * @return string Base64-encoded HMAC signature.
	 */
	public function generate_request_signature( $body, $timestamp ) {
		$payload = wp_json_encode( $body );
		$payload_to_sign = (string) $timestamp . '.' . $payload;

		$signature = hash_hmac( 'sha256', $payload_to_sign, $this->get_api_secret(), true );

        return base64_encode( $signature );
    }

    /**
     * Keep an inferred caller name out of the summary unless the caller stated one.
     *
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

        // No explicit name: "Name called ..." becomes "Visitor called ..." so a guessed name never leads.
        if ( preg_match( '/^[A-Z][A-Za-z\'-]{1,40}\s+called\b/u', $normalized ) ) {
            $normalized = preg_replace( '/^[A-Z][A-Za-z\'-]{1,40}\s+called\b/u', 'Visitor called', $normalized, 1 );
        }

        return $normalized;
    }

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

            if ( $this->is_plausible_name_only_reply( $text ) && $this->previous_ai_message_requests_name( $messages, $index ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Is this caller text a plausible standalone name reply?
     * Accepts "alice", "alice jones", "o'neil"; rejects "yes", "that's it", emails, numbers.
     *
     * @param string $text Lowercased caller text.
     * @return bool
     */
    private function is_plausible_name_only_reply( $text ) {
        $normalized = trim( strtolower( (string) $text ) );
        if ( '' === $normalized ) {
            return false;
        }

        $normalized = preg_replace( '/[\\?\\!\\.,;:]+$/', '', $normalized );
        $normalized = trim( $normalized );
        if ( '' === $normalized ) {
            return false;
        }

        $normalized = preg_replace( '/^(it\'s|its|this is)\s+/', '', $normalized );
        $normalized = preg_replace( '/^i\s*am\s+/', '', $normalized );
        $normalized = preg_replace( '/^i\'m\s+/', '', $normalized );
        $normalized = trim( $normalized );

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

        if ( preg_match( '/@|\d/', $normalized ) ) {
            return false;
        }
        if ( str_word_count( $normalized ) > 3 ) {
            return false;
        }

        return (bool) preg_match( '/^[a-z][a-z\'-]*(?:\s+[a-z][a-z\'-]*){0,2}$/', $normalized );
    }

    private function previous_ai_message_requests_name( $messages, $caller_index ) {
        if ( $caller_index <= 0 ) {
            return false;
        }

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

        return SiteStaffr_Leads::unlink_unsafe_mailto( wp_kses( (string) $text, $allowed_tags ) );
    }

    /**
     * Remove a "Conversation Recap" heading from model output; the UI supplies its own.
     */
    private function strip_redundant_recap_heading( $text ) {
        $value = trim( (string) $text );
        if ( '' === $value ) {
            return $value;
        }

        $value = preg_replace(
            '/^\s*(?:<p>\s*)?(?:<strong>\s*)?conversation\s+recap\s*:?(?:\s*<\/strong>)?(?:\s*<\/p>)?\s*/i',
            '',
            $value,
            1
        );

        $value = preg_replace( '/^(?:<br\s*\/?>\s*)+/i', '', (string) $value, 1 );

        return trim( (string) $value );
    }

    // The model sometimes wraps its output in a ```json fence.
    private function strip_markdown_code_block( $text ) {
        $text = trim( $text );

        if ( preg_match( '/^```(?:json)?\s*\n?(.*?)\n?```$/s', $text, $matches ) ) {
            return trim( $matches[1] );
        }

        return $text;
    }

    /**
     * Cost: calls with no meaningful conversation (instant hangups, test calls) skip the AI
     * recap. Any of the three RULE checks below triggers the fallback, unless the exchange is a
     * real Q&A.
     *
     * @param int    $call_id     The call ID for logging.
     * @param object $call_data   Call record with call_duration.
     * @param array  $transcripts Array of transcript objects.
     * @return array|false Array with 'summary' and 'reason' when the fallback applies.
     */
    private function check_instant_hangup_fallback( $call_id, $call_data, $transcripts ) {
        $call_duration = isset( $call_data->call_duration ) ? intval( $call_data->call_duration ) : 0;

        $transcript_count = count( $transcripts );

        $empty_conversation_summary = 'Conversation ended right away - no details collected';

        // MEANINGFUL = a real question, not "hi"/"ok"/"yes".
        $has_caller_speech    = false;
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
                $has_ai_response = true;
            }
        }

        // A genuine short Q&A bypasses rules 1 and 2 so it gets a real recap.
        $is_real_qa = $has_meaningful_caller && $has_ai_response;

        // RULE 1: instant hangup (< 10 seconds).
        if ( $call_duration > 0 && $call_duration < 10 && ! $is_real_qa ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id is instant hangup ({$call_duration}s) - using fallback summary (cost optimization)" );
            return array(
                'summary'  => $empty_conversation_summary,
                'reason'   => 'instant hangup (< 10 seconds)',
            );
        }

        // RULE 2: minimal transcript (<= 2 entries).
        if ( $transcript_count <= 2 && ! $is_real_qa ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id has minimal transcript ({$transcript_count} entries) - using fallback summary (cost optimization)" );
            return array(
                'summary'  => $empty_conversation_summary,
                'reason'   => 'minimal transcript (≤ 2 entries)',
            );
        }

        // RULE 3: no caller speech.
        if ( ! $has_caller_speech ) {
            SiteStaffr_Logger::legacy( "SiteStaffr AI Summary: Call $call_id has no caller speech - using fallback summary (cost optimization)" );
            return array(
                'summary'  => 'Visitor left without saying anything',
                'reason'   => 'no visitor speech detected',
            );
        }

        return false;
    }

    /**
     * Build recap HTML directly from the captured fields (no AI call).
     *
     * @param array $contact_fields  Captured fields.
     * @param array $declared_fields The button's declared field list, in the order it asks.
     * @return string
     */
    private function build_onboarding_recap_html( $contact_fields, $declared_fields = array() ) {
        // The button's own list, order and wording: a fixed map would leave a custom field out.
        $field_labels = array();

        foreach ( (array) $declared_fields as $declared ) {
            $key = isset( $declared['key'] ) ? sanitize_key( $declared['key'] ) : '';
            if ( '' === $key ) {
                continue;
            }

            // The TYPE names the field, so the card and the recap cannot drift apart. The label
            // fallback is only for a descriptor that predates the type library.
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

            if ( 'email' === $key && '' !== SiteStaffr_Leads::mailto_email( $raw_value ) ) {
                $value_html = '<a href="' . esc_url( 'mailto:' . $raw_value, array( 'mailto' ) ) . '">' . esc_html( $raw_value ) . '</a>';
            } elseif ( 'phone' === $key ) {
                $clean_phone = preg_replace( '/[^\d+]/', '', $raw_value );
                $value_html  = '<a href="tel:' . esc_attr( $clean_phone ) . '">' . esc_html( $raw_value ) . '</a>';
            } elseif ( 'website_url' === $key || 0 === strpos( $raw_value, 'http' ) ) {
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

        $rows .= self::recap_note_row( $contact_fields );

        if ( '' === $rows ) {
            return '<p>' . esc_html__( 'Onboarding conversation — no fields captured.', 'sitestaffr' ) . '</p>';
        }

        return '<table style="border-collapse:collapse;width:100%;">' . $rows . '</table>';
    }

    /**
     * Build the recap for free contact form fallback submissions.
     *
     * Takes the narrative from the standard summary endpoint, then injects contact fields as
     * "Key: Value" lines so the shared recap formatter renders them as bullets. Unknown field
     * keys get a humanized label.
     *
     * @param int         $call_id        Call ID (used for AI summary generation).
     * @param array       $contact_fields Sanitized contact fields from the form.
     * @param string|null $test_model     Optional AI model override.
     * @return string Plain-text recap (run through the format helper before display).
     */
    private function build_contact_form_recap_html( $call_id, $contact_fields, $test_model = null ) {
        // Order is display order. 'reason' (the free-form message) is excluded because the AI
        // narrative covers it.
        $field_labels = array(
            'name'          => 'Name',
            'email'         => 'Email',
            'phone'         => 'Phone',
            'business_name' => 'Business Name',
            'website_url'   => 'Website',
        );
        $message_field_key  = 'reason';
        $excluded_meta_keys = array( $message_field_key );

        $field_lines = array();
        foreach ( $field_labels as $key => $label ) {
            $raw_value = isset( $contact_fields[ $key ] ) ? trim( (string) $contact_fields[ $key ] ) : '';
            if ( '' !== $raw_value ) {
                $field_lines[] = $label . ': ' . $raw_value;
            }
        }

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

        $ai_summary = '';
        $transcripts = SiteStaffr_Database::get_call_transcripts( $call_id );
        if ( ! empty( $transcripts ) ) {
            $summary_result = $this->generate_call_summary( $call_id, $transcripts, $test_model, $contact_fields );
            if ( ! is_wp_error( $summary_result ) && ! empty( $summary_result['summary'] ) ) {
                $ai_summary = trim( (string) $summary_result['summary'] );
            }
        }

        // Fields go right before "Suggested follow-up:" if present, else at the end.
        $combined = $ai_summary;
        if ( ! empty( $field_lines ) ) {
            $injected = implode( "\n", $field_lines );

            // Drop injected lines the AI already included.
            foreach ( $field_labels as $key => $label ) {
                if ( '' !== $label && false !== stripos( $combined, $label . ':' ) ) {
                    $injected = preg_replace( '/^' . preg_quote( $label, '/' ) . ':.*$/mi', '', $injected );
                }
            }
            $injected = trim( preg_replace( '/\n{2,}/', "\n", $injected ) );

            if ( '' !== $injected ) {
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
     * Store recap token usage in the ai_metadata table for cost tracking.
     *
     * @param int    $call_id       Call ID.
     * @param array  $usage         Token usage from the API response.
     * @param string $operation     Operation type, e.g. 'recap'.
     * @param int    $response_time API response time in milliseconds.
     * @return bool
     */
    private function log_summary_tokens( $call_id, $usage, $operation, $response_time = 0 ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_ai_metadata';

        $input_tokens = isset( $usage['input_tokens'] ) ? intval( $usage['input_tokens'] ) : 0;
        $output_tokens = isset( $usage['output_tokens'] ) ? intval( $usage['output_tokens'] ) : 0;
        $cached_tokens = isset( $usage['cache_read_input_tokens'] ) ? intval( $usage['cache_read_input_tokens'] ) : 0;
        $total_tokens = $input_tokens + $output_tokens + $cached_tokens;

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
     * Refresh site registration when per-site auth metadata is missing, before authenticated
     * middleware calls.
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
