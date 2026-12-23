/**
 * Widget Settings → Chat Window: the chat panel's looks, preview and settings (#395, rebuilt for #584 and #598).
 *
 * Drives admin/views/partials/panel-settings.php (and the windows in panel-windows.php) with
 * SiteStaffrPanel.model (public/js/sitestaffr-panel.js). A look sets the style; Fine-tune counts the
 * owner's changes from it and offers one Back to <look>; choosing another look while there are changes
 * asks first, then replaces them. Color, logo, font and common questions never change with a look. All
 * of that arithmetic is the model's (changes, switchLook, backToLook, setControl); this file paints it.
 * Kept out of admin-widget-settings.js on purpose (it is already a god file).
 *
 * Nothing saves as it changes (mockup 2, approved 2026-10-26). The controls sit inside
 * `[data-autosave-skip]`, so the Chat Window section's autosave (which still saves the Old chat
 * window controls) never sees them. Every change is a draft that only redraws the preview and the
 * look pictures; the Publish bar posts it through the section save (and the brand window's logo and
 * color to Settings → Brand), Discard puts the live values back, and leaving the page or the Chat
 * Window tab with an unpublished change asks first, in a window of our own (#598). The browser's own
 * "Leave site?" still guards a typed address, a reload or a closed tab.
 *
 * "Visitors can" is not a panel control: it is a view onto #fixed_mode, which owns the site's mode.
 * Publish writes it there, and the Fixed Widget section's own autosave saves it.
 */
(function ($, root) {
	'use strict';
	// jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
	var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

	/** Most common questions on the first screen: any more and it scrolls (#598). */
	var MAX_QUESTIONS = 3;

	/**
	 * Fill a translated "%s" / "%1$s" template (this screen's data-attribute strings). A positional
	 * placeholder reads its own value, so a translation may reorder them ("%2$s ... %1$s"); a plain
	 * one takes the next unused value. Values go in as text, never read as patterns.
	 */
	function fill(template, values) {
		var next = 0;
		return String(template).replace(/%(?:(\d+)\$)?s/g, function (match, position) {
			var value = values[position ? Number(position) - 1 : next++];
			return null == value ? '' : String(value);
		});
	}

	/**
	 * The owner's words for the site's second language (#703, mockup 2): the five first-screen words and the
	 * common questions, stored as panel_<lang>_<word>. They sit beside the model's controls, never in a look
	 * and never in overrides, so a look switch leaves them alone (SiteStaffr_Panel_Look::second_key()).
	 */
	var LANGUAGE_WORDS = ['panel_greeting', 'panel_talk', 'panel_talk_note', 'panel_type', 'panel_type_note'];
	var LANGUAGE_KEY = /^panel_[a-z]{2}_(?:greeting|talk_note|talk|type_note|type|questions)$/;
	/** The panel script's own names for the words (SiteStaffr_Panel_Look::client_config()). */
	var FRAME_WORD = { panel_greeting: 'greeting', panel_talk: 'talk', panel_talk_note: 'talkNote', panel_type: 'type', panel_type_note: 'typeNote' };

	function secondKey(slot, key) {
		return 'panel_' + slot + '_' + String(key).slice('panel_'.length);
	}

	/** The second language's keys a settings object holds. */
	function languageKeys(settings) {
		return Object.keys(settings || {}).filter(function (key) {
			return LANGUAGE_KEY.test(key);
		});
	}

	/**
	 * SiteStaffr's own word for a look's English one, in the language `words` (English text -> that
	 * language) carries. A two-part greeting is translated part by part, "Talk to <name>" through its
	 * "Talk to %s" template; a word with no translation stays the look's English.
	 */
	function translateWord(english, words) {
		var text = String(null == english ? '' : english);
		if (!words || 'object' !== typeof words || '' === text) {
			return text;
		}
		if (Object.prototype.hasOwnProperty.call(words, text)) {
			return String(words[text]);
		}
		if (text.indexOf(' / ') !== -1) {
			return text.split(' / ').map(function (part) {
				return translateWord(part, words);
			}).join(' / ');
		}
		var found = text;
		Object.keys(words).some(function (key) {
			var parts = key.split('%s');
			if (2 !== parts.length || text.length <= parts[0].length + parts[1].length || 0 !== text.indexOf(parts[0]) || text.slice(text.length - parts[1].length) !== parts[1]) {
				return false;
			}
			found = String(words[key]).replace('%s', function () {
				return text.slice(parts[0].length, text.length - parts[1].length);
			});
			return true;
		});
		return found;
	}

	/** An empty box's gray word: SiteStaffr's own, in the language shown. A filled box needs none. */
	function wordPlaceholder(value, english, words) {
		return '' !== String(null == value ? '' : value).trim() ? '' : translateWord(english, words);
	}

	/** "English: Talk \u00b7 Speak, hands-free": the main language's words under a box. '' when there is none. */
	function wasLine(template, name, values) {
		var shown = (values || []).filter(function (v) {
			return '' !== String(v || '').trim();
		});
		return shown.length ? fill(template, [name, shown.join(' \u00b7 ')]) : '';
	}

	/**
	 * What visitors would see for these settings (#584): the look, which controls are the owner's own,
	 * "Visitors can", every control as it resolves, and the logo (#598: a Settings → Brand icon, or ''
	 * for the one already there). Two snapshots that match mean nothing to publish.
	 */
	function snapshot(model, looks, settings, mode, icon) {
		var resolved = model.resolve(looks, settings);
		var out = { panel_look: resolved.panel_look, panel_overrides: model.overrides(settings).join(','), mode: String(mode || ''), icon: null == icon ? '' : String(icon) };
		model.CONTROL_KEYS.forEach(function (key) {
			out[key] = String(resolved[key]);
		});
		languageKeys(settings).forEach(function (key) {
			out[key] = String(settings[key]);
		});
		return out;
	}

	function sameSnapshot(a, b) {
		var keys = Object.keys(a).concat(Object.keys(b));
		return keys.every(function (key) {
			return String(a[key]) === String(b[key]);
		});
	}

	/**
	 * What Publish posts to the Chat Window section: the panel's own keys, as the section save has
	 * always taken them, and panel_version, which switches the site to the new panel. Never mode:
	 * the Fixed Widget section owns it.
	 */
	function publishPayload(model, looks, settings) {
		var resolved = model.resolve(looks, settings);
		var out = { panel_look: resolved.panel_look, panel_overrides: model.overrides(settings).join(','), panel_version: '1' };
		model.CONTROL_KEYS.forEach(function (key) {
			out[key] = String(resolved[key]);
		});
		languageKeys(settings).forEach(function (key) {
			out[key] = String(settings[key]);
		});
		return out;
	}

	/**
	 * What Publish also writes to Settings → Brand (#598): the color, when the owner picked a new one,
	 * and the logo, when the brand window changed it ('0' is the WordPress site icon). Empty when the
	 * brand window changed neither, so a Publish that is only about the chat never touches the Brand.
	 */
	function brandPayload(model, looks, live, draft, liveIcon, icon) {
		var out = {};
		var was = String(model.resolve(looks, live).panel_color).toLowerCase();
		var now = String(model.resolve(looks, draft).panel_color).toLowerCase();
		if (now !== was && /^#[0-9a-f]{6}$/.test(now)) {
			out.color = now;
		}
		if (null != icon && String(icon) !== String(null == liveIcon ? '' : liveIcon)) {
			out.icon = String(icon);
		}
		return out;
	}

	/** Common questions as one setting: the written lines, trimmed, one per line. */
	function joinQuestions(values) {
		return values.map(function (v) {
			return String(v || '').trim();
		}).filter(function (v) {
			return '' !== v;
		}).join('\n');
	}

	/** The lines of a Common questions value. A 1.60-1.68 sentinel (NUL-led) is none. */
	function splitQuestions(value) {
		var text = String(null == value ? '' : value);
		return '\u0000' === text.charAt(0) ? [] : text.split('\n').map(function (v) {
			return v.trim();
		}).filter(function (v) {
			return '' !== v;
		});
	}

	/** A question as compared for repeats: lowercase, single spaces, no closing punctuation (SiteStaffr_Panel_Questions::key()). */
	function questionKey(question) {
		return String(null == question ? '' : question).replace(/\s+/g, ' ').trim().toLowerCase().replace(/[\s?.!]+$/, '');
	}

	/**
	 * The most asked questions that show (#622): the owner's lines take their spots first, then the
	 * line-up fills what is left of MAX_QUESTIONS, skipping any hidden and any the owner already wrote
	 * (any case). SiteStaffr_Panel_Questions::fill(), which draws the visitors' panel; the two are held
	 * to the same cases in tests/unit/panel-owner-fill.test.js.
	 */
	function fillQuestions(own, candidates, hidden) {
		var room = MAX_QUESTIONS - own.length;
		var taken = own.concat(hidden || []).map(questionKey);
		var out = [];
		(candidates || []).forEach(function (c) {
			if (out.length >= room || !c || 'object' !== typeof c || '' === String(c.question || '').trim()) {
				return;
			}
			var key = questionKey(c.question);
			if (taken.indexOf(key) === -1) {
				taken.push(key);
				out.push(c);
			}
		});
		return out;
	}

	/** Settings that only the first screen shows. A look whose first screen differs changes panel_start. */
	var FIRST_SCREEN_KEYS = ['panel_start', 'panel_questions', 'panel_questions_fill', 'panel_questions_hidden', 'panel_questions_kept', 'panel_hours', 'mode', 'panel_greeting', 'panel_talk', 'panel_talk_note', 'panel_type', 'panel_type_note', 'panel_phone_line'];

	/**
	 * The part of the preview a setting changes (#609): the outline goes round it. Anything not named
	 * here (background, corners, color, font, On phones) changes the whole window. The names are the
	 * frame's (SiteStaffrPanel.PREVIEW_PARTS) plus `panel`.
	 */
	var PART_OF = {
		panel_questions: 'questions', panel_questions_fill: 'questions', panel_questions_hidden: 'questions', panel_questions_kept: 'questions', panel_start: 'start', panel_hours: 'hours', panel_mark: 'header', mode: 'modes', icon: 'header', panel_beside: 'messages',
		panel_greeting: 'greeting', panel_talk: 'modes', panel_talk_note: 'modes', panel_type: 'modes', panel_type_note: 'modes', panel_phone_line: 'callline',
		panel_header: 'header', panel_buttons: 'modes', panel_visitor: 'messages', panel_assistant: 'messages'
	};

	/** Two keys that are one setting on screen: Background's presets and its own color (#609). */
	var ONE_SETTING = { panel_bg_color: 'panel_background', panel_blend: 'panel_color' };

	/** Settings only the conversation shows (#609): they move the preview to the chat. */
	var CHAT_KEYS = ['panel_beside', 'panel_visitor', 'panel_assistant'];

	/**
	 * Where the preview must be for a change to show (#606), and what changed (#609). The first screen
	 * for a first-screen setting, the phone for On phones (a computer never shows it). A new look
	 * carries its own On phones, but the owner chose a look, not a device: the preview stays on the
	 * device they are on. `key` is the one setting that changed ('panel_look' for a new look, '' for
	 * several at once, as Back to <look> and Discard do) and `part` the part of the window it shows in.
	 * `was` and `now` are resolved settings, with `mode` and `icon` beside them when the screen has
	 * them; null when nothing visible changed.
	 */
	function previewHint(was, now) {
		if (!was || !now) {
			return null;
		}
		var hint = {};
		var wordsChanged = Object.keys(now).some(function (key) { return LANGUAGE_KEY.test(key) && String(was[key]) !== String(now[key]); });
		if (wordsChanged || FIRST_SCREEN_KEYS.some(function (key) { return String(was[key]) !== String(now[key]); })) {
			hint.state = 'start';
		} else if (CHAT_KEYS.some(function (key) { return String(was[key]) !== String(now[key]); })) {
			hint.state = 'text';
		}
		if (String(was.panel_phone) !== String(now.panel_phone) && was.panel_look === now.panel_look) {
			hint.device = 'phone';
		}
		// On computers (#626) shows on a computer only.
		if (String(was.panel_desktop) !== String(now.panel_desktop)) {
			hint.device = 'desktop';
		}
		var keys = Object.keys(was).concat(Object.keys(now)).filter(function (key) {
			return 'panel_overrides' !== key && String(was[key]) !== String(now[key]);
		}).map(function (key) {
			// A second-language word is the same setting on screen as the main one: same row, same part.
			return LANGUAGE_KEY.test(key) ? key.replace(/^panel_[a-z]{2}_/, 'panel_') : (ONE_SETTING[key] || key);
		}).filter(function (key, i, all) {
			return all.indexOf(key) === i;
		});
		if (keys.length) {
			hint.key = keys.indexOf('panel_look') !== -1 ? 'panel_look' : (1 === keys.length ? keys[0] : '');
			hint.part = PART_OF[hint.key] || 'panel';
		}
		return hint.state || hint.device || hint.part ? hint : null;
	}

	/**
	 * The outline round a part of the preview, in the stage's own pixels (#609). `parts` is what the
	 * frame last said it drew (SiteStaffrPanel.previewParts), `scale` the frame's shrink. A part not
	 * drawn (the last question removed, hours hidden on a look without a header line) falls back to
	 * the first screen it was on, then to the whole window. A short part (one line, like the hours)
	 * has its label `below` it, where it covers no text; otherwise `inside` puts the label inside
	 * the outline (bottom left) when there is no room above it, or for a tall part like the conversation (the whole window keeps it above, as mockup 1). Null before the frame has drawn.
	 */
	function markBox(parts, part, scale, room) {
		if (!parts || !parts.panel) {
			return null;
		}
		var name = parts[part] ? part : (parts.start && 'panel' !== part ? 'start' : 'panel');
		var r = parts[name];
		var pad = 'panel' === name ? 3 : 4;
		var s = scale > 0 ? scale : 1;
		var left = r.left * s - pad;
		var top = r.top * s - pad;
		var right = r.right * s + pad;
		var bottom = r.bottom * s + pad;
		// Kept inside the stage (`room`, [width, height]), which clips: a phone's window fills it.
		if (room) {
			left = Math.max(1, left);
			top = Math.max(1, top);
			right = Math.min(room[0] - 1, right);
			bottom = Math.min(room[1] - 1, bottom);
		}
		var height = bottom - top;
		return {
			part: name,
			left: Math.round(left),
			top: Math.round(top),
			width: Math.round(right - left),
			height: Math.round(height),
			below: height < 36,
			inside: height >= 36 && (top < 28 || ('panel' !== name && height > 200))
		};
	}

	/** The Fine-tune group a look's setting sits in (#609): the badge on each group counts its changes. */
	var GROUP_OF = {
		panel_background: 'window', panel_corners: 'window', panel_start: 'first', panel_hours: 'first', panel_beside: 'convo', panel_phone: 'phones',
		panel_bg_color: 'window', panel_header: 'window', panel_buttons: 'window', panel_text: 'window', panel_visitor: 'convo', panel_assistant: 'convo'
	};

	/** "N changes from <look>" split by group: { window, first, convo, phones }. */
	function groupCounts(keys) {
		var out = { window: 0, first: 0, convo: 0, phones: 0 };
		(keys || []).forEach(function (key) {
			if (GROUP_OF[key]) {
				out[GROUP_OF[key]]++;
			}
		});
		return out;
	}

	/**
	 * Where the preview goes for a group or a part the owner picked (#609): the screen, the device, the
	 * owner's page behind the chat (On phones only, so Full screen and Half sheet look different), and
	 * the part to outline. `kind` is 'group' or 'part'.
	 */
	function focusFor(kind, name) {
		var GROUPS = { window: { part: 'panel' }, first: { state: 'start', part: 'start' }, convo: { state: 'text', part: 'messages' }, phones: { device: 'phone', page: true, part: 'panel' } };
		var PARTS = { greeting: 'start', modes: 'start', questions: 'start', callline: 'start', messages: 'text' };
		var out;
		if ('group' === kind) {
			out = $extend({}, GROUPS[name] || GROUPS.window);
		} else if ('phones' === name) {
			out = $extend({}, GROUPS.phones);
		} else {
			out = { part: name };
			if (PARTS[name]) {
				out.state = PARTS[name];
			}
		}
		out.page = !!out.page;
		return out;
	}

	function $extend(to, from) {
		Object.keys(from).forEach(function (key) {
			to[key] = from[key];
		});
		return to;
	}

	/** Does a row show? In a group, its own rows; for a part, that part's rows from any group. */
	function rowShown(rowIn, rowParts, view) {
		if (view.part) {
			return String(rowParts || '').split(/\s+/).indexOf(view.part) !== -1;
		}
		return String(rowIn) === String(view.group);
	}

	// Under node (tests/unit/panel-owner-fill.test.js) only the plain functions are wanted.
	if ('undefined' !== typeof module && module.exports) {
		module.exports = { languageKeys: languageKeys, secondKey: secondKey, translateWord: translateWord, wordPlaceholder: wordPlaceholder, wasLine: wasLine, LANGUAGE_WORDS: LANGUAGE_WORDS, fill: fill, snapshot: snapshot, sameSnapshot: sameSnapshot, publishPayload: publishPayload, brandPayload: brandPayload, joinQuestions: joinQuestions, splitQuestions: splitQuestions, questionKey: questionKey, fillQuestions: fillQuestions, previewHint: previewHint, markBox: markBox, groupCounts: groupCounts, focusFor: focusFor, rowShown: rowShown, MAX_QUESTIONS: MAX_QUESTIONS };
		return;
	}

	var Panel = root.SiteStaffrPanel;
	if (!Panel || !Panel.model) {
		return;
	}
	var Model = Panel.model;

	$(function () {
		var $root = $('.sitestaffr-ws-panel');
		if (!$root.length) {
			return;
		}

		var $section = $root.closest('.sitestaffr-ws-section');
		var looks = $root.data('panelLooks') || {};
		var brand = String($root.data('panelBrand') || '#1fb6cc');
		var brandData = $root.data('panelBrandData') || {};
		// Do visitors see the new panel yet? Until the first Publish they see the old chat window.
		var enabled = '1' === String($root.data('panelEnabled'));
		// The windows leave the tab: the leave window must show from any tab, and a hidden tab panel hides what is inside it.
		var $windows = $root.find('.sitestaffr-ws-panel-window').appendTo(document.body);
		var $all = $root.add($windows);
		var $mode = $root.find('[data-panel-mode]');
		var $fixedMode = $('#fixed_mode');
		var $fold = $root.find('[data-panel-fold]');
		var $back = $fold.find('[data-panel-back]');
		var $site = $root.find('[data-panel-site]');
		var $callLine = $root.find('[data-panel-call-line]');
		var $picture = $root.find('[data-panel-picture-row]');
		// Thumbnails of the welcome pictures this screen knows (#820): the stored one, then each the owner picks.
		var pictures = {};
		(function () {
			var $input = $picture.find('[data-panel-control="panel_picture"]');
			if ($input.val() && $input.data('panelPictureUrl')) {
				pictures[String($input.val())] = String($input.data('panelPictureUrl'));
			}
		}());
		var $bar = $section.find('[data-panel-publish]');
		var $dot = $('[data-panel-tab-dot]');
		var applying = false;
		var busy = false;
		var doneTimer = null;
		// The live preview and the look pictures, set up below, before the first paint.
		var preview = null;
		var thumbs = null;
		// The resolved settings the preview was last told about: a change's screen is read from the difference.
		var shown = null;

		function control(key) {
			return $all.find('[data-panel-control="' + key + '"]');
		}

		function seg(key) {
			return $all.find('[data-panel-seg="' + key + '"]');
		}

		function clone(obj) {
			return $.extend({}, obj);
		}

		/**
		 * A look's name. A look with no card (Quick Sheet while the half sheet is unverified) is shown
		 * as the look the screen really uses, so no sentence ever reads "Visitors still see ."
		 */
		function lookLabel(key) {
			var $button = $root.find('[data-panel-look="' + key + '"]').first();
			if (!$button.length) {
				$button = $root.find('.sitestaffr-ws-panel-look.is-active').first();
			}
			if (!$button.length) {
				$button = $root.find('[data-panel-look="front_desk"]').first();
			}
			return ssTrim($button.find('[data-panel-look-name]').text() || $button.text());
		}

		/** The model's settings object, from what the server rendered. */
		var initial = $root.data('panelSettings') || {};
		var settings = { panel_look: String(initial.panel_look || 'front_desk'), panel_overrides: String(initial.panel_overrides || '') };
		Model.CONTROL_KEYS.forEach(function (key) {
			settings[key] = undefined !== initial[key] && null !== initial[key] ? String(initial[key]) : String((looks.front_desk || {})[key]);
		});
		// The second language's words ride beside the model's controls (#703, mockup 2).
		languageKeys(initial).forEach(function (key) {
			settings[key] = String(initial[key]);
		});
		var mode = String($mode.attr('data-value') || 'both');

		// Words per language (#703 mockup 2, #766 mockup 6): '' is the main language, else that language's slot.
		var language = $root.data('panelLanguage') || null;
		var $langRow = $root.find('[data-panel-lang-seg]').closest('.sitestaffr-ws-panel-row');
		var view = '';

		/** The key a words box edits in the view shown: its own, or the second language's. */
		function wordKey(key) {
			return view ? secondKey(view, key) : key;
		}

		/** SiteStaffr's own words (English text -> language) for the view shown; null when there are none. */
		function shownWords() {
			var words = language ? (view ? ((language.words || {})[view] || language.secondWords) : language.mainWords) : null;
			return words && 'object' === typeof words && Object.keys(words).length ? words : null;
		}

		function languageValues() {
			var out = {};
			languageKeys(settings).forEach(function (key) {
				out[key] = settings[key];
			});
			return out;
		}

		// The logo: Settings → Brand's icon ("0" is the WordPress site icon), and the picture each one gives.
		var liveIcon = String(null == brandData.icon ? '0' : brandData.icon);
		var icon = liveIcon;
		var logos = { 0: String(brandData.siteLogo || '') };
		logos[liveIcon] = String(brandData.logo || '');

		function logoUrl() {
			return Object.prototype.hasOwnProperty.call(logos, icon) ? logos[icon] : '';
		}

		// What visitors see now: Discard returns to it, and the bar shows while the draft differs from it.
		var liveSettings = clone(settings);
		var live = snapshot(Model, looks, liveSettings, mode, liveIcon);

		function current() {
			return snapshot(Model, looks, settings, mode, icon);
		}

		/** An unpublished change exists (and is not being published right now). */
		function dirty() {
			return !busy && !sameSnapshot(live, current());
		}

		/** A row of buttons shows one value as pressed. */
		function paintSeg($seg, value) {
			$seg.find('button[data-value]').each(function () {
				var on = String($(this).attr('data-value')) === String(value);
				$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
			});
		}

		function writeControls() {
			var resolved = Model.resolve(looks, settings);
			// Writing a value into the picker fires its own change events; those are not edits.
			applying = true;
			Model.CONTROL_KEYS.forEach(function (key) {
				var value = resolved[key];
				control(key).val(String(value));
				if ('panel_color' !== key && 'panel_questions' !== key) {
					paintSeg(seg(key), value);
				}
			});
			languageKeys(settings).forEach(function (key) {
				control(key).val(String(settings[key]));
			});
			applying = false;
			paintColor();
			paintLogo();
			questions.paint(true);
			owner.paint();
			$root.find('.sitestaffr-ws-panel-look').each(function () {
				var on = $(this).data('panelLook') === resolved.panel_look;
				$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false')
					.closest('.sitestaffr-ws-panel-card').toggleClass('is-active', on);
			});
			// The Call us button's number shows where the look has one (#598, in place of Main action).
			$callLine.prop('hidden', !('main_actions' === resolved.panel_start || 'workshop' === resolved.panel_look));
			paintPicture(resolved);
			changed();
		}

		/** Atrium's welcome picture row (#820): shown on Atrium only, with the chosen picture's thumbnail. */
		function paintPicture(resolved) {
			var id = String(resolved.panel_picture || '');
			var url = pictures[id] || '';
			var $choose = $picture.find('[data-panel-picture-choose]');
			$picture.prop('hidden', 'atrium' !== resolved.panel_look);
			$picture.find('[data-panel-picture-thumb]').prop('hidden', !url).css('background-image', url ? 'url("' + encodeURI(url).replace(/["'()\\]/g, function (c) { return '%' + c.charCodeAt(0).toString(16); }) + '")' : '');
			$picture.find('[data-panel-picture-remove]').prop('hidden', !id);
			$choose.text(String($choose.data(id ? 'panelTextReplace' : 'panelTextChoose') || ''));
		}

		/**
		 * The outline's label for a change (#609): the setting's own name as its row or window shows it,
		 * and the look's name for a new look or several settings at once (Back to <look>, Discard).
		 */
		function hintLabel(hint, resolved) {
			if (!hint || !hint.part) {
				return '';
			}
			if (!hint.key || 'panel_look' === hint.key) {
				return lookLabel(resolved.panel_look);
			}
			return ssTrim($('icon' === hint.key ? '#sitestaffr-panel-brand-logo-label' : '#sitestaffr-label-' + hint.key).first().text());
		}

		/** Everything that follows a change: the fold's count, the brand row, the bar, the dot, the pictures. */
		function changed() {
			var resolved = Model.resolve(looks, settings);
			paintFold();
			paintSite();
			paintDraft();
			if (preview) {
				// "Visitors can" and the brand window's logo change the preview too: they are part of what it was told.
				var seen = $.extend({ mode: mode, icon: icon }, resolved, languageValues());
				var hint = previewHint(shown, seen);
				if (hint && hint.part) {
					hint.label = hintLabel(hint, resolved);
				}
				preview.changed(hint);
				shown = seen;
			}
			if (thumbs) {
				thumbs.changed();
			}
		}

		/** "Same as Workshop" or "2 changes from Workshop", with Back to Workshop while there are changes. */
		function paintFold() {
			var name = lookLabel(Model.resolve(looks, settings).panel_look);
			var count = Model.changes(looks, settings).length;
			var text = 0 === count ? fill($fold.data('panelFoldNone'), [name]) : (1 === count ? fill($fold.data('panelFoldOne'), [name]) : fill($fold.data('panelFoldMany'), [count, name]));
			$fold.find('[data-panel-fold-count]').text(text);
			$back.text(fill($fold.data('panelBackText'), [name])).prop('hidden', !count);
			// Each group's own share of the changes, on its tab (#609, mockup 2).
			var counts = groupCounts(Model.changes(looks, settings));
			$fold.find('[data-panel-group]').each(function () {
				var n = counts[String($(this).data('panelGroup'))] || 0;
				$(this).find('[data-panel-group-count]').text(String(n)).prop('hidden', !n);
			});
		}

		/* ---------- Fine-tune by where it shows: a group, or one part (#609, round 3 mockups 2 and 3) ---------- */

		var finetune = (function () {
			var view = { group: 'window', part: null };
			var groupOfPart = $fold.data('panelPartGroups') || {};
			var groupNames = $fold.data('panelGroupNames') || {};
			var $rows = $fold.find('[data-panel-pane] > [data-panel-in]');
			var $title = $fold.find('[data-panel-part-title]');

			/** The rows the view shows, and which group tab and part name read as pressed. */
			function paint() {
				$rows.each(function () {
					// A row its own script hides (the Call us line on a look without one) stays hidden.
					var shown = rowShown($(this).attr('data-panel-in'), $(this).attr('data-panel-parts'), view);
					$(this).toggleClass('is-elsewhere', !shown);
				});
				var group = view.part ? (groupOfPart[view.part] || 'window') : view.group;
				$fold.find('[data-panel-group]').each(function () {
					var on = String($(this).data('panelGroup')) === group;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
				var $chip = $fold.find('[data-panel-part]');
				$chip.each(function () {
					var on = String($(this).data('panelPart')) === String(view.part);
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
				var $on = $chip.filter('.is-active');
				$title.prop('hidden', !$on.length);
				$title.find('[data-panel-part-name]').text(ssTrim($on.text()));
				$title.find('[data-panel-part-where-text]').text(String($on.attr('data-panel-part-where') || ''));
				$fold.find('[data-panel-pane]').toggleClass('is-part', !!$on.length);
			}

			/** Show a group or a part, and move the preview to where it shows, outlined. */
			function show(kind, name) {
				view = 'group' === kind ? { group: name, part: null } : { group: groupOfPart[name] || 'window', part: name };
				$fold.prop('open', true);
				paint();
				if (preview) {
					var label = 'group' === kind ? String(groupNames[name] || '') : ssTrim($fold.find('[data-panel-part="' + name + '"]').text());
					preview.focus($.extend(focusFor(kind, name), { label: label }));
				}
			}

			$fold.on('click', '[data-panel-group]', function () {
				show('group', String($(this).data('panelGroup')));
			});
			$fold.on('click', '[data-panel-part]', function () {
				var part = String($(this).data('panelPart'));
				// The pressed part again: back to its whole group.
				if (part === view.part) {
					show('group', view.group);
					return;
				}
				show('part', part);
			});

			paint();
			return {
				show: show,
				/** A click on the preview: that part's settings, and its name pressed so the keyboard can carry on. */
				pick: function (part) {
					show('part', part);
					var $chip = $fold.find('[data-panel-part="' + part + '"]');
					if ($chip.length) {
						$chip.trigger('focus');
					}
				}
			};
		}());

		/** The brand row under the looks: the color in use, the logo, and where the color and font come from. */
		function paintSite(color) {
			var r = Model.resolve(looks, settings);
			var swatch = color || ('site' === r.panel_color ? brand : r.panel_color);
			var logo = logoUrl();
			var ends = color ? null : blendEnds(r);
			$site.find('[data-panel-site-swatch]').css('background', ends ? 'linear-gradient(135deg, ' + ends[0] + ', ' + ends[1] + ')' : (/^#[0-9a-f]{3,8}$/i.test(swatch) ? swatch : brand));
			$site.find('[data-panel-site-logo]').attr('src', logo || '').prop('hidden', !logo);
			$site.find('[data-panel-site-text]').text(
				String($site.data('site' === r.panel_color ? 'panelSiteFrom' : 'panelSiteOwn') || '') + ' · ' +
				(ssTrim($root.find('.sitestaffr-ws-panel-fonts button[data-value="' + String(r.panel_font).replace(/[^a-z0-9-]/g, '') + '"] small').text()) ||
					String($site.data('clean' === r.panel_font ? 'panelFontClean' : 'panelFontSite') || ''))
			);
		}

		/** The Live tag sits on the look visitors see, and on none before the first Publish. */
		function paintLive() {
			$root.find('[data-panel-live-tag]').each(function () {
				var key = $(this).closest('.sitestaffr-ws-panel-look').data('panelLook');
				$(this).prop('hidden', !(enabled && key === live.panel_look));
			});
		}

		/**
		 * The Publish bar. Shown while the draft differs from what visitors see, and before the first
		 * Publish (visitors then still see the old chat window, whatever the screen shows).
		 */
		function setBar(state) {
			clearTimeout(doneTimer);
			var changedNow = !sameSnapshot(live, current());
			var text;
			if ('pending' === state && !changedNow && enabled) {
				$bar.prop('hidden', true).removeClass('is-done is-error');
				return;
			}
			if ('busy' === state) {
				text = String($bar.data('panelPublishBusy'));
			} else if ('done' === state) {
				text = fill($bar.data('panelPublishDone'), [lookLabel(live.panel_look)]);
			} else if ('error' === state) {
				text = String($bar.data('panelPublishError'));
			} else {
				text = enabled ? fill($bar.data('panelPublishPending'), [lookLabel(live.panel_look)]) : String($bar.data('panelPublishOld'));
			}
			$bar.find('[data-panel-publish-text]').text(text);
			$bar.find('[data-panel-publish-lead]').prop('hidden', 'done' === state || 'error' === state);
			$bar.toggleClass('is-done', 'done' === state).toggleClass('is-error', 'error' === state);
			$bar.find('[data-panel-discard]').prop('hidden', 'done' === state || !changedNow).prop('disabled', 'busy' === state);
			$bar.find('[data-panel-publish-go]').prop('hidden', 'done' === state).prop('disabled', 'busy' === state);
			$bar.prop('hidden', false);
			if ('done' === state) {
				doneTimer = setTimeout(function () {
					setBar('pending');
				}, 4000);
			}
		}

		/** The bar, and the dot on the Chat Window tab while anything is unpublished (#598). */
		function paintDraft() {
			if (!busy) {
				setBar('pending');
			}
			$dot.prop('hidden', sameSnapshot(live, current()));
		}

		/** The owner changed one setting: the model decides whether it is now theirs. */
		function setControl(key, value) {
			settings = Model.setControl(looks, settings, key, value);
			writeControls();
		}

		/* ---------- Looks: one way back (#598, mockup 2) ---------- */

		var $switch = $windows.filter('[data-panel-switch-modal]');
		var switchTo = null;
		var switchWindow = root.SiteStaffrModal ? root.SiteStaffrModal.enhance($switch[0], { initialFocus: '[data-panel-switch-keep]' }) : null;

		function useLook(look) {
			settings = Model.switchLook(looks, settings, look).settings;
			writeControls();
		}

		/** "Switch to Concierge?": what the owner's changes are, as the rows of buttons word them. */
		function askSwitch(look, keys) {
			var from = lookLabel(Model.resolve(looks, settings).panel_look);
			var to = lookLabel(look);
			var resolved = Model.resolve(looks, settings);
			var $list = $switch.find('[data-panel-switch-list]').empty();
			var $lead = $switch.find('[data-panel-switch-lead]');
			keys.forEach(function (key) {
				var value = seg(key).find('button[data-value="' + String(resolved[key]).replace(/[^a-z_]/g, '') + '"]').first().text();
				// Corners are a size now (#609): said as the slider says it; an owner color by its code.
				if ('panel_corners' === key && 'site' !== resolved[key]) {
					value = $root.find('[data-panel-corners-out]').text();
				} else if (/^#[0-9a-f]{6}$/i.test(String(resolved[key]))) {
					value = String(resolved[key]).toUpperCase();
				}
				$('<div/>').append($('<dt/>').text(ssTrim($('#sitestaffr-label-' + key).text())), $('<dd/>').text(ssTrim(value) || String(resolved[key]))).appendTo($list);
			});
			$lead.text(1 === keys.length ? fill($lead.data('panelTextOne'), [from]) : fill($lead.data('panelTextMany'), [keys.length, from]));
			$switch.find('[data-panel-switch-title]').text(fill($switch.find('[data-panel-switch-title]').data('panelText'), [to]));
			$switch.find('[data-panel-switch-keep]').text(fill($switch.find('[data-panel-switch-keep]').data('panelText'), [from]));
			$switch.find('[data-panel-switch-go]').text(fill($switch.find('[data-panel-switch-go]').data('panelText'), [to]));
			switchTo = look;
			switchWindow.open();
		}

		$root.on('click', '.sitestaffr-ws-panel-look', function () {
			var look = String($(this).data('panelLook'));
			if (look === Model.resolve(looks, settings).panel_look) {
				return;
			}
			var keys = Model.changes(looks, settings);
			if (keys.length && switchWindow) {
				askSwitch(look, keys);
				return;
			}
			useLook(look);
		});

		$switch.on('click', '[data-panel-switch-keep]', function () {
			switchWindow.close();
		});
		$switch.on('click', '[data-panel-switch-go]', function () {
			var look = switchTo;
			switchWindow.close();
			useLook(look);
			$root.find('.sitestaffr-ws-panel-look[data-panel-look="' + look + '"]').trigger('focus');
		});

		// Back to <look>: it sits in the fold's summary, so its click must not open or close the fold.
		$back.on('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			settings = Model.backToLook(looks, settings);
			writeControls();
			$fold.children('summary').trigger('focus');
		});

		$all.on('click', '[data-panel-seg] button[data-value]', function () {
			var key = String($(this).closest('[data-panel-seg]').data('panelSeg'));
			setControl(key, String($(this).attr('data-value')));
		});

		/* ---------- Common questions: the owner's own first, open spots filled with what visitors ask most (#622, round 1 mockup 9) ---------- */

		var questions = (function () {
			var $box = $root.find('[data-panel-questions]');
			var $list = $box.find('[data-panel-q-list]');
			var $add = $box.find('[data-panel-q-add]');
			var $hiddenLine = $box.find('[data-panel-q-hidden-line]');
			var $change = $box.find('[data-panel-q-change]');
			// The line-up: what visitors asked most, then the site's own questions (SiteStaffr_Panel_Questions::candidates()).
			var auto = $box.data('panelQAuto') || [];

			function resolved() {
				return Model.resolve(looks, settings);
			}

			/** The second language's questions are plain lines the owner types: no most asked, no Keep or Hide (decision 8). */
			function questionsKey() {
				return view ? secondKey(view, 'panel_questions') : 'panel_questions';
			}

			function questionsValue() {
				return view ? String(settings[questionsKey()] || '') : resolved().panel_questions;
			}

			/** A "%d" template with its number. */
			function count(template, n) {
				return String(template || '').replace('%d', String(n));
			}

			function rowValues() {
				return $list.find('[data-panel-q]').map(function () {
					return $(this).val();
				}).get();
			}

			function hiddenLines() {
				return splitQuestions(resolved().panel_questions_hidden);
			}

			/** Originals of the most asked ones the owner kept and reworded: they never fill a spot again. */
			function keptLines() {
				return splitQuestions(resolved().panel_questions_kept);
			}

			function fillOn() {
				return !view && 'off' !== String(resolved().panel_questions_fill);
			}

			function tag(text, kind) {
				return $('<span class="sitestaffr-ws-panel-q-tag"/>').addClass(kind ? 'is-' + kind : '').text(text);
			}

			function ownRow(text) {
				var $input = $('<input type="text" maxlength="80" data-panel-q />').val(text);
				var $meta = $('<span class="sitestaffr-ws-panel-q-meta"/>').append(tag($box.data('panelQTagOwn'), 'own'));
				var $remove = $('<button type="button" class="button sitestaffr-ws-panel-q-remove" data-panel-q-remove><span aria-hidden="true">&times;</span></button>');
				return $('<li class="sitestaffr-ws-panel-q is-own"/>').append(
					$('<div class="sitestaffr-ws-panel-q-main"/>').append($input, $meta),
					$('<div class="sitestaffr-ws-panel-q-acts"/>').append($remove)
				);
			}

			/** A most asked one: tagged, with how often it was asked (or that it is the site's until visitors ask more), Keep and hide. */
			function autoRow(c) {
				var text = String(c.question);
				var $meta = $('<span class="sitestaffr-ws-panel-q-meta"/>');
				if ('visitors' === c.source) {
					var n = Number(c.count) || 0;
					$meta.append(tag($box.data('panelQTagAsked'), ''), document.createTextNode(count($box.data(1 === n ? 'panelQCountOne' : 'panelQCountMany'), n)));
				} else {
					$meta.append(tag($box.data('panelQTagSite'), 'site'), document.createTextNode(String($box.data('panelQSiteNote') || '')));
				}
				var $keep = $('<button type="button" class="button-link sitestaffr-ws-panel-q-keep" data-panel-q-keep/>')
					.text(String($box.data('panelQKeepText') || ''))
					.attr('aria-label', fill($box.data('panelQKeepLabel'), [text]));
				var $hide = $('<button type="button" class="button sitestaffr-ws-panel-q-remove" data-panel-q-hide><span aria-hidden="true">&times;</span></button>')
					.attr('aria-label', fill($box.data('panelQHideLabel'), [text]));
				return $('<li class="sitestaffr-ws-panel-q is-auto" data-panel-q-auto-row/>').attr('data-question', text).append(
					$('<div class="sitestaffr-ws-panel-q-main"/>').append($('<span class="sitestaffr-ws-panel-q-text"/>').text(text), $meta),
					$('<div class="sitestaffr-ws-panel-q-acts"/>').append($keep, $hide)
				);
			}

			/** The most asked rows under the owner's, the rows' names, Add, the hidden line and the last-changed line. */
			function paintRest() {
				var values = rowValues();
				$box.toggleClass('is-second', !!view);
				$list.children('[data-panel-q-auto-row]').remove();
				if (fillOn()) {
					fillQuestions(values, auto, hiddenLines().concat(keptLines())).forEach(function (c) {
						$list.append(autoRow(c));
					});
				}
				$list.find('[data-panel-q]').each(function (i) {
					$(this).attr('aria-label', count($box.data('panelQLabel'), i + 1));
					$(this).closest('li').find('[data-panel-q-remove]').attr('aria-label', fill($box.data('panelQRemoveLabel'), [values[i]]));
				});
				$add.prop('hidden', values.length >= MAX_QUESTIONS);
				var hidden = hiddenLines().length;
				$hiddenLine.prop('hidden', !fillOn() || !hidden);
				$hiddenLine.find('[data-panel-q-hidden-text]').text(count($box.data(1 === hidden ? 'panelQHiddenOne' : 'panelQHiddenMany'), hidden));
				$change.prop('hidden', !fillOn());
			}

			/** The setting follows the owner's rows; the preview and the bar follow the setting. */
			function save() {
				if (view) {
					settings[questionsKey()] = joinQuestions(rowValues());
				} else {
					settings = Model.setControl(looks, settings, 'panel_questions', joinQuestions(rowValues()));
				}
				control(questionsKey()).val(questionsValue());
				changed();
			}

			/** A new row of the owner's, after their others, focused. */
			function addOwn(text) {
				if ($list.find('[data-panel-q]').length >= MAX_QUESTIONS) {
					return;
				}
				var $row = ownRow(text);
				var $last = $list.children('.is-own').last();
				if ($last.length) {
					$row.insertAfter($last);
				} else {
					$list.prepend($row);
				}
				paintRest();
				save();
				$row.find('[data-panel-q]').trigger('focus');
			}

			$box.on('input', '[data-panel-q]', function () {
				save();
				// A line the owner writes that matches a most asked one takes its place.
				paintRest();
			});
			// A row left empty is a removed question.
			$box.on('focusout', '[data-panel-q]', function () {
				if ('' === ssTrim($(this).val())) {
					$(this).closest('li').remove();
					paintRest();
					save();
				}
			});
			$box.on('click', '[data-panel-q-remove]', function () {
				var $li = $(this).closest('li');
				var $next = $li.next().length ? $li.next() : $li.prev();
				$li.remove();
				paintRest();
				save();
				($next.length ? $next.find('input, button').first() : $add).trigger('focus');
			});
			$box.on('click', '[data-panel-q-add]', function () {
				addOwn('');
			});
			// Keep: the most asked one becomes the owner's, so it can be reworded.
			$box.on('click', '[data-panel-q-keep]', function () {
				var text = String($(this).closest('li').attr('data-question'));
				// The original is remembered, so once it is reworded it does not come back as a suggestion.
				var kept = keptLines();
				var key = questionKey(text);
				if (!kept.some(function (line) {
					return questionKey(line) === key;
				})) {
					setControl('panel_questions_kept', kept.concat([text]).join('\n'));
				}
				addOwn(text);
			});
			// Hide: the next in line takes its spot.
			$box.on('click', '[data-panel-q-hide]', function () {
				var text = String($(this).closest('li').attr('data-question'));
				var index = $(this).closest('li').index();
				setControl('panel_questions_hidden', hiddenLines().concat([text]).join('\n'));
				var $at = $list.children().eq(Math.min(index, $list.children().length - 1));
				($at.length ? $at.find('input, button').first() : $add).trigger('focus');
			});
			$box.on('click', '[data-panel-q-unhide]', function () {
				setControl('panel_questions_hidden', '');
				$list.find('input, button').first().trigger('focus');
			});

			return {
				/** Redraw from the settings. A row the owner is typing in is never rewritten (it would fight the cursor). */
				paint: function (rebuild) {
					if (rebuild && !$list.find('[data-panel-q]').is(':focus')) {
						$list.empty();
						splitQuestions(questionsValue()).slice(0, MAX_QUESTIONS).forEach(function (line) {
							$list.append(ownRow(line));
						});
					}
					paintRest();
				}
			};
		}());

		/* ---------- Any color, any corner, the site's fonts, the owner's words (#609, round 3 mockups 1 and 4) ---------- */

		var owner = (function () {
			var words = $fold.data('panelWords') || {};
			var RADII = { square: 2, soft: 10, round: 20 };
			var $range = $root.find('[data-panel-corners-range]');
			var $rangeOut = $root.find('[data-panel-corners-out]');
			var siteRadius = Number($root.find('[data-panel-site-radius]').attr('data-panel-site-radius')) || 12;
			// Writing a color into a picker fires its own change: that is not an edit.
			var quiet = false;

			function resolved() {
				return Model.resolve(looks, settings);
			}

			function mainHex() {
				var r = resolved();
				return 'site' === r.panel_color ? brand : String(r.panel_color);
			}

			function surface() {
				return Panel.surfaceHex(resolved(), mainHex());
			}

			/** The color a row's "Aa" stands on: the owner's, the main color, or the window; null for the look's own. */
			function shownColor(key) {
				var v = String(resolved()[key] || '');
				if ('panel_bg_color' === key) {
					return surface();
				}
				if ('main' === v) {
					return mainHex();
				}
				if (/^#[0-9a-f]{6}$/i.test(v)) {
					return v.toLowerCase();
				}
				return 'panel_buttons' === key || 'panel_visitor' === key ? mainHex() : null;
			}

			/** The main color (where Main color is not already a choice of the row) and the Brand colors. */
			function swatchList($row) {
				var out = [];
				var push = function (hex, label) {
					hex = String(hex).toLowerCase();
					if (/^#[0-9a-f]{6}$/.test(hex) && !out.some(function (s) { return s.hex === hex; })) {
						out.push({ hex: hex, label: label || hex });
					}
				};
				if (!$row.find('[data-panel-dot="main"]').length) {
					push(mainHex(), String($fold.data('panelSwatchMain') || ''));
				}
				(brandData.colors || []).forEach(function (hex) {
					if (String(hex).toLowerCase() !== mainHex().toLowerCase()) {
						push(hex);
					}
				});
				return out;
			}

			function warn($row, ratio) {
				var $w = $row.find('[data-panel-color-warn]');
				$w.text(null == ratio ? '' : fill($fold.data('panelTextRefused'), [ratio.toFixed(1)])).prop('hidden', null == ratio);
			}

			/** A color the owner picked. A text color under 4.5:1 on the window is refused, with its ratio. */
			function pick(key, value) {
				var $row = $root.find('[data-panel-color="' + key + '"]');
				if ('panel_text' === key && value) {
					var ratio = Panel.contrast(value, surface());
					if (ratio < 4.5) {
						warn($row, ratio);
						return;
					}
				}
				warn($row, null);
				setControl(key, value);
			}

			function paintColor($row) {
				var key = String($row.data('panelColor'));
				var r = resolved();
				var v = String(r[key] || '').toLowerCase();
				var main = mainHex();
				$row.find('[data-panel-color-value]').each(function () {
					var on = String($(this).attr('data-panel-color-value')) === v;
					var dot = $(this).attr('data-panel-dot');
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
					$(this).find('i').css('background', 'main' === dot ? main : '');
				});
				$row.find('[data-panel-bg]').each(function () {
					var preset = String($(this).attr('data-panel-bg'));
					var on = !r.panel_bg_color && preset === r.panel_background;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
					$(this).find('i').css('background', Panel.surfaceHex({ panel_background: preset }, main));
				});
				var list = swatchList($row);
				var $sw = $row.find('[data-panel-color-swatches]').empty();
				list.forEach(function (s) {
					var on = s.hex === v;
					$('<button type="button" class="sitestaffr-ws-panel-sw"/>')
						.attr({ 'data-panel-color-value': s.hex, title: s.label, 'aria-label': s.label, 'aria-pressed': on ? 'true' : 'false' })
						.toggleClass('is-active', on)
						.css('background-color', s.hex)
						.appendTo($sw);
				});
				// A color of the owner's own that is no swatch shows on Any color.
				var own = /^#[0-9a-f]{6}$/.test(v) && !list.some(function (s) { return s.hex === v; });
				$row.find('[data-panel-color-any]').toggleClass('is-active', own).css('--sw', own ? v : '');
				// "Aa": what visitors read there.
				var $aa = $row.find('[data-panel-aa]');
				if ('panel_text' === key) {
					var under = surface();
					var ink = /^#[0-9a-f]{6}$/.test(v) ? v : Panel.inkFor(under);
					// A text color the window no longer suits (a new background): visitors get the automatic one, and the row says why.
					if (/^#[0-9a-f]{6}$/.test(v) && Panel.contrast(v, under) < 4.5) {
						warn($row, Panel.contrast(v, under));
						ink = Panel.inkFor(under);
					}
					$aa.prop('hidden', false).find('i').css({ background: under, color: ink });
					$aa.find('[data-panel-aa-text]').text(fill($fold.data('panelAaReads'), [Panel.contrast(ink, under).toFixed(1)]));
				} else {
					var c = shownColor(key);
					$aa.prop('hidden', !c);
					if (c) {
						var dark = '#000000' === Panel.inkFor(c);
						$aa.find('i').css({ background: c, color: Panel.inkFor(c) });
						$aa.find('[data-panel-aa-text]').text(String($fold.data(dark ? 'panelAaDark' : 'panelAaLight') || ''));
					}
				}
				var $hex = $row.find('[data-panel-pop-hex]');
				var now = shownColor(key) || ('panel_text' === key && /^#/.test(v) ? v : '');
				if (now && !$hex.is(':focus') && String($hex.val()).toLowerCase() !== now) {
					quiet = true;
					$hex.val(now);
					if ($hex.data('panelIris')) {
						$hex.iris('color', now);
					}
					quiet = false;
				}
			}

			$all.on('click', '[data-panel-color] [data-panel-color-value]', function () {
				pick(String($(this).closest('[data-panel-color]').data('panelColor')), String($(this).attr('data-panel-color-value')));
			});
			$all.on('click', '[data-panel-bg]', function () {
				warn($(this).closest('[data-panel-color]'), null);
				settings = Model.setControl(looks, settings, 'panel_bg_color', '');
				setControl('panel_background', String($(this).attr('data-panel-bg')));
			});

			// Any color: a picker and a hex field open in place under the row; nothing is covered.
			$all.on('click', '[data-panel-color-any]', function () {
				var $row = $(this).closest('[data-panel-color]');
				var key = String($row.data('panelColor'));
				var $pop = $row.find('[data-panel-pop]');
				var open = $pop.prop('hidden');
				$pop.prop('hidden', !open);
				$(this).attr('aria-expanded', open ? 'true' : 'false');
				var $hex = $row.find('[data-panel-pop-hex]');
				if (open && $.fn.iris && !$hex.data('panelIris')) {
					quiet = true;
					$hex.val(shownColor(key) || surface());
					$hex.iris({
						hide: false,
						palettes: false,
						width: 220,
						target: $row.find('[data-panel-pop-picker]'),
						change: function (event, ui) {
							if (!quiet) {
								pick(key, ui.color.toString().toLowerCase());
							}
						}
					});
					$hex.data('panelIris', true);
					quiet = false;
				}
				if (open) {
					$hex.trigger('focus');
				}
			});
			$all.on('input change', '[data-panel-pop-hex]', function (e) {
				var key = String($(this).closest('[data-panel-color]').data('panelColor'));
				var raw = ssTrim(String($(this).val())).toLowerCase().replace(/^#?/, '#');
				if ('change' === e.type && /^#[0-9a-f]{3}$/.test(raw)) {
					raw = Panel.longHex(raw);
				}
				if (quiet || !/^#[0-9a-f]{6}$/.test(raw)) {
					return;
				}
				if ($(this).data('panelIris')) {
					quiet = true;
					$(this).iris('color', raw);
					quiet = false;
				}
				pick(key, raw);
			});

			// Corners: the slider's pixels; 2, 10 and 20 are the looks' own Square, Soft and Round.
			$range.on('input change', function () {
				var px = Math.max(0, Math.min(24, Number($(this).val()) || 0));
				var name = Object.keys(RADII).filter(function (k) { return RADII[k] === px; })[0];
				setControl('panel_corners', name || String(px));
			});

			// The owner's words: each key press is the draft; an empty box keeps the look's own.
			$all.on('input', '[data-panel-word]', function () {
				var key = String($(this).attr('data-panel-word'));
				if (view) {
					// The second language's words are not the look's to own: a plain value beside the controls.
					settings[wordKey(key)] = String($(this).val());
					writeControls();
					return;
				}
				setControl(key, String($(this).val()));
			});

			$all.on('click', '[data-panel-toggle]', function () {
				var key = String($(this).attr('data-panel-toggle'));
				setControl(key, 'off' === String(resolved()[key]) ? 'on' : 'off');
			});

			/** "English: Talk · Speak, hands-free" under each box while the second language is edited. */
			function paintWas(r, own) {
				var template = String($langRow.attr('data-panel-lang-was') || '');
				var name = language ? String((language.names || {})[language.main] || '') : '';
				$root.find('[data-panel-was]').each(function () {
					var values = String($(this).attr('data-panel-was')).split(' ').map(function (key) {
						return String(r[key] || '').trim() || translateWord(own[key] || '', language ? language.mainWords : null);
					});
					var text = view ? wasLine(template, name, values) : '';
					$(this).text(text).prop('hidden', '' === text);
				});
			}

			return {
				paint: function () {
					var r = resolved();
					$root.find('[data-panel-color]').each(function () {
						paintColor($(this));
					});
					var c = String(r.panel_corners);
					var px = /^\d{1,2}$/.test(c) ? Number(c) : (RADII[c] || siteRadius);
					if (!$range.is(':focus')) {
						$range.val(String(px));
					}
					$rangeOut.text(px + ' px');
					var own = words[r.panel_look] || words.front_desk || {};
					var theirs = shownWords();
					$root.find('[data-panel-word]').each(function () {
						var key = String($(this).attr('data-panel-word'));
						var value = view ? String(settings[wordKey(key)] || '') : String(r[key] || '');
						if (!$(this).is(':focus')) {
							$(this).val(value);
						}
						// An empty box shows SiteStaffr's own word for the look, in the language shown.
						$(this).attr('placeholder', own[key] ? wordPlaceholder(value, own[key], theirs) : String($fold.data('panelNoWord') || ''));
					});
					paintWas(r, own);
					$root.find('[data-panel-toggle]').each(function () {
						var on = 'off' !== String(r[String($(this).attr('data-panel-toggle'))]);
						$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
					});
				}
			};
		}());

		/* ---------- Words per language: the boxes and the preview follow one switch (#703, mockup 2) ---------- */

		/** Show the main language's words, or another language's ('' or its slot). Nothing is saved. */
		function setView(next) {
			if (!language || next === view) {
				return;
			}
			view = next;
			var name = String((language.names || {})[view || language.main] || '');
			$root.find('[data-panel-lang]').each(function () {
				var on = String($(this).attr('data-panel-lang')) === view;
				$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				if (on && $(this).attr('data-panel-lang-hint')) {
					$langRow.find('.sitestaffr-ws-panel-langhint').text(String($(this).attr('data-panel-lang-hint')));
				}
			});
			$root.find('[data-panel-preview-lang]').text(fill($langRow.attr('data-panel-lang-showing'), [name])).attr('aria-pressed', view ? 'true' : 'false');
			writeControls();
			// The first screen is where the words show; the preview asks the server for the page in that language.
			if (preview) {
				preview.changed({ state: 'start' });
			}
		}

		$root.on('click', '[data-panel-lang]', function () {
			setView(String($(this).attr('data-panel-lang')));
		});
		$root.closest('.sitestaffr-ws-section').on('click', '[data-panel-preview-lang]', function () {
			setView(view ? '' : String(language.second));
		});

		/* ---------- Color, logo and font: a window of their own (#598, mockup 1) ---------- */

		var $brandWindow = $windows.filter('[data-panel-brand-modal]');
		var $swatches = $brandWindow.find('[data-panel-brand-swatches]');
		var $hex = $brandWindow.find('[data-panel-brand-hex]');
		var opened = null;
		var irisOn = false;
		// The window steps aside while the Media Library is open (its own focus trap and Esc would fight it).
		var stepAside = false;
		var brandWindow = root.SiteStaffrModal ? root.SiteStaffrModal.enhance($brandWindow[0], {
			initialFocus: '[data-panel-brand-logo-choose]',
			// Closed any way but Done (Cancel, the X, Esc, outside it): back to what the window opened with.
			onClose: function () {
				$('body').removeClass('sitestaffr-ws-brand-open');
				if (stepAside) {
					return;
				}
				if (opened) {
					settings = opened.settings;
					icon = opened.icon;
					opened = null;
					writeControls();
				}
			}
		}) : null;

		/** The swatches: the site's color first, then the Brand colors it does not repeat. */
		function swatchList() {
			var out = [{ value: 'site', hex: brand, label: String($swatches.data('panelSwatchSite') || '') }];
			(brandData.colors || []).forEach(function (hex) {
				hex = String(hex).toLowerCase();
				if (/^#[0-9a-f]{6}$/.test(hex) && hex !== brand.toLowerCase() && !out.some(function (s) { return s.hex === hex; })) {
					out.push({ value: hex, hex: hex, label: fill($swatches.data('panelSwatchBrand'), [hex]) });
				}
			});
			return out;
		}

		/** The swatches, the picker and the hex field show the color in use. */
		function paintColor() {
			var value = String(Model.resolve(looks, settings).panel_color).toLowerCase();
			var hex = 'site' === value ? brand.toLowerCase() : value;
			$swatches.empty();
			swatchList().forEach(function (s) {
				var on = s.value === value;
				$('<button type="button" class="sitestaffr-ws-brand-swatch" data-panel-swatch/>')
					.attr({ 'data-value': s.value, title: s.hex, 'aria-label': s.label, 'aria-pressed': on ? 'true' : 'false' })
					.toggleClass('is-active', on)
					.css('background-color', s.hex)
					.appendTo($swatches);
			});
			$brandWindow.find('[data-panel-brand-chip]').css('background-color', hex);
			if (String($hex.val()).toLowerCase() !== hex && !$hex.is(':focus')) {
				applying = true;
				$hex.val(hex);
				if (irisOn) {
					$hex.iris('color', hex);
				}
				applying = false;
			}
			paintBlend();
		}

		/** The logo in the window, and whether "Use my WordPress logo" has anything to do. */
		function paintLogo() {
			var logo = logoUrl();
			$brandWindow.find('[data-panel-brand-logo-img]').attr('src', logo || '').prop('hidden', !logo);
			$brandWindow.find('[data-panel-brand-logo-empty]').prop('hidden', !!logo);
			$brandWindow.find('[data-panel-brand-logo-site]').prop('hidden', '0' === icon);
		}

		if ($.fn.iris) {
			// Iris reports the color it starts with as a change: that is not an edit.
			applying = true;
			$hex.val('site' === String(Model.resolve(looks, settings).panel_color) ? brand : String(Model.resolve(looks, settings).panel_color));
			$hex.iris({
				hide: false,
				palettes: false,
				width: 240,
				target: $brandWindow.find('[data-panel-brand-picker]'),
				change: function (event, ui) {
					if (applying) {
						return;
					}
					var hex = ui.color.toString().toLowerCase();
					if (blendEnds(Model.resolve(looks, settings))) {
						blendEdit(blendTarget, hex);
						return;
					}
					$brandWindow.find('[data-panel-brand-chip]').css('background-color', hex);
					if (hex !== String(Model.resolve(looks, settings).panel_color).toLowerCase()) {
						settings = Model.setControl(looks, settings, 'panel_color', hex);
						control('panel_color').val(hex);
						paintColor();
						changed();
					}
				}
			});
			irisOn = true;
			applying = false;
		}

		// A color code typed, pasted or filled in. The picker follows key presses only, so a paste would be missed.
		// A short code (#f60) counts once the field is left, so it never rewrites what is still being typed.
		$hex.on('input change', function (e) {
			var raw = ssTrim(String($hex.val())).toLowerCase().replace(/^#?/, '#');
			if ('change' === e.type && /^#[0-9a-f]{3}$/.test(raw)) {
				raw = '#' + raw.charAt(1) + raw.charAt(1) + raw.charAt(2) + raw.charAt(2) + raw.charAt(3) + raw.charAt(3);
			}
			if (applying || !/^#[0-9a-f]{6}$/.test(raw) || raw === String(Model.resolve(looks, settings).panel_color).toLowerCase() || blendEnds(Model.resolve(looks, settings))) {
				return;
			}
			settings = Model.setControl(looks, settings, 'panel_color', raw);
			control('panel_color').val(raw);
			if (irisOn) {
				applying = true;
				$hex.iris('color', raw);
				applying = false;
			}
			paintColor();
			changed();
		});

		$brandWindow.on('click', '[data-panel-swatch]', function () {
			setControl('panel_color', String($(this).attr('data-value')));
		});

		/* ---------- One color or a blend (#808, round 2026-11-21 mockup 5) ---------- */

		var $blends = $brandWindow.find('[data-panel-blends]');
		var blendWords = $blends.data('panelBlendWords') || {};
		var $picker = $brandWindow.find('[data-panel-brand-picker]');
		// The end the picker edits: the field last focused.
		var blendTarget = 'to';
		// Your own stays pressed while the owner edits, even through a pair that happens to match a ready-made one.
		var ownChosen = false;
		var lastBlend = String(Model.resolve(looks, settings).panel_blend || '') || 'deep';

		function mainOf(r) {
			return ('site' === r.panel_color ? brand : String(r.panel_color)).toLowerCase();
		}

		/** The blend's two ends as visitors would see them, or null for one color. */
		function blendEnds(r) {
			var spec = String(r.panel_blend || '').toLowerCase();
			if (!spec || !Panel.deepPair) {
				return null;
			}
			return 'deep' === spec ? Panel.deepPair(mainOf(r)) : [mainOf(r), spec];
		}

		/** The pressed blend: Your color, deeper, a ready-made one whose two colors match, or Your own. */
		function blendKey(r) {
			var spec = String(r.panel_blend || '').toLowerCase();
			if ('deep' === spec) {
				return 'deep';
			}
			var main = mainOf(r);
			var hit = ownChosen ? null : Panel.BLENDS.filter(function (b) { return b.from === main && b.to === spec; })[0];
			return hit ? hit.key : 'own';
		}

		/** A ratio rounded down, so the screen never says a blend reads better than it does. */
		function ratioText(x) {
			return (Math.floor(x * 10) / 10).toFixed(1);
		}

		function paintBlend() {
			if (!$blends) {
				return;
			}
			if (!Panel.BLENDS) {
				$brandWindow.find('[data-panel-blend-seg]').prop('hidden', true);
				return;
			}
			var r = Model.resolve(looks, settings);
			var ends = blendEnds(r);
			var on = !!ends;
			var key = on ? blendKey(r) : '';
			paintSeg($brandWindow.find('[data-panel-blend-seg]'), on ? 'blend' : 'one');
			$brandWindow.find('[data-panel-blend-one]').prop('hidden', on);
			$brandWindow.find('[data-panel-blend-two]').prop('hidden', !on);
			$blends.prop('hidden', !on);
			$picker.prop('hidden', on && 'own' !== key);
			if (!on) {
				$brandWindow.find('[data-panel-blend-ok], [data-panel-blend-warn]').prop('hidden', true);
				return;
			}
			if (!$blends.children().length) {
				Panel.BLENDS.concat([{ key: 'own' }]).forEach(function (b) {
					$('<button type="button" class="sitestaffr-ws-blend" data-panel-blend/>')
						.attr('data-value', b.key)
						.toggleClass('sitestaffr-ws-blend--own', 'own' === b.key)
						.text(String((blendWords.names || {})[b.key] || b.key))
						.prepend($('<i aria-hidden="true"/>').text('own' === b.key ? '+' : ''))
						.appendTo($blends);
				});
			}
			var deep = Panel.deepPair(mainOf(r));
			$blends.children().each(function () {
				var k = String($(this).attr('data-value'));
				var b = Panel.BLENDS.filter(function (x) { return x.key === k; })[0];
				var pair = 'deep' === k ? deep : (b ? [b.from, b.to] : null);
				$(this).attr('aria-pressed', k === key ? 'true' : 'false');
				if (pair) {
					$(this).children('i').css('background', 'linear-gradient(135deg, ' + pair[0] + ', ' + pair[1] + ')');
				}
			});
			['from', 'to'].forEach(function (end, i) {
				var $field = $brandWindow.find('[data-panel-blend-hex="' + end + '"]');
				if (!$field.is(':focus')) {
					$field.val(ends[i].toUpperCase());
				}
				$brandWindow.find('[data-panel-blend-chip="' + end + '"]').css('background-color', ends[i]);
			});
			var c = Panel.blendColors(ends[0], ends[1]);
			$brandWindow.find('[data-panel-blend-paint]').css({ background: 'linear-gradient(135deg, ' + ends[0] + ', ' + ends[1] + ')', color: c.ink || c.halo });
			var $ok = $brandWindow.find('[data-panel-blend-ok]');
			var $warn = $brandWindow.find('[data-panel-blend-warn]');
			$ok.prop('hidden', !c.ink).text(c.ink ? fill('#000000' === c.ink ? blendWords.okDark : blendWords.okLight, [ratioText(c.weakest)]) : '');
			$warn.prop('hidden', !!c.ink);
			if (!c.ink) {
				$warn.find('[data-panel-blend-warn-text]').text(fill(blendWords.warn, [ratioText(c.weakest)]));
				$warn.find('[data-panel-blend-fix]').prop('hidden', !c.fix)
					.text(c.fix ? fill('from' === c.fix.which ? blendWords.fixFrom : blendWords.fixTo, [c.fix.hex.toUpperCase()]) : '')
					.data('fix', c.fix);
			}
			var target = ends['from' === blendTarget ? 0 : 1];
			if (irisOn && 'own' === key && String($hex.iris('color')).toLowerCase() !== target) {
				applying = true;
				$hex.iris('color', target);
				applying = false;
			}
		}

		/** One end of the blend changed, by its field or the picker. Your color, deeper becomes the owner's own pair. */
		function blendEdit(end, hex) {
			var r = Model.resolve(looks, settings);
			var ends = blendEnds(r);
			if (!ends || hex === ends['from' === end ? 0 : 1]) {
				return;
			}
			ownChosen = true;
			if ('deep' === String(r.panel_blend)) {
				settings = Model.setControl(looks, settings, 'panel_blend', ends[1]);
			}
			settings = Model.setControl(looks, settings, 'from' === end ? 'panel_color' : 'panel_blend', hex);
			writeControls();
		}

		$brandWindow.on('click', '[data-panel-blend-seg] button[data-value]', function () {
			var spec = String(Model.resolve(looks, settings).panel_blend || '');
			if ('one' === String($(this).attr('data-value'))) {
				if (spec) {
					lastBlend = spec;
					setControl('panel_blend', '');
				}
			} else if (!spec) {
				ownChosen = false;
				setControl('panel_blend', lastBlend || 'deep');
			}
		});

		$brandWindow.on('click', '[data-panel-blend]', function () {
			var key = String($(this).attr('data-value'));
			var r = Model.resolve(looks, settings);
			var b = Panel.BLENDS.filter(function (x) { return x.key === key; })[0];
			if ('own' === key) {
				ownChosen = true;
				blendTarget = 'to';
				var ends = blendEnds(r);
				if (ends && 'deep' === String(r.panel_blend)) {
					settings = Model.setControl(looks, settings, 'panel_blend', ends[1]);
				}
				writeControls();
				return;
			}
			ownChosen = false;
			if ('deep' === key) {
				setControl('panel_blend', 'deep');
				return;
			}
			if (b) {
				settings = Model.setControl(looks, settings, 'panel_color', b.from);
				setControl('panel_blend', b.to);
			}
		});

		$brandWindow.on('focus', '[data-panel-blend-hex]', function () {
			blendTarget = String($(this).attr('data-panel-blend-hex'));
			paintBlend();
		});

		// Typed or pasted; a short code counts once the field is left, as in the one-color field.
		$brandWindow.on('input change', '[data-panel-blend-hex]', function (e) {
			var raw = ssTrim(String($(this).val())).toLowerCase().replace(/^#?/, '#');
			if ('change' === e.type && /^#[0-9a-f]{3}$/.test(raw)) {
				raw = '#' + raw.charAt(1) + raw.charAt(1) + raw.charAt(2) + raw.charAt(2) + raw.charAt(3) + raw.charAt(3);
			}
			if (!applying && /^#[0-9a-f]{6}$/.test(raw)) {
				blendEdit(String($(this).attr('data-panel-blend-hex')), raw);
			}
		});

		$brandWindow.on('click', '[data-panel-blend-fix]', function () {
			var fix = $(this).data('fix');
			if (fix && /^#[0-9a-f]{6}$/.test(String(fix.hex))) {
				blendEdit(fix.which, fix.hex);
			}
		});

		// The welcome picture (#820): the media library, images only; a draft until Publish, like every setting.
		var pictureMedia = null;
		$picture.on('click', '[data-panel-picture-choose]', function () {
			if (!root.wp || !root.wp.media) {
				return;
			}
			if (!pictureMedia) {
				var $b = $(this);
				pictureMedia = root.wp.media({ title: String($b.data('panelMediaTitle')), button: { text: String($b.data('panelMediaButton')) }, library: { type: 'image' }, multiple: false });
				pictureMedia.on('select', function () {
					var picked = pictureMedia.state().get('selection').first().toJSON();
					var sizes = picked.sizes || {};
					var id = String(parseInt(picked.id, 10) || '');
					if (!id) {
						return;
					}
					pictures[id] = String((sizes.medium && sizes.medium.url) || (sizes.thumbnail && sizes.thumbnail.url) || picked.url || '');
					setControl('panel_picture', id);
				});
			}
			pictureMedia.open();
		});
		$picture.on('click', '[data-panel-picture-remove]', function () {
			setControl('panel_picture', '');
			$picture.find('[data-panel-picture-choose]').trigger('focus');
		});

		// Replace: the media library, images only. The pick is a draft like everything else here.
		var media = null;
		$brandWindow.on('click', '[data-panel-brand-logo-choose]', function () {
			if (!root.wp || !root.wp.media) {
				return;
			}
			if (!media) {
				var $b = $(this);
				media = root.wp.media({ title: String($b.data('panelMediaTitle')), button: { text: String($b.data('panelMediaButton')) }, library: { type: 'image' }, multiple: false });
				media.on('select', function () {
					var picked = media.state().get('selection').first().toJSON();
					var sizes = picked.sizes || {};
					icon = String(picked.id);
					logos[icon] = String((sizes.thumbnail && sizes.thumbnail.url) || picked.url || '');
					paintLogo();
					changed();
				});
				// Back to the window, with everything it held, once the library closes (picked or not).
				media.on('close', function () {
					$('body').addClass('sitestaffr-ws-brand-open');
					brandWindow.open();
				});
			}
			stepAside = true;
			brandWindow.close();
			stepAside = false;
			media.open();
		});
		$brandWindow.on('click', '[data-panel-brand-logo-site]', function () {
			icon = '0';
			paintLogo();
			changed();
			$brandWindow.find('[data-panel-brand-logo-choose]').trigger('focus');
		});

		$brandWindow.on('click', '[data-panel-brand-done]', function () {
			opened = null;
			brandWindow.close();
			$site.find('[data-panel-brand-open]').trigger('focus');
		});
		$brandWindow.on('click', '[data-panel-brand-cancel]', function () {
			brandWindow.close();
		});

		$root.on('click', '[data-panel-brand-open]', function () {
			if (!brandWindow) {
				return;
			}
			opened = { settings: clone(settings), icon: icon };
			ownChosen = false;
			paintColor();
			paintLogo();
			// Wide screens keep the preview bright beside the window (the stylesheet reads this).
			// It is pinned (sticky) there; put it at its pinned spot first when the page was scrolled to somewhere
			// that leaves it partly off screen, before the window locks the page's scroll (#697).
			var pinned = root.matchMedia && root.matchMedia('(min-width: 1200px)').matches ? document.querySelector('[data-panel-preview]') : null;
			if (pinned) {
				var rect = pinned.getBoundingClientRect();
				var pinTop = parseFloat(root.getComputedStyle(pinned).top) || 0;
				if (Math.abs(rect.top - pinTop) > 1 || rect.bottom > root.innerHeight) {
					root.scrollTo({ top: (root.pageYOffset || 0) + rect.top - pinTop, left: root.pageXOffset || 0, behavior: 'instant' });
				}
			}
			$('body').addClass('sitestaffr-ws-brand-open');
			brandWindow.open();
		});

		// Match my site: the owner just confirmed a new reading of their site (the sampler announces
		// it). "Your site's color" now means a different color, so the brand this screen and its picker
		// started with is stale. A color the owner picked is theirs and stays.
		$(document).on('sitestaffr:site-style-changed', function (event) {
			var next = event && event.originalEvent && event.originalEvent.detail ? String(event.originalEvent.detail.brand || '') : '';
			if (!/^#[0-9a-f]{6}$/i.test(next)) {
				return;
			}
			brand = next;
			$root.attr('data-panel-brand', next).data('panelBrand', next);
			paintColor();
			changed();
		});

		// Visitors can: shows the draft mode. Once the panel owns the mode the Fixed Widget row is
		// hidden, so Talk only is always offered (the markup renders it); before that, Talk only is
		// shown only while it is the site's setting.
		var ownsMode = '1' === String($mode.data('panelOwnsMode'));
		function showMode(value) {
			$mode.find('button[data-value="voice"]').prop('hidden', !(ownsMode || 'voice' === value));
			paintSeg($mode, value);
		}

		/** A draft, like every other setting here: only Publish writes it to #fixed_mode. */
		function setMode(value) {
			mode = value;
			showMode(value);
			changed();
		}
		$mode.on('click', 'button[data-value]', function () {
			setMode(String($(this).attr('data-value')));
		});

		// The Fixed Widget tab changed the site's mode (its own autosave saved it), or Publish wrote it.
		var writingMode = false;
		$fixedMode.on('change', function () {
			if (writingMode) {
				return;
			}
			mode = String($(this).val());
			live = snapshot(Model, looks, liveSettings, mode, liveIcon);
			showMode(mode);
			changed();
		});

		/**
		 * Publish: the one write. The draft goes through the Chat Window section save, as the panel's
		 * keys always have, with the brand window's logo and color for Settings → Brand; a changed
		 * "Visitors can" goes to #fixed_mode for the Fixed Widget autosave. `then(ok)` hears the result.
		 */
		function publish(then) {
			if (busy) {
				return;
			}
			var sent = clone(settings);
			var sentMode = mode;
			var sentIcon = icon;
			var data = root.sitestaffr_admin_data || {};
			busy = true;
			setBar('busy');
			$.post(root.ajaxurl, { action: 'sitestaffr_save_widget_section', nonce: data.save_widget_nonce, section: 'chat', settings: publishPayload(Model, looks, settings), brand: brandPayload(Model, looks, liveSettings, settings, liveIcon, icon) })
				.done(function (res) {
					busy = false;
					if (!res || !res.success) {
						setBar('error');
						paintDraft();
						if (then) {
							then(false);
						}
						return;
					}
					// Settings → Brand as it now stands: the swatches offer its colors, "your site's color" may
					// be its new primary, and the launcher fields on this page take what the server repainted
					// (before the mode write below, whose autosave posts the Fixed Widget fields).
					if (res.data && res.data.brand) {
						brandData.colors = res.data.brand.colors || brandData.colors;
						if (/^#[0-9a-f]{6}$/i.test(String(res.data.brand.site || ''))) {
							brand = String(res.data.brand.site);
							$root.attr('data-panel-brand', brand).data('panelBrand', brand);
						}
						$(document).trigger('sitestaffr:brand-repainted', [res.data.brand]);
					}
					if (sentMode !== live.mode && $fixedMode.length) {
						writingMode = true;
						$fixedMode.val(sentMode).trigger('change');
						writingMode = false;
					}
					liveSettings = sent;
					liveIcon = sentIcon;
					live = snapshot(Model, looks, liveSettings, sentMode, liveIcon);
					enabled = true;
					$root.attr('data-panel-enabled', '1');
					// The panel owns the mode from now on (the Fixed Widget row hides on the next load), so Talk only is always offered here.
					ownsMode = true;
					$mode.find('button[data-value="voice"]').text(String($mode.data('panelVoiceOwned') || 'Talk only'));
					showMode(mode);
					// Visitors now see the new panel: the old controls are no longer theirs to style.
					$section.find('.sitestaffr-ws-legacy-chat').prop('hidden', true);
					paintLive();
					paintColor();
					// The Fixed Widget tab says whether this look sets the launcher's corners (#697).
					var published = Model.resolve(looks, sent);
					$(document).trigger('sitestaffr:chat-published', [{ look: published.panel_look, corners: published.panel_corners, hours: published.panel_hours, color: published.panel_color, blend: published.panel_blend }]);
					// An edit made while it was publishing is still a draft.
					setBar(sameSnapshot(live, current()) ? 'done' : 'pending');
					paintDraft();
					if (then) {
						then(true);
					}
				})
				.fail(function () {
					busy = false;
					setBar('error');
					paintDraft();
					if (then) {
						then(false);
					}
				});
		}

		$section.on('click', '[data-panel-publish-go]', function () {
			publish(null);
		});

		// Discard: back to what visitors see.
		$section.on('click', '[data-panel-discard]', function () {
			if (busy) {
				return;
			}
			settings = clone(liveSettings);
			icon = liveIcon;
			mode = live.mode;
			showMode(mode);
			writeControls();
			$root.find('.sitestaffr-ws-panel-look.is-active').trigger('focus');
		});

		/* ---------- Leave without publishing? (#598, mockup 3) ---------- */

		var $leave = $windows.filter('[data-panel-leave-modal]');
		var leaveTo = null;
		var leaving = false;
		var leaveWindow = root.SiteStaffrModal ? root.SiteStaffrModal.enhance($leave[0], { initialFocus: '[data-panel-leave-stay]' }) : null;

		/** Run `then` once no other section of the page has a save waiting or in flight (at most 10 seconds). */
		function afterSaves(then) {
			var sections = root.SiteStaffrWidgetSections || {};
			var started = Date.now();
			(function wait() {
				var pending = Object.keys(sections).some(function (key) {
					return sections[key] && sections[key].isDirty && sections[key].isDirty();
				});
				if (pending && Date.now() - started < 10000) {
					root.setTimeout(wait, 150);
					return;
				}
				then();
			}());
		}

		/** Ask before `go` runs: Stay, Leave anyway (go), or Publish and leave (go once it is live). */
		function askLeave(go) {
			if (!leaveWindow) {
				go();
				return;
			}
			var $text = $leave.find('[data-panel-leave-text]');
			$text.text(enabled ? fill($text.data('panelText'), [lookLabel(live.panel_look)]) : String($text.data('panelTextOld')));
			$leave.find('[data-panel-leave-error]').prop('hidden', true);
			$leave.find('.sitestaffr-modal-footer .button').prop('disabled', false);
			leaveTo = go;
			leaveWindow.open();
		}

		$leave.on('click', '[data-panel-leave-stay]', function () {
			leaveWindow.close();
		});
		$leave.on('click', '[data-panel-leave-go]', function () {
			var go = leaveTo;
			leaveWindow.close();
			go();
		});
		$leave.on('click', '[data-panel-leave-publish]', function () {
			var go = leaveTo;
			var $buttons = $leave.find('.sitestaffr-modal-footer .button').prop('disabled', true);
			publish(function (ok) {
				if (!ok) {
					$buttons.prop('disabled', false);
					$leave.find('[data-panel-leave-error]').prop('hidden', false);
					return;
				}
				// A changed "Visitors can" (and a repainted launcher) is saved by the Fixed Widget autosave:
				// leave once those saves have answered, or the page would abort them and ask again.
				afterSaves(function () {
					$buttons.prop('disabled', false);
					leaveWindow.close();
					go();
				});
			});
		});

		// A link that leaves this page (the WordPress menu, the SiteStaffr tabs, "Change"): ask first.
		// Bubble phase, so a link a script already handled (defaultPrevented) is left alone.
		document.addEventListener('click', function (e) {
			if (e.defaultPrevented || 0 !== e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || !dirty()) {
				return;
			}
			var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
			if (!a || (a.target && '_self' !== a.target) || a.hasAttribute('download')) {
				return;
			}
			var href = a.getAttribute('href') || '';
			if ('' === href || '#' === href.charAt(0) || /^javascript:/i.test(href)) {
				return;
			}
			if (a.href.split('#')[0] === root.location.href.split('#')[0]) {
				return;
			}
			e.preventDefault();
			askLeave(function () {
				leaving = true;
				root.location.href = a.href;
				// A link that never unloads the page (a download) must not switch the browser's guard off for good.
				root.setTimeout(function () {
					leaving = false;
				}, 5000);
			});
		});

		// Another tab inside Widget & Button: ask first too. Leave anyway keeps the draft (the dot on the
		// Chat Window tab says it is there); only leaving the page loses it. Capture phase on the tab
		// list, so the shared tabs script never sees the click until the owner chooses.
		var $tabList = $('#ws-tab-btn-chat').closest('[role="tablist"]');
		var passing = false;
		if ($tabList.length) {
			$tabList[0].addEventListener('click', function (e) {
				var tab = e.target && e.target.closest ? e.target.closest('[role="tab"]') : null;
				var chat = document.getElementById('ws-tab-btn-chat');
				if (passing || !tab || tab === chat || !chat.classList.contains('is-active') || !dirty()) {
					return;
				}
				e.preventDefault();
				e.stopImmediatePropagation();
				askLeave(function () {
					passing = true;
					tab.click();
					passing = false;
					tab.focus();
				});
			}, true);
		}

		// The browser's own question for what no window of ours can catch: a typed address, a reload, a closed tab.
		root.addEventListener('beforeunload', function (e) {
			if (leaving || busy || sameSnapshot(live, current())) {
				return undefined;
			}
			e.preventDefault();
			e.returnValue = '';
			return '';
		});

		/**
		 * Live preview (Task 7.3): the owner's home page in a frame, at desktop or phone width. A change
		 * is drawn once (#606): the screen asks the server for its render of the draft (color, corners,
		 * font, questions, hours) and draws when it comes. Only a render slower than LATE_MS is drawn
		 * first from the look arithmetic, so a slow site still answers the click. A change that shows on
		 * another screen or device moves the preview there in the same draw. Messages go to this site's
		 * origin only; nothing here saves. `onRender` hears each render.
		 */
		function makePreview($box, onRender, onPick) {
			var frame = $box.find('[data-panel-preview-frame]')[0];
			var stage = $box.find('[data-panel-preview-stage]')[0];
			var origin = root.location.origin;
			// The frame's own window: clear of the phone layout (480px and down) with room to spare, since a zoomed
			// or scaled screen can round a 481px frame down to 480 (#615); tall enough for the panel's full height.
			var SIZES = { desktop: [520, 760], phone: [390, 760] };
			// Lobby's two columns start at 760px wide (sitestaffr-panel-looks.css), so its computer window is wider.
			var WIDE = { lobby: 800 };
			var GAP = 20;
			var LATE_MS = 1000;
			var drawn = null;
			var device = 'desktop';
			// The markup says which state the preview opens on (the text chat, #578).
			var state = String($box.find('[data-panel-preview-state].is-active').data('panelPreviewState') || 'start');
			var render = null;
			var ready = false;
			var seq = 0;
			var timer = null;
			var late = null;
			// A change waiting for its render, and the screen and device it shows on.
			var waiting = false;
			var hint = {};
			// "This is what you changed" (#609): the part outlined, its label, and when the outline began.
			var MARK_MS = 2000;
			var $mark = $box.find('[data-panel-mark]');
			var parts = null;
			var scale = 1;
			var mark = null;
			var markTimer = null;
			// The parts an owner can click (#609, mockup 3), bottom to top: the window, then the parts on it.
			var TARGETS = ['panel', 'header', 'greeting', 'modes', 'questions', 'messages'];
			var $targets = $box.find('[data-panel-targets]');
			// On phones shows the owner's page behind the chat (#609), so Full screen and Half sheet differ.
			var page = false;

			/**
			 * The chat window alone and whole, never scrolled (Mario, 2026-10-27). The frame keeps the
			 * device's size and shrinks only when the box is smaller, and the box takes the chat's
			 * height: on a computer the panel sits at the top of the frame (it says where once drawn),
			 * on a phone the sheet rises from the bottom, so the whole frame shows.
			 */
			function sizeNow() {
				var size = SIZES[device];
				return 'desktop' === device && WIDE[settings.panel_look] ? [WIDE[settings.panel_look], size[1]] : size;
			}

			function fit() {
				var size = sizeNow();
				var room = parseFloat(root.getComputedStyle(stage).maxHeight) || size[1];
				var tall = 'desktop' === device && drawn ? Math.min(size[1], Math.ceil(drawn.bottom) + GAP) : size[1];
				var s = Math.min(1, (stage.parentNode.clientWidth || size[0]) / size[0], room / tall);
				frame.style.width = size[0] + 'px';
				frame.style.height = size[1] + 'px';
				frame.style.transform = s < 1 ? 'scale(' + s + ')' : '';
				stage.style.width = Math.floor(size[0] * s) + 'px';
				stage.style.height = Math.floor(tall * s) + 'px';
				scale = s;
				paintMark();
				paintTargets();
			}

			/** One click target per part the frame drew, over it; a part's name is its title. */
			function paintTargets() {
				$targets.empty();
				if (!parts || !onPick) {
					return;
				}
				var room = [stage.clientWidth, stage.clientHeight];
				TARGETS.forEach(function (name) {
					var b = parts[name] ? markBox(parts, name, scale, room) : null;
					if (!b || b.part !== name) {
						return;
					}
					var title = ssTrim($('[data-panel-part="' + name + '"]').first().text());
					$('<button type="button" tabindex="-1" class="sitestaffr-ws-panel-target"/>')
						.attr({ 'data-panel-target': name, title: title })
						.toggleClass('is-window', 'panel' === name)
						.css({ left: b.left + 'px', top: b.top + 'px', width: b.width + 'px', height: b.height + 'px' })
						.appendTo($targets);
				});
			}

			$targets.on('click', '[data-panel-target]', function (e) {
				e.preventDefault();
				onPick(String($(this).attr('data-panel-target')));
			});

			/**
			 * The outline round the changed part, over the frame (the frame itself takes no clicks or
			 * styles of ours). It follows each redraw while it lasts; its two seconds start once the
			 * change is drawn, then it fades.
			 */
			function paintMark() {
				var b = mark ? markBox(parts, mark.part, scale, [stage.clientWidth, stage.clientHeight]) : null;
				if (!b) {
					$mark.prop('hidden', true);
					return;
				}
				$mark.find('[data-panel-mark-label]').text(mark.label).prop('hidden', !mark.label);
				$mark.css({ left: b.left + 'px', top: b.top + 'px', width: b.width + 'px', height: b.height + 'px' })
					.toggleClass('is-inside', b.inside).toggleClass('is-below', b.below).removeClass('is-out').prop('hidden', false);
				// The two seconds start once the outline is on its own part, or the render that would draw it is in
				// (a question just added is drawn by the server's render; until then it stands on the first screen).
				if (!mark.started && (b.part === mark.part || !waiting)) {
					mark.started = true;
					clearTimeout(markTimer);
					markTimer = setTimeout(function () {
						$mark.addClass('is-out');
						markTimer = setTimeout(function () {
							mark = null;
							paintMark();
						}, 300);
					}, MARK_MS);
				}
			}

			function clearMark() {
				clearTimeout(markTimer);
				mark = null;
				paintMark();
			}

			/** The panel's own values only. */
			function payload() {
				var out = { panel_look: settings.panel_look || 'front_desk', panel_overrides: Model.overrides(settings).join(',') };
				Model.CONTROL_KEYS.forEach(function (key) {
					if (undefined !== settings[key] && null !== settings[key]) {
						out[key] = String(settings[key]);
					}
				});
				languageKeys(settings).forEach(function (key) {
					out[key] = String(settings[key]);
				});
				return out;
			}

			/**
			 * The page's language for the frame (#703): SiteStaffr's own words for it, and in the second
			 * language the owner's words and questions for it, so the draw never waits for the server.
			 */
			function languageFor() {
				if (!language) {
					return null;
				}
				var out = { words: shownWords(), dir: (view && (language.dirs || {})[view]) || 'ltr' };
				if (view) {
					Object.keys(FRAME_WORD).forEach(function (key) {
						out[FRAME_WORD[key]] = String(settings[secondKey(view, key)] || '');
					});
					out.questions = splitQuestions(settings[secondKey(view, 'panel_questions')]).slice(0, MAX_QUESTIONS);
				}
				return out;
			}

			function post() {
				if (!ready || !frame.contentWindow) {
					return;
				}
				frame.contentWindow.postMessage({ type: 'sitestaffr-panel-preview', settings: payload(), looks: looks, state: state, render: render, language: languageFor(), page: page && 'phone' === device }, origin);
			}

			/** The waiting change's screen and device, then the draw: one visible change. */
			function show() {
				if (hint.state && hint.state !== state) {
					state = hint.state;
					paintState();
				}
				if (hint.device && hint.device !== device) {
					device = hint.device;
					paintDevice();
					fit();
				}
				if (frame.style.width !== sizeNow()[0] + 'px') {
					fit();
				}
				if (hint.part) {
					// Drawn with the change: the frame says where the part is once it has redrawn.
					clearTimeout(markTimer);
					mark = { part: hint.part, label: String(hint.label || ''), started: false };
					$mark.prop('hidden', true);
				}
				hint = {};
				post();
			}

			function fetchRender() {
				var mine = ++seq;
				var data = root.sitestaffr_admin_data || {};
				var body = { action: 'sitestaffr_panel_preview', nonce: data.save_widget_nonce, settings: payload(), mode: mode };
				if (language) {
					body.preview_language = view || 'main';
				}
				// An unpublished logo from the brand window: the server draws the picture it gives.
				if (icon !== liveIcon) {
					body.icon = icon;
				}
				clearTimeout(late);
				late = setTimeout(function () {
					// Slow: draw from the look arithmetic now; the render still follows.
					if (mine === seq && waiting) {
						render = null;
						show();
					}
				}, LATE_MS);
				$.post(root.ajaxurl, body)
					.done(function (res) {
						if (mine !== seq) {
							return;
						}
						clearTimeout(late);
						waiting = false;
						render = res && res.success ? res.data : null;
						show();
						if (render && onRender) {
							onRender(render);
						}
					})
					.fail(function () {
						if (mine === seq) {
							clearTimeout(late);
							waiting = false;
							render = null;
							show();
						}
					});
			}

			function load() {
				if (!frame.getAttribute('src')) {
					frame.setAttribute('src', String($box.data('panelPreviewUrl')));
				}
			}

			function paintDevice() {
				$box.find('[data-panel-preview-device]').each(function () {
					var on = $(this).data('panelPreviewDevice') === device;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
			}

			function paintState() {
				$box.find('[data-panel-preview-state]').each(function () {
					var on = $(this).data('panelPreviewState') === state;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
			}

			root.addEventListener('message', function (e) {
				if (e.origin !== origin || e.source !== frame.contentWindow || !e.data) {
					return;
				}
				if ('sitestaffr-panel-preview-drawn' === e.data.type && e.data.box) {
					drawn = e.data.box;
					parts = e.data.parts && 'object' === typeof e.data.parts ? e.data.parts : { panel: e.data.box };
					fit();
					return;
				}
				if ('sitestaffr-panel-preview-ready' !== e.data.type) {
					return;
				}
				ready = true;
				post();
				fetchRender();
			});

			// The owner's own pick of device or screen wins over a waiting change's.
			$box.on('click', '[data-panel-preview-device]', function () {
				device = String($(this).data('panelPreviewDevice'));
				delete hint.device;
				clearMark();
				paintDevice();
				fit();
				post();
			});

			$box.on('click', '[data-panel-preview-state]', function () {
				state = String($(this).data('panelPreviewState'));
				delete hint.state;
				clearMark();
				paintState();
				post();
			});

			// On a phone-sized screen the desktop page is mostly out of the box; Phone shows the chat whole (#584).
			if (root.matchMedia && root.matchMedia('(max-width: 782px)').matches) {
				device = 'phone';
				paintDevice();
			}

			fit();
			root.addEventListener('resize', fit);
			// The home page loads only once the preview is on screen (the Chat Window tab may be closed).
			if (root.IntersectionObserver) {
				new root.IntersectionObserver(function (entries, observer) {
					if (entries.some(function (entry) { return entry.isIntersecting; })) {
						observer.disconnect();
						fit();
						load();
					}
				}).observe(stage);
			} else {
				load();
			}

			return {
				/**
				 * The owner picked a group or a part (#609): its screen and device, the page behind on
				 * phones, and the part outlined with its name. Drawn now; nothing waits for a render.
				 */
				focus: function (f) {
					if (f.state && f.state !== state) {
						state = f.state;
						delete hint.state;
						paintState();
					}
					if (f.device && f.device !== device) {
						device = f.device;
						delete hint.device;
						paintDevice();
						fit();
					}
					page = !!f.page;
					clearTimeout(markTimer);
					mark = f.part ? { part: f.part, label: String(f.label || ''), started: false } : null;
					$mark.prop('hidden', true);
					post();
				},
				/** The draft changed. `next` ({state, device}) is where the change shows, or null. */
				changed: function (next) {
					hint = $.extend(hint, next || {});
					waiting = true;
					// Typing a question changes the draft on every key: one render for the pause, not one per key.
					clearTimeout(timer);
					timer = setTimeout(fetchRender, 150);
				}
			};
		}

		/**
		 * The look pictures (mockup 3): each card shows the real first screen of that look, in the
		 * owner's colors, as choosing it would give it (its own style; the owner's color, logo, font and
		 * questions). Each is a small
		 * same-origin frame running the visitor panel's own drawing code (SiteStaffrPanel.startPreview)
		 * with the server's render of the draft, scaled down. The frames take no clicks or focus.
		 */
		function makeThumbs(data) {
			if (!data || !data.js || !Panel.previewAttrs) {
				return null;
			}
			var render = data.render || {};
			var BOX = [400, 560];
			var RADII = { square: 2, soft: 10, round: 20 };
			var timer = null;
			var items = [];
			var attr = function (s) {
				return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
			};
			// The live page copies these through SiteStaffrChatStyle (sitestaffr-core.js), which the
			// frame does not load: the same copy, for the attributes and properties the preview sets.
			var shim = 'window.SiteStaffrChatStyle={apply:function(r,el){' +
				JSON.stringify(['--ss-radius', '--ss-site-font', '--ss-logo'].concat(Panel.OWN_VARS || [])) + '.forEach(function(p){var v=r.style.getPropertyValue(p);if(v)el.style.setProperty(p,v);});' +
				'var m={"--ss-brand":"--widget-bg-color","--ss-brand-rgb":"--widget-bg-rgb","--ss-brand-text":"--widget-accent-text"};' +
				'Object.keys(m).forEach(function(p){var v=r.style.getPropertyValue(p).trim();if(v&&v!=="initial")el.style.setProperty(m[p],v);});' +
				'Array.prototype.forEach.call(r.attributes,function(a){if(a.name.indexOf("data-ssp-")===0)el.setAttribute(a.name,a.value);});}};';
			var html = '<!doctype html><html><head><meta charset="utf-8">' +
				(data.css || []).map(function (href) { return '<link rel="stylesheet" href="' + attr(href) + '">'; }).join('') +
				'<style>html,body{margin:0;height:100%;overflow:hidden;background:transparent}' +
				'.sitestaffr-chat-panel,.sitestaffr-chat-panel *{transition:none!important;animation:none!important}</style>' +
				'<script>' + shim + '<\/script></head><body><div id="sitestaffr-widget" class="position-bottom-right"></div>' +
				'<script src="' + attr(data.js) + '"><\/script></body></html>';

			/** The render for one card: the draft as that look would give it. */
			function renderFor(look) {
				var tried = Model.switchLook(looks, settings, look).settings;
				var r = Model.resolve(looks, tried);
				var logo = logoUrl();
				var vars = $.extend({}, render.vars || {});
				vars['--ss-radius'] = (/^\d{1,2}$/.test(String(r.panel_corners)) ? Math.min(24, Number(r.panel_corners)) : (RADII[r.panel_corners] || data.siteRadius || 12)) + 'px';
				if (logo && ('logo' === r.panel_mark || 'logo' === r.panel_beside)) {
					vars['--ss-logo'] = 'url("' + logo.replace(/["\\\n\r]/g, '') + '")';
				} else {
					delete vars['--ss-logo'];
				}
				return {
					attrs: Panel.previewAttrs(looks, tried, logo),
					vars: vars,
					config: $.extend({}, render.config || {}, { look: r.panel_look, start: r.panel_start, mode: mode, logo: logo })
				};
			}

			function draw(item) {
				var win = item.frame && item.frame.contentWindow;
				if (!item.ready || !win || !win.SiteStaffrPanel || !win.SiteStaffrPanel.startPreview) {
					return;
				}
				var r = renderFor(item.look);
				if (!item.preview) {
					item.preview = win.SiteStaffrPanel.startPreview(win.document, { panel: r.config });
				}
				if (item.preview) {
					item.preview.apply({ render: r, state: 'start' });
				}
			}

			function scale(item) {
				if (item.frame) {
					item.frame.style.transform = 'scale(' + (item.box.clientWidth / BOX[0]) + ')';
				}
			}

			function build(item) {
				if (item.frame) {
					return;
				}
				var frame = document.createElement('iframe');
				frame.setAttribute('tabindex', '-1');
				frame.setAttribute('aria-hidden', 'true');
				frame.setAttribute('title', '');
				frame.style.width = BOX[0] + 'px';
				frame.style.height = BOX[1] + 'px';
				frame.addEventListener('load', function () {
					item.ready = true;
					draw(item);
				});
				frame.srcdoc = html;
				item.frame = frame;
				item.box.appendChild(frame);
				scale(item);
			}

			$root.find('[data-panel-thumb]').each(function () {
				items.push({ look: String($(this).data('panelThumb')), box: this, frame: null, ready: false, preview: null });
			});

			var buildAll = function () {
				items.forEach(build);
			};
			var cards = $root.find('.sitestaffr-ws-panel-cards')[0];
			if (root.IntersectionObserver && cards) {
				new root.IntersectionObserver(function (entries, observer) {
					if (entries.some(function (entry) { return entry.isIntersecting; })) {
						observer.disconnect();
						buildAll();
					}
				}).observe(cards);
			} else {
				buildAll();
			}
			if (root.ResizeObserver) {
				var ro = new root.ResizeObserver(function () {
					items.forEach(scale);
				});
				items.forEach(function (item) {
					ro.observe(item.box);
				});
			}

			return {
				/** Redraw from the draft; a new server render replaces the colors, fonts and questions. */
				changed: function (next) {
					if (next) {
						render = next;
					}
					clearTimeout(timer);
					timer = setTimeout(function () {
						items.forEach(draw);
					}, next ? 0 : 150);
				}
			};
		}

		thumbs = makeThumbs($root.data('panelThumbs'));

		// Beside the looks, inside the panel's own markup (#578, #584).
		var $previewBox = $root.closest('.sitestaffr-ws-section').find('[data-panel-preview]');
		if ($previewBox.length) {
			preview = makePreview($previewBox, function (render) {
				if (thumbs) {
					thumbs.changed(render);
				}
				if (render && render.vars && render.vars['--ss-brand']) {
					paintSite(String(render.vars['--ss-brand']));
				}
			}, finetune.pick);
		}

		showMode(mode);
		paintLive();
		writeControls();
	});
})('undefined' !== typeof jQuery ? jQuery : null, 'undefined' !== typeof window ? window : globalThis);
