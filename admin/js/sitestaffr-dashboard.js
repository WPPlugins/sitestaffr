/**
 * SiteStaffr Dashboard Page JavaScript
 *
 * Handles the plan alert banner dismiss, the low page-coverage dismiss and the
 * WordPress.org review ask. The report card itself is server-rendered; the
 * period switch is plain links. "Followed up" lives on the conversation page
 * (sitestaffr-call-detail-followed-up.js).
 *
 * Data provided via wp_localize_script as window.sitestaffrDashboardData.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.2.3
 */

(function($) {
    'use strict';

    var d = window.sitestaffrDashboardData;
    if (!d) {
        return;
    }

    $(document).ready(function() {

        // Follow-ups can no longer be collapsed. Drop the old per-browser flag so it
        // cannot linger.
        try { localStorage.removeItem('sitestaffr_new_calls_expanded'); } catch (e) {}

        // ====================================================================
        // PLAN ALERT BANNER DISMISS
        // ====================================================================

        $('.sitestaffr-plan-alert-dismiss').on('click', function() {
            $(this).closest('.sitestaffr-plan-alert-banner').hide();
        });

        // Low page-coverage row (#300). Stored server-side at the current unread count,
        // so it returns only if more pages go unread. Hide first: a failed save costs
        // one more appearance on the next load, which is harmless.
        $('.sitestaffr-coverage-nudge-dismiss').on('click', function() {
            $(this).closest('#sitestaffr-coverage-nudge').hide();
            $.post(ajaxurl, {
                action: 'sitestaffr_dismiss_coverage_nudge',
                nonce: d.nonces.ajax
            });
        });

        // WordPress.org review ask (#352). The review link opens WP.org in a new tab
        // by itself; every choice hides the card and is stored server-side.
        $('.sitestaffr-review-ask-choice').on('click', function() {
            $('#sitestaffr-review-ask').hide();
            $.post(ajaxurl, {
                action: 'sitestaffr_review_ask_respond',
                choice: $(this).data('choice'),
                nonce: d.nonces.ajax
            });
        });

    }); // end ready

})(jQuery);
