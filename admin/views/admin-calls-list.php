<?php
/**
 * SiteStaffr Admin Conversations View
 *
 * The history of everyone who talked to the agent, using WP_List_Table: filters (All, Waiting,
 * Followed up), search, a date range, and links to Trash and Banned visitors.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Include the calls list table class if not already loaded
require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-calls-list-table.php';

// View parameter is read-only routing (which view to show), validated against allowlist below.
$current_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- search params read below.
$is_trash_view    = ( 'trash' === $current_view );
$is_banned_view   = ( 'banned' === $current_view );
$is_waiting_view  = ( 'waiting' === $current_view );
$is_followed_view = ( 'followed' === $current_view );
// Old Dashboard and email links to the leads view land on All, narrowed to qualified leads.
$is_leads_view    = ( 'leads' === $current_view );
$is_history_view  = ! $is_trash_view && ! $is_banned_view;

// One person's conversations (#631): ?person=<conversation id> narrows the history to everyone with that
// conversation's email or phone, the rule behind "Their N other conversations". The id, not the
// address, travels in the link, so no contact details land in the URL.
$person_id   = isset( $_GET['person'] ) ? absint( wp_unslash( $_GET['person'] ) ) : 0;
$person_call = ( $person_id && $is_history_view ) ? SiteStaffr_Call_Manager::get_call_by_id( $person_id ) : null;
$person_args = ( $person_call && SiteStaffr_Call_Manager::person_match( $person_call ) ) ? array( 'person' => $person_call ) : array();

// Create the appropriate list table instance
if ( $is_trash_view ) {
    $calls_list_table = new SiteStaffr_Calls_List_Table( array( 'trash' => true ) );
} elseif ( $is_leads_view ) {
    $calls_list_table = new SiteStaffr_Calls_List_Table( array( 'leads' => true ) + $person_args );
} elseif ( $is_waiting_view ) {
    $calls_list_table = new SiteStaffr_Calls_List_Table( array( 'waiting' => true ) + $person_args );
} elseif ( $is_followed_view ) {
    $calls_list_table = new SiteStaffr_Calls_List_Table( array( 'followed' => true ) + $person_args );
} else {
    $calls_list_table = new SiteStaffr_Calls_List_Table( $person_args );
}
$calls_list_table->prepare_items();

// Waiting N is the same count as ever: conversations that left a phone or email and nobody followed up.
$trash_count   = SiteStaffr_Call_Manager::get_trash_count();
$unread_count  = SiteStaffr_Call_Manager::get_calls_count( array( 'is_read' => 0 ) );
$waiting_count = SiteStaffr_Call_Manager::get_calls_count( array( 'handled' => 0, 'has_contact' => true, 'is_test_call' => 0 ) );

$current_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$current_date   = isset( $_GET['filter_date'] ) ? sanitize_key( wp_unslash( $_GET['filter_date'] ) ) : '';
// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing

// View URLs (server-side) with the view nonce; a pill keeps the search and the date range.
$base_url   = admin_url( 'admin.php?page=sitestaffr' );
$keep_args  = array_filter( array( 's' => $current_search, 'filter_date' => $current_date, 'person' => $person_args ? $person_id : 0 ) );
$pill_url   = function ( $view ) use ( $base_url, $keep_args ) {
    return wp_nonce_url( add_query_arg( array_merge( array( 'view' => $view ), $keep_args ), $base_url ), 'sitestaffr_view' );
};
$all_url    = wp_nonce_url( add_query_arg( 'view', 'all', $base_url ), 'sitestaffr_view' );
$trash_url  = wp_nonce_url( add_query_arg( 'view', 'trash', $base_url ), 'sitestaffr_view' );
$banned_url = wp_nonce_url( add_query_arg( 'view', 'banned', $base_url ), 'sitestaffr_view' );
?>

<div class="wrap sitestaffr-wrap sitestaffr-calls-list-page">
    <div class="sitestaffr-calls-page-wrapper">
        <?php
        $sitestaffr_page_title = __( 'Conversations', 'sitestaffr' );
        $sitestaffr_page_intro = __( 'Everyone who talked to your agent or sent a form, newest first', 'sitestaffr' );
        if ( $is_trash_view ) {
            $sitestaffr_page_intro = __( 'Conversations you moved to Trash. Restore one, or delete it for good.', 'sitestaffr' );
        } elseif ( $is_banned_view ) {
            $sitestaffr_page_intro = __( 'Visitors you banned can no longer start a conversation.', 'sitestaffr' );
        } elseif ( class_exists( 'SiteStaffr_Leads' ) ) {
            // No export of every conversation exists; the leads export is the one to offer.
            $sitestaffr_page_action_url   = SiteStaffr_Leads::get_csv_url();
            $sitestaffr_page_action_label = __( 'Export leads CSV', 'sitestaffr' );
        }
        include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
        ?>

    <?php
    // Display admin notices from nonce-verified redirects.
    if ( isset( $_GET['message'], $_GET['_wpnonce'] )
        && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'sitestaffr_admin_notice' )
    ) {
        $message = sanitize_key( wp_unslash( $_GET['message'] ) );
        $notice_messages = array(
            'trashed'                  => __( 'Conversation moved to trash.', 'sitestaffr' ),
            'restored'                 => __( 'Conversation restored.', 'sitestaffr' ),
            'permanently_deleted'      => __( 'Conversation permanently deleted.', 'sitestaffr' ),
            'trash_emptied'            => __( 'Trash emptied.', 'sitestaffr' ),
            'all_marked_read'          => __( 'All conversations marked as read.', 'sitestaffr' ),
            'bulk_restored'            => __( 'Selected conversations restored.', 'sitestaffr' ),
            'bulk_permanently_deleted' => __( 'Selected conversations permanently deleted.', 'sitestaffr' ),
            'unbanned'                 => __( 'Ban removed.', 'sitestaffr' ),
            'sf_retried'               => __( 'Lead synced to Salesforce.', 'sitestaffr' ),
        );

        $error_messages = array(
            'sf_retry_failed'  => __( 'Could not sync the lead to Salesforce. Check the connection under Settings → Integrations, then try again.', 'sitestaffr' ),
            'sf_retry_refused' => __( 'Salesforce refused this lead. The reason is on the conversation.', 'sitestaffr' ),
        );

        $warning_messages = array(
            'sf_retry_queued'  => __( 'Salesforce did not take the lead yet. SiteStaffr will try again on its own.', 'sitestaffr' ),
            'sf_retry_pending' => __( 'Salesforce has not confirmed the lead yet. Wait a few minutes before you retry, so it is not sent twice.', 'sitestaffr' ),
        );

        if ( isset( $notice_messages[ $message ] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notice_messages[ $message ] ) . '</p></div>';
        } elseif ( isset( $warning_messages[ $message ] ) ) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $warning_messages[ $message ] ) . '</p></div>';
        } elseif ( isset( $error_messages[ $message ] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error_messages[ $message ] ) . '</p></div>';
        }
    }
    ?>

    <?php if ( $is_history_view ) : ?>
    <!-- Search and date range -->
    <form method="get" class="sitestaffr-history-toolbar" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
        <input type="hidden" name="page" value="<?php echo esc_attr( 'sitestaffr' ); ?>" />
        <input type="hidden" name="view" value="<?php echo esc_attr( $current_view ); ?>" />
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'sitestaffr_view' ) ); ?>" />
        <?php if ( $person_args ) : ?>
        <input type="hidden" name="person" value="<?php echo esc_attr( $person_id ); ?>" />
        <?php endif; ?>
        <label class="sitestaffr-history-search">
            <span class="dashicons dashicons-search" aria-hidden="true"></span>
            <input type="search" name="s" value="<?php echo esc_attr( $current_search ); ?>" placeholder="<?php echo esc_attr__( 'Search names, numbers, emails and what was said', 'sitestaffr' ); ?>" aria-label="<?php echo esc_attr__( 'Search conversations', 'sitestaffr' ); ?>" />
        </label>
        <select name="filter_date" id="sitestaffr-filter-date" aria-label="<?php echo esc_attr__( 'Date range', 'sitestaffr' ); ?>">
            <option value=""><?php esc_html_e( 'All time', 'sitestaffr' ); ?></option>
            <option value="7days" <?php selected( $current_date, '7days' ); ?>><?php esc_html_e( 'Last 7 days', 'sitestaffr' ); ?></option>
            <option value="30days" <?php selected( $current_date, '30days' ); ?>><?php esc_html_e( 'Last 30 days', 'sitestaffr' ); ?></option>
        </select>
        <button type="submit" class="screen-reader-text"><?php esc_html_e( 'Search', 'sitestaffr' ); ?></button>
    </form>

    <!-- Filters -->
    <nav class="sitestaffr-history-pills" aria-label="<?php echo esc_attr__( 'Filter conversations', 'sitestaffr' ); ?>">
        <a href="<?php echo esc_url( $pill_url( 'all' ) ); ?>" class="<?php echo ( ! $is_waiting_view && ! $is_followed_view ) ? 'is-on' : ''; ?>"<?php echo ( ! $is_waiting_view && ! $is_followed_view ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'sitestaffr' ); ?></a>
        <a href="<?php echo esc_url( $pill_url( 'waiting' ) ); ?>" class="<?php echo $is_waiting_view ? 'is-on' : ''; ?>"<?php echo $is_waiting_view ? ' aria-current="page"' : ''; ?>>
            <?php esc_html_e( 'Waiting', 'sitestaffr' ); ?>
            <?php if ( $waiting_count > 0 ) : ?>
                <?php echo esc_html( $waiting_count ); ?>
            <?php endif; ?>
        </a>
        <a href="<?php echo esc_url( $pill_url( 'followed' ) ); ?>" class="<?php echo $is_followed_view ? 'is-on' : ''; ?>"<?php echo $is_followed_view ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Followed up', 'sitestaffr' ); ?></a>
    </nav>
    <?php if ( $person_args ) : ?>
    <p class="sitestaffr-history-note">
        <?php
        $person_label = '';
        foreach ( array( 'lead_name', 'lead_email', 'lead_phone' ) as $person_field ) {
            if ( '' === $person_label && isset( $person_call->$person_field ) ) {
                $person_label = trim( (string) $person_call->$person_field );
            }
        }
        /* translators: %s: the visitor's name, or their email or phone when no name was given. */
        echo esc_html( sprintf( __( 'Showing conversations with %s.', 'sitestaffr' ), $person_label ) );
        ?>
        <a href="<?php echo esc_url( $all_url ); ?>"><?php esc_html_e( 'Show every conversation', 'sitestaffr' ); ?></a>
    </p>
    <?php endif; ?>
    <?php if ( $is_leads_view ) : ?>
    <p class="sitestaffr-history-note">
        <?php esc_html_e( 'Showing qualified leads only.', 'sitestaffr' ); ?>
        <a href="<?php echo esc_url( $all_url ); ?>"><?php esc_html_e( 'Show every conversation', 'sitestaffr' ); ?></a>
    </p>
    <?php endif; ?>

    <?php $calls_list_table->display_inbox(); ?>

    <div class="sitestaffr-history-foot">
        <span class="sitestaffr-history-pager"><?php echo wp_kses( $calls_list_table->pager(), array( 'a' => array( 'href' => array() ) ) ); ?></span>
        <span class="sitestaffr-history-links">
            <?php if ( $unread_count > 0 ) : ?>
            <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'mark_all_read', 'call_id' => 0, 'view' => 'all' ), $base_url ), 'sitestaffr_mark_all_read' ) ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><?php esc_html_e( 'Mark all as read', 'sitestaffr' ); ?></a>
            <?php endif; ?>
            <a href="<?php echo esc_url( $trash_url ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Trash', 'sitestaffr' ); ?></a>
            <a href="<?php echo esc_url( $banned_url ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><?php esc_html_e( 'Banned visitors', 'sitestaffr' ); ?></a>
        </span>
    </div>

    <?php else : ?>
    <!-- Trash and Banned visitors: the same page, with a way back -->
    <div class="sitestaffr-subhead">
        <a href="<?php echo esc_url( $all_url ); ?>" class="sitestaffr-back-link">
            <span class="dashicons dashicons-arrow-left-alt" aria-hidden="true"></span><?php esc_html_e( 'Every conversation', 'sitestaffr' ); ?>
        </a>
        <?php if ( $is_trash_view && $trash_count > 0 ) : ?>
        <?php
        $empty_trash_url = wp_nonce_url(
            add_query_arg( array(
                'action'  => 'empty_trash',
                'call_id' => 0,
                'view'    => 'trash',
            ), $base_url ),
            'sitestaffr_empty_trash'
        );
        ?>
        <a href="<?php echo esc_url( $empty_trash_url ); ?>" class="button sitestaffr-tab-empty-trash" data-sitestaffr-confirm="<?php echo esc_attr__( 'Are you sure you want to permanently delete all conversations in the trash? This cannot be undone.', 'sitestaffr' ); ?>" data-sitestaffr-confirm-danger>
            <?php echo esc_html__( 'Empty Trash', 'sitestaffr' ); ?>
        </a>
        <?php endif; ?>
        <?php if ( $is_banned_view ) : ?>
        <button type="button" class="button button-primary sitestaffr-ban-btn sitestaffr-tab-ban" id="sitestaffr-tab-ban-btn">
            <span class="dashicons dashicons-plus-alt" aria-hidden="true"></span>
            <?php echo esc_html__( 'Ban User', 'sitestaffr' ); ?>
        </button>
        <?php endif; ?>
    </div>

    <?php if ( $is_trash_view ) : ?>
    <div id="tab-content-trash" class="sitestaffr-history-card">
        <form method="post" id="sitestaffr-trash-list-form">
            <?php
            echo '<input type="hidden" name="page" value="' . esc_attr( 'sitestaffr' ) . '" />';
            echo '<input type="hidden" name="view" value="' . esc_attr( 'trash' ) . '" />';
            $calls_list_table->display();
            ?>
        </form>
    </div><!-- #tab-content-trash -->
    <?php else : ?>
    <!-- Banned visitors (server-rendered WP_List_Table like its siblings) -->
    <div id="tab-content-banned-numbers" class="sitestaffr-history-card">
        <?php
        $banned_list_table = new SiteStaffr_Banned_List_Table();
        $banned_list_table->prepare_items();
        $banned_list_table->display();
        ?>
    </div><!-- #tab-content-banned-numbers -->
    <?php endif; ?>
    <?php endif; ?>

    </div><!-- .sitestaffr-calls-page-wrapper -->
</div><!-- .wrap -->

<?php if ( $is_banned_view ) : ?>
<!-- Ban User Modal (outside .wrap to avoid WordPress admin containment) -->
<div id="sitestaffr-ban-modal" class="sitestaffr-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-ban-modal-title" aria-hidden="true" style="display: none;">
    <div class="sitestaffr-modal" role="document">

        <!-- Modal Header -->
        <div class="sitestaffr-modal-header">
            <h2 id="sitestaffr-ban-modal-title"><?php echo esc_html__( 'Ban User', 'sitestaffr' ); ?></h2>
            <button type="button" class="sitestaffr-modal-close" id="sitestaffr-close-ban-modal" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="sitestaffr-modal-body">

            <!-- Identifier Field -->
            <div class="sitestaffr-form-field">
                <label for="sitestaffr-ban-phone">
                    <?php echo esc_html__( 'Identifier', 'sitestaffr' ); ?>
                    <span class="required">*</span>
                </label>
                <input
                    type="text"
                    id="sitestaffr-ban-phone"
                    class="regular-text"
                    placeholder="<?php echo esc_attr__( 'IP, phone, or visitor identifier', 'sitestaffr' ); ?>"
                    required
                />
                <p class="description">
                    <?php echo esc_html__( 'Enter an IP, phone number, or visitor identifier.', 'sitestaffr' ); ?>
                </p>
                <p id="sitestaffr-ban-phone-error" class="sitestaffr-error-message" style="display: none;"></p>
            </div>

            <!-- Reason Field -->
            <div class="sitestaffr-form-field">
                <label for="sitestaffr-ban-reason">
                    <?php echo esc_html__( 'Reason (optional)', 'sitestaffr' ); ?>
                </label>
                <textarea
                    id="sitestaffr-ban-reason"
                    class="large-text"
                    rows="3"
                    placeholder="<?php echo esc_attr__( 'e.g., Spam visitor, Harassment, etc.', 'sitestaffr' ); ?>"
                ></textarea>
                <p class="description">
                    <?php echo esc_html__( 'Optional: Provide a reason for banning this user.', 'sitestaffr' ); ?>
                </p>
            </div>

        </div>

        <!-- Modal Footer -->
        <div class="sitestaffr-modal-footer">
            <button type="button" class="button" id="sitestaffr-cancel-ban">
                <?php echo esc_html__( 'Cancel', 'sitestaffr' ); ?>
            </button>
            <button type="button" class="button button-primary sitestaffr-ban-submit-btn" id="sitestaffr-submit-ban">
                <span class="dashicons dashicons-shield" aria-hidden="true"></span>
                <?php echo esc_html__( 'Ban User', 'sitestaffr' ); ?>
            </button>
        </div>

    </div>
</div>
<?php endif; ?>

<?php // Banned visitors JS is enqueued via class-sitestaffr-admin.php. ?>

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
