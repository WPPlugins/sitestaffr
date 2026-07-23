/**
 * AI Visibility Tracker — dashboard card behavior (Task 16 / B6).
 *
 * "Check now" + prompt editing against the two AJAX actions built in Task 14
 * (sitestaffr_visibility_check_now / sitestaffr_visibility_update_prompts).
 *
 * SECURITY: every value that can originate from the AJAX `run` payload or a
 * prompt the owner typed (prompt text, competitor domains, platform keys) is
 * rendered via `textContent` / DOM properties only — never `.html()` /
 * `innerHTML`. See admin/views/admin-blog-agent.php for the matching
 * server-rendered markup this mirrors.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.36.0
 */
(function ($) {
    'use strict';

    var data = window.sitestaffrVisibilityData || {};
    var i18n = data.i18n || {};
    var platformLabels = data.platforms || {};

    function el(tag, opts) {
        var node = document.createElement(tag);
        opts = opts || {};
        if (opts.className) {
            node.className = opts.className;
        }
        if (typeof opts.text !== 'undefined') {
            node.textContent = opts.text;
        }
        if (opts.attrs) {
            Object.keys(opts.attrs).forEach(function (key) {
                node.setAttribute(key, opts.attrs[key]);
            });
        }
        return node;
    }

    function clear(node) {
        while (node && node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function notify(message) {
        if (window.SiteStaffrModal) {
            window.SiteStaffrModal.alertDialog({ message: message });
        }
    }

    function platformLabel(key) {
        return platformLabels[key] || key;
    }

    // ---- Result rendering (headline / platforms / drilldown / competitors) ----

    function buildHeadline(cited, total, prevCited, isoDate) {
        var headline = el('div', { className: 'sitestaffr-visibility-headline' });

        var template = i18n.headlineTemplate || 'Visible in %1$d of %2$d AI answers';
        var text = template.replace('%1$d', String(cited)).replace('%2$d', String(total));
        headline.appendChild(el('span', { className: 'sitestaffr-visibility-headline-text', text: text }));

        if (prevCited !== null && typeof prevCited !== 'undefined') {
            var trendClass, trendSymbol, trendTitle;
            if (cited > prevCited) {
                trendClass = 'is-up';
                trendSymbol = '▲';
                trendTitle = i18n.trendUp || 'Up from your last check';
            } else if (cited < prevCited) {
                trendClass = 'is-down';
                trendSymbol = '▼';
                trendTitle = i18n.trendDown || 'Down from your last check';
            } else {
                trendClass = 'is-flat';
                trendSymbol = '—';
                trendTitle = i18n.trendFlat || 'No change since your last check';
            }
            headline.appendChild(el('span', {
                className: 'sitestaffr-visibility-trend ' + trendClass,
                text: trendSymbol,
                attrs: { title: trendTitle }
            }));
        }

        if (isoDate) {
            var parsed = new Date(isoDate);
            if (!isNaN(parsed.getTime())) {
                var dateText = parsed.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
                headline.appendChild(el('span', { className: 'sitestaffr-visibility-run-date', text: dateText }));
            }
        }

        return headline;
    }

    function buildPlatforms(byPlatform) {
        var wrap = el('div', { className: 'sitestaffr-visibility-platforms' });
        var keys = ['perplexity', 'chatgpt', 'gemini'];

        keys.forEach(function (key) {
            var platformData = (byPlatform && typeof byPlatform[key] === 'object') ? byPlatform[key] : {};
            var tile = el('div', { className: 'sitestaffr-visibility-platform-tile' });
            tile.appendChild(el('span', { className: 'sitestaffr-visibility-platform-name', text: platformLabel(key) }));

            if (platformData.available) {
                var cited = parseInt(platformData.cited, 10) || 0;
                var total = parseInt(platformData.total, 10) || 0;
                tile.appendChild(el('span', {
                    className: 'sitestaffr-visibility-platform-count',
                    text: cited + '/' + total
                }));
            } else {
                tile.appendChild(el('span', {
                    className: 'sitestaffr-visibility-platform-count sitestaffr-visibility-platform-unavailable',
                    text: i18n.unavailable || 'Unavailable'
                }));
            }

            wrap.appendChild(tile);
        });

        return wrap;
    }

    function promptDetailText(prompt) {
        if (prompt.cited) {
            var citedOn = Array.isArray(prompt.citedOn) ? prompt.citedOn : [];
            var labels = citedOn.map(platformLabel);
            var text = i18n.citedLabel || 'cited';
            if (labels.length) {
                text += ' (' + (i18n.onLabel || 'on') + ' ' + labels.join(', ') + ')';
            }
            return text;
        }

        var text = i18n.notCitedLabel || 'not cited';
        var competitors = Array.isArray(prompt.competitors) ? prompt.competitors : [];
        if (competitors.length) {
            text += ' → ' + competitors.join(', ');
        }
        return text;
    }

    function buildDrilldown(prompts) {
        var wrap = el('div', { className: 'sitestaffr-visibility-drilldown' });
        wrap.appendChild(el('h3', { text: i18n.byPrompt || 'By prompt' }));

        var list = el('ul', { className: 'sitestaffr-visibility-prompt-results' });
        (prompts || []).forEach(function (prompt) {
            if (!prompt || typeof prompt !== 'object') {
                return;
            }
            var cited = !!prompt.cited;
            var li = el('li', { className: 'sitestaffr-visibility-prompt-result ' + (cited ? 'is-cited' : 'is-missed') });
            li.appendChild(el('span', {
                className: 'sitestaffr-visibility-prompt-icon',
                text: cited ? '✓' : '✗',
                attrs: { 'aria-hidden': 'true' }
            }));
            li.appendChild(el('span', { className: 'sitestaffr-visibility-prompt-text', text: String(prompt.text || '') }));
            li.appendChild(el('span', { className: 'sitestaffr-visibility-prompt-detail', text: promptDetailText(prompt) }));
            list.appendChild(li);
        });

        wrap.appendChild(list);
        return wrap;
    }

    function buildCompetitorsAggregate(aggregate) {
        if (!Array.isArray(aggregate) || !aggregate.length) {
            return null;
        }

        var wrap = el('div', { className: 'sitestaffr-visibility-competitors' });
        wrap.appendChild(el('h3', { text: i18n.whosBeatingYou || "Who's beating you" }));

        var list = el('ul', { className: 'sitestaffr-visibility-competitors-list' });
        aggregate.forEach(function (row) {
            if (!row || typeof row !== 'object' || !row.domain) {
                return;
            }
            var count = parseInt(row.count, 10) || 0;
            var li = document.createElement('li');
            var strong = document.createElement('strong');
            strong.textContent = String(row.domain);
            li.appendChild(strong);

            var template = (count === 1)
                ? (i18n.citedOnMissedOne || 'cited on 1 of your missed questions')
                : (i18n.citedOnMissedOther || 'cited on %d of your missed questions');
            var suffix = ' — ' + template.replace('%d', String(count));
            li.appendChild(document.createTextNode(suffix));

            list.appendChild(li);
        });

        wrap.appendChild(list);
        return wrap;
    }

    function renderRun(run) {
        run = (run && typeof run === 'object') ? run : {};
        var $wrap = $('#sitestaffr-visibility-results');
        var wrapEl = $wrap[0];
        if (!wrapEl) {
            return;
        }

        var prevAttr = wrapEl.getAttribute('data-score-cited');
        var prevCited = (prevAttr !== null && prevAttr !== '') ? parseInt(prevAttr, 10) : null;

        var score = (run.score && typeof run.score === 'object') ? run.score : {};
        var cited = parseInt(score.cited, 10) || 0;
        var total = parseInt(score.total, 10) || 0;

        clear(wrapEl);
        wrapEl.appendChild(buildHeadline(cited, total, prevCited, run.date));
        wrapEl.appendChild(buildPlatforms(run.byPlatform || {}));
        wrapEl.appendChild(buildDrilldown(run.prompts || []));

        var aggregateEl = buildCompetitorsAggregate(run.competitorsAggregate);
        if (aggregateEl) {
            wrapEl.appendChild(aggregateEl);
        }

        wrapEl.setAttribute('data-score-cited', String(cited));
        wrapEl.style.display = '';
        $('#sitestaffr-visibility-empty').hide();
    }

    // ---- Check now ----

    function updateRateLimit(rateLimit) {
        var $btn = $('#sitestaffr-visibility-checknow');
        var $status = $('#sitestaffr-visibility-checknow-status');
        var statusEl = $status[0];
        if (statusEl) {
            clear(statusEl);
        }

        if (!rateLimit || typeof rateLimit !== 'object' || typeof rateLimit.remaining_on_demand === 'undefined') {
            return;
        }

        var remaining = Math.max(0, parseInt(rateLimit.remaining_on_demand, 10) || 0);
        var template = (remaining === 1)
            ? (i18n.remainingOne || '%d on-demand check remaining this month.')
            : (i18n.remainingOther || '%d on-demand checks remaining this month.');
        if (statusEl) {
            statusEl.appendChild(document.createTextNode(template.replace('%d', String(remaining))));
        }
        $btn.prop('disabled', remaining === 0);
    }

    function initCheckNow() {
        var $btn = $('#sitestaffr-visibility-checknow');
        var $status = $('#sitestaffr-visibility-checknow-status');

        $btn.on('click', function () {
            if ($btn.prop('disabled')) {
                return;
            }

            $btn.prop('disabled', true);
            $status.text(i18n.checking || 'Checking...');

            $.post(data.ajaxurl, {
                action: 'sitestaffr_visibility_check_now',
                nonce: data.nonce
            }, function (response) {
                if (response && response.success && response.data) {
                    renderRun(response.data.run);
                    updateRateLimit(response.data.rate_limit);
                    // A fresh run now exists to email.
                    $('#sitestaffr-visibility-email').prop('disabled', false);
                    if (!response.data.rate_limit) {
                        $btn.prop('disabled', false);
                    }
                } else {
                    var respData = (response && response.data) || {};
                    $status.text(respData.message || i18n.checkFailed || 'Visibility check failed.');
                    // A rate-limited response means remaining is genuinely 0 —
                    // stay disabled. Any other failure re-enables the button.
                    if (respData.code !== 'rate_limited') {
                        $btn.prop('disabled', false);
                    }
                }
            }).fail(function () {
                $status.text(i18n.checkFailed || 'Visibility check failed.');
                $btn.prop('disabled', false);
            });
        });
    }

    // ---- Email me this report ----

    function initEmailReport() {
        var $btn = $('#sitestaffr-visibility-email');
        var $status = $('#sitestaffr-visibility-email-status');
        if (!$btn.length) {
            return;
        }

        $btn.on('click', function () {
            if ($btn.prop('disabled')) {
                return;
            }

            $btn.prop('disabled', true);
            $status.text(i18n.sendingReport || 'Sending...').css('color', '#666');

            $.post(data.ajaxurl, {
                action: 'sitestaffr_visibility_send_report',
                nonce: data.nonce
            }, function (response) {
                if (response && response.success) {
                    $status.text(i18n.reportSent || 'Sent to your inbox.').css('color', '#10b981');
                    setTimeout(function () { $status.text(''); }, 4000);
                } else {
                    var respData = (response && response.data) || {};
                    $status.text(respData.message || i18n.reportFailed || 'Could not send the report.').css('color', '#991b1b');
                }
                $btn.prop('disabled', false);
            }).fail(function () {
                $status.text(i18n.reportFailed || 'Could not send the report.').css('color', '#991b1b');
                $btn.prop('disabled', false);
            });
        });
    }

    // ---- Editable prompt list ----

    function buildPromptRow(prompt) {
        prompt = prompt || {};
        var li = document.createElement('li');
        li.className = 'sitestaffr-visibility-prompt-row';
        li.setAttribute('data-id', String(prompt.id || ''));

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'regular-text sitestaffr-visibility-prompt-input';
        input.maxLength = 200;
        input.value = String(prompt.text || '');
        input.setAttribute('aria-label', i18n.promptTextLabel || 'Prompt text');
        li.appendChild(input);

        var select = document.createElement('select');
        select.className = 'sitestaffr-visibility-prompt-type';
        select.setAttribute('aria-label', i18n.promptTypeLabel || 'Prompt type');

        var brandedOption = document.createElement('option');
        brandedOption.value = 'branded';
        brandedOption.textContent = i18n.brandedLabel || 'Branded';
        select.appendChild(brandedOption);

        var unbrandedOption = document.createElement('option');
        unbrandedOption.value = 'unbranded';
        unbrandedOption.textContent = i18n.unbrandedLabel || 'Local/Unbranded';
        select.appendChild(unbrandedOption);

        select.value = (prompt.type === 'unbranded') ? 'unbranded' : 'branded';
        li.appendChild(select);

        var deleteBtn = document.createElement('button');
        deleteBtn.type = 'button';
        deleteBtn.className = 'button button-small button-link-delete sitestaffr-visibility-prompt-delete';
        deleteBtn.setAttribute('aria-label', i18n.deletePrompt || 'Delete prompt');
        var trashIcon = document.createElement('span');
        trashIcon.className = 'dashicons dashicons-trash';
        trashIcon.setAttribute('aria-hidden', 'true');
        deleteBtn.appendChild(trashIcon);
        li.appendChild(deleteBtn);

        return li;
    }

    function renderPromptsList(prompts) {
        var $list = $('#sitestaffr-visibility-prompts-list');
        var listEl = $list[0];
        if (!listEl) {
            return;
        }
        clear(listEl);
        (prompts || []).forEach(function (prompt) {
            listEl.appendChild(buildPromptRow(prompt));
        });
    }

    function initPromptsAdd() {
        $('#sitestaffr-visibility-prompts-add').on('click', function () {
            var $list = $('#sitestaffr-visibility-prompts-list');
            var listEl = $list[0];
            if (!listEl) {
                return;
            }
            var max = parseInt($list.attr('data-max'), 10) || 10;
            if (listEl.children.length >= max) {
                notify(i18n.maxPrompts || 'You can track up to 10 prompts.');
                return;
            }
            var row = buildPromptRow({ id: '', text: '', type: 'branded' });
            listEl.appendChild(row);
            $(row).find('.sitestaffr-visibility-prompt-input').trigger('focus');
        });
    }

    function initPromptsDelete() {
        $('#sitestaffr-visibility-prompts-list').on('click', '.sitestaffr-visibility-prompt-delete', function () {
            $(this).closest('li').remove();
        });
    }

    function initPromptsSave() {
        $('#sitestaffr-visibility-prompts-save').on('click', function () {
            var $btn = $(this);
            var $status = $('#sitestaffr-visibility-prompts-status');
            if ($btn.prop('disabled')) {
                return;
            }

            var prompts = [];
            $('#sitestaffr-visibility-prompts-list > li').each(function () {
                var $row = $(this);
                var text = $.trim($row.find('.sitestaffr-visibility-prompt-input').val() || '');
                if (!text) {
                    return;
                }
                var type = $row.find('.sitestaffr-visibility-prompt-type').val();
                prompts.push({
                    id: $row.attr('data-id') || '',
                    text: text,
                    type: (type === 'unbranded') ? 'unbranded' : 'branded'
                });
            });

            $btn.prop('disabled', true);
            $status.text(i18n.saving || 'Saving...').css('color', '#666');

            $.post(data.ajaxurl, {
                action: 'sitestaffr_visibility_update_prompts',
                nonce: data.nonce,
                prompts: prompts
            }, function (response) {
                $btn.prop('disabled', false);
                if (response && response.success && response.data) {
                    renderPromptsList(response.data.prompts || prompts);
                    $status.text(i18n.saved || 'Saved!').css('color', '#10b981');
                    setTimeout(function () { $status.text(''); }, 2000);
                } else {
                    var respData = (response && response.data) || {};
                    $status.text(respData.message || i18n.saveFailed || 'Save failed.').css('color', '#991b1b');
                }
            }).fail(function () {
                $btn.prop('disabled', false);
                $status.text(i18n.saveFailed || 'Save failed.').css('color', '#991b1b');
            });
        });
    }

    $(document).ready(function () {
        if (!$('#sitestaffr-visibility-card').length) {
            return;
        }
        initCheckNow();
        initEmailReport();
        initPromptsAdd();
        initPromptsDelete();
        initPromptsSave();
    });
})(jQuery);
