<?php
/**
 * Call records: fetching, filtering, read/handled state, deletion.
 *
 * @package SiteStaffr
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Trusted plugin table names are internally derived from $wpdb->prefix; dynamic WHERE clauses and IN placeholders are assembled with sanitized values and prepared placeholders.
class SiteStaffr_Call_Manager {
    /** service_type of a form sent from a page (#466). Never billable, never a chat. */
    const FORM_SERVICE_TYPE = 'form';

    private static $calls_table_has_reviewed_at = null;

    /**
     * Some legacy installs lack the reviewed_at column; read/unread must still work.
     */
    private static function calls_table_has_reviewed_at_column() {
        global $wpdb;

        if ( null !== self::$calls_table_has_reviewed_at ) {
            return self::$calls_table_has_reviewed_at;
        }

        $table_name = esc_sql( $wpdb->prefix . 'phoneease_calls' );
        $column     = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW COLUMNS FROM `' . $table_name . '` LIKE %s',
                'reviewed_at'
            )
        );

        self::$calls_table_has_reviewed_at = ! empty( $column );
        return self::$calls_table_has_reviewed_at;
    }

    private static function normalize_business_hours_value( $business_hours ) {
        $hours = strtolower( trim( (string) $business_hours ) );

        if ( '' === $hours ) {
            return '';
        }

        if ( preg_match( '/^24\s*(?:\/|-|x|_)?\s*7$/', $hours ) ) {
            return '24-7';
        }

        // Variants used across setup/settings flows.
        $standard_variants = array(
            'mon-fri-9-5',
            'mon-fri 9am-5pm, sat-sun closed',
            'monday-friday 9am-5pm',
            'monday-friday 9am-5pm, saturday-sunday closed',
        );

        if ( in_array( $hours, $standard_variants, true ) ) {
            return 'mon-fri-9-5';
        }

        return trim( (string) $business_hours );
    }

    private static function parse_time_token_to_24h( $token ) {
        $value = strtolower( trim( (string) $token ) );
        if ( '' === $value ) {
            return null;
        }

        if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $matches ) ) {
            return sprintf( '%02d:%02d', (int) $matches[1], (int) $matches[2] );
        }

        if ( preg_match( '/^([1-9]|1[0-2])(?::([0-5]\d))?\s*([ap]m)$/', $value, $matches ) ) {
            $hour = (int) $matches[1];
            $mins = isset( $matches[2] ) ? (int) $matches[2] : 0;
            $ampm = $matches[3];

            if ( 'pm' === $ampm && 12 !== $hour ) {
                $hour += 12;
            }
            if ( 'am' === $ampm && 12 === $hour ) {
                $hour = 0;
            }

            return sprintf( '%02d:%02d', $hour, $mins );
        }

        return null;
    }

    /**
     * Parse day-labeled schedules such as "Mon: 9:00 AM-5:00 PM, Tue: Closed".
     *
     * @return bool|null True/false when parsed, null when the format is unrecognized.
     */
    private static function evaluate_named_day_schedule( $business_hours, $day_of_week, $time_of_day ) {
        $schedule = array();
        $matched = preg_match_all(
            '/\b(mon(?:day)?|tue(?:sday)?|wed(?:nesday)?|thu(?:rsday)?|fri(?:day)?|sat(?:urday)?|sun(?:day)?)\s*:\s*([^,]+)/i',
            (string) $business_hours,
            $parts,
            PREG_SET_ORDER
        );

        if ( ! $matched || empty( $parts ) ) {
            return null;
        }

        $day_map = array(
            'mon' => 'monday',
            'monday' => 'monday',
            'tue' => 'tuesday',
            'tuesday' => 'tuesday',
            'wed' => 'wednesday',
            'wednesday' => 'wednesday',
            'thu' => 'thursday',
            'thursday' => 'thursday',
            'fri' => 'friday',
            'friday' => 'friday',
            'sat' => 'saturday',
            'saturday' => 'saturday',
            'sun' => 'sunday',
            'sunday' => 'sunday',
        );

        foreach ( $parts as $row ) {
            $raw_day = strtolower( trim( (string) $row[1] ) );
            $raw_value = trim( (string) $row[2] );
            if ( ! isset( $day_map[ $raw_day ] ) ) {
                continue;
            }
            $schedule[ $day_map[ $raw_day ] ] = $raw_value;
        }

        if ( empty( $schedule ) || ! isset( $schedule[ $day_of_week ] ) ) {
            return null;
        }

        $day_value = strtolower( trim( (string) $schedule[ $day_of_week ] ) );
        if ( 'closed' === $day_value ) {
            return false;
        }

        if ( ! preg_match( '/^(.+?)\s*-\s*(.+)$/', $schedule[ $day_of_week ], $time_parts ) ) {
            return null;
        }

        $start = self::parse_time_token_to_24h( $time_parts[1] );
        $end   = self::parse_time_token_to_24h( $time_parts[2] );
        if ( null === $start || null === $end ) {
            return null;
        }

        // Overnight schedules (for example 10:00 PM-2:00 AM) wrap across midnight.
        if ( $start > $end ) {
            return ( $time_of_day >= $start || $time_of_day < $end );
        }

        return ( $time_of_day >= $start && $time_of_day < $end );
    }

    public static function is_24_7_schedule( $business_hours ) {
        return '24-7' === self::normalize_business_hours_value( $business_hours );
    }

    public static function get_calls( $args = array() ) {
        global $wpdb;

        $defaults = array(
            'per_page'        => 20,
            'page'            => 1,
            'orderby'         => 'created_at',
            'order'           => 'DESC',
            'status'          => '',
            'is_read'         => '',
            'handled'         => '',    // '' = all, 0 = not-yet-handled, 1 = handled
            'is_test_call'    => '',    // '' = all, 0 = regular only, 1 = test only
            'include_test'    => true, // Deprecated: calls are treated uniformly.
            'search'          => '',
            'date_from'       => '',
            'date_to'         => '',
            'trash'           => false,
            'include_deleted' => false,
            'qualified_lead'  => false,
            'channel'         => '',    // voice | text | widget | button
            'has_lead'        => false,
            'has_contact'     => false, // true = reachable and not quota-refused; see waiting_contact_where_fragment().
            'person'          => null,  // person_match() of one conversation: everyone with its email or phone.
        );

        $args = wp_parse_args( $args, $defaults );

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $where = array( '1=1' );
        $where_values = array();

        $channel_where = self::channel_where_fragment( $args['channel'] );
        if ( '' !== $channel_where ) {
            $where[] = $channel_where;
        }

        if ( ! empty( $args['has_lead'] ) ) {
            $where[] = "is_qualified_lead = 1";
        }

        if ( ! $args['include_deleted'] ) {
            if ( $args['trash'] ) {
                $where[] = 'deleted_at IS NOT NULL AND purged_at IS NULL';
            } else {
                $where[] = 'deleted_at IS NULL AND purged_at IS NULL';
            }
        }

        if ( ! empty( $args['status'] ) ) {
            $where[] = 'call_status = %s';
            $where_values[] = $args['status'];
        }

        // Filter by read/unread.
        // Treat NULL as unread for legacy rows created before strict defaults.
        if ( $args['is_read'] !== '' ) {
            $requested_read_state = (int) $args['is_read'];
            if ( 0 === $requested_read_state ) {
                $where[] = '(is_read = 0 OR is_read IS NULL)';
            } else {
                $where[] = 'is_read = %d';
                $where_values[] = $requested_read_state;
            }
        }

        if ( ! empty( $args['has_contact'] ) ) {
            $where[] = self::waiting_contact_where_fragment();
        }

        // Filter by handled/follow-up state (deliberate "followed up", distinct
        // from read/viewed). NULL handled_at = not yet handled.
        if ( $args['handled'] !== '' ) {
            $where[] = ( 0 === (int) $args['handled'] ) ? 'handled_at IS NULL' : 'handled_at IS NOT NULL';
        }

        if ( $args['is_test_call'] !== '' && 0 === (int) $args['is_test_call'] ) {
            // Regular only: a NULL flag is not a test (the Dashboard banner's rule).
            $where[] = '(is_test_call = 0 OR is_test_call IS NULL)';
        } elseif ( $args['is_test_call'] !== '' ) {
            $where[] = 'is_test_call = %d';
            $where_values[] = (int) $args['is_test_call'];
        }

        if ( ! empty( $args['qualified_lead'] ) ) {
            $where[] = "is_qualified_lead = 1";
        }

        // One person's conversations: a person_match() result.
        if ( ! empty( $args['person']['sql'] ) ) {
            $where[]      = $args['person']['sql'];
            $where_values = array_merge( $where_values, $args['person']['values'] );
        }

        // Search what was said (recap), who said it (name, phone, email, interest) and the session id.
        if ( ! empty( $args['search'] ) ) {
            $where[] = '(ai_summary LIKE %s OR session_id LIKE %s OR from_number LIKE %s OR lead_name LIKE %s OR lead_phone LIKE %s OR lead_email LIKE %s OR lead_interest LIKE %s)';
            $search_term = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            for ( $i = 0; $i < 7; $i++ ) {
                $where_values[] = $search_term;
            }
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where[] = 'created_at >= %s';
            $where_values[] = $args['date_from'];
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where[] = 'created_at <= %s';
            $where_values[] = $args['date_to'];
        }

        // Each fragment is a literal or has prepare() placeholders matched by $where_values.
        $where_sql = implode( ' AND ', $where );

        // Each case is a hardcoded string: no variables reach the SQL.
        $order_direction = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        switch ( $args['orderby'] ) {
            case 'id':
                $order_clause = 'ORDER BY `id` ' . $order_direction;
                break;
            case 'started_at':
                $order_clause = 'ORDER BY `started_at` ' . $order_direction;
                break;
            case 'call_status':
                $order_clause = 'ORDER BY `call_status` ' . $order_direction;
                break;
            case 'from_number':
                $order_clause = 'ORDER BY `from_number` ' . $order_direction;
                break;
            case 'call_duration':
                $order_clause = 'ORDER BY `call_duration` ' . $order_direction;
                break;
            case 'lead':
                $order_clause = 'ORDER BY `is_qualified_lead` ' . $order_direction . ', `created_at` DESC';
                break;
            case 'channel':
                $order_clause = 'ORDER BY `service_type` ' . $order_direction . ', `created_at` DESC';
                break;
            default:
                $order_clause = 'ORDER BY `created_at` ' . $order_direction;
                break;
        }

        $offset = ( $args['page'] - 1 ) * $args['per_page'];

        $where_values[] = (int) $args['per_page'];
        $where_values[] = (int) $offset;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is $wpdb->prefix + hardcoded literal; $where_sql is built from literal SQL fragments with prepare() placeholders; $order_clause is a hardcoded literal from the switch above.
        $sql = $wpdb->prepare(
            "SELECT * FROM `{$table_name}` WHERE {$where_sql} {$order_clause} LIMIT %d OFFSET %d",
            ...$where_values
        );

        return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fully prepared above.
    }

    /**
     * Literal SQL scoping a query to voice conversations for billed-minute math.
     *
     * Minutes are voice-only: text chats ('chat_widget' / 'chat_button') carry an
     * elapsed `call_duration` and default to is_billable=1, so a minutes SUM that
     * does not exclude them double-counts. Text is excluded explicitly (not voice
     * allow-listed) so legacy voice rows (NULL, 'phone', 'webrtc*', 'web', 'widget', '')
     * still count. Every minutes surface must share this definition.
     */
    public static function voice_minutes_where_sql() {
        return "(service_type NOT IN ('chat_widget', 'chat_button', 'form') OR service_type IS NULL)";
    }

    /**
     * Literal SQL leaving out forms sent from a page (#466). Every "conversations" count, chart
     * and AI pass adds it; lead lists, Waiting and the person timeline do not, because a form
     * submission is a lead but not a conversation.
     */
    public static function not_form_where_sql() {
        return "(service_type IS NULL OR service_type <> 'form')";
    }

    public static function is_form( $service_type ) {
        return self::FORM_SERVICE_TYPE === (string) $service_type;
    }

    /**
     * A stored recap ready to show. Chat recaps are stored slashed; a form's is stored as the
     * visitor typed it, so unslashing it would eat a real backslash ("C:\temp", plugin #734).
     */
    public static function unslash_recap( $text, $service_type = '' ) {
        return self::is_form( $service_type ) ? (string) $text : stripslashes( (string) $text );
    }

    /**
     * Literal SQL for conversations that can be followed up: a qualified lead, phone
     * or email was captured and the conversation was not refused for quota.
     *
     * Defines `has_contact` in get_calls()/get_calls_count() and the Waiting scope in
     * SiteStaffr_Admin_View_Query_Service::get_adjacent_call_id(). Handled, test and
     * trashed state are filtered separately. Onboarding rows are included on purpose,
     * matching the Dashboard's waiting query.
     */
    public static function waiting_contact_where_fragment() {
        return "(is_qualified_lead = 1 OR (lead_phone IS NOT NULL AND lead_phone <> '') OR (lead_email IS NOT NULL AND lead_email <> '')) AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)";
    }

    /**
     * PHP mirror of waiting_contact_where_fragment() for one row.
     */
    public static function row_has_contact( $row ) {
        $has_way = ! empty( $row->is_qualified_lead )
            || ( isset( $row->lead_phone ) && '' !== trim( (string) $row->lead_phone ) )
            || ( isset( $row->lead_email ) && '' !== trim( (string) $row->lead_email ) );
        return $has_way && empty( $row->minute_quota_exceeded );
    }

    /**
     * Literal SQL for a channel key (voice | text | widget | button).
     *
     * 'widget' includes legacy service_type values ('web', 'widget', '', NULL), matching
     * the Usage page's channel pills.
     */
    private static function channel_where_fragment( $channel ) {
        switch ( $channel ) {
            case 'voice':
                return "service_type IN ('webrtc', 'webrtc_widget', 'webrtc_button', 'phone')";
            case 'text':
                return "service_type IN ('chat_widget', 'chat_button')";
            case 'widget':
                return "(service_type IN ('webrtc', 'webrtc_widget', 'chat_widget', 'web', 'widget', '') OR service_type IS NULL)";
            case 'button':
                return "service_type IN ('webrtc_button', 'chat_button')";
        }
        return '';
    }

    public static function get_channel_label( $service_type ) {
        $labels = array(
            'webrtc'        => __( 'Voice · Widget', 'sitestaffr' ),
            'webrtc_widget' => __( 'Voice · Widget', 'sitestaffr' ),
            'webrtc_button' => __( 'Voice · Button', 'sitestaffr' ),
            'chat_widget'   => __( 'Text · Widget', 'sitestaffr' ),
            'chat_button'   => __( 'Text · Button', 'sitestaffr' ),
            'phone'         => __( 'Voice', 'sitestaffr' ),
            'form'          => __( 'Form', 'sitestaffr' ),
        );
        return isset( $labels[ $service_type ] ) ? $labels[ $service_type ] : '';
    }

    /**
     * The transcript's name for the AI (#631): the business name from Settings, else "Your agent".
     * The conversation page, Copy transcript and the shared transcript page all read it.
     */
    public static function agent_speaker_label() {
        $settings = get_option( 'sitestaffr_settings', array() );
        $name     = is_array( $settings ) && isset( $settings['business_name'] ) ? trim( stripslashes( (string) $settings['business_name'] ) ) : '';
        return '' !== $name ? $name : __( 'Your agent', 'sitestaffr' );
    }

    /**
     * The short name of the page a conversation started on (#634), for the page chip above the
     * transcript: "Home page" for the site's front page, else the page title with the site's name
     * taken off ("Brake Service – Kestrel Auto Works" reads "Brake Service"), else the last part
     * of the address. Empty when neither a title nor an address was saved.
     *
     * @param string   $url        The saved page address.
     * @param string   $title      The saved page title.
     * @param string[] $site_names Names to take off the title (the site title, the business name).
     * @param string   $home_url   The site's home address, for a site that lives in a folder.
     * @return string
     */
    public static function source_page_name( $url, $title, $site_names = array(), $home_url = '' ) {
        $url   = trim( (string) $url );
        $title = trim( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
        $path  = '' !== $url ? trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) : null;

        $home_path = trim( (string) wp_parse_url( (string) $home_url, PHP_URL_PATH ), '/' );
        if ( '' === $path || ( null !== $path && $home_path === $path ) ) {
            return __( 'Home page', 'sitestaffr' );
        }

        foreach ( $site_names as $site_name ) {
            $site_name = trim( html_entity_decode( (string) $site_name, ENT_QUOTES, 'UTF-8' ) );
            if ( '' === $site_name || '' === $title ) {
                continue;
            }
            if ( 0 === strcasecmp( $title, $site_name ) ) {
                $title = '';
                break;
            }
            $quoted = preg_quote( $site_name, '/' );
            $title  = trim( preg_replace( '/^' . $quoted . '\s*[-–—|·:•»]\s*|\s*[-–—|·:•»]\s*' . $quoted . '$/iu', '', $title ) );
        }
        if ( '' !== $title ) {
            return $title;
        }

        if ( null !== $path ) {
            $last = rawurldecode( (string) substr( strrchr( '/' . $path, '/' ), 1 ) );
            $last = trim( preg_replace( '/[-_]+/', ' ', preg_replace( '/\.[a-z0-9]+$/i', '', $last ) ) );
            return '' !== $last ? ucfirst( $last ) : $url;
        }
        return '';
    }

    /**
     * Who counts as the same person (#631): the same email, or the same last ten phone digits
     * (seven at least). The conversation page's "Their N other conversations" and the list's
     * person filter both use it, so the count and the list always agree.
     *
     * @param object $call A conversation row with lead_phone and lead_email.
     * @return array|null array( 'sql' => a WHERE fragment with placeholders, 'values' => its values ),
     *                    or null when the conversation has neither.
     */
    public static function person_match( $call ) {
        $digits = substr( preg_replace( '/\D+/', '', isset( $call->lead_phone ) ? (string) $call->lead_phone : '' ), -10 );
        $email  = strtolower( trim( isset( $call->lead_email ) ? (string) $call->lead_email : '' ) );

        $match  = array();
        $values = array();
        if ( strlen( $digits ) >= 7 ) {
            $match[]  = "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(lead_phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', ''), 10) = %s";
            $values[] = $digits;
        }
        if ( is_email( $email ) ) {
            $match[]  = 'LOWER(lead_email) = %s';
            $values[] = $email;
        }

        return empty( $match ) ? null : array(
            'sql'    => '(' . implode( ' OR ', $match ) . ')',
            'values' => $values,
        );
    }

    /**
     * Mark every unread (non-trashed) conversation as read; clears the menu badge in bulk.
     */
    public static function mark_all_read() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'phoneease_calls';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no caching layer for admin list state.
        $updated = $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET is_read = 1 WHERE (is_read = 0 OR is_read IS NULL) AND deleted_at IS NULL AND purged_at IS NULL',
                $table_name
            )
        );

        return (int) $updated;
    }

    /**
     * 'text', 'voice' or 'form' from the stored service_type; legacy rows were voice.
     */
    public static function get_channel_mode( $service_type ) {
        if ( self::is_form( $service_type ) ) {
            return 'form';
        }
        return in_array( $service_type, array( 'chat_widget', 'chat_button' ), true ) ? 'text' : 'voice';
    }

    /** "How they reached out", for the Conversations list, the detail page and the App (#466). */
    public static function how_label( $service_type ) {
        $labels = array(
            'form'  => __( 'Form', 'sitestaffr' ),
            'text'  => __( 'Text chat', 'sitestaffr' ),
            'voice' => __( 'Voice chat', 'sitestaffr' ),
        );
        return $labels[ self::get_channel_mode( (string) $service_type ) ];
    }

    public static function how_dashicon( $service_type ) {
        $icons = array(
            'form'  => 'dashicons-feedback',
            'text'  => 'dashicons-format-chat',
            'voice' => 'dashicons-microphone',
        );
        return $icons[ self::get_channel_mode( (string) $service_type ) ];
    }

    /** Sprite symbol id (`i-{id}`) on the App and the shared transcript page. */
    public static function how_icon( $service_type ) {
        $icons = array(
            'form'  => 'form',
            'text'  => 'chat',
            'voice' => 'mic',
        );
        return $icons[ self::get_channel_mode( (string) $service_type ) ];
    }

    /**
     * A moment in Eastern Time the way the conversation screens print it:
     * "Today 2:12 PM", "Yesterday 9:48 PM", "Wed 3:20 PM", then "Oct 3, 9:15 AM"
     * (with the year once it is not this year).
     *
     * @param int      $timestamp Unix timestamp.
     * @param bool     $lower     Lowercase "today"/"yesterday", for use inside a sentence.
     * @param bool     $with_time False prints only the day.
     * @param int|null $now       Unix timestamp to measure from; defaults to now.
     */
    public static function format_when_et( $timestamp, $lower = false, $with_time = true, $now = null ) {
        $tz      = new DateTimeZone( 'America/New_York' );
        $dt      = ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( $tz );
        $now_dt  = ( new DateTime( '@' . ( null === $now ? time() : (int) $now ) ) )->setTimezone( $tz );
        $days    = (int) ( clone $dt )->setTime( 0, 0 )->diff( ( clone $now_dt )->setTime( 0, 0 ) )->format( '%r%a' );
        $joiner  = ' ';

        if ( 0 === $days ) {
            $day = $lower ? __( 'today', 'sitestaffr' ) : __( 'Today', 'sitestaffr' );
        } elseif ( 1 === $days ) {
            $day = $lower ? __( 'yesterday', 'sitestaffr' ) : __( 'Yesterday', 'sitestaffr' );
        } elseif ( $days > 1 && $days < 7 ) {
            $day = $dt->format( 'D' );
        } else {
            $day    = $dt->format( $dt->format( 'Y' ) === $now_dt->format( 'Y' ) ? 'M j' : 'M j, Y' );
            $joiner = ', ';
        }

        return $with_time ? $day . $joiner . $dt->format( 'g:i A' ) : $day;
    }

    public static function get_calls_count( $args = array() ) {
        global $wpdb;

        $defaults = array(
            'status'          => '',
            'is_read'         => '',
            'handled'         => '',
            'is_test_call'    => '',
            'include_test'    => true,
            'search'          => '',
            'date_from'       => '',
            'date_to'         => '',
            'trash'           => false,
            'include_deleted' => false,
            'qualified_lead'  => false,
            'channel'         => '',
            'has_lead'        => false,
            'has_contact'     => false, // true = reachable and not quota-refused; see waiting_contact_where_fragment().
            'person'          => null,  // person_match() of one conversation: everyone with its email or phone.
        );

        $args = wp_parse_args( $args, $defaults );

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $where = array( '1=1' );
        $where_values = array();

        $channel_where = self::channel_where_fragment( $args['channel'] );
        if ( '' !== $channel_where ) {
            $where[] = $channel_where;
        }

        if ( ! empty( $args['has_lead'] ) ) {
            $where[] = "is_qualified_lead = 1";
        }

        if ( ! $args['include_deleted'] ) {
            if ( $args['trash'] ) {
                $where[] = 'deleted_at IS NOT NULL AND purged_at IS NULL';
            } else {
                $where[] = 'deleted_at IS NULL AND purged_at IS NULL';
            }
        }

        if ( ! empty( $args['status'] ) ) {
            $where[] = 'call_status = %s';
            $where_values[] = $args['status'];
        }

        // Filter by read/unread.
        // Treat NULL as unread for legacy rows created before strict defaults.
        if ( $args['is_read'] !== '' ) {
            $requested_read_state = (int) $args['is_read'];
            if ( 0 === $requested_read_state ) {
                $where[] = '(is_read = 0 OR is_read IS NULL)';
            } else {
                $where[] = 'is_read = %d';
                $where_values[] = $requested_read_state;
            }
        }

        if ( ! empty( $args['has_contact'] ) ) {
            $where[] = self::waiting_contact_where_fragment();
        }

        // Filter by handled/follow-up state (deliberate "followed up", distinct
        // from read/viewed). NULL handled_at = not yet handled.
        if ( $args['handled'] !== '' ) {
            $where[] = ( 0 === (int) $args['handled'] ) ? 'handled_at IS NULL' : 'handled_at IS NOT NULL';
        }

        if ( $args['is_test_call'] !== '' && 0 === (int) $args['is_test_call'] ) {
            // Regular only: a NULL flag is not a test (the Dashboard banner's rule).
            $where[] = '(is_test_call = 0 OR is_test_call IS NULL)';
        } elseif ( $args['is_test_call'] !== '' ) {
            $where[] = 'is_test_call = %d';
            $where_values[] = (int) $args['is_test_call'];
        }

        if ( ! empty( $args['qualified_lead'] ) ) {
            $where[] = "is_qualified_lead = 1";
        }

        // One person's conversations: a person_match() result.
        if ( ! empty( $args['person']['sql'] ) ) {
            $where[]      = $args['person']['sql'];
            $where_values = array_merge( $where_values, $args['person']['values'] );
        }

        // Search what was said (recap), who said it (name, phone, email, interest) and the session id.
        if ( ! empty( $args['search'] ) ) {
            $where[] = '(ai_summary LIKE %s OR session_id LIKE %s OR from_number LIKE %s OR lead_name LIKE %s OR lead_phone LIKE %s OR lead_email LIKE %s OR lead_interest LIKE %s)';
            $search_term = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            for ( $i = 0; $i < 7; $i++ ) {
                $where_values[] = $search_term;
            }
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where[] = 'created_at >= %s';
            $where_values[] = $args['date_from'];
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where[] = 'created_at <= %s';
            $where_values[] = $args['date_to'];
        }

        $where_sql = implode( ' AND ', $where );

        if ( ! empty( $where_values ) ) {
            $sql = $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $table_name . ' WHERE ' . $where_sql,
                ...$where_values
            );
        } else {
            $sql = 'SELECT COUNT(*) FROM ' . $table_name . ' WHERE ' . $where_sql;
        }

        return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query has no untrusted input when unprepared branch is used.
    }

    public static function get_call_by_id( $call_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . $table_name . ' WHERE id = %d',
                $call_id
            )
        );
    }

    public static function mark_as_read( $call_ids ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $call_ids = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        $sql = $wpdb->prepare(
            'UPDATE ' . $table_name . ' SET is_read = 1 WHERE id IN (' . $in_clause . ')',
            ...$call_ids
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.

        if ( $result === false ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: Database error: ' . $wpdb->last_error );
            return false;
        }

        // reviewed_at is best-effort metadata; skip when legacy schema lacks the column.
        if ( self::calls_table_has_reviewed_at_column() ) {
            $reviewed_values = array_merge( array( current_time( 'mysql' ) ), $call_ids );
            $reviewed_sql = $wpdb->prepare(
                'UPDATE ' . $table_name . ' SET reviewed_at = %s WHERE id IN (' . $in_clause . ')',
                ...$reviewed_values
            );
            $reviewed_result = $wpdb->query( $reviewed_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $reviewed_sql is prepared above.
            if ( false === $reviewed_result ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: Failed to update reviewed_at: ' . $wpdb->last_error );
            }
        }

        return $result;
    }

    public static function mark_as_unread( $call_ids ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $call_ids = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        $sql = $wpdb->prepare(
            'UPDATE ' . $table_name . ' SET is_read = 0 WHERE id IN (' . $in_clause . ')',
            ...$call_ids
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.
        if ( false === $result ) {
            return false;
        }

        // Keep reviewed_at in sync when column exists.
        if ( self::calls_table_has_reviewed_at_column() ) {
            $reviewed_sql = $wpdb->prepare(
                'UPDATE ' . $table_name . ' SET reviewed_at = NULL WHERE id IN (' . $in_clause . ')',
                ...$call_ids
            );
            $reviewed_result = $wpdb->query( $reviewed_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $reviewed_sql is prepared above.
            if ( false === $reviewed_result ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: Failed to clear reviewed_at: ' . $wpdb->last_error );
            }
        }

        return $result;
    }

    /**
     * Set or clear `handled_at` (the wp-admin "Followed up" control), mirroring
     * SiteStaffr_Leads::set_handled. Distinct from read: viewing never marks handled.
     *
     * @return int|false Rows updated, or false on error / bad input.
     */
    public static function set_handled( $call_ids, $handled ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $call_ids = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        if ( $handled ) {
            $sql = $wpdb->prepare(
                'UPDATE ' . $table_name . ' SET handled_at = %s WHERE id IN (' . $in_clause . ')',
                ...array_merge( array( gmdate( 'Y-m-d H:i:s' ) ), $call_ids )
            );
        } else {
            $sql = $wpdb->prepare(
                'UPDATE ' . $table_name . ' SET handled_at = NULL WHERE id IN (' . $in_clause . ')',
                ...$call_ids
            );
        }

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.
        if ( false === $result ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: Failed to set handled_at: ' . $wpdb->last_error );
            return false;
        }

        // Marking handled also marks read; undo does not un-read.
        if ( $handled ) {
            self::mark_as_read( $call_ids );
        }

        if ( class_exists( 'SiteStaffr_Leads' ) ) {
            SiteStaffr_Leads::bump_cache_generation();
        }

        return $result;
    }

    /**
     * Permanently delete calls by anonymizing PII, not deleting rows, so usage/billing
     * aggregates stay accurate. Nulls PII columns, sets purged_at, and deletes related
     * transcripts and AI metadata; billing columns are preserved.
     *
     * @return int|false Rows anonymized or false on failure.
     */
    public static function delete_calls( $call_ids ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $calls_table       = $wpdb->prefix . 'phoneease_calls';
        $transcripts_table = $wpdb->prefix . 'phoneease_transcripts';
        $ai_metadata_table = $wpdb->prefix . 'phoneease_ai_metadata';

        $call_ids     = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        // Transcripts and AI metadata are no longer cascaded: the parent row is kept.
        $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . $transcripts_table . ' WHERE call_id IN (' . $in_clause . ')',
                ...$call_ids
            )
        );

        $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . $ai_metadata_table . ' WHERE call_id IN (' . $in_clause . ')',
                ...$call_ids
            )
        );

        // Anonymize PII columns and mark as purged.
        $purge_values = array_merge( array( current_time( 'mysql' ) ), $call_ids );
        $sql = $wpdb->prepare(
            'UPDATE ' . $calls_table . "
             SET session_id = NULL,
                 from_number = NULL,
                 to_number = NULL,
                 visitor_ip = NULL,
                 recording_url = NULL,
                 ai_summary = NULL,
                 ai_followup = NULL,
                 is_qualified_lead = 0,
                 lead_name = NULL,
                 lead_phone = NULL,
                 lead_email = NULL,
                 lead_interest = NULL,
                 visitor_id = NULL,
                 source_page_url = NULL,
                 source_page_title = NULL,
                 purged_at = %s
             WHERE id IN (" . $in_clause . ')',
            ...$purge_values
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.

        // The form columns arrived in 1.72.0. They are cleared by their own UPDATE, and only for the
        // columns that exist, so a site where adding them failed still purges every lead (chat too).
        $form_sets = array();
        foreach ( array( 'form_submission', 'source_form' ) as $form_column ) {
            $has_column = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW COLUMNS FROM %i LIKE %s',
                    $calls_table,
                    $form_column
                )
            );
            if ( ! empty( $has_column ) ) {
                $form_sets[] = $form_column . ' = NULL';
            }
        }
        if ( ! empty( $form_sets ) ) {
            $wpdb->query( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- column names are the two literals above; ids are prepared.
                $wpdb->prepare(
                    'UPDATE ' . $calls_table . ' SET ' . implode( ', ', $form_sets ) . ' WHERE id IN (' . $in_clause . ')',
                    ...$call_ids
                )
            );
        }

        // Purging clears lead PII — invalidate cached completed-cycle results.
        if ( class_exists( 'SiteStaffr_Leads' ) ) {
            SiteStaffr_Leads::bump_cache_generation();
        }

        return $result;
    }

    public static function trash_calls( $call_ids ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $call_ids    = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause   = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        $trash_values = array_merge( array( current_time( 'mysql' ) ), $call_ids );
        $sql = $wpdb->prepare(
            'UPDATE ' . $table_name . ' SET deleted_at = %s WHERE id IN (' . $in_clause . ') AND deleted_at IS NULL',
            ...$trash_values
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.

        // Trashing can remove a lead from a past (cached) cycle — invalidate.
        if ( class_exists( 'SiteStaffr_Leads' ) ) {
            SiteStaffr_Leads::bump_cache_generation();
        }

        return $result;
    }

    public static function restore_calls( $call_ids ) {
        global $wpdb;

        if ( empty( $call_ids ) || ! is_array( $call_ids ) ) {
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $call_ids    = array_values( array_filter( array_map( 'intval', $call_ids ) ) );
        if ( empty( $call_ids ) ) {
            return false;
        }
        $in_clause   = implode( ',', array_fill( 0, count( $call_ids ), '%d' ) );

        $sql = $wpdb->prepare(
            'UPDATE ' . $table_name . ' SET deleted_at = NULL WHERE id IN (' . $in_clause . ')',
            ...$call_ids
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared above with placeholder expansion.

        // Restoring can re-add a lead to a past (cached) cycle — invalidate.
        if ( class_exists( 'SiteStaffr_Leads' ) ) {
            SiteStaffr_Leads::bump_cache_generation();
        }

        return $result;
    }

    public static function get_trash_count() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE deleted_at IS NOT NULL AND purged_at IS NULL', $table_name ) );
    }

    public static function get_new_calls_count() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE (is_read = 0 OR is_read IS NULL) AND deleted_at IS NULL AND purged_at IS NULL', $table_name ) );
    }

    public static function get_call_by_session_id( $session_id ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . $table_name . ' WHERE session_id = %s',
                $session_id
            )
        );
    }

    /**
     * Update call status and related fields (used by the status webhook).
     *
     * @return int|false Call ID on success, false on failure.
     */
    public static function update_call_status( $session_id, $call_status, $call_duration = 0, $recording_url = '', $ai_model = '' ) {
        global $wpdb;

        if ( empty( $session_id ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: update_call_status() - Missing session_id' );
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';

        $update_data = array(
            'call_status'   => sanitize_text_field( $call_status ),
            'call_duration' => intval( $call_duration ),
        );
        $update_format = array( '%s', '%d' );

        if ( ! empty( $recording_url ) ) {
            $update_data['recording_url'] = sanitize_text_field( $recording_url );
            $update_format[] = '%s';
        }

        if ( ! empty( $ai_model ) ) {
            $update_data['ai_model'] = sanitize_text_field( $ai_model );
            $update_format[] = '%s';
        }

        // Terminal statuses set ended_at.
        $terminal_statuses = array( 'completed', 'no-answer', 'failed', 'busy', 'canceled' );
        if ( in_array( $call_status, $terminal_statuses, true ) ) {
            $update_data['ended_at'] = current_time( 'mysql' );
            $update_format[] = '%s';

            // Persist billable classification at write time; do not infer at read time.
            $is_billable = ( 'completed' === $call_status && intval( $call_duration ) >= 30 ) ? 1 : 0;
            $billable_minutes = ( 1 === $is_billable ) ? max( 1, (int) round( intval( $call_duration ) / 60 ) ) : 0;
            $update_data['is_billable'] = $is_billable;
            $update_data['billable_minutes'] = $billable_minutes;
            $update_format[] = '%d';
            $update_format[] = '%d';
        }

        $updated = $wpdb->update(
            $table_name,
            $update_data,
            array( 'session_id' => $session_id ),
            $update_format,
            array( '%s' )
        );

        if ( $updated !== false ) {
            $call_id = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . $table_name . ' WHERE session_id = %s',
                    $session_id
                )
            );

            return $call_id;
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: Database update FAILED for session ' . $session_id . ' - Error: ' . $wpdb->last_error );
            return false;
        }
    }

    public static function format_phone_number( $number ) {
        $clean = preg_replace( '/[^0-9]/', '', $number );

        if ( strlen( $clean ) === 11 && substr( $clean, 0, 1 ) === '1' ) {
            $area_code = substr( $clean, 1, 3 );
            $prefix = substr( $clean, 4, 3 );
            $line = substr( $clean, 7, 4 );
            return "($area_code) $prefix-$line";
        }

        if ( strlen( $clean ) === 10 ) {
            $area_code = substr( $clean, 0, 3 );
            $prefix = substr( $clean, 3, 3 );
            $line = substr( $clean, 6, 4 );
            return "($area_code) $prefix-$line";
        }

        return $number;
    }

    public static function update_call_model( $call_id, $ai_model ) {
        global $wpdb;

        if ( empty( $call_id ) || ! is_numeric( $call_id ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: update_call_model() - Invalid call_id' );
            return false;
        }

        if ( empty( $ai_model ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr Call_Manager: update_call_model() - Empty ai_model' );
            return false;
        }

        $table_name = $wpdb->prefix . 'phoneease_calls';

        $updated = $wpdb->update(
            $table_name,
            array( 'ai_model' => sanitize_text_field( $ai_model ) ),
            array( 'id' => intval( $call_id ) ),
            array( '%s' ),
            array( '%d' )
        );

        if ( $updated !== false ) {
            return $updated;
        } else {
            SiteStaffr_Logger::legacy( "SiteStaffr Call_Manager: Failed to update AI model for call_id $call_id - Error: " . $wpdb->last_error );
            return false;
        }
    }

    /**
     * Whether a conversation counts toward the plan minute limit. Non-billable:
     * under 30 seconds, no visitor speech, or fewer than 3 transcript entries.
     */
    public static function is_call_billable( $call_id ) {
        global $wpdb;

        $calls_table = $wpdb->prefix . 'phoneease_calls';
        $transcripts_table = $wpdb->prefix . 'phoneease_transcripts';

        $call = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT call_duration, call_status FROM ' . $calls_table . ' WHERE id = %d',
                $call_id
            )
        );

        if ( ! $call ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Billing Filter: Call {$call_id} not found in database" );
            return false;
        }

        // Rule 1: under 30 seconds is non-billable.
        if ( $call->call_duration > 0 && $call->call_duration < 30 ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Billing Filter: Call {$call_id} filtered - duration under 30s ({$call->call_duration}s)" );
            return false;
        }

        // Rule 2: no visitor speech.
        $caller_messages = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $transcripts_table . " WHERE call_id = %d AND speaker = 'caller'",
                $call_id
            )
        );

        if ( $caller_messages === null || $caller_messages === 0 || $caller_messages === '0' ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Billing Filter: Call {$call_id} filtered - no visitor speech detected" );
            return false;
        }

        // Rule 3: fewer than 3 entries means the visitor closed during the AI greeting.
        $total_messages = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $transcripts_table . ' WHERE call_id = %d',
                $call_id
            )
        );

        if ( $total_messages === null || $total_messages < 3 ) {
            SiteStaffr_Logger::legacy( "SiteStaffr Billing Filter: Call {$call_id} filtered - insufficient engagement ({$total_messages} messages)" );
            return false;
        }

        SiteStaffr_Logger::legacy( "SiteStaffr Billing Filter: Call {$call_id} marked as billable - passed all filters (duration: {$call->call_duration}s, visitor_messages: {$caller_messages}, total: {$total_messages})" );
        return true;
    }

    public static function count_calls_this_month( $args = array() ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';

        $where_values = array();
        $where        = "WHERE DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')";

        if ( isset( $args['is_billable'] ) ) {
            $where          .= ' AND is_billable = %d';
            $where_values[] = intval( $args['is_billable'] );
        }

        if ( ! empty( $where_values ) ) {
            $sql = $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . $table_name . ' ' . $where,
                ...$where_values
            );
        } else {
            $sql = 'SELECT COUNT(*) FROM ' . $table_name . ' ' . $where;
        }

        $count = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is prepared when optional filters are applied.
        return intval( $count );
    }

    public static function is_within_business_hours( $timestamp, $business_hours ) {
        $normalized_hours = self::normalize_business_hours_value( $business_hours );

        if ( '24-7' === $normalized_hours ) {
            return true;
        }

        $dt = new DateTime( $timestamp, wp_timezone() );
        $day_of_week = strtolower( $dt->format( 'l' ) );
        $time_of_day = $dt->format( 'H:i' );

        if ( 'mon-fri-9-5' === $normalized_hours ) {
            $weekdays = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' );
            if ( ! in_array( $day_of_week, $weekdays, true ) ) {
                return false;
            }

            if ( $time_of_day < '09:00' || $time_of_day >= '17:00' ) {
                return false;
            }

            return true;
        }

        // JSON schedule.
        if ( strpos( trim( (string) $business_hours ), '{' ) === 0 ) {
            $schedule = json_decode( $business_hours, true );
            if ( ! is_array( $schedule ) ) {
                // Invalid JSON: treat as within hours to avoid false positives.
                return true;
            }

            if ( ! isset( $schedule[ $day_of_week ] ) || ! isset( $schedule[ $day_of_week ]['open'] ) ) {
                return false;
            }

            if ( ! $schedule[ $day_of_week ]['open'] ) {
                return false;
            }

            $start = isset( $schedule[ $day_of_week ]['start'] ) ? $schedule[ $day_of_week ]['start'] : '00:00';
            $end = isset( $schedule[ $day_of_week ]['end'] ) ? $schedule[ $day_of_week ]['end'] : '23:59';

            if ( $time_of_day < $start || $time_of_day >= $end ) {
                return false;
            }

            return true;
        }

        $named_schedule_result = self::evaluate_named_day_schedule( $business_hours, $day_of_week, $time_of_day );
        if ( null !== $named_schedule_result ) {
            return (bool) $named_schedule_result;
        }

        // Unknown format: default to within hours.
        return true;
    }

    public static function count_after_hours_calls_this_month() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'phoneease_calls';
        $business_hours = get_option( 'sitestaffr_business_hours', 'mon-fri-9-5' );

        if ( self::is_24_7_schedule( $business_hours ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $calls = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, created_at FROM %i WHERE DATE_FORMAT(created_at, '%%Y-%%m') = DATE_FORMAT(NOW(), '%%Y-%%m')",
                $table_name
            )
        );

        if ( empty( $calls ) ) {
            return 0;
        }

        $after_hours_count = 0;
        foreach ( $calls as $call ) {
            if ( ! self::is_within_business_hours( $call->created_at, $business_hours ) ) {
                $after_hours_count++;
            }
        }

        return $after_hours_count;
    }

    public static function get_answer_rate_this_month() {
        $total_calls = self::count_calls_this_month();

        if ( $total_calls === 0 ) {
            return 100; // No calls counts as 100%.
        }

        $billable_calls = self::count_calls_this_month( array( 'is_billable' => 1 ) );

        $answer_rate = ( $billable_calls / $total_calls ) * 100;

        return round( $answer_rate, 1 );
    }
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
