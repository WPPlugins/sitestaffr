(function($) {
    'use strict';
    // jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
    var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

    var pollTimer = null;
    var completeRetries = 0;
    var currentJobId = null;
    var currentRowId = null;
    var profileAutosave = null;
    var currentImageGeneration = sitestaffrBlogData.settings && sitestaffrBlogData.settings.image_generation;
    // Upcoming Topics: whether the reserve (planned) rows are shown alongside
    // the visible queue. Toggled by "Show all ideas" / "Show fewer".
    var topicsExpanded = false;

    // Tab behavior lives in the shared SiteStaffrTabs component
    // (admin/js/sitestaffr-tabs.js) — the tablist carries data-tab-storage.

    function initGenerateForm() {
        $('#sitestaffr-blog-generate').on('click', function() {
            var topic = $('#sitestaffr-blog-topic').val().trim();
            var keyword = $('#sitestaffr-blog-keyword').val().trim();
            var imageGeneration = $('#sitestaffr-blog-run-image-gen').is(':checked');

            if ($(this).prop('disabled')) {
                return;
            }

            if (!topic) {
                notify(sitestaffrBlogData.i18n.topicRequired);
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
                image_generation: imageGeneration ? 1 : 0,
                image_style: $('#sitestaffr-blog-run-style').val() || ''
            }, function(response) {
                if (response.success) {
                    currentJobId = response.data.job_id;
                    currentRowId = response.data.row_id;

                    $status.text('');
                    $('#sitestaffr-blog-form-content').fadeOut(200, function() {
                        $('#sitestaffr-blog-progress').show();
                        updateProgress(0, sitestaffrBlogData.i18n.starting);
                    });

                    setTabGenerating(true);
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

    function initSuggestTopic() {
        $('#sitestaffr-blog-suggest-topic').on('click', function() {
            var $btn = $(this);
            var $status = $('#sitestaffr-blog-suggest-status');
            if ($btn.prop('disabled')) {
                return;
            }

            $btn.prop('disabled', true);
            $status.text(sitestaffrBlogData.i18n.suggesting).css('color', '#666');

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_suggest_topic',
                nonce: sitestaffrBlogData.nonces.blog,
                current_topic: $('#sitestaffr-blog-topic').val().trim(),
                current_keyword: $('#sitestaffr-blog-keyword').val().trim()
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    $('#sitestaffr-blog-topic').val(response.data.topic);
                    $('#sitestaffr-blog-keyword').val(response.data.keyword);
                    $status.text(response.data.rationale || '').css('color', '#666');
                } else {
                    $status.text(response.data?.message || sitestaffrBlogData.i18n.suggestFailed).css('color', '#991b1b');
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $status.text(sitestaffrBlogData.i18n.suggestFailed).css('color', '#991b1b');
            });
        });
    }

    function startPolling() {
        stopPolling();
        completeRetries = 0;
        pollTimer = setInterval(function() {
            checkStatus();
        }, 7000);
    }

    // Small spinning icon on the New Post tab while a generation is running,
    // so the state is visible from the other tabs.
    function setTabGenerating(on) {
        $('#blog-tab-btn-new-post .sitestaffr-blog-tab-generating').remove();
        if (on) {
            $('#blog-tab-btn-new-post').append('<span class="sitestaffr-blog-tab-generating dashicons dashicons-update" aria-hidden="true"></span>');
        }
    }

    function stopPolling() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        setProgressNotice('');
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
                    // On hosts whose bot protection blocks the middleware's push,
                    // the draft arrives via the pull-fallback a few seconds after
                    // "complete" — keep polling briefly instead of giving up, so
                    // the preview lightbox still opens.
                    if (!data.edit_url && completeRetries < 8) {
                        completeRetries++;
                        updateProgress(100, sitestaffrBlogData.i18n.finalizing || sitestaffrBlogData.i18n.complete);
                        return;
                    }

                    stopPolling();
                    setTabGenerating(false);
                    updateProgress(100, sitestaffrBlogData.i18n.complete);

                    refreshDrafts();

                    // The draft + image are created by the signed webhook (or the
                    // pull-fallback pickup), and the poll carries the stored body
                    // HTML + media-library image URL to rebuild the preview lightbox.
                    setTimeout(function() {
                        if (data.edit_url) {
                            showCompletionMessage(data.title, data.edit_url, data.word_count, data.image_generation_failed);
                            openPreviewLightbox(data.title, data.preview_html, data.word_count, data.edit_url, data.image_generation_failed, data.featured_image, data.wp_post_id);
                        } else {
                            resetForm();
                        }
                    }, 1000);
                } else if (data.status === 'generating') {
                    updateProgress(data.progress || 0, data.step || sitestaffrBlogData.i18n.generating);
                    // Delivery-retry reassurance: the push was refused (usually host
                    // bot protection) and the post is being pulled in instead. Tell
                    // the user it is recoverable rather than leaving a silent spinner.
                    setProgressNotice(data.notice);
                }
            } else {
                if (response.data?.status === 'failed') {
                    stopPolling();
                    setTabGenerating(false);
                    updateProgress(0, '');
                    $('#sitestaffr-blog-progress').hide();
                    $('#sitestaffr-blog-form-content').show();
                    $('#sitestaffr-blog-generate').prop('disabled', false);
                    $('#sitestaffr-blog-generate-status')
                        .text(response.data?.message || sitestaffrBlogData.i18n.generateFailed)
                        .css('color', '#991b1b');
                }
            }
        }).fail(function() {
            stopPolling();
            setTabGenerating(false);
            resetForm();
            $('#sitestaffr-blog-generate-status')
                .text(sitestaffrBlogData.i18n.generateFailed)
                .css('color', '#991b1b');
        });
    }

    function getIconMap() {
        var imageGen = currentImageGeneration;

        if (imageGen) {
            // Image generation reports progress 90 — the art icon must cover
            // through 99 so the checkmark only appears at actual completion.
            return [
                { max: 19, icon: 'dashicons-welcome-learn-more' },
                { max: 54, icon: 'dashicons-edit-large' },
                { max: 69, icon: 'dashicons-tag' },
                { max: 99, icon: 'dashicons-art' },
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

    // Show (or clear) the secondary line under the progress step. Text only —
    // the message originates server-side and is never trusted as markup.
    function setProgressNotice(message) {
        var $notice = $('.sitestaffr-blog-progress-notice');
        if (message) {
            $notice.text(message).show();
        } else {
            $notice.text('').hide();
        }
    }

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

    // Component-styled replacement for the native notify().
    function notify(message) {
        if (window.SiteStaffrModal) {
            window.SiteStaffrModal.alertDialog({ message: message });
        }
    }

    // Preview lightbox — chrome (Esc, focus trap, focus-return) comes from the
    // shared component; the large-content layout and backdrop stay page-owned.
    var lightboxController = null;

    function getLightboxController() {
        if (!lightboxController && window.SiteStaffrModal) {
            var el = document.getElementById('sitestaffr-blog-preview-lightbox');
            if (el) {
                lightboxController = window.SiteStaffrModal.enhance(el, {
                    card: '.sitestaffr-blog-lightbox-dialog',
                    closeOnBackdrop: false,
                    onClose: resetForm
                });
            }
        }
        return lightboxController;
    }

    function openPreviewLightbox(title, bodyHtml, wordCount, editUrl, imageGenFailed, featuredImage, wpPostId) {
        $('#sitestaffr-blog-preview-title').text(title);
        $('#sitestaffr-blog-preview-wc').text(wordCount ? wordCount.toLocaleString() + ' words' : '');
        var $body = $('#sitestaffr-blog-preview-body').html(bodyHtml || '');
        // Prepend the featured image via jQuery (attr-encoded) so it scrolls with
        // the post body and stays XSS-safe even though the URL is server-supplied.
        if (featuredImage) {
            $('<img>', { 'class': 'sitestaffr-blog-lightbox-image', src: featuredImage, alt: '' }).prependTo($body);
        }
        $('#sitestaffr-blog-preview-edit').attr('href', editUrl);
        $('#sitestaffr-blog-preview-publish')
            .data('wp-post-id', wpPostId || '')
            .prop('disabled', !wpPostId)
            .text(sitestaffrBlogData.i18n.publish);
        var $imgNotice = $('#sitestaffr-blog-preview-img-notice');
        if (imageGenFailed) {
            $imgNotice.text(sitestaffrBlogData.i18n.imageGenFailed).show();
        } else {
            $imgNotice.text('').hide();
        }
        var controller = getLightboxController();
        if (controller) {
            controller.open();
        }
    }

    function closePreviewLightbox() {
        var controller = getLightboxController();
        if (controller) {
            controller.close();
        }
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

    function initPreviewActions() {
        $('#sitestaffr-blog-preview-publish').on('click', function() {
            var $btn = $(this);
            var wpPostId = $btn.data('wp-post-id');

            if (!wpPostId || $btn.prop('disabled')) {
                return;
            }

            $btn.prop('disabled', true).text(sitestaffrBlogData.i18n.publishing);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_publish_post',
                nonce: sitestaffrBlogData.nonces.blog,
                wp_post_id: wpPostId
            }, function(response) {
                if (response.success) {
                    $btn.text(sitestaffrBlogData.i18n.published);
                    refreshDrafts();
                    if (response.data && response.data.view_url) {
                        window.location.href = response.data.view_url;
                    }
                } else {
                    $btn.prop('disabled', false).text(sitestaffrBlogData.i18n.publish);
                    notify(response.data?.message || sitestaffrBlogData.i18n.publishFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false).text(sitestaffrBlogData.i18n.publish);
                notify(sitestaffrBlogData.i18n.publishFailed);
            });
        });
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
                $list.html('<p class="sitestaffr-blog-empty">' + emptyDraftsMessage() + '</p>');
                return;
            }

            var html = '<h3>' + sitestaffrBlogData.i18n.generatedPosts + '</h3>' +
                '<table class="widefat sitestaffr-blog-drafts-table"><thead><tr>' +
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
                } else if (draft.status === 'complete' && draft.post_status === 'publish') {
                    statusHtml = '<span class="sitestaffr-blog-status is-published">' + sitestaffrBlogData.i18n.publishedStatus + '</span>';
                } else if (draft.status === 'complete' && draft.post_status === 'draft') {
                    statusHtml = '<span class="sitestaffr-blog-status is-complete">' + sitestaffrBlogData.i18n.readyForReview + '</span>';
                } else if (draft.status === 'complete') {
                    statusHtml = '<span class="sitestaffr-blog-status is-complete">' + sitestaffrBlogData.i18n.ready + '</span>';
                } else if (draft.status === 'failed') {
                    // .text().html() escapes < > & but NOT quotes, so it is unsafe inside an
                    // attribute — an AI-written topic or a middleware error containing a double
                    // quote would break out of it. Build the node instead; serialization escapes.
                    statusHtml = $('<span>', {
                        'class': 'sitestaffr-blog-status is-failed',
                        title: draft.fail_reason || sitestaffrBlogData.i18n.failReasonDefault,
                        text: sitestaffrBlogData.i18n.failed
                    }).prop('outerHTML');
                } else {
                    statusHtml = '<span class="sitestaffr-blog-status">' + $('<span>').text(draft.status).html() + '</span>';
                }

                var actionsHtml = '';
                if (draft.status === 'complete' && draft.post_status === 'publish' && draft.view_url) {
                    actionsHtml += '<a href="' + draft.view_url + '" target="_blank" rel="noopener" class="button button-small">' + sitestaffrBlogData.i18n.viewLive + '</a> ';
                }
                if (draft.status === 'complete' && draft.post_status === 'draft' && draft.wp_post_id) {
                    actionsHtml += '<button type="button" class="button button-small button-primary sitestaffr-blog-row-publish" data-post-id="' + draft.wp_post_id + '">' + sitestaffrBlogData.i18n.publish + '</button> ';
                    actionsHtml += '<button type="button" class="button button-small sitestaffr-blog-email-review" data-sitestaffr-email="review_link" data-id="' + draft.wp_post_id + '">' + sitestaffrBlogData.i18n.emailReviewLink + '</button> ';
                }
                if (draft.edit_url) {
                    actionsHtml += '<a href="' + draft.edit_url + '" class="button button-small">' + sitestaffrBlogData.i18n.editDraft + '</a> ';
                }
                if (draft.status === 'failed') {
                    actionsHtml += $('<button>', {
                        type: 'button',
                        'class': 'button button-small sitestaffr-blog-retry',
                        'data-topic': draft.topic,
                        'data-keyword': draft.keyword || '',
                        text: sitestaffrBlogData.i18n.retry
                    }).prop('outerHTML') + ' ';
                }
                actionsHtml += '<button type="button" class="button button-small button-link-delete sitestaffr-blog-delete" data-id="' + draft.id + '">' + sitestaffrBlogData.i18n.deleteDraft + '</button>';

                html += '<tr data-job-id="' + draft.id + '">' +
                    '<td data-colname="' + sitestaffrBlogData.i18n.status + '">' + statusHtml + '</td>' +
                    '<td data-colname="' + sitestaffrBlogData.i18n.topic + '">' + $('<span>').text(draft.topic).html() + '</td>' +
                    '<td data-colname="' + sitestaffrBlogData.i18n.keyword + '">' + $('<span>').text(draft.keyword).html() + '</td>' +
                    '<td data-colname="' + sitestaffrBlogData.i18n.created + '">' + $('<span>').text(draft.created_at).html() + '</td>' +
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
                '<p class="sitestaffr-blog-empty">' + emptyDraftsMessage() + '</p>'
            );
        }
    }

    // With Autopilot on, "use the New Post tab" is the wrong nudge — posts are
    // already on the way; say that instead.
    function emptyDraftsMessage() {
        return sitestaffrBlogData.settings.autopilot_enabled
            ? sitestaffrBlogData.i18n.noDraftsAutopilot
            : sitestaffrBlogData.i18n.noDrafts;
    }

    function initDraftsActions() {
        // Retry a failed generation: prefill the New Post form with the same
        // topic/keyword and hand off to the normal generate flow.
        $(document).on('click', '.sitestaffr-blog-retry', function() {
            $('#sitestaffr-blog-topic').val(String($(this).data('topic') || ''));
            $('#sitestaffr-blog-keyword').val(String($(this).data('keyword') || ''));
            $('#blog-tab-btn-new-post').trigger('click');
            var target = document.getElementById('sitestaffr-blog-topic');
            if (target && target.scrollIntoView) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            $('#sitestaffr-blog-generate').focus();
        });

        // Pipeline empty-state CTA: jump to the New Post tab.
        $(document).on('click', '.sitestaffr-blog-goto-new-post', function() {
            $('#blog-tab-btn-new-post').trigger('click');
        });

        $(document).on('click', '.sitestaffr-blog-delete', function() {
            var $btn = $(this);
            window.SiteStaffrModal.confirm({
                message: sitestaffrBlogData.i18n.confirmDelete,
                danger: true
            }).then(function(ok) {
            if (!ok) return;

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
                    notify(response.data?.message || sitestaffrBlogData.i18n.deleteFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                notify(sitestaffrBlogData.i18n.deleteFailed);
            });
            });
        });

        // Publish a Ready draft straight from the list (same handler as the
        // preview lightbox's Publish button).
        $(document).on('click', '.sitestaffr-blog-row-publish', function() {
            var $btn = $(this);
            var postId = $btn.data('post-id');

            $btn.prop('disabled', true).text(sitestaffrBlogData.i18n.publishing);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_publish_post',
                nonce: sitestaffrBlogData.nonces.blog,
                wp_post_id: postId
            }, function(response) {
                if (response.success) {
                    refreshDrafts();
                } else {
                    $btn.prop('disabled', false).text(sitestaffrBlogData.i18n.publish);
                    notify(response.data?.message || sitestaffrBlogData.i18n.publishFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false).text(sitestaffrBlogData.i18n.publish);
                notify(sitestaffrBlogData.i18n.publishFailed);
            });
        });
    }

    // Held so the image controls can queue a save for changes that fire NO
    // native event — a color picker committing through iris, a swatch being
    // added or removed, a logo chosen in the media modal. With no Save button on
    // screen, a change that only marks the section dirty is silently lost.
    var blogSettingsAutosave = null;

    // Blog Agent → Settings: autosaves, no button. Selects and toggles save on the
    // spot; the image direction box is free text, so it waits out the debounce.
    // Google search data card (#307): its own switch, saved on the spot.
    function initGoogleSearches() {
        var $card = $('#sitestaffr-google-searches');
        $card.on('change', '#sitestaffr-google-searches-enabled', function() {
            var $box = $(this).prop('disabled', true);
            $.post(ajaxurl, {
                action: 'sitestaffr_google_searches_toggle',
                nonce: $card.data('nonce'),
                enabled: $box.is(':checked') ? '1' : '0'
            }).done(function(resp) {
                if (resp && resp.success && resp.data) {
                    $('#sitestaffr-google-searches-status').text(resp.data.message);
                    $box.prop('checked', resp.data.status !== 'off');
                }
            }).always(function() {
                $box.prop('disabled', false);
            });
        });
    }

    function initSettingsSave() {
        var $form = $('.sitestaffr-blog-settings-form');
        if (!$form.length) return;

        blogSettingsAutosave = SiteStaffrSaveUX.autosave({
            container: '.sitestaffr-blog-settings-form',
            status: '#sitestaffr-blog-settings-status',
            save: function(done) {
                var scheduleDays = [];
                $('input[name="schedule_days[]"]:checked').each(function() {
                    scheduleDays.push($(this).val());
                });

                var brandColors = [];
                // 'balanced' is a sentinel, not a color: posting an empty string
                // would be indistinguishable from this field never being sent.
                var brandPrimary = 'balanced';
                var colorsSource = $('input[name="sitestaffr_blog_colors_source"]:checked').val() || 'custom';
                $('#sitestaffr-blog-swatches .sitestaffr-blog-swatch').each(function() {
                    var $swatch = $(this);
                    var value = ($swatch.find('.sitestaffr-blog-swatch-field').val() || '').trim();
                    if (!value) { return; }
                    brandColors.push(value);
                    // Read the swatch's CURRENT value rather than the radio's, so
                    // recoloring the swatch that is marked Dominant needs no
                    // syncing and cannot leave the stored hex pointing at a color
                    // the list no longer contains.
                    if ($swatch.find('.sitestaffr-blog-swatch-primary input').is(':checked')) {
                        brandPrimary = value;
                    }
                });

                $.post(ajaxurl, {
                    action: 'sitestaffr_blog_save_settings',
                    nonce: sitestaffrBlogData.nonces.blog,
                    tone: $('#sitestaffr-blog-tone').val(),
                    word_count_target: $('#sitestaffr-blog-wc-target').val(),
                    language: $('#sitestaffr-blog-language').val(),
                    autopilot_enabled: $('#sitestaffr-blog-autopilot').is(':checked') ? 1 : 0,
                    autopilot_delivery: $('input[name="autopilot_delivery"]:checked').val() || 'publish',
                    image_generation: $('#sitestaffr-blog-image-gen').is(':checked') ? 1 : 0,
                    image_style: $('#sitestaffr-blog-image-style').val(),
                    image_aspect_ratio: $('#sitestaffr-blog-image-ratio').val(),
                    image_use_logo: $('#sitestaffr-blog-image-use-logo').is(':checked') ? 1 : 0,
                    image_logo_id: $('#sitestaffr-blog-logo-id').val() || 0,
                    image_use_brand_colors: $('#sitestaffr-blog-image-use-colors').is(':checked') ? 1 : 0,
                    image_colors_source: colorsSource,
                    // The blog's OWN swatches. While the brand's are showing, the
                    // editor holds those, so the blog's are posted from memory.
                    'image_brand_colors[]': 'brand' === colorsSource ? (sitestaffrBlogData.customColors || []) : brandColors,
                    image_brand_color_primary: brandPrimary,
                    image_direction: $('#sitestaffr-blog-image-direction').val(),
                    'schedule_days[]': scheduleDays,
                    schedule_time: $('#sitestaffr-blog-schedule-time').val()
                }, function(response) {
                    if (response && response.success) {
                        sitestaffrBlogData.settings.image_generation = $('#sitestaffr-blog-image-gen').is(':checked');
                        done(true);
                    } else {
                        done(false, (response && response.data && response.data.message) || sitestaffrBlogData.i18n.saveFailed);
                    }
                }).fail(function() {
                    done(false, sitestaffrBlogData.i18n.saveFailed);
                });
            }
        });
    }

    // New Post form: the per-run style strip. Same picker as Settings, but it
    // writes a form value rather than a saved setting, so it must not autosave —
    // and it hides with the run's own image toggle.
    function initRunStylePicker() {
        var $wrap = $('#sitestaffr-blog-run-style-wrap');
        if (!$wrap.length) return;

        // The panel says these "start with your saved defaults", so until the
        // user picks a run style this one follows the setting. Without it,
        // changing the default in Settings and switching tabs without a reload
        // leaves this showing the previous default — silently, and the post is
        // generated with it.
        var touched = false;

        function paint(value) {
            $('#sitestaffr-blog-run-style').val(value);
            $wrap.find('.sitestaffr-blog-style-thumb').each(function() {
                var selected = String($(this).data('style')) === value;
                $(this).toggleClass('is-selected', selected).attr('aria-checked', selected ? 'true' : 'false');
            });
        }

        $wrap.on('click', '.sitestaffr-blog-style-thumb', function() {
            touched = true;
            paint(String($(this).data('style')));
        });

        $('#sitestaffr-blog-image-style').on('change', function() {
            if (!touched) { paint($(this).val()); }
        });

        $('#sitestaffr-blog-run-image-gen').on('change', function() {
            $wrap.toggle(this.checked);
        });
    }

    // Featured-image settings: style thumbnails, brand-color swatches and the
    // logo picker. Everything here writes into the same autosaved settings form.
    function initImageSettings() {
        var $strip = $('.sitestaffr-blog-style-strip');
        var $swatches = $('#sitestaffr-blog-swatches');
        if (!$strip.length && !$swatches.length) return;

        function queueSave() {
            if (blogSettingsAutosave) {
                blogSettingsAutosave.markDirty();
                blogSettingsAutosave.queue();
            }
        }

        // --- style + aspect ratio panels ----------------------------------
        // Both are panel pickers backed by a HIDDEN input. A hidden input fires
        // no event the autosave binding listens for, so each click has to queue
        // the save itself — the same trap as the color picker below.
        function initPanelPicker(stripSelector, optionSelector, dataKey, inputSelector) {
            var $container = $(stripSelector);
            if (!$container.length) return;

            $container.on('click', optionSelector, function() {
                var value = String($(this).data(dataKey));
                if ($(inputSelector).val() === value) return; // no change, no save
                $(inputSelector).val(value);
                $container.find(optionSelector).each(function() {
                    var selected = String($(this).data(dataKey)) === value;
                    $(this).toggleClass('is-selected', selected).attr('aria-checked', selected ? 'true' : 'false');
                });
                if (blogSettingsAutosave) {
                    blogSettingsAutosave.markDirty();
                    blogSettingsAutosave.flush();
                }
                // A hidden input assigned with .val() fires nothing; the run-form
                // picker listens for this to stay in step with the saved default.
                $(inputSelector).trigger('change');
            });
        }

        initPanelPicker('.sitestaffr-blog-settings-form .sitestaffr-blog-style-strip', '.sitestaffr-blog-style-thumb', 'style', '#sitestaffr-blog-image-style');
        initPanelPicker('.sitestaffr-blog-settings-form .sitestaffr-blog-ratio-strip', '.sitestaffr-blog-ratio-option', 'ratio', '#sitestaffr-blog-image-ratio');

        // --- the whole block only exists while image generation is on ------
        $('#sitestaffr-blog-image-gen').on('change', function() {
            $('#sitestaffr-blog-image-options').toggle(this.checked);
        });

        // --- branding options only exist while their toggle is on ----------
        $('#sitestaffr-blog-image-use-logo').on('change', function() {
            $('#sitestaffr-blog-logo-options').toggle(this.checked);
        });
        $('#sitestaffr-blog-image-use-colors').on('change', function() {
            $('#sitestaffr-blog-color-options').toggle(this.checked);
        });

        // --- brand color swatches -----------------------------------------
        var maxColors = parseInt($swatches.attr('data-max'), 10) || 5;

        function syncAddButton() {
            $('#sitestaffr-blog-swatch-add').prop('disabled', $swatches.children('.sitestaffr-blog-swatch').length >= maxColors);
        }

        function initPicker($field) {
            if (!$.fn.wpColorPicker) return;
            $field.wpColorPicker({
                // iris commits through .val() and fires no event the autosave
                // binding listens for, so queue explicitly.
                change: queueSave,
                clear: queueSave
            });
        }

        $swatches.children('.sitestaffr-blog-swatch').each(function() {
            initPicker($(this).find('.sitestaffr-blog-swatch-field'));
        });

        syncAddButton();

        // The radio group must never end up with nothing selected — that state
        // has no meaning to the save handler. Removing the swatch that was
        // marked Dominant promotes the first one left, which is the same
        // fallback the server applies.
        function syncPrimarySelection() {
            var $group = $('#sitestaffr-blog-color-options input[name="sitestaffr_blog_brand_primary"]');
            if ($group.filter(':checked').length) return;
            var $first = $swatches.find('.sitestaffr-blog-swatch-primary input').first();
            if ($first.length) {
                $first.prop('checked', true);
            } else {
                $('#sitestaffr-blog-brand-balanced').prop('checked', true);
            }
        }

        function buildSwatch(value) {
            var $swatch = $(
                '<span class="sitestaffr-blog-swatch">' +
                '<span class="sitestaffr-brand-chip"><span class="sitestaffr-brand-chip-swatch"></span><span class="sitestaffr-brand-chip-hex"></span></span>' +
                '<span class="sitestaffr-blog-swatch-row">' +
                '<input type="text" class="sitestaffr-blog-swatch-field" />' +
                '<button type="button" class="sitestaffr-blog-swatch-remove" aria-label="' +
                (sitestaffrBlogData.i18n.removeColor || 'Remove color') + '">&times;</button>' +
                '</span>' +
                '<label class="sitestaffr-blog-swatch-primary">' +
                '<input type="radio" name="sitestaffr_blog_brand_primary" /> ' +
                (sitestaffrBlogData.i18n.dominantColor || 'Dominant') +
                '</label>' +
                '</span>'
            );
            $swatch.find('.sitestaffr-blog-swatch-field').val(value);
            $swatch.find('.sitestaffr-brand-chip-swatch').css('background', value);
            $swatch.find('.sitestaffr-brand-chip-hex').text(value);
            return $swatch;
        }

        function currentSwatchColors() {
            return $swatches.find('.sitestaffr-blog-swatch-field').map(function() {
                return ($(this).val() || '').trim();
            }).get().filter(Boolean);
        }

        // Brand colors (read-only here, edited in Settings → Brand) or the blog's
        // own. Dominance carries across by hex when the color is in both lists;
        // otherwise the first swatch leads, the same fallback the server applies.
        $('input[name="sitestaffr_blog_colors_source"]').on('change', function() {
            var toBrand = 'brand' === this.value;
            var $checked = $swatches.find('.sitestaffr-blog-swatch-primary input:checked');
            var dominant = $checked.length ? $checked.closest('.sitestaffr-blog-swatch').find('.sitestaffr-blog-swatch-field').val() : null;
            var balanced = $('#sitestaffr-blog-brand-balanced').is(':checked');

            if (toBrand) {
                sitestaffrBlogData.customColors = currentSwatchColors();
            }
            $swatches.empty();
            $.each(toBrand ? (sitestaffrBlogData.brandColors || []) : (sitestaffrBlogData.customColors || []), function(i, color) {
                var $swatch = buildSwatch(color);
                $swatches.append($swatch);
                initPicker($swatch.find('.sitestaffr-blog-swatch-field'));
                if (!balanced && dominant && color.toLowerCase() === String(dominant).toLowerCase()) {
                    $swatch.find('.sitestaffr-blog-swatch-primary input').prop('checked', true);
                }
            });
            $('#sitestaffr-blog-color-options').toggleClass('is-brand', toBrand);
            syncAddButton();
            syncPrimarySelection();
            queueSave();
        });

        $('#sitestaffr-blog-swatch-add').on('click', function() {
            if ($swatches.children('.sitestaffr-blog-swatch').length >= maxColors) return;
            var $swatch = buildSwatch('#000000');
            $swatches.append($swatch);
            initPicker($swatch.find('.sitestaffr-blog-swatch-field'));
            syncAddButton();
            syncPrimarySelection();
            queueSave();
        });

        $swatches.on('click', '.sitestaffr-blog-swatch-remove', function() {
            $(this).closest('.sitestaffr-blog-swatch').remove();
            syncAddButton();
            syncPrimarySelection();
            queueSave();
        });

        $('#sitestaffr-blog-color-options').on('change', 'input[name="sitestaffr_blog_brand_primary"]', queueSave);

        // --- logo ----------------------------------------------------------
        var logoFrame = null;

        function setLogo(id, url) {
            $('#sitestaffr-blog-logo-id').val(id);
            $('#sitestaffr-blog-logo-img').attr('src', url).toggle(!!url);
            $('#sitestaffr-blog-logo-empty').toggle(!url);
            $('#sitestaffr-blog-logo-reset').toggle(!!id);
            $('#sitestaffr-blog-logo-warning').toggle(!url);
            if (url) {
                $('#sitestaffr-blog-logo-replace').text(sitestaffrBlogData.i18n.replace || 'Replace');
            }
            queueSave();
        }

        $('#sitestaffr-blog-logo-replace').on('click', function(e) {
            e.preventDefault();
            if (!window.wp || !wp.media) return;
            if (!logoFrame) {
                logoFrame = wp.media({
                    title: sitestaffrBlogData.i18n.chooseLogo || 'Choose a logo',
                    button: { text: sitestaffrBlogData.i18n.useThisLogo || 'Use this logo' },
                    library: { type: 'image' },
                    multiple: false
                });
                logoFrame.on('select', function() {
                    var attachment = logoFrame.state().get('selection').first().toJSON();
                    var url = (attachment.sizes && attachment.sizes.medium)
                        ? attachment.sizes.medium.url
                        : attachment.url;
                    setLogo(attachment.id, url);
                });
            }
            logoFrame.open();
        });

        // Clearing the override falls back to the site's own logo, which the
        // server resolves — so reload rather than guess the URL here.
        $('#sitestaffr-blog-logo-reset').on('click', function(e) {
            e.preventDefault();
            $('#sitestaffr-blog-logo-id').val(0);
            if (blogSettingsAutosave) {
                blogSettingsAutosave.markDirty();
                blogSettingsAutosave.flush();
            }
            window.setTimeout(function() { window.location.reload(); }, 600);
        });
    }

    function refreshUpcomingTopics(done) {
        var finish = function() { if (typeof done === 'function') { done(); } };
        $.post(ajaxurl, {
            action: 'sitestaffr_blog_get_topics',
            nonce: sitestaffrBlogData.nonces.blog
        }, function(response) {
            if (!response.success || !response.data.topics || !response.data.topics.length) {
                $('#sitestaffr-blog-upcoming').remove();
                finish();
                return;
            }

            var visible = response.data.topics || [];
            var reserve = response.data.reserve || [];
            var all = visible.concat(reserve);

            // The "For:" filter choice survives a reload; if it no longer
            // matches anything (e.g. audiences changed since it was saved),
            // drop it instead of showing an empty table.
            var choice = '';
            try { choice = localStorage.getItem('sitestaffrTopicFor') || ''; } catch (e) {}
            if (choice && !SitestaffrTopicFilter.filterTopics(all, choice).length) {
                choice = '';
                try { localStorage.removeItem('sitestaffrTopicFor'); } catch (e) {}
            }
            var expanded = topicsExpanded;

            var showFilter = SitestaffrTopicFilter.shouldShowFilter(all);
            if (!showFilter) { choice = ''; }

            var rows = choice ? SitestaffrTopicFilter.filterTopics(all, choice) : (expanded ? all : visible);
            var firstId = visible.length ? visible[0].id : null;

            // The publish-slot column only means something when autopilot
            // schedules the queue; without it topics are generated on demand.
            var showSlots = !!(sitestaffrBlogData.settings && sitestaffrBlogData.settings.autopilot_enabled);

            var $tipTrigger = $('<span class="sitestaffr-tooltip-trigger" tabindex="0" role="button"></span>')
                .attr('aria-label', 'Help')
                .attr('data-tooltip', sitestaffrBlogData.i18n.upcomingTooltip)
                .append('<span class="dashicons dashicons-info" aria-hidden="true"></span>');

            var html = '<div id="sitestaffr-blog-upcoming"><h3>' + sitestaffrBlogData.i18n.upcoming + ' ' + $('<div>').append($tipTrigger).html() + '</h3>';

            if (showFilter) {
                // Built as a DOM select and serialized to an HTML string below
                // (the string is what actually gets inserted into the page).
                // .prop('selected', true) only sets the live DOM property — it
                // is never written into the serialized markup — so it must be
                // .attr('selected', 'selected') here, or the re-inserted select
                // would always render on its first option regardless of choice.
                var $forSelect = $('<select id="sitestaffr-blog-for-select"></select>');
                var $allOpt = $('<option></option>').attr('value', '').text(sitestaffrBlogData.i18n.allTopics);
                if (!choice) { $allOpt.attr('selected', 'selected'); }
                $forSelect.append($allOpt);

                SitestaffrTopicFilter.audienceOptions(all).forEach(function(opt) {
                    var $opt = $('<option></option>').attr('value', opt.name).text(opt.name + ' (' + opt.count + ')');
                    if (choice === opt.name) { $opt.attr('selected', 'selected'); }
                    $forSelect.append($opt);
                });

                // "General" (no audience) is only worth offering when it isn't
                // an empty bucket — otherwise choosing it always shows nothing.
                var generalCount = SitestaffrTopicFilter.generalCount(all);
                if (generalCount > 0) {
                    var $generalOpt = $('<option></option>').attr('value', '__general').text(sitestaffrBlogData.i18n.general + ' (' + generalCount + ')');
                    if (choice === '__general') { $generalOpt.attr('selected', 'selected'); }
                    $forSelect.append($generalOpt);
                }

                html += '<label class="sitestaffr-blog-for-filter">' + $('<span>').text(sitestaffrBlogData.i18n.forLabel).html() +
                    ' ' + $('<div>').append($forSelect).html() + '</label>';
            }

            html += '<table class="widefat sitestaffr-blog-upcoming-table"><thead><tr>';
            html += '<th class="col-topic">' + sitestaffrBlogData.i18n.topic + '</th>';
            html += '<th class="col-keyword">' + sitestaffrBlogData.i18n.keyword + '</th>';
            if (showSlots) {
                html += '<th class="col-slot">' + sitestaffrBlogData.i18n.publishes + '</th>';
            }
            html += '<th class="col-actions">' + sitestaffrBlogData.i18n.actions + '</th>';
            html += '</tr></thead><tbody>';

            rows.forEach(function(topic) {
                var actions = '';
                if (!topic.reserve) {
                    actions += '<button type="button" class="button button-small sitestaffr-blog-generate-topic" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.generateNow + '</button> ';
                    actions += '<button type="button" class="button button-small sitestaffr-blog-edit-topic" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.edit + '</button> ';
                    actions += '<button type="button" class="button button-small sitestaffr-blog-skip-topic" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.skip + '<span class="dashicons dashicons-controls-skipforward" aria-hidden="true"></span></button>';
                    // Autopilot's next topic (the first row of the visible
                    // queue) is already about to be written — no point
                    // offering to move it to the front of itself.
                    if (topic.id !== firstId) {
                        actions += ' <button type="button" class="button button-small sitestaffr-blog-write-next" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.writeNext + '</button>';
                    }
                } else {
                    actions += '<button type="button" class="button button-small sitestaffr-blog-write-next" data-id="' + topic.id + '">' + sitestaffrBlogData.i18n.writeNext + '</button>';
                }

                // The title lives in its own span so Edit/Cancel/Save can read and
                // rewrite just the title text without touching (or swallowing) the
                // "For:" label span next to it.
                var topicCell = '<span class="sitestaffr-blog-topic-title">' + $('<span>').text(topic.topic).html() + '</span>';
                if (topic.audience) {
                    topicCell += '<span class="sitestaffr-blog-topic-for">' + $('<span>').text(sitestaffrBlogData.i18n.forLabel).html() +
                        ' ' + $('<span>').text(topic.audience).html() + '</span>';
                }
                // Built on a real Google search the site already shows up for (#307).
                if (topic.search_query) {
                    topicCell += '<span class="sitestaffr-blog-topic-source" title="' + $('<span>').text(sitestaffrBlogData.i18n.googleSearchTitle + ' ' + topic.search_query).html().replace(/"/g, '&quot;') + '">' +
                        $('<span>').text(sitestaffrBlogData.i18n.fromGoogle).html() + '</span>';
                }

                html += '<tr data-topic-id="' + topic.id + '">';
                html += '<td class="col-topic" data-colname="' + sitestaffrBlogData.i18n.topic + '">' + topicCell + '</td>';
                html += '<td class="col-keyword" data-colname="' + sitestaffrBlogData.i18n.keyword + '">' + $('<span>').text(topic.keyword).html() + '</td>';
                if (showSlots) {
                    html += '<td class="col-slot" data-colname="' + sitestaffrBlogData.i18n.publishes + '">' + (topic.scheduled_for ? $('<span>').text(topic.scheduled_for).html() : '&mdash;') + '</td>';
                }
                html += '<td class="col-actions">' + actions + '</td>';
                html += '</tr>';
            });

            html += '</tbody></table>';

            if (!choice && reserve.length) {
                var showAllLabel = expanded
                    ? sitestaffrBlogData.i18n.showFewer
                    : sitestaffrBlogData.i18n.showAllIdeas.replace('%d', all.length);
                html += '<button type="button" class="button-link sitestaffr-blog-show-all">' + $('<span>').text(showAllLabel).html() + '</button>';
            }

            html += '</div>';

            var $existing = $('#sitestaffr-blog-upcoming');
            if ($existing.length) {
                $existing.replaceWith(html);
            } else {
                $('#sitestaffr-blog-drafts-list').before(html);
            }
            finish();
        }).fail(finish);
    }

    function initTopicActions() {
        // Skip and Write next both mutate the saved topic queue (a
        // read-modify-write). Firing either while the other is in flight races
        // on that same read-modify-write and topics get lost, so both share one
        // lock: only one queue action runs at a time.
        var queueActionInProgress = false;

        $(document).on('click', '.sitestaffr-blog-generate-topic', function() {
            var $btn = $(this);
            window.SiteStaffrModal.confirm({
                message: sitestaffrBlogData.i18n.confirmGenerateTopic
            }).then(function(ok) {
            if (!ok) return;

            $btn.prop('disabled', true);

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_generate_post',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: $btn.data('id')
            }, function(response) {
                if (response.success) {
                    currentJobId = response.data.job_id;
                    currentRowId = response.data.row_id;
                    currentImageGeneration = !!response.data.image_generation;

                    // Reuse the manual-generation progress experience.
                    $('#blog-tab-btn-new-post').trigger('click');
                    $('#sitestaffr-blog-form-content').hide();
                    $('#sitestaffr-blog-progress').show();
                    updateProgress(0, sitestaffrBlogData.i18n.starting);

                    setTabGenerating(true);
                    refreshDrafts();
                    refreshUpcomingTopics();
                    startPolling();
                } else {
                    $btn.prop('disabled', false);
                    notify(response.data && response.data.message ? response.data.message : sitestaffrBlogData.i18n.generateFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                notify(sitestaffrBlogData.i18n.generateFailed);
            });
            });
        });

        $(document).on('click', '.sitestaffr-blog-skip-topic', function() {
            if (queueActionInProgress) return; // one queue action at a time — see note above.
            var $btn = $(this);
            window.SiteStaffrModal.confirm({
                message: sitestaffrBlogData.i18n.confirmSkipTopic
            }).then(function(ok) {
            if (!ok || queueActionInProgress) return;

            queueActionInProgress = true;
            var topicId = $btn.data('id');
            // Disable EVERY skip/write-next button while one is in flight so rapid
            // clicks can't fire concurrent requests that clobber each other's
            // queue writes.
            $('.sitestaffr-blog-skip-topic, .sitestaffr-blog-write-next').prop('disabled', true);

            // Show a spinner on the clicked button: the server generates a fresh
            // replacement topic (an AI call), so give the owner clear feedback that
            // work is happening rather than a silently grayed-out button.
            var originalBtnHtml = $btn.html();
            $btn.addClass('is-skipping').html(
                '<span class="sitestaffr-blog-skip-spinner dashicons dashicons-update" aria-hidden="true"></span>' + sitestaffrBlogData.i18n.skipping
            );

            var releaseAndEnable = function() {
                queueActionInProgress = false;
                $('.sitestaffr-blog-skip-topic, .sitestaffr-blog-write-next').prop('disabled', false);
                $btn.removeClass('is-skipping').html(originalBtnHtml);
            };

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_skip_topic',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: topicId
            }, function(response) {
                if (response.success) {
                    $btn.closest('tr').fadeOut(300, function() {
                        $(this).remove();
                        // Reload the queue: the replacement topic fetched by the
                        // server appears immediately with refreshed publish slots.
                        // Release the lock only once the queue has re-rendered.
                        refreshUpcomingTopics(releaseAndEnable);
                    });
                } else {
                    releaseAndEnable();
                    notify(response.data && response.data.message ? response.data.message : 'Failed to skip topic.');
                }
            }).fail(function() {
                releaseAndEnable();
                notify('Failed to skip topic.');
            });
            });
        });

        // Inline edit: swap the topic/keyword cells for inputs so owners can fix
        // wording without skipping (which would spend a topic credit).
        $(document).on('click', '.sitestaffr-blog-edit-topic', function() {
            var $row = $(this).closest('tr');
            if ($row.hasClass('is-editing')) return;
            $row.addClass('is-editing');

            var topicId      = $(this).data('id');
            var $topicCell   = $row.find('td.col-topic');
            var $keywordCell = $row.find('td.col-keyword');
            var $actionsCell = $row.find('td.col-actions');

            // Only the title span, not the whole cell — the cell also carries the
            // "For: <audience>" label, which must survive editing untouched.
            var $titleSpan = $topicCell.find('.sitestaffr-blog-topic-title');
            var origForHtml = $topicCell.find('.sitestaffr-blog-topic-for').prop('outerHTML') || '';

            // Stash originals so Cancel can restore the row untouched.
            $row.data('origTopic', $titleSpan.length ? $titleSpan.text() : $topicCell.text());
            $row.data('origForHtml', origForHtml);
            $row.data('origKeyword', $keywordCell.text());
            $row.data('origActions', $actionsCell.html());

            $topicCell.empty().append(
                $('<input type="text" class="sitestaffr-blog-edit-topic-input regular-text">')
                    .attr('aria-label', sitestaffrBlogData.i18n.editTopicTitle)
                    .css('width', '100%')
                    .val($row.data('origTopic'))
            );
            $keywordCell.empty().append(
                $('<input type="text" class="sitestaffr-blog-edit-keyword-input regular-text">')
                    .attr('aria-label', sitestaffrBlogData.i18n.editTopicKeyword)
                    .css('width', '100%')
                    .val($row.data('origKeyword'))
            );
            $actionsCell.html(
                '<button type="button" class="button button-small button-primary sitestaffr-blog-save-topic" data-id="' + topicId + '">' + sitestaffrBlogData.i18n.save + '</button> ' +
                '<button type="button" class="button button-small sitestaffr-blog-cancel-topic">' + sitestaffrBlogData.i18n.cancel + '</button>'
            );
            $topicCell.find('input').trigger('focus');
        });

        $(document).on('click', '.sitestaffr-blog-cancel-topic', function() {
            restoreTopicRow($(this).closest('tr'));
        });

        $(document).on('click', '.sitestaffr-blog-save-topic', function() {
            var $btn       = $(this);
            var $row       = $btn.closest('tr');
            var newTopic   = ssTrim($row.find('.sitestaffr-blog-edit-topic-input').val());
            var newKeyword = ssTrim($row.find('.sitestaffr-blog-edit-keyword-input').val());

            if (!newTopic || !newKeyword) {
                notify(sitestaffrBlogData.i18n.editRequired);
                return;
            }

            $btn.prop('disabled', true);
            $.post(ajaxurl, {
                action: 'sitestaffr_blog_update_topic',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: $btn.data('id'),
                topic: newTopic,
                keyword: newKeyword
            }, function(response) {
                if (response.success) {
                    restoreTopicRow($row, response.data.topic, response.data.keyword);
                } else {
                    $btn.prop('disabled', false);
                    notify(response.data && response.data.message ? response.data.message : sitestaffrBlogData.i18n.updateFailed);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                notify(sitestaffrBlogData.i18n.updateFailed);
            });
        });

        $(document).on('change', '#sitestaffr-blog-for-select', function() {
            try { localStorage.setItem('sitestaffrTopicFor', $(this).val() || ''); } catch (e) {}
            refreshUpcomingTopics();
        });
        $(document).on('click', '.sitestaffr-blog-show-all', function() {
            topicsExpanded = !topicsExpanded;
            refreshUpcomingTopics();
        });
        $(document).on('click', '.sitestaffr-blog-write-next', function() {
            if (queueActionInProgress) return; // one queue action at a time — see note above.
            queueActionInProgress = true;
            var $btn = $(this);
            $('.sitestaffr-blog-skip-topic, .sitestaffr-blog-write-next').prop('disabled', true);

            var releaseAndEnable = function() {
                queueActionInProgress = false;
                $('.sitestaffr-blog-skip-topic, .sitestaffr-blog-write-next').prop('disabled', false);
            };

            $.post(ajaxurl, {
                action: 'sitestaffr_blog_write_next',
                nonce: sitestaffrBlogData.nonces.blog,
                topic_id: $btn.data('id')
            }, function(response) {
                if (response.success) { refreshUpcomingTopics(releaseAndEnable); }
                else {
                    // A stale click (e.g. the topic was just superseded
                    // server-side) leaves the dead row on screen with nothing
                    // to refresh it — notify, then refresh so the row (and the
                    // shortfall it may have left in the slate) reflects reality.
                    // refreshUpcomingTopics always calls its callback, even on
                    // its own request failure, so the lock still releases.
                    notify(sitestaffrBlogData.i18n.writeNextFailed);
                    refreshUpcomingTopics(releaseAndEnable);
                }
            }).fail(function() { releaseAndEnable(); notify(sitestaffrBlogData.i18n.writeNextFailed); });
        });
    }

    // Restore a row out of edit mode. With no overrides it reverts to the
    // stashed originals (Cancel); with them it shows the saved values. The
    // title goes back into its own span, with the "For:" label (untouched by
    // this edit) reattached after it.
    function restoreTopicRow($row, topic, keyword) {
        var titleText = typeof topic !== 'undefined' ? topic : $row.data('origTopic');
        var titleHtml = '<span class="sitestaffr-blog-topic-title">' + $('<span>').text(titleText).html() + '</span>';
        $row.find('td.col-topic').html(titleHtml + ($row.data('origForHtml') || ''));
        $row.find('td.col-keyword').text(typeof keyword !== 'undefined' ? keyword : $row.data('origKeyword'));
        $row.find('td.col-actions').html($row.data('origActions'));
        $row.removeClass('is-editing');
    }

    // Profile tab — autosaves, no button. It saves on its own action, never through
    // sitestaffr_save_business_settings, which writes every business key and would blank
    // the phone, hours and greeting this screen does not render.
    //
    // The toggle beside it posts through the SAME handler, so flipping it also persists
    // whatever is in the textarea — one save path for one screen.
    function initProfileSave() {
        var $textarea = $('#business_profile');
        if (!$textarea.length) return;

        profileAutosave = SiteStaffrSaveUX.autosave({
            container: '#blog-tab-profile',
            status: '#sitestaffr-business-profile-status',
            save: function(done) {
                $.post(ajaxurl, {
                    action: 'sitestaffr_save_business_profile',
                    nonce: sitestaffrBlogData.nonces.blog,
                    business_profile: $textarea.val() || '',
                    auto_update_profile: $('#auto_update_profile').is(':checked') ? 1 : 0
                }, function(response) {
                    if (response && response.success) {
                        // Echo back what was stored so a server-side trim or SUMMARY
                        // strip is visible immediately rather than only after a reload.
                        // Skipped while the field has focus: rewriting a textarea
                        // someone is typing in moves their cursor to the end.
                        if (typeof response.data.business_profile === 'string'
                            && !$textarea.is(':focus')
                            && response.data.business_profile !== $textarea.val()) {
                            $textarea.val(response.data.business_profile).trigger('input');
                        }
                        done(true);
                    } else {
                        done(false, (response && response.data && response.data.message) || sitestaffrBlogData.i18n.saveFailed);
                    }
                }).fail(function() {
                    done(false, sitestaffrBlogData.i18n.saveFailed);
                });
            }
        });
    }

    // Detailed Profile character counter. render_textarea_field() prints the "n / max" markup
    // but binds nothing, so without this the counter renders once and then lies as you type.
    // Ported verbatim from sitestaffr-settings-page.js when the field moved here in 1.42.17 —
    // same cap enforcement and same 90% warning threshold, so behavior did not change with the
    // screen.
    function initProfileCounter() {
        var $textarea = $('#business_profile');
        var $counter  = $('#sitestaffr-business-profile-counter');

        if (!$textarea.length || !$counter.length) {
            return;
        }

        var maxLength = parseInt($counter.data('maxlength'), 10) || 15000;

        function update() {
            var value = $textarea.val() || '';

            if (value.length > maxLength) {
                value = value.substring(0, maxLength);
                $textarea.val(value);
            }

            $counter.find('.sitestaffr-char-current').text(value.length);
            $counter.toggleClass('warning', value.length > Math.floor(maxLength * 0.9));
        }

        $textarea.on('input', update);
        update();
    }

    // "Update from my website" — the same identity job Settings runs, scoped to
    // the Detailed Profile. The server refuses to write the Summary for a run
    // targeted at 'profile', so this cannot reach across screens even if the
    // browser asked it to.
    //
    // NOTE: this is a THIRD copy of the identity-job polling loop (Settings and
    // the setup wizard have the others). Extracting a shared poller means
    // touching onboarding, which is why it has been left; it is recorded as debt
    // rather than pretended away.
    function initProfileUpdate() {
        var $btn = $('#btn-profile-update-now');
        if (!$btn.length) return;

        var $card    = $('#sitestaffr-profile-update');
        var $status  = $('#sitestaffr-profile-gen-status');
        var $confirm = $card.find('.sitestaffr-profile-write-confirm');
        var $progress = $card.find('.sitestaffr-gen-progress');
        var timer = null;

        function setStatus(type, message) {
            $status.removeClass('sitestaffr-gen-success sitestaffr-gen-error sitestaffr-gen-loading')
                .addClass('sitestaffr-gen-' + type).text(message);
        }

        function finish() {
            $btn.prop('disabled', false);
            $progress.removeClass('is-active');
            if (timer) { clearTimeout(timer); timer = null; }
        }

        function jobPost(action, extra) {
            return $.post(ajaxurl, $.extend({
                action: action,
                nonce: sitestaffrBlogData.nonces.identityJob
            }, extra || {}));
        }

        function apply(job) {
            if (!job || !job.status) { finish(); setStatus('error', sitestaffrBlogData.i18n.profileFailed); return; }

            if (job.status === 'up_to_date') { finish(); setStatus('success', sitestaffrBlogData.i18n.profileUpToDate); return; }
            if (job.status === 'failed')     { finish(); setStatus('error', job.error || sitestaffrBlogData.i18n.profileFailed); return; }

            if (job.status === 'done') {
                finish();
                // Empty means "this run was not allowed to write that box" — never
                // blank the field on the strength of a response that omitted it.
                if (job.business_profile) {
                    // trigger('input') keeps the character counter honest. It also queues
                    // one autosave of text the server has ALREADY stored — harmless and
                    // idempotent — so the section is marked clean here rather than leaving
                    // the unload guard armed over a change nobody made.
                    $('#business_profile').val(job.business_profile).trigger('input');
                    if (profileAutosave) profileAutosave.markClean();
                }
                setStatus('success', sitestaffrBlogData.i18n.profileUpdated);
                return;
            }

            setStatus('loading', job.status === 'generating'
                ? sitestaffrBlogData.i18n.profileWriting
                : sitestaffrBlogData.i18n.profileReading);
            timer = setTimeout(poll, 2500);
        }

        function poll() {
            jobPost('sitestaffr_identity_job_status')
                .done(function(r) { apply(r && r.success ? r.data : null); })
                .fail(function() { finish(); setStatus('error', sitestaffrBlogData.i18n.profileFailed); });
        }

        function run() {
            $confirm.attr('hidden', true);
            $btn.prop('disabled', true);
            $progress.addClass('is-active');
            setStatus('loading', sitestaffrBlogData.i18n.profileReading);
            jobPost('sitestaffr_start_identity_job', { scope: 'changed', target: 'profile' })
                .done(function(r) { apply(r && r.success ? r.data : null); })
                .fail(function() { finish(); setStatus('error', sitestaffrBlogData.i18n.profileFailed); });
        }

        // Text the owner wrote is replaced, so it is confirmed first. An empty box
        // has nothing to lose and runs straight away — same rule as Settings.
        $btn.on('click', function() {
            if (($('#business_profile').val() || '').trim() === '') { run(); return; }
            $confirm.prop('hidden', false);
        });
        $card.on('click', '.sitestaffr-profile-write-go', run);
        $card.on('click', '.sitestaffr-profile-write-cancel', function() { $confirm.attr('hidden', true); });
    }

    $(document).ready(function() {
        initGenerateForm();
        initSuggestTopic();
        initDraftsActions();
        initSettingsSave();
        initGoogleSearches();
        initImageSettings();
        initRunStylePicker();
        initProfileSave();
        initProfileCounter();
        initProfileUpdate();
        initPreviewActions();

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
