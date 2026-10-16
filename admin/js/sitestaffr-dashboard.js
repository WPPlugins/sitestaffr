/**
 * SiteStaffr Dashboard Page JavaScript
 *
 * Handles the Follow-ups "Followed up" button and its Undo note,
 * conversation row navigation, and the plan alert banner dismiss.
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

        // ====================================================================
        // NEEDS YOUR ATTENTION - Follow-ups are always open
        // ====================================================================

        var $newCallsSection = $('#sitestaffr-new-calls-section');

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

        // ====================================================================
        // CONVERSATION ROWS - click navigates to detail
        // ====================================================================

        $(document).on('click', '.sitestaffr-call-item', function(e) {
            // Buttons (Followed up) and links (tel:/mailto:) handle themselves.
            if ($(e.target).is('button, a') || $(e.target).closest('button, a').length) {
                return;
            }
            var url = $(this).data('call-url');
            if (url) {
                window.location.href = url;
            }
        });

        // ====================================================================
        // ACTIVITY - brief-conversations group expand/collapse
        // ====================================================================

        $(document).on('click', '.sitestaffr-brief-toggle', function() {
            var $toggle = $(this);
            var $items  = $toggle.siblings('.sitestaffr-brief-items');
            var expanding = $items.is('[hidden]');
            if (expanding) {
                $items.removeAttr('hidden');
            } else {
                $items.attr('hidden', 'hidden');
            }
            $toggle.attr('aria-expanded', expanding ? 'true' : 'false');
            $toggle.find('.dashicons-arrow-down-alt2, .dashicons-arrow-up-alt2')
                .toggleClass('dashicons-arrow-down-alt2', !expanding)
                .toggleClass('dashicons-arrow-up-alt2', expanding);
        });

        // ====================================================================
        // FOLLOW-UPS - inline "Followed up" (sets the handled flag; distinct
        // from read/viewed so opening a transcript never clears a follow-up)
        // ====================================================================

        function showError(message) {
            if (window.SiteStaffrModal && window.SiteStaffrModal.alertDialog) {
                window.SiteStaffrModal.alertDialog({ message: message });
            } else {
                window.alert(message);
            }
        }

        // Keeps the header count in step with the slips still showing; at zero the
        // count badge is hidden by CSS (.is-clear).
        function refreshFollowUpCount() {
            var remaining = $('.sitestaffr-attention-list .sitestaffr-slip:visible').length;
            $('.sitestaffr-new-calls-count').text(remaining);
            $newCallsSection.toggleClass('is-clear', remaining === 0);
        }

        $(document).on('click', '.sitestaffr-attention-mark-read', function(e) {
            e.preventDefault();
            e.stopPropagation();

            var $button = $(this);
            var callId  = $button.data('call-id');
            var $row    = $button.closest('.sitestaffr-slip');

            $button.prop('disabled', true);

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sitestaffr_mark_call_handled',
                    call_id: callId,
                    nonce: d.nonces.ajax
                },
                success: function(response) {
                    if (!response.success) {
                        showError(d.i18n.errorMarkRead);
                        $button.prop('disabled', false);
                        return;
                    }
                    // Leave a one-line note with Undo instead of removing the slip.
                    // The note stays until the owner leaves the page; the server
                    // renders the clear bar on the next load.
                    var name  = $row.data('lead-name') || d.i18n.thisLead;
                    var parts = d.i18n.markedFollowedUp.split('%s');
                    var $text = $('<span></span>')
                        .append(document.createTextNode(parts[0]))
                        .append($('<strong></strong>').text(name))
                        .append(document.createTextNode(parts.slice(1).join('%s')));
                    var $note = $('<div class="sitestaffr-undo-note" role="status"></div>');
                    $note.append('<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>');
                    $note.append($text);
                    $note.append($('<button type="button" class="sitestaffr-undo-followed-up"></button>')
                        .append('<span class="dashicons dashicons-undo" aria-hidden="true"></span>')
                        .append(document.createTextNode(d.i18n.undo)));
                    $row.hide().after($note);
                    $button.prop('disabled', false);
                    refreshFollowUpCount();

                    $note.find('.sitestaffr-undo-followed-up').on('click', function() {
                        var $undo = $(this).prop('disabled', true);
                        $.post(ajaxurl, {
                            action: 'sitestaffr_mark_call_handled',
                            call_id: callId,
                            handled: 0,
                            nonce: d.nonces.ajax
                        }).done(function(res) {
                            if (res && res.success) {
                                $note.remove();
                                $row.show();
                                refreshFollowUpCount();
                            } else {
                                showError(d.i18n.undoError);
                                $undo.prop('disabled', false);
                            }
                        }).fail(function() {
                            showError(d.i18n.undoError);
                            $undo.prop('disabled', false);
                        });
                    });
                },
                error: function() {
                    showError(d.i18n.connectionError);
                    $button.prop('disabled', false);
                }
            });
        });

    }); // end ready

})(jQuery);
