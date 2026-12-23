<?php
/**
 * Calls list table.
 */

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Conversations as a history: when, who, what about, how, follow-up status. Trash keeps its checkboxes and bulk actions.
 */
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- Reads query-string state only; mutating actions are nonce-protected by WP list-table forms/actions.
class SiteStaffr_Calls_List_Table extends WP_List_Table {

    private $is_trash = false;

    /** Qualified leads only (old ?view=leads links). */
    private $is_leads = false;

    /** Waiting for a follow up: a way to reach the visitor was captured and none is marked followed up. */
    private $is_waiting = false;

    /** Followed up: the Waiting rule with handled = 1. */
    private $is_followed = false;

    /** One person's conversations (#631): person_match() of the conversation they came from, or null. */
    private $person_match = null;

    /**
     * @param array $args Optional flags: 'trash', 'leads', 'waiting', 'followed', and 'person' (a
     *                    conversation row: show everyone with its email or phone).
     */
    public function __construct( $args = array() ) {
        $this->is_trash    = ! empty( $args['trash'] );
        $this->is_leads    = ! empty( $args['leads'] );
        $this->is_waiting  = ! empty( $args['waiting'] );
        $this->is_followed = ! empty( $args['followed'] );
        if ( ! empty( $args['person'] ) ) {
            $this->person_match = SiteStaffr_Call_Manager::person_match( $args['person'] );
        }

        parent::__construct( array(
            'singular' => 'call',
            'plural'   => 'calls',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        $columns = array(
            'when'  => __( 'When (ET)', 'sitestaffr' ),
            'who'   => __( 'Who', 'sitestaffr' ),
            'about' => __( 'About', 'sitestaffr' ),
            'how'   => __( 'How', 'sitestaffr' ),
        );

        // Trash keeps its checkboxes for the bulk actions; the other views are read and click.
        if ( $this->is_trash ) {
            return array( 'cb' => '<input type="checkbox" />' ) + $columns;
        }

        $columns['status'] = __( 'Status', 'sitestaffr' );
        return $columns;
    }

    /** The history is always newest first. */
    protected function get_sortable_columns() {
        return array();
    }

    /** Primary column, for the Trash row actions. */
    protected function get_default_primary_column_name() {
        return 'about';
    }

    /** Only Trash has bulk actions. */
    protected function get_bulk_actions() {
        if ( $this->is_trash ) {
            return array(
                'restore'          => __( 'Restore', 'sitestaffr' ),
                'permanent_delete' => __( 'Delete Permanently', 'sitestaffr' ),
            );
        }

        return array();
    }

    public function prepare_items() {
        $this->_column_headers = array( $this->get_columns(), array(), array() );

        $current_page = $this->get_pagenum();
        $per_page     = 20;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- read-only search and date filter for a display-only list on a capability-gated admin page.
        $search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $filter_date = isset( $_GET['filter_date'] ) ? sanitize_key( wp_unslash( $_GET['filter_date'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing

        // Waiting and Followed up are the same rule, one with handled = 0 and one with handled = 1.
        $needs_contact = $this->is_waiting || $this->is_followed;
        $args          = array(
            'per_page'       => $per_page,
            'page'           => $current_page,
            'search'         => $search,
            'trash'          => $this->is_trash,
            'qualified_lead' => $this->is_leads,
            'handled'        => $this->is_waiting ? 0 : ( $this->is_followed ? 1 : '' ),
            'has_contact'    => $needs_contact,
            'is_test_call'   => $needs_contact ? 0 : '',
        );

        // The same rule and the same test-chat exclusion as "Their N other conversations".
        if ( $this->person_match ) {
            $args['person']       = $this->person_match;
            $args['is_test_call'] = 0;
        }

        $current_dt = current_datetime();
        if ( '7days' === $filter_date ) {
            $args['date_from'] = $current_dt->modify( '-7 days' )->format( 'Y-m-d H:i:s' );
        } elseif ( '30days' === $filter_date ) {
            $args['date_from'] = $current_dt->modify( '-30 days' )->format( 'Y-m-d H:i:s' );
        }

        $this->items = SiteStaffr_Call_Manager::get_calls( $args );
        $total_items = SiteStaffr_Call_Manager::get_calls_count( $args );

        $this->set_pagination_args( array(
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil( $total_items / $per_page ),
        ) );
    }

    /** The history table owns its look instead of the WordPress striped one. */
    protected function get_table_classes() {
        return array( 'widefat', 'sitestaffr-htable' );
    }

    /** A row in the history is a link to the conversation. */
    public function single_row( $item ) {
        $row_classes = array();

        // Quiet rows (abandoned, no recap) recede so real conversations scan instantly.
        if ( '' === $this->recap_text( $item ) && (int) $item->call_duration < 30 ) {
            $row_classes[] = 'sitestaffr-row-muted';
        }

        $attrs = ! empty( $row_classes ) ? ' class="' . esc_attr( implode( ' ', $row_classes ) ) . '"' : '';
        if ( ! $this->is_trash ) {
            // The whole row is clickable (sitestaffr-calls-list-controls.js); the About title is the real link.
            $attrs .= ' data-href="' . esc_url( $this->view_url( $item ) ) . '"';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is built from esc_attr() and esc_url() above
        echo '<tr' . $attrs . '>';
        $this->single_row_columns( $item );
        echo '</tr>';
    }

    /** No "show details" toggle: rows are cards on a phone. */
    protected function handle_row_actions( $item, $column_name, $primary ) {
        return '';
    }

    protected function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="call_ids[]" value="%d" />',
            $item->id
        );
    }

    /** Recap as plain text without key-detail lines ("Phone: ...") and "Suggested follow-up:"; '' when none. */
    private function recap_text( $item ) {
        // A form has no recap prose (#466): its line is the visitor's own longest answer.
        if ( isset( $item->service_type ) && SiteStaffr_Call_Manager::is_form( $item->service_type ) ) {
            return SiteStaffr_Form_Submissions::preview_line( $item );
        }

        $raw = isset( $item->ai_summary ) ? trim( stripslashes( (string) $item->ai_summary ) ) : '';
        if ( '' === $raw ) {
            return '';
        }

        // Onboarding recaps are tables: a clean "Name · Business" snippet instead.
        if ( false !== stripos( $raw, '<table' ) ) {
            $snippet_parts = array();
            if ( preg_match_all( '/<td[^>]*style="padding:6px 0;"[^>]*>(.*?)<\/td>/si', $raw, $td_matches ) ) {
                foreach ( $td_matches[1] as $td_val ) {
                    $clean = trim( wp_strip_all_tags( $td_val ) );
                    if ( '' !== $clean ) {
                        $snippet_parts[] = $clean;
                    }
                }
            }
            return implode( ' · ', $snippet_parts );
        }

        $raw   = preg_replace( '/<\s*br\s*\/?>|<\s*\/(?:p|li)\s*>/i', "\n", $raw );
        $lines = array();
        foreach ( preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( $raw ) ) as $line ) {
            $line = trim( $line );
            if ( '' === $line || 0 === stripos( $line, 'Suggested follow-up:' ) || preg_match( '/^[A-Za-z][A-Za-z\s\/-]{1,40}:\s+.+$/', $line ) ) {
                continue;
            }
            $lines[] = $line;
        }
        return trim( preg_replace( '/\s+/', ' ', implode( ' ', $lines ) ) );
    }

    /** The grey line when there is no recap: a form was still sent, so it says so (#466). */
    private function empty_line( $item ) {
        return isset( $item->service_type ) && SiteStaffr_Call_Manager::is_form( $item->service_type )
            ? __( 'Sent a form.', 'sitestaffr' )
            : __( 'No message left.', 'sitestaffr' );
    }

    /**
     * The quiet chips after a row's status: "Not verified" when the extra spam check could not
     * run for this form lead (#466), "Not in Salesforce" when Salesforce refused the lead (#617).
     */
    private function status_chips( $item ) {
        return SiteStaffr_Form_Submissions::unverified_chip( $item ) . SiteStaffr_Salesforce::refused_chip( $item );
    }

    /**
     * The topic line and the quieter line under it: [ topic, more ]. A form with no answer text
     * is named after its form, never "Brief chat" (#466).
     */
    private function topic_parts( $item, $interest, $recap ) {
        if ( '' !== $interest ) {
            return array( $interest, $recap );
        }
        if ( '' !== $recap ) {
            if ( preg_match( '/^(.+?[.!?])(?:\s+(.*))?$/su', $recap, $parts ) ) {
                return array( $parts[1], isset( $parts[2] ) ? $parts[2] : '' );
            }
            return array( $recap, '' );
        }
        if ( isset( $item->service_type ) && SiteStaffr_Call_Manager::is_form( $item->service_type ) ) {
            return array( SiteStaffr_Form_Submissions::form_name( $item ), '' );
        }
        return array( __( 'Brief chat', 'sitestaffr' ), '' );
    }

    private function shorten( $text, $length ) {
        if ( mb_strlen( $text ) <= $length ) {
            return $text;
        }
        return rtrim( mb_substr( $text, 0, $length ) ) . '…';
    }

    /** Detail-page URL, keeping prev/next inside this view. */
    private function view_url( $item ) {
        $ctx = 'all';
        if ( $this->is_leads ) {
            $ctx = 'leads';
        } elseif ( $this->is_waiting ) {
            $ctx = 'waiting';
        } elseif ( $this->is_followed ) {
            $ctx = 'followed';
        }

        return wp_nonce_url( add_query_arg( array(
            'page'    => 'sitestaffr',
            'action'  => 'view',
            'call_id' => $item->id,
            'ctx'     => $ctx,
        ), admin_url( 'admin.php' ) ), 'sitestaffr_view_call' );
    }

    protected function column_when( $item ) {
        $timestamp = ( new DateTime( $item->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
        $dot       = ( isset( $item->is_read ) && 0 === (int) $item->is_read )
            ? '<span class="sitestaffr-unread-dot" role="img" aria-label="' . esc_attr__( 'Unread', 'sitestaffr' ) . '"></span>'
            : '';

        return $dot . esc_html( SiteStaffr_Call_Manager::format_when_et( $timestamp ) );
    }

    protected function column_who( $item ) {
        $name = isset( $item->lead_name ) ? trim( (string) $item->lead_name ) : '';

        $html = '' !== $name
            ? '<strong class="sitestaffr-who-name">' . esc_html( $name ) . '</strong>'
            : '<span class="sitestaffr-who-visitor">' . esc_html__( 'Visitor', 'sitestaffr' ) . '</span>';

        if ( isset( $item->salesforce_sync ) && 'synced' === $item->salesforce_sync ) {
            $html .= sprintf(
                '<span class="sitestaffr-sf-pill"><img src="%s" alt="" width="16" height="11" />%s</span>',
                esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/salesforce-logo.svg?v=' . SITESTAFFR_VERSION ),
                esc_html__( 'In Salesforce', 'sitestaffr' )
            );
        }
        return $html;
    }

    /** Topic (interest, else first recap sentence) and a quiet recap line; Trash adds Restore and Delete. */
    protected function column_about( $item ) {
        $interest = isset( $item->lead_interest ) ? trim( (string) $item->lead_interest ) : '';
        $recap    = $this->recap_text( $item );

        list( $topic, $more ) = $this->topic_parts( $item, $interest, $recap );

        $topic_html = esc_html( $this->shorten( $topic, 60 ) );
        if ( ! $this->is_trash ) {
            $topic_html = '<a class="sitestaffr-about-link" href="' . esc_url( $this->view_url( $item ) ) . '">' . $topic_html . '</a>';
        }
        $html = '<strong class="sitestaffr-about-topic">' . $topic_html . '</strong>';

        if ( '' === $recap ) {
            $html .= '<span class="sitestaffr-about-line">' . esc_html( $this->empty_line( $item ) ) . '</span>';
        } elseif ( '' !== $more ) {
            $html .= '<span class="sitestaffr-about-line">' . esc_html( $this->shorten( $more, 90 ) ) . '</span>';
        }

        if ( $this->is_trash ) {
            $html .= $this->row_actions( $this->trash_actions( $item ) );
        }
        return $html;
    }

    private function trash_actions( $item ) {
        $restore_url = wp_nonce_url(
            add_query_arg( array(
                'action'  => 'restore_single',
                'call_id' => $item->id,
                'view'    => 'trash',
            ) ),
            'sitestaffr_restore_' . $item->id
        );
        $permanent_delete_url = wp_nonce_url(
            add_query_arg( array(
                'action'  => 'permanent_delete_single',
                'call_id' => $item->id,
                'view'    => 'trash',
            ) ),
            'sitestaffr_permanent_delete_' . $item->id
        );

        return array(
            'restore'          => sprintf(
                '<a href="%s">%s</a>',
                esc_url( $restore_url ),
                esc_html__( 'Restore', 'sitestaffr' )
            ),
            'permanent_delete' => sprintf(
                '<a href="%s" data-sitestaffr-confirm="%s" data-sitestaffr-confirm-danger class="submitdelete">%s</a>',
                esc_url( $permanent_delete_url ),
                esc_attr( __( 'Are you sure you want to permanently delete this conversation? This cannot be undone.', 'sitestaffr' ) ),
                esc_html__( 'Delete Permanently', 'sitestaffr' )
            ),
        );
    }

    protected function column_how( $item ) {
        $service_type = isset( $item->service_type ) ? (string) $item->service_type : '';
        return sprintf(
            '<span class="sitestaffr-how"><span class="dashicons %s" aria-hidden="true"></span>%s</span>',
            esc_attr( SiteStaffr_Call_Manager::how_dashicon( $service_type ) ),
            esc_html( SiteStaffr_Call_Manager::how_label( $service_type ) )
        );
    }

    /** Waiting: contact left, nobody followed up; Followed up once handled; blank when no one to follow up. */
    protected function column_status( $item ) {
        if ( ! SiteStaffr_Call_Manager::row_has_contact( $item ) || ! empty( $item->is_test_call ) ) {
            return $this->status_chips( $item );
        }
        if ( SiteStaffr_Leads::is_handled( $item ) ) {
            return '<span class="sitestaffr-followed"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'Followed up', 'sitestaffr' ) . '</span>' . $this->status_chips( $item );
        }
        return '<span class="sitestaffr-chip is-warn">' . esc_html__( 'Waiting', 'sitestaffr' ) . '</span>' . $this->status_chips( $item );
    }

    protected function column_default( $item, $column_name ) {
        return isset( $item->$column_name ) ? esc_html( $item->$column_name ) : '&#8212;';
    }

    /** Today, Yesterday, the weekday for the past week, else the date. */
    private function day_label( $timestamp ) {
        $tz     = new DateTimeZone( 'America/New_York' );
        $dt     = ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( $tz );
        $now_dt = ( new DateTime( '@' . time() ) )->setTimezone( $tz );
        $days   = (int) ( clone $dt )->setTime( 0, 0 )->diff( ( clone $now_dt )->setTime( 0, 0 ) )->format( '%r%a' );

        if ( 0 === $days ) {
            return __( 'Today', 'sitestaffr' );
        }
        if ( 1 === $days ) {
            return __( 'Yesterday', 'sitestaffr' );
        }
        if ( $days > 1 && $days < 7 ) {
            return $dt->format( 'l' );
        }
        return $dt->format( $dt->format( 'Y' ) === $now_dt->format( 'Y' ) ? 'F j' : 'F j, Y' );
    }

    /** Inbox rows under day headings; Trash keeps the table. */
    public function display_inbox() {
        if ( empty( $this->items ) ) {
            echo '<p class="sitestaffr-ib-empty">';
            $this->no_items();
            echo '</p>';
            return;
        }

        $last_day = '';
        echo '<div class="sitestaffr-ib">';
        foreach ( $this->items as $item ) {
            $timestamp = ( new DateTime( $item->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
            $day       = $this->day_label( $timestamp );
            if ( $day !== $last_day ) {
                echo '<p class="sitestaffr-ib-day">' . esc_html( $day ) . '</p>';
                $last_day = $day;
            }
            $this->inbox_row( $item, $timestamp );
        }
        echo '</div>';
    }

    private function inbox_row( $item, $timestamp ) {
        $name     = isset( $item->lead_name ) ? trim( (string) $item->lead_name ) : '';
        $interest = isset( $item->lead_interest ) ? trim( (string) $item->lead_interest ) : '';
        $recap    = $this->recap_text( $item );

        list( $topic, $more ) = $this->topic_parts( $item, $interest, $recap );
        $line = '' === $recap ? $this->empty_line( $item ) : $this->shorten( $more, 110 );

        $classes = array( 'sitestaffr-ib-row' );
        if ( isset( $item->is_read ) && 0 === (int) $item->is_read ) {
            $classes[] = 'is-unread';
        }
        if ( '' === $name ) {
            $classes[] = 'is-anon';
        }
        if ( '' === $recap && (int) $item->call_duration < 30 && ! SiteStaffr_Call_Manager::is_form( isset( $item->service_type ) ? (string) $item->service_type : '' ) ) {
            $classes[] = 'is-muted';
        }
        // A lead (a phone or email to reach them) is a teal card; the same rule as Waiting and Followed up.
        if ( SiteStaffr_Call_Manager::row_has_contact( $item ) && empty( $item->is_test_call ) ) {
            $classes[] = 'is-lead';
        }

        $service_type = isset( $item->service_type ) ? (string) $item->service_type : '';
        $how          = SiteStaffr_Call_Manager::how_label( $service_type );

        $who = '' !== $name ? esc_html( $name ) : esc_html__( 'Visitor', 'sitestaffr' );
        if ( isset( $item->salesforce_sync ) && 'synced' === $item->salesforce_sync ) {
            $who .= sprintf(
                '<img class="sitestaffr-ib-sf" src="%s" alt="%s" title="%s" width="16" height="11" />',
                esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/salesforce-logo.svg?v=' . SITESTAFFR_VERSION ),
                esc_attr__( 'In Salesforce', 'sitestaffr' ),
                esc_attr__( 'In Salesforce', 'sitestaffr' )
            );
        }

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $who and $status are built from escaped parts above and below.
        printf(
            '<a class="%1$s" href="%2$s"><span class="sitestaffr-ib-main"><span class="sitestaffr-ib-head"><span class="nm">%3$s</span><span class="sep">·</span><span class="tp">%4$s</span></span><span class="sitestaffr-ib-line">%5$s</span></span><span class="sitestaffr-ib-st">%6$s</span><span class="sitestaffr-ib-time" title="%7$s"><span class="dashicons %8$s" aria-hidden="true"></span><span class="screen-reader-text">%7$s </span>%9$s</span></a>',
            esc_attr( implode( ' ', $classes ) ),
            esc_url( $this->view_url( $item ) ),
            $who,
            esc_html( $this->shorten( $topic, 60 ) ),
            esc_html( $line ),
            $this->inbox_status( $item ),
            esc_attr( $how ),
            esc_attr( SiteStaffr_Call_Manager::how_dashicon( $service_type ) ),
            esc_html( ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'g:i A' ) )
        );
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    private function inbox_status( $item ) {
        if ( ! SiteStaffr_Call_Manager::row_has_contact( $item ) || ! empty( $item->is_test_call ) ) {
            return $this->status_chips( $item );
        }
        if ( SiteStaffr_Leads::is_handled( $item ) ) {
            return '<span class="sitestaffr-st-done"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'Followed up', 'sitestaffr' ) . '</span>' . $this->status_chips( $item );
        }
        return '<span class="sitestaffr-st-wait">' . esc_html__( 'Waiting', 'sitestaffr' ) . '</span>' . $this->status_chips( $item );
    }

    /** Only Trash keeps a toolbar, and none when empty (it would be a white strip). */
    protected function display_tablenav( $which ) {
        if ( ! $this->is_trash || ! $this->has_items() ) {
            return;
        }
        parent::display_tablenav( $which );
    }

    public function pager() {
        $total = (int) $this->get_pagination_arg( 'total_items' );
        $per   = (int) $this->get_pagination_arg( 'per_page' );
        $pages = (int) $this->get_pagination_arg( 'total_pages' );
        $page  = $this->get_pagenum();
        if ( $total < 1 ) {
            return '';
        }

        $first = ( $page - 1 ) * $per + 1;
        $last  = $first + count( $this->items ) - 1;
        $range = ( 1 === $first ) ? number_format_i18n( $last ) : number_format_i18n( $first ) . '–' . number_format_i18n( $last );

        $newer = $page > 1
            ? '<a href="' . esc_url( 2 === $page ? remove_query_arg( 'paged' ) : add_query_arg( 'paged', $page - 1 ) ) . '">' . esc_html__( 'Newer', 'sitestaffr' ) . '</a>'
            : esc_html__( 'Newer', 'sitestaffr' );
        $older = $page < $pages
            ? '<a href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">' . esc_html__( 'Older', 'sitestaffr' ) . '</a>'
            : esc_html__( 'Older', 'sitestaffr' );

        return sprintf(
            /* translators: 1: which conversations are on this page, e.g. 21–40. 2: how many there are. */
            esc_html__( 'Showing %1$s of %2$s', 'sitestaffr' ),
            esc_html( $range ),
            esc_html( number_format_i18n( $total ) )
        ) . ' · ' . $newer . ' · ' . $older;
    }

    public function no_items() {
        if ( $this->is_trash ) {
            esc_html_e( 'No conversations in trash.', 'sitestaffr' );
        } elseif ( $this->is_waiting ) {
            esc_html_e( 'Nobody is waiting. Everyone who left a phone or email has been followed up.', 'sitestaffr' );
        } elseif ( $this->is_followed ) {
            esc_html_e( 'Nobody has been marked followed up yet.', 'sitestaffr' );
        } else {
            esc_html_e( 'No conversations found.', 'sitestaffr' );
        }
    }
}

/** Banned users list table, server-rendered like its sibling tabs. */
class SiteStaffr_Banned_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'ban',
            'plural'   => 'bans',
            'ajax'     => false,
        ) );
    }

    public function get_columns() {
        return array(
            'identifier' => __( 'IP / Identifier', 'sitestaffr' ),
            'type'       => __( 'Type', 'sitestaffr' ),
            'date'       => __( 'Banned Date', 'sitestaffr' ),
            'ends'       => __( 'Ends', 'sitestaffr' ),
            'reason'     => __( 'Reason', 'sitestaffr' ),
        );
    }

    public function prepare_items() {
        $this->_column_headers = array( $this->get_columns(), array(), array() );
        $this->items = class_exists( 'SiteStaffr_Ban_Manager' ) ? SiteStaffr_Ban_Manager::get_bans() : array();
    }

    /** No bulk actions, filters or pagination: skip the toolbar so it is not an empty white strip. */
    protected function display_tablenav( $which ) {
        // Intentionally render nothing.
    }

    protected function column_identifier( $item ) {
        $unban_url = wp_nonce_url(
            add_query_arg( array(
                'page'    => 'sitestaffr',
                'view'    => 'banned',
                'action'  => 'unban_single',
                'call_id' => 0,
                'ban_key' => rawurlencode( $item['key'] ),
            ), admin_url( 'admin.php' ) ),
            'sitestaffr_unban'
        );

        $actions = array(
            'unban' => sprintf(
                '<a href="%s" data-sitestaffr-confirm="%s">%s</a>',
                esc_url( $unban_url ),
                esc_attr( __( 'Remove this ban? The visitor will be able to start conversations again.', 'sitestaffr' ) ),
                __( 'Unban', 'sitestaffr' )
            ),
        );

        return '<strong>' . esc_html( $item['display'] ? $item['display'] : $item['identifier'] ) . '</strong>' . $this->row_actions( $actions );
    }

    protected function column_default( $item, $column_name ) {
        switch ( $column_name ) {
            case 'type':
                return esc_html( ucfirst( (string) $item['type'] ) );
            case 'date':
                return esc_html( (string) $item['date'] );
            case 'ends':
                return '' !== (string) ( isset( $item['ends'] ) ? $item['ends'] : '' )
                    ? esc_html( $item['ends'] )
                    : esc_html__( 'Never', 'sitestaffr' );
            case 'reason':
                return '' !== trim( (string) $item['reason'] )
                    ? esc_html( $item['reason'] )
                    : '<span aria-hidden="true">&#8212;</span>';
        }
        return '';
    }

    public function no_items() {
        esc_html_e( 'No banned users. Visitors you ban will appear here.', 'sitestaffr' );
    }
}
// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
