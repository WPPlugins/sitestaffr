<?php
/**
 * Calls list table.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 */

// Load WP_List_Table if not loaded
if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Calls list table class.
 *
 * Extends WP_List_Table to display conversations as a history: when, who, what it was
 * about, how it happened and whether it is waiting for a follow up. Trash keeps its
 * checkboxes and bulk actions.
 *
 * @since      1.0.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 * @author     SiteStaffr
 */
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- Reads query-string state only; mutating actions are nonce-protected by WP list-table forms/actions.
class SiteStaffr_Calls_List_Table extends WP_List_Table {

    /**
     * Whether this table is displaying trashed items.
     *
     * @var bool
     */
    private $is_trash = false;

    /**
     * Whether this table is displaying qualified leads only (old ?view=leads links).
     *
     * @var bool
     */
    private $is_leads = false;

    /**
     * Whether this table is displaying conversations waiting for a follow up
     * (a way to reach the visitor was captured and none is marked followed up).
     *
     * @var bool
     */
    private $is_waiting = false;

    /**
     * Whether this table is displaying conversations that were followed up
     * (the Waiting rule, with handled = 1).
     *
     * @var bool
     */
    private $is_followed = false;

    /**
     * Constructor.
     *
     * @since    1.0.0
     * @param    array    $args    Optional. Accepts 'trash' => true to show trashed
     *                             items, 'leads' => true to show qualified leads,
     *                             'waiting' => true to show conversations waiting for a follow up,
     *                             or 'followed' => true to show the ones already followed up.
     */
    public function __construct( $args = array() ) {
        $this->is_trash    = ! empty( $args['trash'] );
        $this->is_leads    = ! empty( $args['leads'] );
        $this->is_waiting  = ! empty( $args['waiting'] );
        $this->is_followed = ! empty( $args['followed'] );

        parent::__construct( array(
            'singular' => 'call',
            'plural'   => 'calls',
            'ajax'     => false,
        ) );
    }

    /**
     * Get table columns.
     *
     * @since    1.0.0
     * @return   array    Columns array.
     */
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

    /**
     * The history is always newest first.
     *
     * @since    1.0.0
     * @return   array    Sortable columns array.
     */
    protected function get_sortable_columns() {
        return array();
    }

    /**
     * Primary column for row actions (Trash).
     *
     * @since    1.0.0
     * @return   string
     */
    protected function get_default_primary_column_name() {
        return 'about';
    }

    /**
     * Get bulk actions. Only Trash has any: the history is read and click.
     *
     * @since    1.0.0
     * @return   array    Bulk actions array.
     */
    protected function get_bulk_actions() {
        if ( $this->is_trash ) {
            return array(
                'restore'          => __( 'Restore', 'sitestaffr' ),
                'permanent_delete' => __( 'Delete Permanently', 'sitestaffr' ),
            );
        }

        return array();
    }

    /**
     * Prepare items for display.
     *
     * @since    1.0.0
     */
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

    /**
     * Table classes: the history table owns its look instead of the WordPress striped one.
     *
     * @return array
     */
    protected function get_table_classes() {
        return array( 'widefat', 'sitestaffr-htable' );
    }

    /**
     * Render a single table row. A row in the history is a link to the conversation.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     */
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

    /**
     * No "show details" toggle: the rows are cards on a phone, not WordPress's collapsed rows.
     *
     * @param object $item        Call object.
     * @param string $column_name Column name.
     * @param string $primary     Primary column name.
     * @return string
     */
    protected function handle_row_actions( $item, $column_name, $primary ) {
        return '';
    }

    /**
     * Column checkbox.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     * @return   string             Checkbox HTML.
     */
    protected function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="call_ids[]" value="%d" />',
            $item->id
        );
    }

    /**
     * The recap as plain text, with the key-detail lines ("Phone: ...") and the
     * "Suggested follow-up:" line left out, so what is left is what the visitor asked ('' when none).
     *
     * @param object $item Call object.
     * @return string
     */
    private function recap_text( $item ) {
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

    /**
     * Shorten text to a length, on a space where there is one.
     *
     * @param string $text   Text.
     * @param int    $length Maximum length before the ellipsis.
     * @return string
     */
    private function shorten( $text, $length ) {
        if ( mb_strlen( $text ) <= $length ) {
            return $text;
        }
        return rtrim( mb_substr( $text, 0, $length ) ) . '…';
    }

    /**
     * Detail-page URL for a conversation, keeping prev/next inside this view.
     *
     * @param object $item Call object.
     * @return string
     */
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

    /**
     * When: the day and time in Eastern, with a quiet dot while the conversation is unread.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_when( $item ) {
        $timestamp = ( new DateTime( $item->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
        $dot       = ( isset( $item->is_read ) && 0 === (int) $item->is_read )
            ? '<span class="sitestaffr-unread-dot" role="img" aria-label="' . esc_attr__( 'Unread', 'sitestaffr' ) . '"></span>'
            : '';

        return $dot . esc_html( SiteStaffr_Call_Manager::format_when_et( $timestamp ) );
    }

    /**
     * Who: the name they gave in bold, or a muted "Visitor"; the In Salesforce mark once the lead is synced.
     *
     * @param object $item Call object.
     * @return string
     */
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

    /**
     * About: a short bold topic (what they said they are interested in, else the first sentence of
     * the recap), then one quiet line of the recap. Trash adds its Restore and Delete links.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_about( $item ) {
        $interest = isset( $item->lead_interest ) ? trim( (string) $item->lead_interest ) : '';
        $recap    = $this->recap_text( $item );

        if ( '' !== $interest ) {
            $topic = $interest;
            $more  = $recap;
        } elseif ( '' !== $recap ) {
            // The first sentence is the topic; whatever follows is the quiet line.
            if ( preg_match( '/^(.+?[.!?])(?:\s+(.*))?$/su', $recap, $parts ) ) {
                $topic = $parts[1];
                $more  = isset( $parts[2] ) ? $parts[2] : '';
            } else {
                $topic = $recap;
                $more  = '';
            }
        } else {
            $topic = __( 'Brief chat', 'sitestaffr' );
            $more  = '';
        }

        $topic_html = esc_html( $this->shorten( $topic, 60 ) );
        if ( ! $this->is_trash ) {
            $topic_html = '<a class="sitestaffr-about-link" href="' . esc_url( $this->view_url( $item ) ) . '">' . $topic_html . '</a>';
        }
        $html = '<strong class="sitestaffr-about-topic">' . $topic_html . '</strong>';

        if ( '' === $recap ) {
            $html .= '<span class="sitestaffr-about-line">' . esc_html__( 'No message left.', 'sitestaffr' ) . '</span>';
        } elseif ( '' !== $more ) {
            $html .= '<span class="sitestaffr-about-line">' . esc_html( $this->shorten( $more, 90 ) ) . '</span>';
        }

        if ( $this->is_trash ) {
            $html .= $this->row_actions( $this->trash_actions( $item ) );
        }
        return $html;
    }

    /**
     * Restore and Delete Permanently, for a row in the Trash.
     *
     * @param object $item Call object.
     * @return array
     */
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

    /**
     * How: a voice chat or a text chat, from the stored service_type.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_how( $item ) {
        $is_text = 'text' === SiteStaffr_Call_Manager::get_channel_mode( isset( $item->service_type ) ? (string) $item->service_type : '' );
        return sprintf(
            '<span class="sitestaffr-how"><span class="dashicons %s" aria-hidden="true"></span>%s</span>',
            $is_text ? 'dashicons-format-chat' : 'dashicons-microphone',
            $is_text ? esc_html__( 'Text chat', 'sitestaffr' ) : esc_html__( 'Voice chat', 'sitestaffr' )
        );
    }

    /**
     * Status: Waiting while someone left a way to reach them and nobody followed up; Followed up
     * once someone did; nothing for a conversation that has no one to follow up with.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_status( $item ) {
        if ( ! SiteStaffr_Call_Manager::row_has_contact( $item ) || ! empty( $item->is_test_call ) ) {
            return '';
        }
        if ( SiteStaffr_Leads::is_handled( $item ) ) {
            return '<span class="sitestaffr-followed"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'Followed up', 'sitestaffr' ) . '</span>';
        }
        return '<span class="sitestaffr-chip is-warn">' . esc_html__( 'Waiting', 'sitestaffr' ) . '</span>';
    }

    /**
     * Default column output.
     *
     * @since    1.0.0
     * @param    object    $item         Call object.
     * @param    string    $column_name  Column name.
     * @return   string                  Column HTML.
     */
    protected function column_default( $item, $column_name ) {
        return isset( $item->$column_name ) ? esc_html( $item->$column_name ) : '&#8212;';
    }

    /**
     * The day a group of rows sits under: Today, Yesterday, the weekday for the past week, else the date.
     *
     * @param int $timestamp Unix time.
     * @return string
     */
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

    /**
     * The history as inbox rows under day headings: who and what on the left, status and time on the right.
     * Each row is one link to the conversation. Trash keeps the table.
     *
     * @return void
     */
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

    /**
     * One inbox row.
     *
     * @param object $item      Call object.
     * @param int    $timestamp Unix time of the conversation.
     * @return void
     */
    private function inbox_row( $item, $timestamp ) {
        $name     = isset( $item->lead_name ) ? trim( (string) $item->lead_name ) : '';
        $interest = isset( $item->lead_interest ) ? trim( (string) $item->lead_interest ) : '';
        $recap    = $this->recap_text( $item );

        if ( '' !== $interest ) {
            $topic = $interest;
            $more  = $recap;
        } elseif ( '' !== $recap ) {
            // The first sentence is the topic; whatever follows is the quiet line.
            if ( preg_match( '/^(.+?[.!?])(?:\s+(.*))?$/su', $recap, $parts ) ) {
                $topic = $parts[1];
                $more  = isset( $parts[2] ) ? $parts[2] : '';
            } else {
                $topic = $recap;
                $more  = '';
            }
        } else {
            $topic = __( 'Brief chat', 'sitestaffr' );
            $more  = '';
        }
        $line = '' === $recap ? __( 'No message left.', 'sitestaffr' ) : $this->shorten( $more, 110 );

        $classes = array( 'sitestaffr-ib-row' );
        if ( isset( $item->is_read ) && 0 === (int) $item->is_read ) {
            $classes[] = 'is-unread';
        }
        if ( '' === $name ) {
            $classes[] = 'is-anon';
        }
        if ( '' === $recap && (int) $item->call_duration < 30 ) {
            $classes[] = 'is-muted';
        }

        $is_text = 'text' === SiteStaffr_Call_Manager::get_channel_mode( isset( $item->service_type ) ? (string) $item->service_type : '' );
        $how     = $is_text ? __( 'Text chat', 'sitestaffr' ) : __( 'Voice chat', 'sitestaffr' );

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
            $is_text ? 'dashicons-format-chat' : 'dashicons-microphone',
            esc_html( ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'g:i A' ) )
        );
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Waiting (a dot and the word) or Followed up (a check), nothing when nobody left a way to reach them.
     *
     * @param object $item Call object.
     * @return string
     */
    private function inbox_status( $item ) {
        if ( ! SiteStaffr_Call_Manager::row_has_contact( $item ) || ! empty( $item->is_test_call ) ) {
            return '';
        }
        if ( SiteStaffr_Leads::is_handled( $item ) ) {
            return '<span class="sitestaffr-st-done"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'Followed up', 'sitestaffr' ) . '</span>';
        }
        return '<span class="sitestaffr-st-wait">' . esc_html__( 'Waiting', 'sitestaffr' ) . '</span>';
    }

    /**
     * The history has no WordPress toolbar; only Trash keeps one for its bulk actions
     * (and none at all when the Trash is empty, where it would be an empty white strip).
     *
     * @param string $which Top or bottom.
     */
    protected function display_tablenav( $which ) {
        if ( ! $this->is_trash || ! $this->has_items() ) {
            return;
        }
        parent::display_tablenav( $which );
    }

    /**
     * "Showing 10 of 64 · Newer · Older" under the table.
     *
     * @return string HTML.
     */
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

    /**
     * Display no items message.
     *
     * @since    1.0.0
     */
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

/**
 * Banned users list table — server-rendered like its sibling tabs
 * (replaces the old JS-injected second rendering model).
 *
 * @since 1.34.0
 */
class SiteStaffr_Banned_List_Table extends WP_List_Table {

    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct( array(
            'singular' => 'ban',
            'plural'   => 'bans',
            'ajax'     => false,
        ) );
    }

    /**
     * Columns.
     *
     * @return array
     */
    public function get_columns() {
        return array(
            'identifier' => __( 'IP / Identifier', 'sitestaffr' ),
            'type'       => __( 'Type', 'sitestaffr' ),
            'date'       => __( 'Banned Date', 'sitestaffr' ),
            'reason'     => __( 'Reason', 'sitestaffr' ),
        );
    }

    /**
     * Load bans.
     */
    public function prepare_items() {
        $this->_column_headers = array( $this->get_columns(), array(), array() );
        $this->items = class_exists( 'SiteStaffr_Ban_Manager' ) ? SiteStaffr_Ban_Manager::get_bans() : array();
    }

    /**
     * No bulk actions, filters, or pagination on this table — skip the toolbar
     * rows entirely so they don't render as empty white strips.
     *
     * @param string $which Top or bottom.
     */
    protected function display_tablenav( $which ) {
        // Intentionally render nothing.
    }

    /**
     * Identifier column with the Unban row action.
     *
     * @param array $item Ban row.
     * @return string
     */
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

    /**
     * Default column output.
     *
     * @param array  $item        Ban row.
     * @param string $column_name Column key.
     * @return string
     */
    protected function column_default( $item, $column_name ) {
        switch ( $column_name ) {
            case 'type':
                return esc_html( ucfirst( (string) $item['type'] ) );
            case 'date':
                return esc_html( (string) $item['date'] );
            case 'reason':
                return '' !== trim( (string) $item['reason'] )
                    ? esc_html( $item['reason'] )
                    : '<span aria-hidden="true">&#8212;</span>';
        }
        return '';
    }

    /**
     * Empty state.
     */
    public function no_items() {
        esc_html_e( 'No banned users. Visitors you ban will appear here.', 'sitestaffr' );
    }
}
// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
