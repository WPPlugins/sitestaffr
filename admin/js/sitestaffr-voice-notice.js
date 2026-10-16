/**
 * SiteStaffr "voice minutes used up" notice — remember the close.
 *
 * Core adds the X (.notice-dismiss) after load and only hides the notice;
 * this records the close so show_minutes_exhausted_notice() stops showing it
 * until minutes are available again.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.59.5
 */

(function($) {
    'use strict';

    var data = window.sitestaffrVoiceNotice;
    if (!data) {
        return;
    }

    $(document).on('click', '#sitestaffr-voice-exhausted-notice .notice-dismiss', function() {
        $.post(data.ajaxUrl, {
            action: 'sitestaffr_dismiss_voice_exhausted_notice',
            nonce: data.nonce
        });
    });
})(jQuery);
