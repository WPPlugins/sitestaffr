/**
 * SiteStaffr Dashboard Page JavaScript
 *
 * Handles the plan alert banner dismiss, the low page-coverage dismiss, "Not needed"
 * on a coaching question and the WordPress.org review ask. The report card itself is server-rendered; the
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

        // "Not needed" on a coaching question (#473). Stored server-side for good, so the
        // question stays off the list even when visitors ask it again. Hide first, like the
        // coverage nudge; a failed save brings it back on the next load, which is harmless.
        $('.sitestaffr-rc-coach-dismiss').on('click', function() {
            var $row = $(this).closest('.sitestaffr-rc-coach');
            var $panel = $row.parent();
            $.post(ajaxurl, {
                action: 'sitestaffr_dismiss_coaching_question',
                question: $(this).data('question'),
                nonce: d.nonces.ajax
            });
            $row.remove();
            if (!$panel.find('.sitestaffr-rc-coach').length) {
                $panel.find('.sitestaffr-rc-coach-done').prop('hidden', false);
            }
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
