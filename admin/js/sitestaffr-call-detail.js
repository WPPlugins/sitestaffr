/**
 * SiteStaffr Call Detail Page JavaScript
 *
 * Handles session ID copy, ban IP, mark unread, delete call,
 * copy recap / transcript / share link, and the report a problem modal.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.2.3
 */

(function($) {
    'use strict';
    // jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
    var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

    var d = window.sitestaffrCallDetailData;
    if (!d) {
        return;
    }

    $(document).ready(function() {

        // Click to copy Session ID
        $('.sitestaffr-call-sid-code').on('click', function() {
            var $code = $(this);
            var callSid = $code.text();
            var originalText = callSid;

            // Copy to clipboard
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(callSid).then(function() {
                    $code.text(d.i18n.copied);
                    $code.css('background-color', '#00a32a');
                    $code.css('color', '#fff');

                    setTimeout(function() {
                        $code.text(originalText);
                        $code.css('background-color', '');
                        $code.css('color', '');
                    }, 2000);
                }).catch(function(err) {
                    console.error('SiteStaffr: Failed to copy Session ID:', err);
                });
            } else {
                // Fallback for older browsers
                var tempInput = $('<input>');
                $('body').append(tempInput);
                tempInput.val(callSid).select();
                try {
                    document.execCommand('copy');
                    $code.text(d.i18n.copied);
                    $code.css('background-color', '#00a32a');
                    $code.css('color', '#fff');

                    setTimeout(function() {
                        $code.text(originalText);
                        $code.css('background-color', '');
                        $code.css('color', '');
                    }, 2000);
                } catch (err) {
                    console.error('SiteStaffr: Failed to copy Session ID:', err);
                }
                tempInput.remove();
            }
        });

        // Ban IP button
        $('.sitestaffr-ban-ip-btn').on('click', async function() {
            var $btn = $(this);
            var identifier = String($btn.data('identifier') || '').trim();
            var visitorId = String($btn.data('visitor-id') || '').trim();
            var callId = String($btn.data('call-id') || '').trim();
            if (!identifier && !visitorId) {
                return;
            }

            // With a device ID the ban covers the device (and the IP when there is one); without it, the IP only.
            var banOk = await window.SiteStaffrModal.confirm({
                message: (visitorId ? d.i18n.confirmBanVisitor : d.i18n.confirmBan.replace('%s', function () { return identifier; }))
                    + ($btn.data('ban-contacts') ? ' ' + d.i18n.banContacts.replace('%s', function () { return String($btn.data('ban-contacts')); }) : ''),
                danger: true
            });
            if (!banOk) {
                return;
            }

            // The button is an icon with a name; only the name changes while the ban runs.
            var $label = $btn.find('.sitestaffr-rail-label');
            var originalText = $label.text();
            $btn.prop('disabled', true);
            $label.text(d.i18n.banning);

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sitestaffr_ban_visitor',
                    identifier: identifier,
                    visitor_id: visitorId,
                    call_id: callId,
                    reason: 'Banned from conversation details (Conversation #' + callId + ')',
                    nonce: d.banNonce
                }
            }).done(function(response) {
                var isSuccess = !!(response && response.success);
                var message = isSuccess
                    ? (visitorId ? d.i18n.banVisitorSuccess : d.i18n.banSuccess) + (response.data && response.data.notice ? ' ' + response.data.notice : '')
                    : ((response && response.data && response.data.message) ? response.data.message : d.i18n.banFailed);

                var noticeClass = isSuccess ? 'notice-success' : 'notice-error';
                $('#sitestaffr-call-detail-notice-anchor').after(
                    $('<div class="notice ' + noticeClass + ' is-dismissible"><p></p></div>').find('p').text(message).end()
                );

                if (isSuccess) {
                    // The same "Visitor banned" icon the page renders for an already-banned visitor.
                    $btn.removeClass('sitestaffr-ban-ip-btn').addClass('sitestaffr-rail-banned')
                        .prop('disabled', false).attr({ 'aria-disabled': 'true', 'aria-label': d.i18n.visitorBanned })
                        .off('click').removeData();
                    $label.text(d.i18n.visitorBanned);
                } else {
                    $btn.prop('disabled', false);
                    $label.text(originalText);
                }
            }).fail(function() {
                $('#sitestaffr-call-detail-notice-anchor').after(
                    $('<div class="notice notice-error is-dismissible"><p>' + d.i18n.banFailedRetry + '</p></div>')
                );
                $btn.prop('disabled', false);
                $label.text(originalText);
            });
        });

        // Mark as unread
        $('.sitestaffr-action-unread').on('click', function() {
            var $btn = $(this);
            var callId = String($btn.data('call-id') || '').trim();
            if (!callId) return;

            $btn.prop('disabled', true);
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sitestaffr_mark_call_unread',
                    call_id: callId,
                    nonce: d.ajaxNonce
                }
            }).done(function(response) {
                if (response && response.success) {
                    window.location.href = d.callsListUrl;
                } else {
                    $btn.prop('disabled', false);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
            });
        });

        // Move to trash
        $('.sitestaffr-action-delete').on('click', async function() {
            var $btn = $(this);
            var callId = String($btn.data('call-id') || '').trim();
            if (!callId) return;

            var trashOk = await window.SiteStaffrModal.confirm({
                message: d.i18n.confirmDelete
            });
            if (!trashOk) {
                return;
            }

            $btn.prop('disabled', true);
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sitestaffr_delete_call',
                    call_id: callId,
                    nonce: d.ajaxNonce
                }
            }).done(function(response) {
                if (response && response.success) {
                    window.location.href = d.dashboardUrl;
                } else {
                    var msg = (response && response.data && response.data.message) ? response.data.message : d.i18n.deleteFailed;
                    $('#sitestaffr-call-detail-notice-anchor').after(
                        $('<div class="notice notice-error is-dismissible"><p></p></div>').find('p').text(msg).end()
                    );
                    $btn.prop('disabled', false);
                }
            }).fail(function() {
                $('#sitestaffr-call-detail-notice-anchor').after(
                    $('<div class="notice notice-error is-dismissible"><p>' + d.i18n.deleteFailedRetry + '</p></div>')
                );
                $btn.prop('disabled', false);
            });
        });

        // Report Issue modal — chrome (Esc, backdrop, close X, focus trap,
        // focus-return) comes from the shared component.
        var $reportModal = $('#sitestaffr-report-issue-modal');
        var reportController = $reportModal.length && window.SiteStaffrModal
            ? window.SiteStaffrModal.enhance($reportModal[0], {
                onOpen: function() {
                    $('#sitestaffr-report-issue-type').val('');
                    $('#sitestaffr-report-issue-note').val('');
                    $('#sitestaffr-report-issue-include-link').prop('checked', true);
                    $('.sitestaffr-report-issue-error').hide().text('');
                    $('.sitestaffr-report-issue-submit').prop('disabled', false).text(d.i18n.submitReport);
                }
            })
            : null;

        function closeReportModal() {
            if (reportController) {
                reportController.close();
            }
        }

        $('.sitestaffr-action-report').on('click', function() {
            if (reportController) {
                reportController.open();
            }
        });

        $reportModal.on('click', '.sitestaffr-modal-cancel', function() {
            closeReportModal();
        });

        $('.sitestaffr-report-issue-submit').on('click', function() {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;
            var issueType = $('#sitestaffr-report-issue-type').val();
            var note = $('#sitestaffr-report-issue-note').val();
            var $error = $('.sitestaffr-report-issue-error');

            if (!issueType) {
                $error.text(d.i18n.selectIssueType).show();
                return;
            }

            $error.hide();
            $btn.prop('disabled', true).text(d.i18n.submitting);

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sitestaffr_report_issue',
                    call_id: String($('.sitestaffr-action-report').data('call-id') || '').trim(),
                    issue_type: issueType,
                    note: note,
                    include_link: $('#sitestaffr-report-issue-include-link').is(':checked') ? '1' : '0',
                    nonce: d.ajaxNonce
                }
            }).done(function(response) {
                if (response && response.success) {
                    closeReportModal();
                    $('#sitestaffr-call-detail-notice-anchor').after(
                        $('<div class="notice notice-success is-dismissible"><p></p></div>').find('p').text(response.data.message).end()
                    );
                } else {
                    var msg = (response && response.data && response.data.message) ? response.data.message : d.i18n.reportFailed;
                    $error.text(msg).show();
                    $btn.prop('disabled', false).text(d.i18n.submitReport);
                }
            }).fail(function() {
                $error.text(d.i18n.reportFailed).show();
                $btn.prop('disabled', false).text(d.i18n.submitReport);
            });
        });

        // Copy text to the clipboard and say so on the button for a moment. Every copy button is an
        // icon, so it shows a check and is renamed "Copied" instead, and keeps its size.
        function copyWithFeedback($btn, text) {
            if (!text || !navigator.clipboard) return;
            navigator.clipboard.writeText(text).then(function() {
                var $icon = $btn.find('.dashicons');
                var iconClass = ($icon.attr('class') || '').match(/dashicons-(?!yes\b)[\w-]+/);
                var label = $btn.attr('aria-label');
                var $name = $btn.find('.sitestaffr-rail-label');
                var name = $name.text();
                var shortName = $name.attr('data-short');
                if (iconClass) $icon.removeClass(iconClass[0]).addClass('dashicons-yes');
                $btn.attr('aria-label', d.i18n.copied);
                $name.text(d.i18n.copied);
                if (shortName) $name.attr('data-short', d.i18n.copied);
                setTimeout(function() {
                    if (iconClass) $icon.removeClass('dashicons-yes').addClass(iconClass[0]);
                    $btn.attr('aria-label', label);
                    $name.text(name);
                    if (shortName) $name.attr('data-short', shortName);
                }, 1500);
            }).catch(function() {});
        }

        // On a phone the actions are a bar along the bottom, and More opens the four rare ones above
        // it. Elsewhere More is hidden and every action is always in the strip.
        var $rail = $('.sitestaffr-rail');
        var $more = $rail.find('.sitestaffr-rail-more');
        function setMoreOpen(open) {
            $rail.toggleClass('is-open', open);
            $more.attr('aria-expanded', open ? 'true' : 'false');
        }
        $more.on('click', function() {
            var open = !$rail.hasClass('is-open');
            setMoreOpen(open);
            if (open) {
                $rail.find('.sitestaffr-rail-quiet .sitestaffr-rail-btn').first().trigger('focus');
            }
        });
        $rail.on('click', '.sitestaffr-rail-quiet .sitestaffr-rail-btn', function() {
            setMoreOpen(false);
        });
        $(document).on('click', function(e) {
            if ($rail.hasClass('is-open') && !$(e.target).closest('.sitestaffr-rail').length) {
                setMoreOpen(false);
            }
        }).on('keydown', function(e) {
            if ('Escape' === e.key && $rail.hasClass('is-open')) {
                setMoreOpen(false);
                $more.trigger('focus');
            }
        });

        // Copy the name, company, phone and email shown on the person card, one per line.
        $('.sitestaffr-copy-person-btn').on('click', function() {
            var lines = [];
            var $name = $('.sitestaffr-pp-name');
            if ($name.length && !$name.hasClass('is-unnamed')) {
                lines.push(ssTrim($name.text()));
            }
            lines.push(ssTrim($('.sitestaffr-pp-org').text()));
            $('.sitestaffr-pp-reach .sitestaffr-pp-reach-label').each(function() {
                lines.push(ssTrim($(this).text()));
            });
            copyWithFeedback($(this), lines.filter(Boolean).join('\n'));
        });

        // Copy the shareable transcript link (the tokenized viewer page).
        $('.sitestaffr-action-share').on('click', function() {
            copyWithFeedback($(this), String($(this).data('share-url') || ''));
        });

        // Copy the recap as plain text. A form lead's answers copy as "Question: answer" lines.
        $('.sitestaffr-copy-recap-btn').on('click', function() {
            var $answers = $('.sitestaffr-summary-body .sitestaffr-answers > div, .sitestaffr-summary-body .sitestaffr-answers-tick');
            if ($answers.length) {
                copyWithFeedback($(this), $answers.map(function() {
                    var $dt = $(this).children('dt');
                    if (!$dt.length) {
                        return ssTrim($(this).text());
                    }
                    var $dd = $(this).children('dd').clone();
                    $dd.find('br').replaceWith('\n');
                    return ssTrim($dt.text()) + ': ' + ssTrim($dd.text());
                }).get().join('\n'));
                return;
            }
            copyWithFeedback($(this), $('.sitestaffr-summary-body').text().replace(/\n{3,}/g, '\n\n').trim());
        });

        // Copy the transcript as plain text, one "Speaker (time): message" line per turn.
        $('.sitestaffr-copy-transcript-btn').on('click', function() {
            var lines = $('.sitestaffr-transcript-item').map(function() {
                var $item = $(this);
                var $body = $item.find('.sitestaffr-transcript-item-body').clone();
                $body.find('.sitestaffr-tv-sources').remove();
                return $item.find('.sitestaffr-transcript-speaker').text() + ' (' + $item.find('.sitestaffr-transcript-time').text() + '): ' + ssTrim($body.text());
            }).get();
            copyWithFeedback($(this), lines.join('\n'));
        });

        // Jump to the latest message in long transcripts
        $('.sitestaffr-jump-latest-btn').on('click', function() {
            var $items = $('.sitestaffr-transcript-item');
            if ($items.length) {
                $items.last()[0].scrollIntoView({ behavior: 'smooth', block: 'end' });
            }
        });
    });

})(jQuery);
