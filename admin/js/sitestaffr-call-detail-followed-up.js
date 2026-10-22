/* Conversation page: Followed up / Undo (plugin #438). Uses the existing handled flag. */
(function ($) {
    'use strict';
    var d = window.sitestaffrFollowedUpData || {};

    function showError(message) {
        if (window.SiteStaffrModal && window.SiteStaffrModal.alertDialog) {
            window.SiteStaffrModal.alertDialog({ message: message });
        } else {
            window.alert(message);
        }
    }

    $(document).on('click', '.sitestaffr-detail-followed-up', function () {
        var $btn = $(this);
        var done = $btn.hasClass('is-done');
        $btn.prop('disabled', true);
        $.post(window.ajaxurl, {
            action: 'sitestaffr_mark_call_handled',
            call_id: $btn.data('call-id'),
            handled: done ? 0 : 1,
            nonce: d.nonce
        }).done(function (res) {
            if (res && res.success) {
                $btn.toggleClass('is-done', !done).attr('aria-pressed', !done ? 'true' : 'false');
                $btn.find('.sitestaffr-detail-followed-up-label').text(!done ? d.i18n.done : d.i18n.mark);
                // The "Waiting since" chip goes while it is followed up, and returns on Undo.
                $('.sitestaffr-detail-waiting').prop('hidden', !done);
            } else {
                showError(d.i18n.error);
            }
        }).fail(function () {
            showError(d.i18n.error);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
})(jQuery);
