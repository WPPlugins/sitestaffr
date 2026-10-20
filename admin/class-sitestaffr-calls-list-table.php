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
 * Extends WP_List_Table to display call records with filtering,
 * sorting, and bulk actions.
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
     * Whether this table is displaying qualified leads only.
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
     * Constructor.
     *
     * @since    1.0.0
     * @param    array    $args    Optional. Accepts 'trash' => true to show trashed
     *                             items, or 'leads' => true to show qualified leads, or
     *                             'waiting' => true to show conversations waiting for a follow up.
     */
    public function __construct( $args = array() ) {
        $this->is_trash = ! empty( $args['trash'] );
        $this->is_leads   = ! empty( $args['leads'] );
        $this->is_waiting = ! empty( $args['waiting'] );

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
        // Waiting is a to-do list, not an archive: who, what they asked, how long
        // they have waited, and how to reach them (plugin #445, concept 7).
        if ( $this->is_waiting ) {
            return array(
                'person'        => __( 'Person', 'sitestaffr' ),
                'asked'         => __( 'What they asked', 'sitestaffr' ),
                'waiting_since' => __( 'Waiting since (ET)', 'sitestaffr' ),
                'reach'         => __( 'Reach them', 'sitestaffr' ),
                'follow_up'     => '<span class="screen-reader-text">' . esc_html__( 'Follow up', 'sitestaffr' ) . '</span>',
            );
        }

        return array(
            'cb'            => '<input type="checkbox" />',
            'status'        => __( 'Status', 'sitestaffr' ),
            'created_at'    => __( 'Date/Time', 'sitestaffr' ),
            'from_number'   => __( 'Summary', 'sitestaffr' ),
            'channel'       => __( 'Channel', 'sitestaffr' ),
            'call_duration' => __( 'Duration', 'sitestaffr' ),
        );
    }

    /**
     * Get sortable columns.
     *
     * @since    1.0.0
     * @return   array    Sortable columns array.
     */
    protected function get_sortable_columns() {
        if ( $this->is_waiting ) {
            return array();
        }

        return array(
            'created_at'    => array( 'created_at', true ),
            'call_duration' => array( 'call_duration', false ),
            'channel'       => array( 'channel', false ),
        );
    }

    /**
     * Set the primary column for responsive table rows.
     *
     * WordPress mobile table mode only shows the primary column inline.
     * Use the summary column so conversation content stays visible.
     *
     * @since    1.0.0
     * @return   string
     */
    protected function get_default_primary_column_name() {
        return $this->is_waiting ? 'person' : 'from_number';
    }

    /**
     * Get bulk actions.
     *
     * @since    1.0.0
     * @return   array    Bulk actions array.
     */
    protected function get_bulk_actions() {
        // Each Waiting row carries its own Mark followed up; there is nothing to batch.
        if ( $this->is_waiting ) {
            return array();
        }

        if ( $this->is_trash ) {
            return array(
                'restore'          => __( 'Restore', 'sitestaffr' ),
                'permanent_delete' => __( 'Delete Permanently', 'sitestaffr' ),
            );
        }

        return array(
            'mark_read'   => __( 'Mark as Read', 'sitestaffr' ),
            'mark_unread' => __( 'Mark as Unread', 'sitestaffr' ),
            'delete'      => __( 'Move to Trash', 'sitestaffr' ),
        );
    }

    /**
     * Prepare items for display.
     *
     * @since    1.0.0
     */
    public function prepare_items() {
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = $this->get_sortable_columns();

        $this->_column_headers = array( $columns, $hidden, $sortable );

        // Handle bulk actions
        $this->process_bulk_action();

        // Get current page
        $current_page = $this->get_pagenum();
        $per_page = 20;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- read-only filter/sort/search params for WP_List_Table display on capability-gated admin page.
        $filter_status = isset( $_POST['filter_status'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_status'] ) ) :
                        ( isset( $_GET['filter_status'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_status'] ) ) : '' );
        $filter_read = isset( $_POST['filter_read'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_read'] ) ) :
                      ( isset( $_GET['filter_read'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_read'] ) ) : '' );
        $filter_date = isset( $_POST['filter_date'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date'] ) ) :
                      ( isset( $_GET['filter_date'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date'] ) ) : '' );
        $filter_date_from = isset( $_POST['filter_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date_from'] ) ) :
                           ( isset( $_GET['filter_date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date_from'] ) ) : '' );
        $filter_date_to = isset( $_POST['filter_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date_to'] ) ) :
                         ( isset( $_GET['filter_date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date_to'] ) ) : '' );
        $search = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) :
                 ( isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '' );
        $filter_channel = isset( $_POST['filter_channel'] ) ? sanitize_key( wp_unslash( $_POST['filter_channel'] ) ) :
                         ( isset( $_GET['filter_channel'] ) ? sanitize_key( wp_unslash( $_GET['filter_channel'] ) ) : '' );
        $filter_has_lead = ! empty( $_POST['filter_has_lead'] ) || ! empty( $_GET['filter_has_lead'] );

        $args = array(
            'per_page' => $per_page,
            'page'     => $current_page,
            'orderby'  => isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) :
                         ( isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'created_at' ),
            'order'    => isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) :
                         ( isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC' ),
            'search'   => $search,
            'trash'    => $this->is_trash,
            'qualified_lead' => $this->is_leads,
            'handled'        => $this->is_waiting ? 0 : '',
            'has_contact'    => $this->is_waiting,
            'is_test_call'   => $this->is_waiting ? 0 : '',
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing

        // Apply filters (only for non-trash view)
        if ( ! $this->is_trash ) {
            if ( $filter_status ) {
                $args['status'] = $filter_status;
            }

            if ( in_array( $filter_channel, array( 'voice', 'text', 'widget', 'button' ), true ) ) {
                $args['channel'] = $filter_channel;
            }

            if ( $filter_has_lead ) {
                $args['has_lead'] = true;
            }

            if ( $filter_read === 'new' ) {
                $args['is_read'] = 0;
            } elseif ( $filter_read === 'read' ) {
                $args['is_read'] = 1;
            }

            // Date range filter
            $current_dt = current_datetime();
            if ( $filter_date === '7days' ) {
                $args['date_from'] = $current_dt->modify( '-7 days' )->format( 'Y-m-d H:i:s' );
            } elseif ( $filter_date === '30days' ) {
                $args['date_from'] = $current_dt->modify( '-30 days' )->format( 'Y-m-d H:i:s' );
            } elseif ( $filter_date === 'custom' ) {
                // HTML5 date inputs produce YYYY-MM-DD; append time boundaries for inclusive range
                if ( ! empty( $filter_date_from ) ) {
                    $args['date_from'] = $filter_date_from . ' 00:00:00';
                }
                if ( ! empty( $filter_date_to ) ) {
                    $args['date_to'] = $filter_date_to . ' 23:59:59';
                }
            }
        }

        // Get items
        $this->items = SiteStaffr_Call_Manager::get_calls( $args );
        $total_items = SiteStaffr_Call_Manager::get_calls_count( $args );

        // Set pagination
        $this->set_pagination_args( array(
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil( $total_items / $per_page ),
        ) );
    }

    /**
     * Table classes; Waiting gets its own so its card layout on phones stays scoped.
     *
     * @return array
     */
    protected function get_table_classes() {
        $classes = parent::get_table_classes();
        if ( $this->is_waiting ) {
            $classes[] = 'sitestaffr-waiting-table';
        }
        return $classes;
    }

    /**
     * Render a single table row.
     *
     * Adds a custom class for unread/new calls so they can be subtly highlighted.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     */
    public function single_row( $item ) {
        $row_classes = array();

        if ( isset( $item->is_read ) && 0 === (int) $item->is_read ) {
            $row_classes[] = 'sitestaffr-row-new';
        }

        // De-emphasize zero-info rows (abandoned/no-summary sessions) so real
        // conversations scan instantly.
        // Never on Waiting: everyone there left a way to reach them.
        $has_summary = isset( $item->ai_summary ) && '' !== trim( (string) $item->ai_summary );
        if ( ! $this->is_waiting && ! $has_summary && (int) $item->call_duration < 30 ) {
            $row_classes[] = 'sitestaffr-row-muted';
        }

        $class_attr = ! empty( $row_classes ) ? ' class="' . esc_attr( implode( ' ', $row_classes ) ) . '"' : '';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $class_attr is built from esc_attr() above
        echo '<tr' . $class_attr . '>';
        $this->single_row_columns( $item );
        echo '</tr>';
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
     * Column status.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     * @return   string             Status HTML.
     */
    protected function column_status( $item ) {
        $badges = '';

        // Add filtered badge for non-billable calls (spam/low-quality)
        if ( isset( $item->is_billable ) && $item->is_billable == 0 ) {
            $badges .= '<span class="sitestaffr-status-badge sitestaffr-status-filtered">' . __( 'Filtered', 'sitestaffr' ) . '</span>';
        } else {
            // Only show read/unread badge for billable calls
            // Add read/unread badge
            if ( $item->is_read ) {
                $badges .= '<span class="sitestaffr-status-badge sitestaffr-status-read">' . __( 'Read', 'sitestaffr' ) . '</span>';
            } else {
                $badges .= '<span class="sitestaffr-status-badge sitestaffr-status-new">' . __( 'New', 'sitestaffr' ) . '</span>';
            }
        }

        // Captured-lead badge — at-a-glance lead visibility without a dedicated column.
        if ( SiteStaffr_Leads::is_captured( $item ) ) {
            $badges .= '<span class="sitestaffr-lead-badge">' . esc_html__( 'Lead', 'sitestaffr' ) . '</span>';
        }

        return $badges;
    }

    /**
     * Column created_at.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     * @return   string             Date/time HTML.
     */
    protected function column_created_at( $item ) {
        $dt = new DateTime( $item->created_at, new DateTimeZone( 'UTC' ) );
        $dt->setTimezone( new DateTimeZone( 'America/New_York' ) );

        return sprintf(
            '<span class="sitestaffr-date-value">%s</span><span class="sitestaffr-time-value">%s</span>',
            esc_html( $dt->format( 'M j, Y' ) ),
            esc_html( $dt->format( 'g:i a' ) )
        );
    }

    /**
     * The conversation's AI summary as plain text ('' when there is none).
     *
     * @param object $item Call object.
     * @return string
     */
    private function summary_plain_text( $item ) {
        $raw_summary = isset( $item->ai_summary ) ? trim( stripslashes( (string) $item->ai_summary ) ) : '';
        if ( '' === $raw_summary ) {
            return '';
        }

        // For onboarding table recaps, build a clean "Name · Business" snippet.
        if ( false !== stripos( $raw_summary, '<table' ) ) {
            $snippet_parts = array();
            if ( preg_match_all( '/<td[^>]*style="padding:6px 0;"[^>]*>(.*?)<\/td>/si', $raw_summary, $td_matches ) ) {
                foreach ( $td_matches[1] as $td_val ) {
                    $clean = trim( wp_strip_all_tags( $td_val ) );
                    if ( '' !== $clean ) {
                        $snippet_parts[] = $clean;
                    }
                }
            }
            return implode( ' · ', $snippet_parts );
        }

        return trim( wp_strip_all_tags( $raw_summary ) );
    }

    /**
     * Detail-page URL for a conversation, keeping prev/next inside this tab.
     *
     * @param object $item Call object.
     * @return string
     */
    private function view_url( $item ) {
        return wp_nonce_url( add_query_arg( array(
            'page'    => 'sitestaffr',
            'action'  => 'view',
            'call_id' => $item->id,
            'ctx'     => $this->is_leads ? 'leads' : ( $this->is_waiting ? 'waiting' : 'all' ),
        ), admin_url( 'admin.php' ) ), 'sitestaffr_view_call' );
    }

    /**
     * Waiting: Person column — the name they gave and what they are interested in.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_person( $item ) {
        $name     = isset( $item->lead_name ) ? trim( (string) $item->lead_name ) : '';
        $interest = isset( $item->lead_interest ) ? trim( (string) $item->lead_interest ) : '';

        $html = '' !== $name
            ? '<strong class="sitestaffr-waiting-name">' . esc_html( $name ) . '</strong>'
            : '<strong class="sitestaffr-waiting-name is-unnamed">' . esc_html__( 'No name given', 'sitestaffr' ) . '</strong>';
        if ( '' !== $interest ) {
            $html .= '<span class="sitestaffr-waiting-interest">' . esc_html( $interest ) . '</span>';
        }
        return $html;
    }

    /**
     * Waiting: What they asked — the recap, then a link to the whole conversation.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_asked( $item ) {
        $summary = $this->summary_plain_text( $item );
        if ( mb_strlen( $summary ) > 220 ) {
            $summary = rtrim( mb_substr( $summary, 0, 220 ) ) . '…';
        }

        $html = '' !== $summary
            ? '<p class="sitestaffr-waiting-asked">' . esc_html( $summary ) . '</p>'
            : '<p class="sitestaffr-waiting-asked is-empty">' . esc_html__( 'No summary', 'sitestaffr' ) . '</p>';
        $html .= sprintf(
            '<a class="sitestaffr-waiting-open" href="%s">%s</a>',
            esc_url( $this->view_url( $item ) ),
            esc_html__( 'Open conversation', 'sitestaffr' )
        );
        return $html;
    }

    /**
     * Waiting: when they reached out (Eastern, like the rest of the list) and how long ago.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_waiting_since( $item ) {
        $tz  = new DateTimeZone( 'America/New_York' );
        $dt  = new DateTime( $item->created_at, new DateTimeZone( 'UTC' ) );
        $now = new DateTime( 'now', $tz );
        $dt->setTimezone( $tz );

        $day = $dt->format( 'Y-m-d' );
        if ( $now->format( 'Y-m-d' ) === $day ) {
            /* translators: %s: time of day, e.g. 2:12 PM. */
            $when = sprintf( __( 'Today %s', 'sitestaffr' ), $dt->format( 'g:i A' ) );
        } elseif ( ( clone $now )->modify( '-1 day' )->format( 'Y-m-d' ) === $day ) {
            /* translators: %s: time of day, e.g. 2:12 PM. */
            $when = sprintf( __( 'Yesterday %s', 'sitestaffr' ), $dt->format( 'g:i A' ) );
        } else {
            $when = $dt->format( 'M j, g:i A' );
        }

        return sprintf(
            '<span class="sitestaffr-waiting-when">%s</span><span class="sitestaffr-waiting-for">%s</span>',
            esc_html( $when ),
            /* translators: %s: how long ago, e.g. "3 hours". */
            esc_html( sprintf( __( 'waiting %s', 'sitestaffr' ), human_time_diff( $dt->getTimestamp(), $now->getTimestamp() ) ) )
        );
    }

    /**
     * Waiting: Reach them — the phone and email they left, as links that open the
     * owner's phone or mail app.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_reach( $item ) {
        $phone = isset( $item->lead_phone ) ? trim( (string) $item->lead_phone ) : '';
        $email = isset( $item->lead_email ) ? trim( (string) $item->lead_email ) : '';
        $links = '';

        $tel = preg_replace( '/[^0-9+]/', '', $phone );
        if ( '' !== $tel ) {
            $links .= sprintf(
                '<a class="sitestaffr-reach-link" href="%s"><span class="dashicons dashicons-phone" aria-hidden="true"></span>%s</a>',
                esc_url( 'tel:' . $tel, array( 'tel' ) ),
                esc_html( $phone )
            );
        }
        if ( '' !== $email && is_email( $email ) ) {
            $links .= sprintf(
                '<a class="sitestaffr-reach-link" href="%s"><span class="dashicons dashicons-email" aria-hidden="true"></span>%s</a>',
                esc_url( 'mailto:' . $email, array( 'mailto' ) ),
                esc_html( $email )
            );
        }

        return '' !== $links ? $links : '<span aria-hidden="true">&#8212;</span>';
    }

    /**
     * Waiting: Mark followed up, the same control (and AJAX action) as the
     * conversation page. The row stays until reload so a mistaken tap can be undone.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_follow_up( $item ) {
        return sprintf(
            '<button type="button" class="button sitestaffr-detail-followed-up sitestaffr-waiting-followed-up" data-call-id="%d" aria-pressed="false"><span class="dashicons dashicons-yes" aria-hidden="true"></span><span class="sitestaffr-detail-followed-up-label">%s</span></button>',
            (int) $item->id,
            esc_html__( 'Mark followed up', 'sitestaffr' )
        );
    }

    /**
     * Column from_number (repurposed as Summary column).
     *
     * Displays a short preview of the AI summary for the conversation.
     * Row actions (View, Mark as Read/Unread, Delete) are attached here.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     * @return   string             Summary snippet HTML with row actions.
     */
    protected function column_from_number( $item ) {
        $plain_summary = $this->summary_plain_text( $item );

        if ( '' !== $plain_summary ) {
            if ( mb_strlen( $plain_summary ) > 80 ) {
                $snippet = esc_html( mb_substr( $plain_summary, 0, 80 ) ) . '&hellip;';
            } else {
                $snippet = esc_html( $plain_summary );
            }
            $summary_html = '<span>' . $snippet . '</span>';
        } else {
            $summary_html = '<em style="color:#999;">' . __( 'No summary', 'sitestaffr' ) . '</em>';
        }

        // Add persona badge for onboarding leads.
        $item_persona = isset( $item->persona ) ? sanitize_key( $item->persona ) : 'default';
        if ( 'onboarding' === $item_persona ) {
            $summary_html = '<span class="sitestaffr-persona-badge sitestaffr-persona-badge--onboarding">' . esc_html__( 'Onboarding Lead', 'sitestaffr' ) . '</span> ' . $summary_html;
        }

        // Salesforce sync status is shown in the Conversation Details "Captured
        // Lead" card (not inline here — a per-row badge is noise for every lead).

        // Add row actions
        $actions = array();

        if ( $this->is_trash ) {
            // Trash view: Restore and Delete Permanently
            $restore_url = wp_nonce_url(
                add_query_arg( array(
                    'action'  => 'restore_single',
                    'call_id' => $item->id,
                    'view'    => 'trash',
                ) ),
                'sitestaffr_restore_' . $item->id
            );
            $actions['restore'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url( $restore_url ),
                __( 'Restore', 'sitestaffr' )
            );

            $permanent_delete_url = wp_nonce_url(
                add_query_arg( array(
                    'action'  => 'permanent_delete_single',
                    'call_id' => $item->id,
                    'view'    => 'trash',
                ) ),
                'sitestaffr_permanent_delete_' . $item->id
            );
            $actions['permanent_delete'] = sprintf(
                '<a href="%s" data-sitestaffr-confirm="%s" data-sitestaffr-confirm-danger class="submitdelete">%s</a>',
                esc_url( $permanent_delete_url ),
                esc_attr( __( 'Are you sure you want to permanently delete this conversation? This cannot be undone.', 'sitestaffr' ) ),
                __( 'Delete Permanently', 'sitestaffr' )
            );
        } else {
            // Normal view: View, Mark as Read/Unread, Delete (trash).
            $actions['view'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url( $this->view_url( $item ) ),
                __( 'View', 'sitestaffr' )
            );

            if ( ! $item->is_read ) {
                $mark_read_url = wp_nonce_url(
                    add_query_arg( array(
                        'action' => 'mark_read_single',
                        'call_id' => $item->id,
                    ) ),
                    'sitestaffr_mark_read_' . $item->id
                );
                $actions['mark_read'] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url( $mark_read_url ),
                    __( 'Mark as Read', 'sitestaffr' )
                );
            } else {
                $mark_unread_url = wp_nonce_url(
                    add_query_arg( array(
                        'action' => 'mark_unread_single',
                        'call_id' => $item->id,
                    ) ),
                    'sitestaffr_mark_unread_' . $item->id
                );
                $actions['mark_unread'] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url( $mark_unread_url ),
                    __( 'Mark as Unread', 'sitestaffr' )
                );
            }

            $delete_url = wp_nonce_url(
                add_query_arg( array(
                    'action' => 'delete_single',
                    'call_id' => $item->id,
                ) ),
                'sitestaffr_delete_' . $item->id
            );
            $actions['delete'] = sprintf(
                '<a href="%s" data-sitestaffr-confirm="%s">%s</a>',
                esc_url( $delete_url ),
                esc_attr( __( 'Are you sure you want to move this conversation to trash?', 'sitestaffr' ) ),
                __( 'Trash', 'sitestaffr' )
            );

            // Push (or re-push) a lead to Salesforce. Offered for already-synced
            // leads too, so an expired transcript link in the CRM can be refreshed —
            // see SiteStaffr_Salesforce::can_repush().
            if ( class_exists( 'SiteStaffr_Salesforce' ) && SiteStaffr_Salesforce::can_repush( $item ) ) {
                $sf_retry_url = wp_nonce_url(
                    add_query_arg( array(
                        'action'  => 'sf_retry_single',
                        'call_id' => $item->id,
                    ) ),
                    'sitestaffr_sf_retry_' . $item->id
                );
                $sf_synced = ( isset( $item->salesforce_sync ) && 'synced' === $item->salesforce_sync );
                $actions['sf_retry'] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url( $sf_retry_url ),
                    $sf_synced
                        ? __( 'Re-sync to Salesforce', 'sitestaffr' )
                        : __( 'Retry Salesforce', 'sitestaffr' )
                );
            }
        }

        return $summary_html . $this->row_actions( $actions );
    }

    /**
     * Column channel — voice/text × widget/button from service_type.
     *
     * @param object $item Call object.
     * @return string
     */
    protected function column_channel( $item ) {
        $label = SiteStaffr_Call_Manager::get_channel_label( isset( $item->service_type ) ? (string) $item->service_type : '' );
        if ( '' === $label ) {
            return '<span aria-hidden="true">&#8212;</span>';
        }
        return '<span class="sitestaffr-channel-label">' . esc_html( $label ) . '</span>';
    }

    /**
     * Column call_duration.
     *
     * @since    1.0.0
     * @param    object    $item    Call object.
     * @return   string             Duration HTML.
     */
    protected function column_call_duration( $item ) {
        if ( $item->call_duration > 0 ) {
            $minutes = floor( $item->call_duration / 60 );
            $seconds = $item->call_duration % 60;
            return sprintf( '%d:%02d', $minutes, $seconds );
        }
        // Show "In Progress" for calls with no duration yet
        return '<span style="color: #999; font-style: italic;">' . __( 'In Progress', 'sitestaffr' ) . '</span>';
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
     * Process bulk actions.
     *
     * Note: This method is kept for backward compatibility but no longer
     * performs redirects. All action processing is now handled in
     * SiteStaffr_Admin::process_dashboard_actions() before page load.
     *
     * @since    1.0.0
     */
    public function process_bulk_action() {
        // Actions are now processed early in SiteStaffr_Admin::process_dashboard_actions()
        // This method is kept empty to maintain WP_List_Table compatibility
    }

    /**
     * On an empty Trash the toolbar has no filters and no bulk actions (nothing
     * to act on), so it renders as an empty white strip. Skip it entirely in
     * that case. When there ARE trashed items, keep the standard toolbar so its
     * bulk actions and the `bulk-calls` nonce stay intact.
     *
     * @param string $which Top or bottom.
     */
    protected function display_tablenav( $which ) {
        if ( $this->is_trash && ! $this->has_items() ) {
            return;
        }
        parent::display_tablenav( $which );
    }

    /**
     * Extra table navigation (filters).
     *
     * @since    1.0.0
     * @param    string    $which    Top or bottom.
     */
    protected function extra_tablenav( $which ) {
        if ( 'top' !== $which ) {
            return;
        }

        if ( ! $this->is_trash && ! $this->is_waiting ) {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- read-only filter display state for WP_List_Table on capability-gated admin page.
            $filter_status = isset( $_POST['filter_status'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_status'] ) ) :
                            ( isset( $_GET['filter_status'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_status'] ) ) : '' );
            $filter_read = isset( $_POST['filter_read'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_read'] ) ) :
                          ( isset( $_GET['filter_read'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_read'] ) ) : '' );
            $filter_date = isset( $_POST['filter_date'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date'] ) ) :
                          ( isset( $_GET['filter_date'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date'] ) ) : '' );
            $filter_date_from = isset( $_POST['filter_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date_from'] ) ) :
                               ( isset( $_GET['filter_date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date_from'] ) ) : '' );
            $filter_date_to = isset( $_POST['filter_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_date_to'] ) ) :
                             ( isset( $_GET['filter_date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date_to'] ) ) : '' );
            $filter_channel = isset( $_POST['filter_channel'] ) ? sanitize_key( wp_unslash( $_POST['filter_channel'] ) ) :
                             ( isset( $_GET['filter_channel'] ) ? sanitize_key( wp_unslash( $_GET['filter_channel'] ) ) : '' );
            $filter_has_lead = ! empty( $_POST['filter_has_lead'] ) || ! empty( $_GET['filter_has_lead'] );
            // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
            ?>
            <div class="alignleft actions">
                <select name="filter_read">
                    <option value=""><?php esc_html_e( 'All Status', 'sitestaffr' ); ?></option>
                    <option value="new" <?php selected( $filter_read, 'new' ); ?>><?php esc_html_e( 'New', 'sitestaffr' ); ?></option>
                    <option value="read" <?php selected( $filter_read, 'read' ); ?>><?php esc_html_e( 'Read', 'sitestaffr' ); ?></option>
                </select>

                <select name="filter_channel">
                    <option value=""><?php esc_html_e( 'All Channels', 'sitestaffr' ); ?></option>
                    <option value="voice" <?php selected( $filter_channel, 'voice' ); ?>><?php esc_html_e( 'Voice', 'sitestaffr' ); ?></option>
                    <option value="text" <?php selected( $filter_channel, 'text' ); ?>><?php esc_html_e( 'Text chat', 'sitestaffr' ); ?></option>
                    <option value="widget" <?php selected( $filter_channel, 'widget' ); ?>><?php esc_html_e( 'Widget placement', 'sitestaffr' ); ?></option>
                    <option value="button" <?php selected( $filter_channel, 'button' ); ?>><?php esc_html_e( 'Button placement', 'sitestaffr' ); ?></option>
                </select>

                <?php if ( ! $this->is_leads ) : // Every row on the Leads tab is already a lead. ?>
                <label class="sitestaffr-filter-has-lead">
                    <input type="checkbox" name="filter_has_lead" value="1" <?php checked( $filter_has_lead ); ?> />
                    <?php esc_html_e( 'Has lead', 'sitestaffr' ); ?>
                </label>
                <?php endif; ?>

                <select name="filter_date" id="sitestaffr-filter-date">
                    <option value=""><?php esc_html_e( 'All Time', 'sitestaffr' ); ?></option>
                    <option value="7days" <?php selected( $filter_date, '7days' ); ?>><?php esc_html_e( 'Last 7 Days', 'sitestaffr' ); ?></option>
                    <option value="30days" <?php selected( $filter_date, '30days' ); ?>><?php esc_html_e( 'Last 30 Days', 'sitestaffr' ); ?></option>
                    <option value="custom" <?php selected( $filter_date, 'custom' ); ?>><?php esc_html_e( 'Custom Range', 'sitestaffr' ); ?></option>
                </select>

                <span id="sitestaffr-custom-date-range" style="<?php echo $filter_date === 'custom' ? '' : 'display:none;'; ?>">
                    <input type="date" name="filter_date_from" value="<?php echo esc_attr( $filter_date_from ); ?>" style="vertical-align: middle;" />
                    <span style="vertical-align: middle;">&ndash;</span>
                    <input type="date" name="filter_date_to" value="<?php echo esc_attr( $filter_date_to ); ?>" style="vertical-align: middle;" />
                </span>

                <?php submit_button( __( 'Filter', 'sitestaffr' ), '', 'filter_action', false ); ?>
            </div>
            <?php
        }
        ?>
        <!-- Calls list controls JS enqueued via class-sitestaffr-admin.php -->
        <?php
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
