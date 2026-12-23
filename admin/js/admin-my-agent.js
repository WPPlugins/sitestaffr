(function($) {
    'use strict';

    // Bumped from 'sitestaffr_agent_type' so the new Knowledge-first default
    // wins over any tab a returning user had remembered under the old layout.
    var AGENT_STORAGE_KEY = 'sitestaffr_agent_section';

    function initAgentSelector() {
        var $selector = $('.sitestaffr-agent-selector');
        if (!$selector.length) return;

        var $cards = $selector.find('.sitestaffr-agent-type-card:not(.is-disabled)');
        var $panels = $('.sitestaffr-agent-panel');

        // Deep link (?agent=blog&tab=settings or #sitestaffr-knowledge) wins
        // over the remembered agent.
        var params = new URLSearchParams(window.location.search);
        var urlAgent = params.get('agent');
        if (!urlAgent && window.location.hash === '#sitestaffr-knowledge') {
            urlAgent = 'knowledge';
        }
        var initial = null;
        if (urlAgent && $cards.filter('[data-agent="' + urlAgent + '"]').length) {
            initial = urlAgent;
        } else {
            initial = localStorage.getItem(AGENT_STORAGE_KEY);
        }
        if (initial) {
            var $initialCard = $cards.filter('[data-agent="' + initial + '"]');
            if ($initialCard.length) {
                activateAgent($initialCard, $cards, $panels);
            }
        }

        // Deep-linked tab inside the active panel: match the panel id exactly
        // or by suffix (tab=settings matches aria-controls="blog-tab-settings").
        var urlTab = params.get('tab');
        if (urlTab && window.SiteStaffrTabs) {
            var $activePanel = $panels.filter(':visible');
            var $tab = $activePanel.find('.sitestaffr-agent-tab').filter(function() {
                var controls = this.getAttribute('aria-controls') || '';
                return controls === urlTab || controls.endsWith('-' + urlTab);
            }).first();
            if ($tab.length) {
                $tab.trigger('click');
            }
        }

        $cards.on('click', function() {
            var $card = $(this);
            if ($card.hasClass('is-disabled')) return;
            activateAgent($card, $cards, $panels);
            localStorage.setItem(AGENT_STORAGE_KEY, $card.data('agent'));

            // Keep the URL addressable/shareable without adding history entries.
            var url = new URL(window.location.href);
            url.searchParams.set('agent', $card.data('agent'));
            url.searchParams.delete('tab');
            window.history.replaceState(null, '', url.toString());
        });
    }

    function activateAgent($card, $allCards, $panels) {
        var agent = $card.data('agent');
        $allCards.removeClass('is-active').attr('aria-checked', 'false');
        $card.addClass('is-active').attr('aria-checked', 'true');
        $panels.each(function() {
            var $panel = $(this);
            if ($panel.data('agent') === agent) {
                $panel.show();
            } else {
                $panel.hide();
            }
        });
    }

    // Tab behavior lives in the shared SiteStaffrTabs component
    // (admin/js/sitestaffr-tabs.js) — the tablist carries data-tab-storage.

    function initToggles() {
        $('.sitestaffr-ai-instruction-toggle').on('change', function() {
            var $input = $(this);
            var settingKey = $input.data('setting-key');
            var value = $input.is(':checked') ? '1' : '0';
            // Instant-save: status feedback only, no dirty tracking.
            var status = SiteStaffrSaveUX.status($input.closest('.sitestaffr-toggle-row').find('.sitestaffr-toggle-status'));

            status.saving();

            $.post(ajaxurl, {
                action: 'sitestaffr_save_agent_instruction',
                nonce: sitestaffrAgentData.nonces.agent,
                setting_key: settingKey,
                value: value
            }, function(response) {
                if (response.success) {
                    status.saved();
                } else {
                    status.error();
                    $input.prop('checked', !$input.is(':checked'));
                }
            }).fail(function() {
                status.error();
                $input.prop('checked', !$input.is(':checked'));
            });
        });
    }

    function initContactDetails() {
        $('.sitestaffr-cd-seg').on('click', '[role="radio"]', function() {
            var $choice = $(this);
            var $box = $choice.closest('.sitestaffr-cd');
            var $all = $box.find('[role="radio"]');
            var $previous = $all.filter('.is-on');
            if ($choice.is($previous)) {
                return;
            }
            var status = SiteStaffrSaveUX.status($box.find('.sitestaffr-cd-status'));
            var $line = $box.find('.sitestaffr-cd-line');
            var previousLine = $line.text();

            function show($on, line) {
                $all.removeClass('is-on').attr('aria-checked', 'false');
                $on.addClass('is-on').attr('aria-checked', 'true');
                $line.text(line);
            }

            show($choice, $choice.data('line'));
            status.saving();

            $.post(ajaxurl, {
                action: 'sitestaffr_save_agent_instruction',
                nonce: sitestaffrAgentData.nonces.agent,
                setting_key: 'ai_contact_details',
                value: $choice.data('choice')
            }, function(response) {
                if (response && response.success) {
                    status.saved();
                } else {
                    status.error();
                    show($previous, previousLine);
                }
            }).fail(function() {
                status.error();
                show($previous, previousLine);
            });
        });
    }

    function initVoiceSave() {
        // Autosaves — no Save button. The greeting and tone used to persist only on a
        // click, which is why they carried the unsaved-changes guard; autosave() keeps
        // that guard and simply removes the click. The voice select ALSO instant-saves
        // via sitestaffr-settings-voice.js, so it is left out of the payload here to
        // avoid two writers for one field.
        SiteStaffrSaveUX.autosave({
            // Greeting textarea + tone select (the tone renders inside this wrapper).
            // Deliberately NOT the whole card: the voice select is a sibling with its
            // own instant-save, and including it would give one field two writers.
            container: '.sitestaffr-agent-greeting-field',
            status: '#sitestaffr-agent-voice-save-status',
            save: function(done) {
                $.post(ajaxurl, {
                    action: 'sitestaffr_save_agent_voice',
                    nonce: sitestaffrAgentData.nonces.agent,
                    ai_voice: $('#sitestaffr-voice-select').val(),
                    custom_greeting: $('#custom_greeting').val() || '',
                    custom_greeting_tone: $('#custom_greeting_tone').val() || 'warm_neutral'
                }, function(response) {
                    if (response && response.success) {
                        done(true);
                    } else {
                        done(false, response && response.data && response.data.message);
                    }
                }).fail(function() { done(false); });
            }
        });
    }

    // No recorded sample for a tone (gentle has none yet): hide its Preview button (#354).
    function initTonePreviewVisibility() {
        var $select = $('#custom_greeting_tone');
        var $button = $('#sitestaffr-greeting-tone-preview-btn');
        if (!$select.length || !$button.length) return;
        var sync = function() {
            $button.toggle('0' !== String($select.find('option:selected').attr('data-sample')));
        };
        $select.on('change', sync);
        sync();
    }

    function initGreetingCounter() {
        var $input = $('#custom_greeting');
        if (!$input.length) return;
        $input.on('input', function() {
            var len = this.value.length;
            $input.siblings('.sitestaffr-char-count').find('.sitestaffr-char-current').text(len);
        });
    }

    function initCustomInstructions() {
        // The editor itself is the shared module — the Button screen mounts the same
        // markup inside a modal, so the behavior lives in one place.
        window.SiteStaffrCustomInstructions.init(document.getElementById('sitestaffr-ci-root'), {
            nonce: sitestaffrAgentData.nonces.agent,
            limit: (sitestaffrAgentData.customInstructions || {}).limit || 0,
            maxLength: (sitestaffrAgentData.customInstructions || {}).maxLength,
            i18n: {
                saveFailed: sitestaffrAgentData.i18n.saveFailed,
                confirmDelete: sitestaffrAgentData.i18n.confirmDelete,
                planIncludes: sitestaffrAgentData.i18n.planIncludes
            }
        });
    }

    $(document).ready(function() {
        initAgentSelector();
        initToggles();
        initContactDetails();
        initVoiceSave();
        initGreetingCounter();
        initTonePreviewVisibility();
        initCustomInstructions();
    });
})(jQuery);
