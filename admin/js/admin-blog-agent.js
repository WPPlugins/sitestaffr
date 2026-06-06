(function($) {
    'use strict';

    var BLOG_TAB_STORAGE_KEY = 'sitestaffr_blog_tab';
    var pollTimer = null;
    var currentJobId = null;
    var currentRowId = null;
    var currentImageGeneration = sitestaffrBlogData.settings && sitestaffrBlogData.settings.image_generation;

    function initBlogTabs() {
        var $tablist = $('.sitestaffr-blog-agent .sitestaffr-agent-tabs');
        if (!$tablist.length) return;

        var $tabs = $tablist.find('.sitestaffr-agent-tab');

        var saved = localStorage.getItem(BLOG_TAB_STORAGE_KEY);
        if (saved) {
            var $savedTab = $tabs.filter('[aria-controls="' + saved + '"]');
            if ($savedTab.length) {
                activateBlogTab($savedTab, $tabs);
            }
        }

        $tabs.on('click', function() {
            var $tab = $(this);
            activateBlogTab($tab, $tabs);
            localStorage.setItem(BLOG_TAB_STORAGE_KEY, $tab.attr('aria-controls'));
        });

        $tabs.on('keydown', function(e) {
            var index = $tabs.index(this);
            var newIndex = -1;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                newIndex = (index + 1) % $tabs.length;
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                newIndex = (index - 1 + $tabs.length) % $tabs.length;
            }
            if (newIndex >= 0) {
                e.preventDefault();
                $tabs.eq(newIndex).trigger('click').focus();
            }
        });
    }

    function activateBlogTab($tab, $allTabs) {
        $allTabs.each(function() {
            $(this).removeClass('is-active').attr({'aria-selected': 'false', 'tabindex': '-1'});
            $('#' + $(this).attr('aria-controls')).attr('hidden', true);
        });
        $tab.addClass('is-active').attr({'aria-selected': 'true', 'tabindex': '0'});
        $('#' + $tab.attr('aria-controls')).removeAttr('hidden');
    }

    function initGenerateForm() {
        $('#sitestaffr-blog-generate').on('click', function() {
            var topic = $('#sitestaffr-blog-topic').val().trim();
            var keyword = $('#sitestaffr-blog-keyword').val().trim();
            var imageGeneration = $('#sitestaffr-blog-run-image-gen').is(':checked');

            if ($(this).prop('disabled')) {
                return;
            }

            if (!topic) {
                alert(sitestaffrBlogData.i18n.topicRequired);
                $('#sitestaffr-blog-topic').focus();
                return;
            }

            currentImageGeneration = imageGeneration;

            var $btn = $(this);
            var $status = $('#sitestaffr-blog-generate-status');
            var $progress = $('#sitestaffr-blog-progress');

            $btn.prop('disabled', true);
            $status.text(sitestaffrBlogData.i18n.submitting).css('color', '#666');

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_generate_post',
                nonce: sitestaffrBlogData.nonces.blog,
                topic: topic,
                keyword: keyword,
                tone: $('#sitestaffr-blog-run-tone').val(),
                word_count_target: $('#sitestaffr-blog-run-wc-target').val(),
                language: $('#sitestaffr-blog-run-language').val(),
                image_generation: imageGeneration ? 1 : 0
            }, function(response) {
                if (response.success) {
                    currentJobId = response.data.job_id;
                    currentRowId = response.data.row_id;

                    $status.text('');
                    $('#sitestaffr-blog-form-content').fadeOut(200, function() {
                        $('#sitestaffr-blog-progress').show();
                        updateProgress(0, sitestaffrBlogData.i18n.starting);
                    });

                    refreshDrafts();
                    startPolling();
                } else {
                    $btn.prop('disabled', false);
                    $status.text(response.data?.message || sitestaffrBlogData.i18n.generateFailed).css('color', '#991b1b');
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $status.text(sitestaffrBlogData.i18n.generateFailed).css('color', '#991b1b');
            });
        });
    }

    function startPolling() {
        stopPolling();
        pollTimer = setInterval(function() {
            checkStatus();
        }, 7000);
    }

    function stopPolling() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function checkStatus() {
        if (!currentJobId || !currentRowId) {
            stopPolling();
            return;
        }

        $.post(ajaxurl, {
            action: 'sitestaffr_blog_check_status',
            nonce: sitestaffrBlogData.nonces.blog,
            job_id: currentJobId,
            row_id: currentRowId
        }, function(response) {
            if (response.success) {
                var data = response.data;

                if (data.status === 'complete') {
                    stopPolling();
                    updateProgress(100, sitestaffrBlogData.i18n.complete);

                    refreshDrafts();

                    // The draft + image are created by the signed webhook, but the
                    // poll now also carries the stored body HTML and the media-library
                    // image URL, so we can reopen the preview lightbox on completion.
                    setTimeout(function() {
                        if (data.edit_url) {
                            showCompletionMessage(data.title, data.edit_url, data.word_count, data.image_generation_failed);
                            openPreviewLightbox(data.title, data.preview_html, data.word_count, data.edit_url, data.image_generation_failed, data.featured_image);
                        } else {
                            resetForm();
                        }
                    }, 1000);
                } else if (data.status === 'generating') {
                    updateProgress(data.progress || 0, data.step || sitestaffrBlogData.i18n.generating);
                }
            } else {
                if (response.data?.status === 'failed') {
                    stopPolling();
                    updateProgress(0, '');
                    $('#sitestaffr-blog-progress').hide();
                    $('#sitestaffr-blog-generate').prop('disabled', false);
                    $('#sitestaffr-blog-generate-status')
                        .text(response.data?.message || sitestaffrBlogData.i18n.generateFailed)
                        .css('color', '#991b1b');
                }
            }
        }).fail(function() {
            stopPolling();
            resetForm();
            $('#sitestaffr-blog-generate-status')
                .text(sitestaffrBlogData.i18n.generateFailed)
                .css('color', '#991b1b');
        });
    }

    function getIconMap() {
        var imageGen = currentImageGeneration;

        if (imageGen) {
            return [
                { max: 19, icon: 'dashicons-welcome-learn-more' },
                { max: 54, icon: 'dashicons-edit-large' },
                { max: 69, icon: 'dashicons-tag' },
                { max: 89, icon: 'dashicons-art' },
                { max: 100, icon: 'dashicons-yes-alt' }
            ];
        }
        return [
            { max: 19, icon: 'dashicons-welcome-learn-more' },
            { max: 59, icon: 'dashicons-edit-large' },
            { max: 99, icon: 'dashicons-tag' },
            { max: 100, icon: 'dashicons-yes-alt' }
        ];
    }
    var CIRCLE_CIRCUMFERENCE = 2 * Math.PI * 60; // r=60 → 376.99

    function updateProgress(percent, step) {
        var offset = CIRCLE_CIRCUMFERENCE - (percent / 100) * CIRCLE_CIRCUMFERENCE;
        $('.sitestaffr-blog-progress-arc').css('stroke-dashoffset', offset);
        $('.sitestaffr-blog-progress-step').text(step);

        var $icon = $('.sitestaffr-blog-progress-icon');
        var iconMap = getIconMap();
        for (var i = 0; i < iconMap.length; i++) {
            if (percent <= iconMap[i].max) {
                $icon.attr('class', 'sitestaffr-blog-progress-icon dashicons ' + iconMap[i].icon);
                break;
            }
        }

        var $progress = $('#sitestaffr-blog-progress');
        if (percent >= 100) {
            $progress.addClass('is-complete');
        } else {
            $progress.removeClass('is-complete');
        }
    }

    function showCompletionMessage(title, editUrl, wordCount, imageGenFailed) {
        var msg = sitestaffrBlogData.i18n.postReady
            .replace('{title}', title)
            .replace('{words}', wordCount || '');
        var $status = $('#sitestaffr-blog-generate-status');
        var html = '<span style="color:#10b981;">' + $('<span>').text(msg).html() + '</span> ' +
            '<a href="' + editUrl + '" class="button button-small">' +
            sitestaffrBlogData.i18n.editDraft + '</a>';
        if (imageGenFailed) {
            html = '<p style="margin:0 0 8px;color:#92400e;font-size:13px;">' + sitestaffrBlogData.i18n.imageGenFailed + '</p>' + html;
        }
        $status.html(html);
    }

    function openPreviewLightbox(title, bodyHtml, wordCount, editUrl, imageGenFailed, featuredImage) {
        $('#sitestaffr-blog-preview-title').text(title);
        $('#sitestaffr-blog-preview-wc').text(wordCount ? wordCount.toLocaleString() + ' words' : '');
        var $body = $('#sitestaffr-blog-preview-body').html(bodyHtml || '');
        // Prepend the featured image via jQuery (attr-encoded) so it scrolls with
        // the post body and stays XSS-safe even though the URL is server-supplied.
        if (featuredImage) {
            $('<img>', { 'class': 'sitestaffr-blog-lightbox-image', src: featuredImage, alt: '' }).prependTo($body);
        }
        $('#sitestaffr-blog-preview-edit').attr('href', editUrl);
        var $imgNotice = $('#sitestaffr-blog-preview-img-notice');
        if (imageGenFailed) {
            $imgNotice.text(sitestaffrBlogData.i18n.imageGenFailed).show();
        } else {
            $imgNotice.text('').hide();
        }
        $('#sitestaffr-blog-preview-lightbox').fadeIn(200);

        $(document).on('keydown.blogPreview', function(e) {
            if (e.key === 'Escape') {
                closePreviewLightbox();
            }
        });
    }

    function closePreviewLightbox() {
        $('#sitestaffr-blog-preview-lightbox').fadeOut(200);
        $(document).off('keydown.blogPreview');
        resetForm();
    }

    function resetForm() {
        $('#sitestaffr-blog-topic').val('');
        $('#sitestaffr-blog-keyword').val('');
        $('#sitestaffr-blog-generate').prop('disabled', false);
        $('#sitestaffr-blog-progress').hide().removeClass('is-complete');
        $('#sitestaffr-blog-form-content').show();
        updateProgress(0, '');
        currentJobId = null;
        currentRowId = null;
    }

    function refreshDrafts() {
        $.post(ajaxurl, {
            action: 'sitestaffr_blog_get_drafts',
            nonce: sitestaffrBlogData.nonces.blog
        }, function(response) {
            if (!response.success) return;

            var drafts = response.data.drafts || [];
            var $list = $('#sitestaffr-blog-drafts-list');

            var activeCount = drafts.filter(function(d) {
                return d.status === 'complete' || d.status === 'generating';
            }).length;

            var $badge = $('#blog-tab-btn-drafts .sitestaffr-blog-tab-count');
            if (activeCount > 0) {
                if ($badge.length) {
                    $badge.text(activeCount);
                } else {
                    $('#blog-tab-btn-drafts').append(' <span class="sitestaffr-blog-tab-count">' + activeCount + '</span>');
                }
            } else {
                $badge.remove();
            }

            if (drafts.length === 0) {
                $list.html('<p class="sitestaffr-blog-empty">' + sitestaffrBlogData.i18n.noDrafts + '</p>');
                return;
            }

            var html = '<table class="widefat sitestaffr-blog-drafts-table"><thead><tr>' +
                '<th>' + sitestaffrBlogData.i18n.status + '</th>' +
                '<th>' + sitestaffrBlogData.i18n.topic + '</th>' +
                '<th>' + sitestaffrBlogData.i18n.keyword + '</th>' +
                '<th>' + sitestaffrBlogData.i18n.created + '</th>' +
                '<th>' + sitestaffrBlogData.i18n.actions + '</th>' +
                '</tr></thead><tbody>';

            drafts.forEach(function(draft) {
                var statusHtml;
                if (draft.status === 'generating') {
                    statusHtml = '<span class="sitestaffr-blog-status is-generating"><span class="spinner is-active" style="float:none;margin:0 4px 0 0;"></span>' + sitestaffrBlogData.i18n.generating + '</span>';
                } else if (draft.status === 'complete') {
                    statusHtml = '<span class="sitestaffr-blog-status is-complete">' + sitestaffrBlogData.i18n.ready + '</span>';
                } else if (draft.status === 'failed') {
                    statusHtml = '<span class="sitestaffr-blog-status is-failed">' + sitestaffrBlogData.i18n.failed + '</span>';
                } else {
                    statusHtml = '<span class="sitestaffr-blog-status">' + $('<span>').text(draft.status).html() + '</span>';
                }

                var actionsHtml = '';
                if (draft.edit_url) {
                    actionsHtml += '<a href="' + draft.edit_url + '" class="button button-small">' + sitestaffrBlogData.i18n.editDraft + '</a> ';
                }
                actionsHtml += '<button type="button" class="button button-small button-link-delete sitestaffr-blog-delete" data-id="' + draft.id + '">' + sitestaffrBlogData.i18n.deleteDraft + '</button>';

                html += '<tr data-job-id="' + draft.id + '">' +
                    '<td>' + statusHtml + '</td>' +
                    '<td>' + $('<span>').text(draft.topic).html() + '</td>' +
                    '<td>' + $('<span>').text(draft.keyword).html() + '</td>' +
                    '<td>' + $('<span>').text(draft.created_at).html() + '</td>' +
                    '<td class="sitestaffr-blog-draft-actions">' + actionsHtml + '</td>' +
                    '</tr>';
            });

            html += '</tbody></table>';
            $list.html(html);
        });
    }

    function updateDraftsBadge() {
        var count = $('.sitestaffr-blog-drafts-table tbody tr').length;
        var $badge = $('#blog-tab-btn-drafts .sitestaffr-blog-tab-count');
        if (count > 0) {
            if ($badge.length) {
                $badge.text(count);
            } else {
                $('#blog-tab-btn-drafts').append(' <span class="sitestaffr-blog-tab-count">' + count + '</span>');
            }
        } else {
            $badge.remove();
            $('#sitestaffr-blog-drafts-list').html(
                '<p class="sitestaffr-blog-empty">' + sitestaffrBlogData.i18n.noDrafts + '</p>'
            );
        }
    }

    function initDraftsActions() {
        $(document).on('click', '.sitestaffr-blog-delete', function() {
            if (!confirm(sitestaffrBlogData.i18n.confirmDelete)) return;

            var $btn = $(this);
            var id = $btn.data('id');
            var $row = $btn.closest('tr');

            $btn.prop('disabled', true);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_delete_post',
                nonce: sitestaffrBlogData.nonces.blog,
                id: id
            }, function(response) {
                if (response.success) {
                    $row.fadeOut(300, function() {
                        $(this).remove();
                        updateDraftsBadge();
                    });
                } else {
                    $btn.prop('disabled', false);
                    alert(response.data?.message || sitestaffrBlogData.i18n.deleteFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                alert(sitestaffrBlogData.i18n.deleteFailed);
            });
        });
    }

    function initSettingsSave() {
        $('#sitestaffr-blog-save-settings').on('click', function() {
            var $btn = $(this);
            var $status = $('#sitestaffr-blog-settings-status');

            $btn.prop('disabled', true);
            $status.text(sitestaffrBlogData.i18n.saving).css('color', '#666');

            var scheduleDays = [];
            $('input[name="schedule_days[]"]:checked').each(function() {
                scheduleDays.push($(this).val());
            });

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_save_settings',
                nonce: sitestaffrBlogData.nonces.blog,
                tone: $('#sitestaffr-blog-tone').val(),
                word_count_target: $('#sitestaffr-blog-wc-target').val(),
                language: $('#sitestaffr-blog-language').val(),
                autopilot_enabled: $('#sitestaffr-blog-autopilot').is(':checked') ? 1 : 0,
                auto_publish: $('#sitestaffr-blog-auto-publish').is(':checked') ? 1 : 0,
                topic_approval_manual: $('#sitestaffr-blog-topic-approval-manual').is(':checked') ? 1 : 0,
                image_generation: $('#sitestaffr-blog-image-gen').is(':checked') ? 1 : 0,
                'schedule_days[]': scheduleDays,
                schedule_time: $('#sitestaffr-blog-schedule-time').val()
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    sitestaffrBlogData.settings.image_generation = $('#sitestaffr-blog-image-gen').is(':checked');
                    $status.text(sitestaffrBlogData.i18n.saved).css('color', '#10b981');
                    setTimeout(function() { $status.text(''); }, 2000);
                } else {
                    $status.text(response.data?.message || sitestaffrBlogData.i18n.saveFailed).css('color', '#991b1b');
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $status.text(sitestaffrBlogData.i18n.saveFailed).css('color', '#991b1b');
            });
        });
    }

    function refreshUpcomingTopics() {
        $.post(ajaxurl, {
            action: 'sitestaffr_blog_get_topics',
            nonce: sitestaffrBlogData.nonces.blog
        }, function(response) {
            if (!response.success || !response.data.topics || !response.data.topics.length) {
                $('#sitestaffr-blog-upcoming').remove();
                return;
            }

            var topics = response.data.topics;
            var html = '<div id="sitestaffr-blog-upcoming"><h3>' + sitestaffrBlogData.i18n.upcoming + '</h3>';
            html += '<table class="widefat sitestaffr-blog-upcoming-table"><thead><tr>';
            html += '<th>' + sitestaffrBlogData.i18n.topic + '</th>';
            html += '<th>' + sitestaffrBlogData.i18n.keyword + '</th>';
            html += '<th>' + sitestaffrBlogData.i18n.status + '</th>';
            html += '<th>' + sitestaffrBlogData.i18n.actions + '</th>';
            html += '</tr></thead><tbody>';

            topics.forEach(function(topic) {
                var statusLabel = topic.status === 'approved' ? sitestaffrBlogData.i18n.approved : sitestaffrBlogData.i18n.queued;
                var actions = '';
                if (topic.status === 'queued') {
                    actions += '<button type="button" class="button button-small sitestaffr-blog-approve-topic" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.approve + '</button> ';
                }
                actions += '<button type="button" class="button button-small button-link-delete sitestaffr-blog-skip-topic" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.skip + '</button>';

                html += '<tr data-topic-id="' + topic.id + '">';
                html += '<td>' + $('<span>').text(topic.topic).html() + '</td>';
                html += '<td>' + $('<span>').text(topic.keyword).html() + '</td>';
                html += '<td>' + statusLabel + '</td>';
                html += '<td>' + actions + '</td>';
                html += '</tr>';
            });

            html += '</tbody></table></div>';

            var $existing = $('#sitestaffr-blog-upcoming');
            if ($existing.length) {
                $existing.replaceWith(html);
            } else {
                $('#sitestaffr-blog-drafts-list').before(html);
            }
        });
    }

    function initTopicActions() {
        $(document).on('click', '.sitestaffr-blog-approve-topic', function() {
            var $btn = $(this);
            var topicId = $btn.data('id');
            $btn.prop('disabled', true);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_approve_topic',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: topicId
            }, function(response) {
                if (response.success) {
                    refreshUpcomingTopics();
                } else {
                    $btn.prop('disabled', false);
                    alert(response.data && response.data.message ? response.data.message : 'Failed to approve topic.');
                }
            });
        });

        $(document).on('click', '.sitestaffr-blog-skip-topic', function() {
            if (!confirm(sitestaffrBlogData.i18n.confirmSkipTopic)) return;

            var $btn = $(this);
            var topicId = $btn.data('id');
            $btn.prop('disabled', true);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_skip_topic',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: topicId
            }, function(response) {
                if (response.success) {
                    $btn.closest('tr').fadeOut(300, function() {
                        $(this).remove();
                        if ($('.sitestaffr-blog-upcoming-table tbody tr').length === 0) {
                            $('#sitestaffr-blog-upcoming').remove();
                        }
                    });
                } else {
                    $btn.prop('disabled', false);
                    alert(response.data && response.data.message ? response.data.message : 'Failed to skip topic.');
                }
            });
        });
    }

    $(document).ready(function() {
        initBlogTabs();
        initGenerateForm();
        initDraftsActions();
        initSettingsSave();

        // Autopilot toggle.
        $('#sitestaffr-blog-autopilot').on('change', function() {
            $('#sitestaffr-blog-autopilot-options').toggle(this.checked);
        });

        initTopicActions();
        refreshUpcomingTopics();

        $('.sitestaffr-blog-lightbox-backdrop, .sitestaffr-blog-lightbox-close').on('click', function() {
            closePreviewLightbox();
        });
    });
})(jQuery);
