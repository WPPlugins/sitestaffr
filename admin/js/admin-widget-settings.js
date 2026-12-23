/**
 * SiteStaffr Widget Settings - Live Preview
 *
 * Provides real-time preview of widget appearance as admin changes settings.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      0.11.95
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/assets/js
 */

(function($) {
	'use strict';
	// jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
	var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

	/**
	 * Initialize live preview functionality when DOM is ready.
	 */
	$(document).ready(function() {
		// Initialize color pickers
		initColorPickers();

		// Initialize border radius lock/unlock controls
		initRadiusControls();

		// Initialize live previews
		initFixedWidgetPreview();
		initButtonWidgetPreview();

		// Watch for settings changes
		watchFixedWidgetSettings();
		initIconPicker();
		watchButtonWidgetSettings();

		// Initialize copy buttons
		initCopyButtons();

		// Initialize voice preview buttons
		initVoicePreviewButtons();

		// Initialize per-section AJAX save buttons
		initSectionSave();

		// Presets row + brand color + reset-to-preset
		initPresets();

		// "Use my brand color" (Settings → Brand)
		initBrandFollow();

		// Preset cards in the section's brand color
		syncPresetSwatches('fixed');
		syncPresetSwatches('button');

		// Preview backdrop toggle (light / dark / custom)
		initPreviewBackdrops();

		// Border-dependent field visibility (tabs = shared component)
		toggleBorderDependents('fixed');
		toggleBorderDependents('button');

		// The Button section is a list of buttons; one is open at a time.
		initButtonList();

		// The Form section is a list of forms; one is open at a time, or none.
		initFormList();

		// The form editor's own fields (questions, wording) plus the button's form picker.
		// ⚠️ Independent of initButtonList(): the Form tab's editor works with no Button section
		// on the page at all, and used to only get wired when initButtonList() ran, which
		// returns early without #sitestaffr-button-list.
		initContactFields();

		// The dialog the Form section's "Create a form" opens, and the modal a button will use
		// (Task 3) to edit its form without leaving the button.
		initFormModal();

		// The button's Form row: Edit opens that same dialog on the button's own form.
		initButtonFormRow();

		// "Edit these" on a button's inherited instructions — a dialog, not a trip to
		// another screen.
		initBusinessInstructionsModal();

		// Chat Window tab: presets that pre-fill eight controls, and a live preview.
		initChatWindow();

		// The Button tab opens on the Default button (#631). Last, so the form row, the
		// instructions and the preview it fills are all wired first.
		if ($('#sitestaffr-button-list').length && buttonRecords[defaultButtonKey()]) {
			openButton(defaultButtonKey());

			// A link from My AI Agent names the button to open.
			var linked = new URLSearchParams(window.location.search).get('button');
			if (linked && Object.prototype.hasOwnProperty.call(buttonRecords, linked)) {
				openButton(linked);
			}
		}

	});

	// =========================================================================
	// CHAT WINDOW (#236) — what a visitor sees once they open the widget.
	//
	// A preset is a set of starting values (#332): a preset click WRITES every control the
	// owner has not changed by hand, and the controls are the truth afterwards. What the owner
	// changed is #chat_overrides; Reset to preset clears it. The option set never changes with
	// the preset. The preset table comes from the server
	// (SiteStaffr_Widget_Settings_Provider::CHAT_PRESETS via data-chat-presets) so there is
	// one copy of it, not a PHP one and a JS one that drift.
	// =========================================================================

	function rgbOf(hex) {
		var h = String(hex || '').replace('#', '');
		if (h.length === 3) {
			h = h.replace(/(.)/g, '$1$1');
		}
		return [0, 2, 4].map(function(i) { return parseInt(h.substr(i, 2), 16); });
	}

	function luminance(hex) {
		var ch = rgbOf(hex).map(function(c) { return Math.pow(c / 255, 2.2); });
		return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
	}

	// Pure black or white by WCAG luminance, crossing at 0.179 — the server's wcag_ink().
	function wcagInk(hex) {
		return luminance(hex) > 0.179 ? '#000000' : '#ffffff';
	}

	// A mid-tone deepened to take white ink — the server's text_safe_fill().
	function textSafeFill(hex) {
		var lum = luminance(hex);
		var k = (lum > 0.179 && lum < 0.30) ? Math.pow(0.175 / lum, 0.4545) : 1;
		return '#' + rgbOf(hex).map(function(c) { return ('0' + Math.round(c * k).toString(16)).slice(-2); }).join('');
	}

	function initChatWindow() {
		var $section = $('.sitestaffr-ws-section[data-section="chat"]');
		if (!$section.length) {
			return;
		}

		var presets = $section.data('chatPresets') || {};
		var $preview = $('#sitestaffr-chat-window-preview');
		var $targets = $preview.find('.sitestaffr-landing-card, .sitestaffr-chat-panel');
		var $presetInput = $('#chat_preset');
		var $overridesInput = $('#chat_overrides');
		var applying = false;

		function control(key) {
			return $section.find('[data-chat-control="' + key + '"]');
		}

		function readControls() {
			return {
				chat_header: control('chat_header').val(),
				chat_avatar: control('chat_avatar').val(),
				chat_visitor: control('chat_visitor').val(),
				chat_assistant: control('chat_assistant').val(),
				chat_background: control('chat_background').val(),
				chat_corners: parseInt(control('chat_corners').val(), 10) || 0,
				chat_font: control('chat_font').val(),
				chat_labels: control('chat_labels').val(),
				chat_header_color: control('chat_header_color').val(),
				chat_visitor_color: control('chat_visitor_color').val(),
				chat_assistant_color: control('chat_assistant_color').val()
			};
		}

		// The owner's own colors (#314): which choice each belongs to, and the name its
		// custom properties carry — CHAT_CUSTOM_COLORS, sent by the server.
		var CUSTOMS = $section.data('chatCustoms') || {};

		function customColor(key) {
			var val = control(key).val();
			return /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(val || '') ? val : '';
		}

		// The chat window's brand is Settings → Brand (#331), never the launcher's colors.
		function brandColor() {
			var val = $section.data('chatBrand');
			return /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(val || '') ? val : '#1FB6CC';
		}

		// The server's text_step(): a color as a line on the light surface, L at most 0.16.
		function textStep(hex) {
			var lum = luminance(hex);
			var k = lum > 0.16 ? Math.pow(0.16 / lum, 0.4545) : 1;
			return '#' + rgbOf(hex).map(function(c) {
				return ('0' + Math.floor(c * k).toString(16)).slice(-2);
			}).join('');
		}

		// sRGB luminance, the same test the provider uses for ink on a colored surface.
		function isLight(hex) {
			var h = hex.replace('#', '');
			if (h.length === 3) {
				h = h.replace(/(.)/g, '$1$1');
			}
			var r = parseInt(h.substr(0, 2), 16);
			var g = parseInt(h.substr(2, 2), 16);
			var b = parseInt(h.substr(4, 2), 16);
			return ((0.2126 * r) + (0.7152 * g) + (0.0722 * b)) / 255 > 0.55;
		}

		function renderPreview() {
			var c = readControls();
			var brand = brandColor();
			var logo = $section.data('chatLogo') || '';

			// Each "Custom color" picker shows only while its choice is Custom; a Custom
			// with no valid color renders as the brand, as chat_style() does.
			$.each(CUSTOMS, function(key, spec) {
				$section.find('[data-chat-custom-for="' + spec[0] + '"]').prop('hidden', c[spec[0]] !== 'custom');
				if (c[spec[0]] === 'custom' && !customColor(key)) {
					c[spec[0]] = (presets.signature || {})[spec[0]];
				}
			});
			var surfaceDark = c.chat_background === 'deep' ||
				(c.chat_background === 'custom' && wcagInk(textSafeFill(customColor('chat_background_custom'))) === '#ffffff');

			$targets.each(function() {
				var el = this;
				el.setAttribute('data-ss-header', c.chat_header);
				el.setAttribute('data-ss-avatar', c.chat_avatar === 'logo' && !logo ? 'on' : c.chat_avatar);
				el.setAttribute('data-ss-header-color', c.chat_header_color);
				el.setAttribute('data-ss-visitor-color', c.chat_visitor_color);
				el.setAttribute('data-ss-ai-color', c.chat_assistant_color);
				el.setAttribute('data-ss-surface', surfaceDark ? 'dark' : 'light');
				$.each(CUSTOMS, function(key, spec) {
					var hex = customColor(key) ? textSafeFill(customColor(key)) : '';
					if (c[spec[0]] === 'custom' && hex) {
						var ink = wcagInk(hex);
						el.style.setProperty('--ss-' + spec[1] + '-custom', hex);
						el.style.setProperty('--ss-' + spec[1] + '-ink', ink);
						el.style.setProperty('--ss-' + spec[1] + '-counter', ink === '#000000' ? '#ffffff' : '#000000');
						el.style.setProperty('--ss-' + spec[1] + '-text', textStep(hex));
					} else {
						el.style.removeProperty('--ss-' + spec[1] + '-custom');
					}
				});
				if (logo) {
					el.style.setProperty('--ss-logo', 'url("' + logo + '")');
				}
				this.setAttribute('data-ss-visitor', c.chat_visitor);
				this.setAttribute('data-ss-assistant', c.chat_assistant);
				this.setAttribute('data-ss-background', c.chat_background);
				this.setAttribute('data-ss-font', c.chat_font);
				this.setAttribute('data-ss-labels', c.chat_labels);
				this.style.setProperty('--ss-corners', c.chat_corners + 'px');
				this.style.setProperty('--widget-bg-color', brand);
				// Mirrors accent_style_vars(): a light brand gets a darker step for lines and icons.
				if (isLight(brand)) {
					this.style.setProperty('--widget-accent-text', 'color-mix(in srgb, ' + brand + ' 50%, #000000)');
				} else {
					this.style.removeProperty('--widget-accent-text');
				}
			});
			control('chat_corners').siblings('.sitestaffr-ws-range-value').text(c.chat_corners + 'px');
		}

		function overrides() {
			var val = $overridesInput.val();
			return val ? val.split(',') : [];
		}

		function setOverrides(list) {
			$overridesInput.val(list.join(',')).trigger('change');
			markPreset($presetInput.val());
		}

		function markPreset(name) {
			var customized = overrides().length > 0;
			$section.find('.sitestaffr-ws-chat-preset').each(function() {
				var on = $(this).data('chatPreset') === name;
				$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				$(this).find('.sitestaffr-ws-chat-preset-customized').prop('hidden', !(on && customized));
			});
			$section.find('.sitestaffr-ws-chat-reset').prop('disabled', !customized);
		}

		// Fill the controls from a preset, skipping the ones in `keep`.
		function fill(name, keep) {
			applying = true;
			$.each(presets[name], function(key, value) {
				if (keep.indexOf(key) === -1) {
					control(key).val(String(value)).trigger('change');
				}
			});
			applying = false;
			$presetInput.val(name).trigger('change');
			markPreset(name);
			renderPreview();
		}

		$section.on('click', '.sitestaffr-ws-chat-preset', function() {
			var name = $(this).data('chatPreset');
			if (presets[name]) {
				fill(name, overrides());
			}
		});

		$section.on('click', '.sitestaffr-ws-chat-reset', function() {
			var name = $presetInput.val();
			if (presets[name]) {
				setOverrides([]);
				fill(name, []);
			}
		});

		// A hand edit is the owner's own and survives switching presets. Edited back to the
		// preset's own value, it is not an override any more. A custom color has no preset
		// value, so picking one always is.
		$section.on('input change ss-color-change', '[data-chat-control]', function() {
			renderPreview();
			if (applying) {
				return;
			}
			var key = $(this).data('chatControl');
			var preset = presets[$presetInput.val()] || {};
			var list = overrides().filter(function(k) { return k !== key; });
			if (!preset.hasOwnProperty(key) || String(preset[key]) !== String(control(key).val())) {
				list.push(key);
			}
			// A picked color counts only while its choice is Custom: set back to the brand, it
			// shows nothing, and the look matches the preset again.
			list = list.filter(function(k) {
				return !CUSTOMS[k] || control(CUSTOMS[k][0]).val() === 'custom';
			});
			setOverrides(list);
		});

		renderPreview();
	}

	// =========================================================================
	// BUTTONS — the Button section is a list, not a single widget.
	//
	// Default is simply the first card, not a separate screen: its styling reads
	// through to the global widget settings, so every existing preset-less
	// shortcode is unchanged. Opening a card moves the single editor pane into
	// it — one editor, so the preview and preset code keep working on the fixed
	// #button_* ids they were written against.
	// =========================================================================

	// null = every card collapsed. The section loads with the Default button open (#631), and it
	// stays open until the owner opens, creates or duplicates another one.
	var currentButtonKey = null;
	var buttonRecords = (window.sitestaffr_admin_data && sitestaffr_admin_data.buttons) || {};

	// True only while a record is being written into the editor fields. Loading is not editing:
	// without this, opening a card marks the section dirty (the color pickers fire `change` on
	// every programmatic write) and queues a save of a button the owner never touched — which,
	// landing after they had moved on, wrote one button's look onto another.
	var loadingButton = false;

	/**
	 * What the save should post for the edit being made right now.
	 *
	 * Handed to the autosave's `snapshot` hook, which calls it at queue/flush time — the moment
	 * of the edit — rather than when the request goes out. By then the editor may be showing a
	 * different button, and reading the fields then is what wrote one button's look onto
	 * another. Null means "nothing to capture", which keeps the last snapshot standing.
	 */
	function snapshotButtonEdit() {
		if (loadingButton || !currentButtonKey) {
			return null;
		}

		var record = buttonRecords[currentButtonKey] || {};

		return {
			settings: collectSectionFields($('.sitestaffr-ws-section[data-section="button"]')),
			button_key: currentButtonKey,
			// Sent as JSON: instructions are a list of objects, and jQuery would otherwise
			// flatten them into instructions[0][text] keys.
			instructions: JSON.stringify(currentInstructions()),
			contact_fields: JSON.stringify(record.contact_fields || []),
			// The Guided Form this button opens. The POINTER only — the form itself saves on the
			// Form tab, or from the modal, through the form section's own autosave. It used to
			// ride along here, which meant editing one form from two buttons had each write
			// stomping the other's questions.
			form: record.form || '',
			excluded: JSON.stringify(record.excluded || []),
			collect_contact: $('#sitestaffr_button_collect').val() || 'inherit',
			disregard_pii: $('#sitestaffr_button_pii').val() || 'inherit',
			// Explicit 0/1 — an unticked checkbox posts nothing, and "absent" would read as
			// "unchanged" on the server rather than "off".
			//
			// ⚠️ From the record, never from a control. The checkbox is gone (#369: an attached
			// form always opens on its first question, so it did nothing), and reading a missing
			// control posts 0 on every save, silently clearing a pre-Forms button's stored value.
			start_in_collection: record.start_in_collection ? 1 : 0,
			greeting: $('#sitestaffr_button_greeting').val() || ''
		};
	}

	function defaultButtonKey() {
		return (window.sitestaffr_admin_data && sitestaffr_admin_data.button_default_key) || 'default';
	}

	function shortcodeFor(key) {
		return key === defaultButtonKey()
			? '[sitestaffr_button]'
			: '[sitestaffr_button preset="' + key + '"]';
	}

	// Escapes for both text and attribute values. Quotes matter: a preset shortcode carries
	// double quotes, and without &quot; its data-shortcode attribute ended at the first one,
	// so Copy gave "[sitestaffr_button preset=".
	function esc(text) {
		return String(text == null ? '' : text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	/**
	 * Render the card list. Rows are markup, not templates, so the whole list can be
	 * re-rendered after any create/duplicate/delete without reloading the page.
	 */
	function renderButtonList() {
		var $list = $('#sitestaffr-button-list');
		if (!$list.length) {
			return;
		}

		var $editor = $('#sitestaffr-button-editor').detach();
		$list.empty();

		$.each(buttonRecords, function(key, record) {
			var isDefault = key === defaultButtonKey();
			var open = key === currentButtonKey;
			var count = (record.instructions || []).length;

			var $card = $(
				'<div class="sitestaffr-ws-button-card' + (open ? ' is-open' : '') + '" data-key="' + esc(key) + '">' +
					'<div class="sitestaffr-ws-button-card-head" tabindex="0" role="button" aria-expanded="' + (open ? 'true' : 'false') + '">' +
						'<span class="sitestaffr-ws-button-card-toggle dashicons ' + (open ? 'dashicons-arrow-down-alt2' : 'dashicons-arrow-right-alt2') + '"></span>' +
						'<span class="sitestaffr-ws-button-card-name">' + esc(record.label || key) + '</span>' +
						(isDefault
							? '<span class="sitestaffr-ws-button-card-tag">' + esc(wsI18n('always_on')) + '</span>'
							: (record.enabled ? '' : '<span class="sitestaffr-ws-button-card-tag is-off">' + esc(wsI18n('off')) + '</span>')) +
						(count ? '<span class="sitestaffr-ws-button-card-ci">' + count + ' ' + esc(count === 1 ? wsI18n('instruction') : wsI18n('instructions')) + '</span>' : '') +
						'<code class="sitestaffr-ws-shortcode-click sitestaffr-ws-button-card-code" data-shortcode="' + esc(shortcodeFor(key)) + '" title="' + esc(wsI18n('copy')) + '">' + esc(shortcodeFor(key)) + '</code>' +
						'<span class="sitestaffr-ws-button-card-actions">' +
							'<button type="button" class="button-link sitestaffr-ws-card-duplicate" title="' + esc(wsI18n('duplicate')) + '"><span class="dashicons dashicons-admin-page"></span></button>' +
							(isDefault ? '' : '<button type="button" class="button-link sitestaffr-ws-card-delete" title="' + esc(wsI18n('delete')) + '"><span class="dashicons dashicons-trash"></span></button>') +
						'</span>' +
					'</div>' +
					'<div class="sitestaffr-ws-button-card-body"></div>' +
				'</div>'
			);

			$list.append($card);

			if (open) {
				$card.find('.sitestaffr-ws-button-card-body').append($editor);
			}
		});

		// Nothing is open — park the editor in a hidden holder. It has to stay in the DOM: the
		// autosave collects its fields by selector, and a detached pane would save nothing.
		if (!$editor.parent().length) {
			$list.after($editor);
			$editor.attr('hidden', 'hidden');
		} else {
			$editor.prop('hidden', false);
		}

		initCopyButtons();
	}

	// =========================================================================
	// FORMS — the same list-plus-one-editor shape as Buttons. "Used by N
	// buttons" is the reason this tab exists: sharing is what makes a form its
	// own object and it is invisible everywhere else in the admin.
	// =========================================================================

	// null = every card collapsed, which is how the tab loads.
	//
	// ⚠️ NOT the same thing as currentFormKey() below — that resolves the open BUTTON's form
	// pointer, and is unrelated to which form card (if any) is open here on the Form tab or in
	// the modal. This variable is that: the key of the form currently loaded into the shared
	// #sitestaffr-form-editor node.
	var currentFormCardKey = null;
	var formsUsedBy = (window.sitestaffr_admin_data && sitestaffr_admin_data.forms_used_by) || {};

	// True only while a record is being written into the editor fields. Loading is not editing:
	// without this, opening a card queues a save of a form the owner never touched.
	var loadingForm = false;

	function usedByLabel(key) {
		var users = formsUsedBy[key] || [];
		if (!users.length) {
			return wsI18n('form_unused');
		}
		return users.length === 1
			? wsI18n('form_used_by_one')
			: wsI18n('form_used_by_many').replace('%d', users.length);
	}

	// "On 2 pages" on a form card (#466); nothing when no page shows it.
	var formsOnPages = (window.sitestaffr_admin_data && sitestaffr_admin_data.forms_on_pages) || {};
	function pagesChip(key) {
		var pages = formsOnPages[key] || [];
		if (!pages.length) {
			return '';
		}
		var text = pages.length === 1 ? wsI18n('form_pages_one') : wsI18n('form_pages_many').replace('%d', pages.length);
		return '<span class="sitestaffr-ws-form-card-pages">' + esc(text) + '</span>';
	}

	/**
	 * Addresses typed in "Email new leads to" that did not come back from the save (#466). The
	 * server drops anything that is not an address, repeats, and everything past the third.
	 */
	function notifyDropped(typed, saved) {
		var keep = {};
		$.each(String(saved || '').split(/[\s,;]+/), function(i, addr) {
			keep[addr.toLowerCase()] = true;
		});
		return $.grep(String(typed || '').split(/[\s,;]+/), function(addr) {
			return '' !== addr && !keep[addr.toLowerCase()];
		});
	}

	/** The note under the field, or '' when every typed address was kept. Plain text, set with .text(). */
	function notifyNoteText(typed, saved) {
		var dropped = notifyDropped(typed, saved);
		if (!dropped.length) {
			return '';
		}
		var text = wsI18n('form_notify_dropped').replace('%s', function() { return dropped.join(', '); });
		if (!ssTrim(String(saved || ''))) {
			text += ' ' + wsI18n('form_notify_fallback');
		}
		return text;
	}

	function questionsLabel(record) {
		var n = ((record && record.fields) || []).length;
		return n === 1 ? wsI18n('form_questions_one') : wsI18n('form_questions').replace('%d', n);
	}

	/**
	 * True while the dialog holds the shared editor node — i.e. while it is open on a form.
	 *
	 * The dialog owns `currentFormCardKey`, the title and the editor's fields as one unit for as
	 * long as it holds the node. Every function below that would otherwise move the node, or
	 * repoint what it shows, checks this first and refuses to run rather than leave the three
	 * disagreeing.
	 */
	function dialogHoldsEditor() {
		return $('#sitestaffr-form-modal-host').has('#sitestaffr-form-editor').length > 0;
	}

	/**
	 * Render the card list. Like the button list, rows are markup rather than templates so the
	 * whole list can be redrawn after any create/duplicate/delete without a page reload.
	 *
	 * @param {boolean} [force] Re-parent the editor even if the dialog currently holds it. Only
	 *                          the dialog's own close handler may pass this — see the guard below.
	 */
	function renderFormList(force) {
		var $list = $('#sitestaffr-form-list');
		if (!$list.length) {
			return;
		}

		// The dialog owns the editor while it holds it. Only closeFormModal() may pull it back
		// out, and it does so explicitly with `force`. This guard exists for every OTHER path
		// that can reach renderFormList() (or closeFormCard()) while the dialog is still showing
		// the node — Task 3 adds one, from the Button tab — which would otherwise yank the editor
		// out from under an open dialog.
		if (!force && dialogHoldsEditor()) {
			return;
		}

		var $editor = $('#sitestaffr-form-editor').detach();
		$list.empty();

		var any = false;

		$.each(formRecords, function(key, record) {
			any = true;
			var open = key === currentFormCardKey;

			var $card = $(
				'<div class="sitestaffr-ws-button-card sitestaffr-ws-form-card' + (open ? ' is-open' : '') + '" data-key="' + esc(key) + '">' +
					'<div class="sitestaffr-ws-button-card-head" tabindex="0" role="button" aria-expanded="' + (open ? 'true' : 'false') + '">' +
						'<span class="sitestaffr-ws-button-card-toggle dashicons ' + (open ? 'dashicons-arrow-down-alt2' : 'dashicons-arrow-right-alt2') + '"></span>' +
						'<span class="sitestaffr-ws-button-card-name">' + esc(record.name || key) + '</span>' +
						'<span class="sitestaffr-ws-button-card-ci">' + esc(questionsLabel(record)) + '</span>' +
						'<span class="sitestaffr-ws-form-card-usage">' + esc(usedByLabel(key)) + '</span>' +
						pagesChip(key) +
						'<span class="sitestaffr-ws-button-card-actions">' +
							'<button type="button" class="button-link sitestaffr-ws-form-duplicate" title="' + esc(wsI18n('duplicate')) + '"><span class="dashicons dashicons-admin-page"></span></button>' +
							'<button type="button" class="button-link sitestaffr-ws-form-delete" title="' + esc(wsI18n('delete')) + '"><span class="dashicons dashicons-trash"></span></button>' +
						'</span>' +
					'</div>' +
					'<div class="sitestaffr-ws-button-card-body"></div>' +
				'</div>'
			);

			$list.append($card);

			if (open) {
				$card.find('.sitestaffr-ws-button-card-body').append($editor);
			}
		});

		if (!any) {
			$list.append(
				'<div class="sitestaffr-ws-form-empty">' +
					'<h4>' + esc(wsI18n('form_empty_title')) + '</h4>' +
					'<p class="description">' + esc(wsI18n('form_empty_body')) + '</p>' +
				'</div>'
			);
		}

		// Nothing open — park the editor in a hidden holder. It has to stay in the DOM: the
		// autosave collects its fields by selector, and a detached pane would save nothing.
		if (!$editor.parent().length) {
			$list.after($editor);
			$editor.attr('hidden', 'hidden');
		} else {
			$editor.prop('hidden', false);
		}
	}

	/**
	 * Open one form card, closing whichever was open.
	 *
	 * ⚠️ Refuses to run while the dialog holds the editor. Without this, a create or duplicate
	 * that completes while the dialog is open (Task 3 makes this owner-reachable, not just
	 * programmatic) would set `currentFormCardKey` and load fields into a node that is physically
	 * sitting inside the dialog — the dialog's title stays whatever it was, but the fields under
	 * it silently start showing (and saving) a different form. The Form tab is left alone; the
	 * dialog keeps whatever it already had.
	 */
	function openFormCard(key) {
		if (dialogHoldsEditor() || !formRecords[key]) {
			return;
		}
		flushFormSave();
		currentFormCardKey = key;
		loadingForm = true;
		try {
			renderFormList();
			loadFormIntoFields();
		} finally {
			loadingForm = false;
		}
	}

	/** Same reasoning as openFormCard() above — the dialog owns the key while it is open. */
	function closeFormCard() {
		if (dialogHoldsEditor()) {
			return;
		}
		flushFormSave();
		currentFormCardKey = null;
		renderFormList();
	}

	/**
	 * What the Form section's save should post right now.
	 *
	 * Same reasoning as snapshotButtonEdit: a save can fire after the owner has moved to a
	 * different card, and reading the fields then would write one form's questions onto another.
	 */
	/** After a form save: tell the owner which lead addresses were not kept. Only for the form still open. */
	function showNotifyNote(snapshot, saved) {
		var sent;
		try {
			sent = snapshot && snapshot.form_record ? JSON.parse(snapshot.form_record) : null;
		} catch (e) {
			sent = null;
		}
		var $note = $('#sitestaffr-form-notify-note');
		if (!sent || !saved[sent.key] || sent.key !== currentFormCardKey || $('#sitestaffr-form-notify').val() !== sent.notify_email) {
			return;
		}
		var text = notifyNoteText(sent.notify_email, saved[sent.key].notify_email);
		if (text) {
			$note.text(text).prop('hidden', false);
		} else {
			$note.attr('hidden', 'hidden').text('');
		}
	}

	function snapshotFormEdit() {
		if (loadingForm || !currentFormCardKey || !formRecords[currentFormCardKey]) {
			return null;
		}

		return {
			form_record: JSON.stringify(formRecords[currentFormCardKey])
		};
	}

	/**
	 * Write out whatever is in the editor BEFORE the fields belong to a different form.
	 *
	 * Mirrors flushButtonSave(): the autosave debounces, and switching cards resets the
	 * debounce timer on the NEXT card, so a form's own edit was otherwise never posted if
	 * another card opened within the debounce window.
	 */
	function flushFormSave() {
		var auto = sectionDirty.form;
		if (auto && currentFormCardKey && auto.isDirty()) {
			auto.flush();
		}
	}

	function initFormList() {
		if (!$('#sitestaffr-form-list').length) {
			return;
		}

		renderFormList();

		$('#sitestaffr-form-list').on('click keydown', '.sitestaffr-ws-button-card-head', function(e) {
			if ('keydown' === e.type && 'Enter' !== e.key && ' ' !== e.key) {
				return;
			}
			if ($(e.target).closest('.sitestaffr-ws-button-card-actions').length) {
				return;
			}
			e.preventDefault();

			// ⚠️ NOT .data('key') — jQuery coerces a numeric-looking data-key ("2024") to a
			// number, and currentFormCardKey is always a string, so the comparison below and
			// openFormCard()'s formRecords[key] lookup would both silently miss.
			var key = $(this).closest('.sitestaffr-ws-form-card').attr('data-key');
			if (key === currentFormCardKey) {
				closeFormCard();
			} else {
				openFormCard(key);
			}
		});

		// ⚠️ NOT window.prompt. Naming a form is the first thing an owner does with the feature
		// and a browser prompt is the least explicable control on the page. The modal is the one
		// create surface, reachable from here and from a button's picker.
		$('#sitestaffr-form-add').on('click', function() {
			openFormModal(null);
		});

		$('#sitestaffr-form-list').on('click', '.sitestaffr-ws-form-duplicate', function(e) {
			e.stopPropagation();
			var key = $(this).closest('.sitestaffr-ws-form-card').attr('data-key');
			manageForm({ op: 'duplicate', key: key }, function(newKey) {
				openFormCard(newKey);
			});
		});

		// ⚠️ Deleting is safe at the data layer — a button whose form is gone falls back to its
		// legacy field list — but the owner is told which buttons change, by name, first.
		$('#sitestaffr-form-list').on('click', '.sitestaffr-ws-form-delete', function(e) {
			e.stopPropagation();
			var key = $(this).closest('.sitestaffr-ws-form-card').attr('data-key');
			var users = formsUsedBy[key] || [];
			var pages = formsOnPages[key] || [];
			var message = users.length
				? wsI18n('form_delete_used').replace('%s', $.map(users, function(u) { return u.label; }).join(', '))
				: wsI18n('form_delete_plain');
			if (pages.length) {
				message += '\n\n' + wsI18n('form_delete_pages').replace('%s', $.map(pages, function(p) { return p.title; }).join(', '));
			}

			if (!window.confirm(message)) {
				return;
			}

			// ⚠️ Clear the open key BEFORE the request even goes out, not in the onDone callback
			// below. manageForm() calls adoptForms() with the fresh (post-delete) records before
			// it calls this callback — if currentFormCardKey still named the deleted form at that
			// point, adoptForms()'s "keep the local edit" guard would re-insert the record it just
			// asked the server to delete.
			//
			// ⚠️ But remember what it was. If the delete never actually completes — the request
			// fails, or manageForm() is still busy with another op and refuses this one — the card
			// is still on screen, still `is-open`, and the owner can keep typing into it. Without
			// restoring the key, that typing goes nowhere: updateForm() returns early on !key and
			// snapshotFormEdit() returns null, so nothing is ever queued, with no error shown for
			// the second time.
			var wasOpen = key === currentFormCardKey;
			if (wasOpen) {
				currentFormCardKey = null;
			}

			manageForm({ op: 'delete', key: key }, function() {
				renderFormList();
			}, function() {
				if (wasOpen) {
					currentFormCardKey = key;
					renderFormList();
				}
			});
		});
	}

	// True while a create/duplicate/delete round trip is in flight. All three share this one
	// function and none of them has an in-flight guard of its own — without it, a second click
	// before the first response lands (e.g. double-clicking Create) sends a second request and
	// creates two forms.
	var manageFormInFlight = false;

	/**
	 * One round trip for create/duplicate/delete, then adopt whatever the server now holds.
	 *
	 * @param {Object}   payload
	 * @param {Function} [onDone] Called with the server's `key` once the op actually completes.
	 * @param {Function} [onFail] Called if the op does not complete — the request failed, the
	 *                             server rejected it, or another op was already in flight. A
	 *                             caller that changed local state in anticipation of success
	 *                             (e.g. clearing `currentFormCardKey` before a delete) uses this
	 *                             to put it back.
	 */
	function manageForm(payload, onDone, onFail) {
		if (manageFormInFlight) {
			// ⚠️ Used to return here with no word to the owner at all — a delete confirmed while
			// a duplicate was still in flight looked accepted (the confirm dialog closed, nothing
			// else happened) but nothing was ever sent. Telling them beats a silent no-op, and
			// costs nothing the alert on an actual failure below doesn't already cost.
			window.alert(wsI18n('form_busy'));
			if (onFail) {
				onFail();
			}
			return;
		}
		manageFormInFlight = true;

		$.post(ajaxurl, $.extend({
			action: 'sitestaffr_manage_form',
			nonce: sitestaffr_admin_data.save_widget_nonce
		}, payload)).done(function(response) {
			if (!response || !response.success || !response.data) {
				window.alert(wsI18n('failed'));
				if (onFail) {
					onFail();
				}
				return;
			}
			adoptForms(response.data.forms);
			// The usage map is derived from the button records, so a create or delete can change
			// it; recompute from what we hold rather than leaving a stale count on screen.
			recomputeFormUsage();
			if (onDone) {
				onDone(response.data.key);
			}
		}).fail(function() {
			window.alert(wsI18n('failed'));
			if (onFail) {
				onFail();
			}
		}).always(function() {
			manageFormInFlight = false;
		});
	}

	/** Rebuild "used by" from the button records the screen already holds. */
	function recomputeFormUsage() {
		var map = {};
		$.each(formRecords, function(key) { map[key] = []; });
		$.each(buttonRecords, function(key, record) {
			if (record.form && map[record.form]) {
				map[record.form].push({ key: key, label: record.label || key });
			}
		});
		formsUsedBy = map;
	}

	// What to do with the newly created form. Set by whoever opened the modal in new-form
	// state — the Form tab wants the card opened, a button wants its pointer set first.
	var onFormCreated = null;
	// Runs when the form dialog closes without having created anything, so the caller can
	// undo whatever it optimistically turned on to open it.
	var formModalCancelFallback = null;

	/**
	 * Open the form dialog.
	 *
	 * @param {string|null} key Existing form to edit, or null to create one.
	 *
	 * ⚠️ There is ONE editor node. Opening for an existing form takes it off the Form tab and
	 * closes whichever card was open there; closing puts it back. A form open in both places at
	 * once would mean two sets of controls carrying the same ids.
	 */
	// The dialog's chrome (backdrop, X, Escape, focus trap/return, body scroll lock). Set by
	// initFormModal() — the same shared component initBusinessInstructionsModal() uses for the
	// sibling dialog on this screen, rather than hand-rolled open/close handling of its own.
	var formModal = null;

	function openFormModal(key) {
		if (!formModal) {
			return;
		}
		var isNew = !key || !formRecords[key];

		// ⚠️ NOT flushFormSave() here too. closeFormCard() below already flushes before it clears
		// currentFormCardKey — an explicit flush first sent the same in-flight edit twice, once
		// from here and once from inside closeFormCard(), because the first flush was still in
		// flight when the second one ran and queued an identical follow-up POST.
		closeFormCard();

		$('#sitestaffr-form-new').prop('hidden', !isNew);
		$('#sitestaffr-form-create-save').prop('hidden', !isNew).prop('disabled', true);
		$('#sitestaffr-form-modal-done').prop('hidden', isNew);
		// Only claim sharing when it is true. Most forms are used by one button or none,
		// and a warning that is wrong most of the time trains the owner to ignore it.
		$('#sitestaffr-form-modal-shared').prop('hidden', isNew || (formsUsedBy[key] || []).length < 2);

		if (isNew) {
			currentFormCardKey = null;
			$('#sitestaffr-form-modal-title').text(wsI18n('form_new_title'));
			$('#sitestaffr-form-new-name').val('');
		} else {
			currentFormCardKey = key;
			loadingForm = true;
			try {
				$('#sitestaffr-form-modal-title').text(formRecords[key].name || key);
				$('#sitestaffr-form-modal-host').append($('#sitestaffr-form-editor').detach().prop('hidden', false));
				loadFormIntoFields();
			} finally {
				loadingForm = false;
			}
		}

		formModal.open();
	}

	function closeFormModal() {
		if (formModal) {
			formModal.close();
		}
	}

	/** How many OTHER buttons point at this form. Zero means editing it is a private act. */
	function otherUsersOf(key) {
		var users = formsUsedBy[key] || [];
		var others = 0;

		$.each(users, function(i, user) {
			if (user.key !== currentButtonKey) {
				others++;
			}
		});

		return others;
	}

	/**
	 * The button's Form row: question count, who else uses it, Edit, and start-in-collection.
	 *
	 * ⚠️ The sharing line is the whole reason a form is its own object, and it has to be TRUE.
	 * Telling an owner "changing this changes every button that points at it" when nothing else
	 * points at it is the same defect as saying nothing at all — they stop believing it.
	 */
	function updateButtonFormRow() {
		var key = $('#sitestaffr-btn-form').val();
		var record = (key && key !== '__new__') ? formRecords[key] : null;
		var others = record ? otherUsersOf(key) : 0;
		var collecting = !!(buttonRecords[currentButtonKey] && buttonRecords[currentButtonKey].form);

		// The toggle is the single statement of "does this button collect?". Everything
		// about which form and how it opens lives underneath it and is meaningless without it.
		$('#sitestaffr_button_collect_enabled').prop('checked', collecting);
		$('#sitestaffr-btn-form-fields').prop('hidden', !collecting);

		$('#sitestaffr-btn-form-count').text(record ? questionsLabel(record) : '');

		$('#sitestaffr-btn-form-shared')
			.text(others ? (others === 1
				? wsI18n('form_shared_one')
				: wsI18n('form_shared_many').replace('%d', others)) : '')
			.prop('hidden', !others);

		$('#sitestaffr-btn-form-edit').prop('hidden', !record);
		// A button with no form must not keep posting 1 for a form it no longer has.
		if (!record) {
			if (buttonRecords[currentButtonKey]) {
				buttonRecords[currentButtonKey].start_in_collection = false;
			}
		}
	}

	function initButtonFormRow() {
		$('#sitestaffr-btn-form-edit').on('click', function() {
			var key = $('#sitestaffr-btn-form').val();
			if (key && key !== '__new__') {
				openFormModal(key);
			}
		});

		// Creating from the Button tab keeps the owner on the button: the dialog opens over
		// it and Done returns them to exactly the button they were configuring, with the new
		// form already selected. That is why this is a modal and not a jump to the Form tab
		// (Mario, 2026-09-02: "I don't want the user getting redirected while he's
		// configuring a button").
		$('#sitestaffr-btn-form-new').on('click', function() {
			createFormForCurrentButton();
		});

		$('#sitestaffr_button_collect_enabled').on('change', function() {
			if (!buttonRecords[currentButtonKey]) {
				return;
			}

			if (!$(this).prop('checked')) {
				// Turning collection off drops the pointer AND the opening behavior. Leaving
				// start_in_collection set would have the button open by asking the first
				// question of a form it no longer has.
				buttonRecords[currentButtonKey].form = '';
				buttonRecords[currentButtonKey].start_in_collection = false;
				recomputeFormUsage();
				renderFormPicker();
				updateButtonFormRow();
				renderFormList();
				markSectionDirty($('#sitestaffr-btn-form'));
				return;
			}

			var firstKey = Object.keys(formRecords)[0];
			if (!firstKey) {
				// Nothing to point at yet, so the only useful next step IS creating one.
				createFormForCurrentButton();
				return;
			}

			buttonRecords[currentButtonKey].form = firstKey;
			recomputeFormUsage();
			renderFormPicker();
			$('#sitestaffr-btn-form').val(firstKey);
			loadFormIntoFields();
			updateButtonFormRow();
			renderFormList();
			markSectionDirty($('#sitestaffr-btn-form'));
		});
	}

	/**
	 * Create a form and attach it to the button being configured.
	 *
	 * ⚠️ The form is created SERVER-SIDE and FIRST, then the pointer is saved. A pointer
	 * landing before its form resolves to no form and the button falls back to its legacy
	 * field list — harmless, but the owner would see an empty card until the next save.
	 */
	function createFormForCurrentButton() {
		var hadForm = !!(buttonRecords[currentButtonKey] && buttonRecords[currentButtonKey].form);

		onFormCreated = function(key) {
			if (buttonRecords[currentButtonKey]) {
				buttonRecords[currentButtonKey].form = key;
			}
			recomputeFormUsage();
			renderFormPicker();
			$('#sitestaffr-btn-form').val(key);
			loadFormIntoFields();
			updateButtonFormRow();
			renderFormList();
			markSectionDirty($('#sitestaffr-btn-form'));
		};

		// If the create is canceled and this button still has no form, the toggle must fall
		// back to off rather than sitting on with an empty picker underneath it.
		formModalCancelFallback = function() {
			if (!hadForm && buttonRecords[currentButtonKey] && !buttonRecords[currentButtonKey].form) {
				$('#sitestaffr_button_collect_enabled').prop('checked', false);
				$('#sitestaffr-btn-form-fields').prop('hidden', true);
			}
		};

		openFormModal(null);
	}

	function initFormModal() {
		var overlay = document.getElementById('sitestaffr-form-modal');
		if (!overlay || !window.SiteStaffrModal) {
			return;
		}

		// Read initBusinessInstructionsModal() first and match it — enhance() gives this dialog
		// the same focus trap, focus return, body scroll lock, Escape and backdrop handling as
		// every other dialog on the screen, in place of a second, hand-rolled implementation.
		formModal = window.SiteStaffrModal.enhance(overlay, {
			onOpen: function() {
				// The new-form field is the one control worth stealing focus for; editing an
				// existing form leaves enhance()'s own default (the dialog card) in place.
				if (!$('#sitestaffr-form-new').prop('hidden')) {
					$('#sitestaffr-form-new-name').trigger('focus');
				}
			},
			onClose: function() {
				currentFormCardKey = null;
				onFormCreated = null;
				if (formModalCancelFallback) {
					var fallback = formModalCancelFallback;
					// Cleared BEFORE running: the fallback touches the toggle, and a handler
					// that re-entered this close path would otherwise run it twice.
					formModalCancelFallback = null;
					fallback();
				}
				// force=true: this IS the one caller allowed to pull the editor back out of the
				// dialog's host. (Not a manual detach()-then-renderFormList() — a manual detach
				// leaves the node floating with no parent, and renderFormList()'s own
				// $('#sitestaffr-form-editor') re-query, being an ID selector against the
				// document, cannot find a node that is no longer IN the document.)
				//
				// Hands the node back to the Form tab, parked and hidden, so the tab is usable
				// again and the autosave can still find its fields by selector.
				renderFormList(true);
				renderFormPicker();
				updateButtonFormRow();
			}
		});

		$('#sitestaffr-form-new-name').on('input', function() {
			$('#sitestaffr-form-create-save').prop('disabled', '' === ssTrim($(this).val()));
		});

		$('#sitestaffr-form-create-save').on('click', function() {
			var name = ssTrim($('#sitestaffr-form-new-name').val());
			if ('' === name) {
				return;
			}
			var after = onFormCreated;
			manageForm({ op: 'create', name: name }, function(key) {
				// The dialog may have been dismissed (Escape, backdrop, X) while this request
				// was in flight. Reopening it now, or firing the button's "point at the new
				// form" callback, would surprise an owner who already closed it and moved on —
				// the form is still created either way, only the dialog does not reopen.
				if (!formModal.isOpen()) {
					return;
				}
				if (after) {
					after(key);
				}
				// Straight from naming it into filling it in, in the same dialog.
				openFormModal(key);
			});
		});

		// ⚠️ THE MODAL IS OUTSIDE THE FORM SECTION. The autosave tracks dirtiness by listening on
		// its container, and markSectionDirty() resolves the section with .closest() — so without
		// this bridge every edit made in the dialog is silently never saved.
		$('#sitestaffr-form-modal').on('input change', ':input', function() {
			if (loadingForm || !currentFormCardKey) {
				return;
			}
			if (sectionDirty.form) {
				sectionDirty.form.markDirty();
				if (sectionDirty.form.queue) {
					sectionDirty.form.queue();
				}
			}
		});
	}

	/** Strings live in the markup elsewhere; these few are only needed from JS. */
	function wsI18n(slug) {
		var strings = (window.sitestaffr_admin_data && sitestaffr_admin_data.button_strings) || {};
		return strings[slug] || slug;
	}

	/**
	 * Load a button record into the editor fields and refresh everything reading them.
	 */
	/** Size a textarea to its text. Skipped while hidden, where everything measures 0. */
	function growToFit(el) {
		if (!el || !el.offsetParent) return;
		el.style.height = 'auto';
		el.style.height = (el.scrollHeight + 2) + 'px';
	}

	function loadButtonIntoFields(key) {
		var record = buttonRecords[key];
		if (!record) {
			return;
		}

		currentButtonKey = key;
		loadingButton = true;

		try {
		// Styling. The inputs are named button_* because the section was built to edit one
		// global button; the record stores them unprefixed.
		$.each(record.style || {}, function(att, value) {
			var $field = $('#button_' + att);
			if (!$field.length) {
				return;
			}

			if ($field.is(':checkbox')) {
				$field.prop('checked', value === 'on' || value === '1');
			} else if ($field.hasClass('sitestaffr-color-field') && $.fn.wpColorPicker && $field.closest('.wp-picker-container').length) {
				$field.wpColorPicker('color', value);
			} else if ($field.attr('type') === 'number') {
				// Stored as "16px"; a number box rejects that and shows empty (#367). The save
				// adds the px back.
				var number = parseFloat(value);
				$field.val(isNaN(number) ? '' : number);
			} else {
				$field.val(value);
			}
		});

		// Records saved before Fill existed carry no `fill`; they are filled. Without this the
		// box keeps whatever the LAST button left in it, and the next edit saves it here.
		if (!record.style || undefined === record.style.fill) {
			$('#button_fill').prop('checked', true);
		}

		// No `glow` (saved before the switch, #377) follows the preset: Neon glows.
		var glow = record.style && record.style.glow;
		if (undefined === glow || '' === glow) {
			$('#button_glow').prop('checked', 'neon' === ((record.style && record.style.preset) || ''));
		}

		// An empty icon glow means "follow the outline glow" (#317): relink it, or the
		// last button's explicit value (or a range's midpoint, 50, for '') would show and
		// be posted. syncIconGlow() mirrors the outline while linked.
		var iconGlow = record.style && record.style.icon_glow_strength;
		var $iconGlow = $('#button_icon_glow_strength');
		if (undefined === iconGlow || '' === iconGlow) {
			$iconGlow.removeAttr('name');
		} else {
			$iconGlow.attr('name', $iconGlow.attr('data-name'));
		}
		syncIconGlow('button');

		if (record.mode) {
			$('#button_mode').val(record.mode);
		}

		// The preset is a style field like any other, but it also drives which preset card
		// reads as active and whether the glow controls apply — so it is refreshed explicitly
		// after the loop rather than relying on the generic #button_<att> write above.
		var preset = (record.style && record.style.preset) || '';
		$('#button_preset').val(preset);
		$('.sitestaffr-ws-presets[data-preset-section="button"] .sitestaffr-ws-preset-card')
			.removeClass('is-active')
			.filter('[data-preset="' + preset + '"]').addClass('is-active');
		$('.sitestaffr-ws-reset-preset[data-preset-section="button"]').prop('disabled', '' === preset);

		// Radius is one stored attribute and four inputs, so the generic #button_<att> write
		// above cannot place it. Without this the corners keep whatever the LAST button left
		// in them — the editor and the preview show another button's shape, and the next edit
		// saves it there. Every preset differs mainly by radius, so this is most of what
		// "the preset jumped to the other button" looked like.
		loadRadiusIntoFields((record.style && record.style.border_radius) || '');

		$('#sitestaffr_button_collect').val(record.collect_contact || 'inherit');
		$('#sitestaffr_button_pii').val(record.disregard_pii || 'inherit');
		// Refill from the record being opened. A control that is not refilled keeps whatever the
		// LAST button left in it and then saves that here — the defect behind "a preset saved
		// its style to the other button" (1.49.1).
		$('#sitestaffr_button_greeting').val(record.greeting || '');
		growToFit(document.getElementById('sitestaffr_button_greeting'));

		renderInherited();
		renderInstructions();
		loadFormIntoFields();
		updateButtonFormRow();
		syncBrandFollow('button');
		toggleBorderDependents('button');
		updateButtonWidgetPreview();
		} finally {
			loadingButton = false;
			// trackDirty() listens on the container itself, so the writes above still flagged the
			// section. Nothing was changed — only displayed — so clear it, or the next card switch
			// would flush a save of values the owner never touched.
			if (sectionDirty.button) {
				sectionDirty.button.markClean();
			}
		}
	}

	/**
	 * Spread a stored `border-radius` shorthand back across the four corner inputs.
	 *
	 * Accepts the CSS one- and four-value forms, with or without units, because that is what
	 * the option can hold: presets write four values, older records and the computed Default
	 * fallback can hold one. An empty value means the button has no radius of its own — it
	 * reads through to the site's, so the site's is what the editor should show.
	 *
	 * @param {string} shorthand Stored value, e.g. "12px 12px 12px 12px".
	 */
	function loadRadiusIntoFields(shorthand) {
		var parts = ssTrim(String(shorthand || '')).split(/\s+/).filter(function(p) { return p !== ''; });

		if (1 === parts.length) {
			parts = [parts[0], parts[0], parts[0], parts[0]];
		}

		// Not a shape we can place — fall back to what the site is set to, which is what this
		// button renders as anyway.
		if (4 !== parts.length) {
			parts = $.map(['top', 'right', 'bottom', 'left'], function(corner) {
				var site = (window.sitestaffr_admin_data && sitestaffr_admin_data.button_radius_default) || {};
				return String(site[corner] === undefined ? 0 : site[corner]);
			});
		}

		$.each(['top', 'right', 'bottom', 'left'], function(i, corner) {
			$('#button_border_radius_' + corner).val(parseInt(parts[i], 10) || 0);
		});

		// All four equal is what the lock means; showing it unlocked on a uniform radius makes
		// the next edit change one corner when the owner expects all of them.
		var uniform = parts[0] === parts[1] && parts[1] === parts[2] && parts[2] === parts[3];
		$('#button_border_radius_locked').prop('checked', uniform);
	}

	/**
	 * Write out whatever is in the editor BEFORE the fields belong to someone else.
	 *
	 * The save reads the live fields and the open key at the moment it runs, and it is
	 * debounced — so a change made a moment before switching cards would otherwise be posted
	 * against the button just opened. Flushing here builds that request while the fields are
	 * still the ones that were edited.
	 */
	function flushButtonSave() {
		var auto = sectionDirty.button;
		if (auto && currentButtonKey && auto.isDirty()) {
			auto.flush();
		}
	}

	/**
	 * Replace the in-memory records with what the server just saved.
	 *
	 * The open button's instructions and opt-outs are held in memory rather than in fields, so
	 * a response that predates an edit made while it was in flight would undo it on screen. Its
	 * own save is already queued behind this one; keep the newer local copy until it answers.
	 */
	/**
	 * Replace the in-memory forms with what the server just saved.
	 *
	 * ⚠️ The OPEN form is kept local while the section is still dirty, for the same reason the
	 * open button's instructions are: a response that predates an edit made while it was in
	 * flight would undo that edit on screen, and its own save is already queued behind this one.
	 *
	 * A form is shared between buttons, so this also has to run before adoptButtonRecords —
	 * otherwise the picker re-renders against the previous form list and a form created in this
	 * very save is missing from its own dropdown.
	 */
	function adoptForms(fresh) {
		if (!fresh || typeof fresh !== 'object') {
			return;
		}

		// The form being edited right now — on the Form tab or in the modal, never the button
		// (the button only points at one; it has not held the editor since forms got their own
		// tab). Guarding on the Form section's own dirty flag is what matters here.
		var open = currentFormCardKey;
		var stillEditing = sectionDirty.form && sectionDirty.form.isDirty();

		// ⚠️ `&& fresh[open]` matters as much as `stillEditing` does. Without it, a delete
		// response (which has no `open` key at all) still passed the first two checks and wrote
		// the just-deleted record straight back into the fresh copy — adoptButtonRecords()
		// (below) gets this right already, for the same reason.
		if (open && stillEditing && fresh[open] && formRecords[open]) {
			fresh[open] = formRecords[open];
		}

		formRecords = fresh;
	}

	function adoptButtonRecords(fresh) {
		var open = currentButtonKey;
		var local = open && buttonRecords[open];
		var stillEditing = sectionDirty.button && sectionDirty.button.isDirty();

		if (local && stillEditing && fresh[open]) {
			fresh[open].instructions = local.instructions;
			fresh[open].contact_fields = local.contact_fields;
			fresh[open].excluded = local.excluded;
			fresh[open].start_in_collection = local.start_in_collection;
			fresh[open].greeting = local.greeting;
			fresh[open].form = local.form;
		}

		// A card shows a name, an on/off tag and an instruction count — nothing else. Most saves
		// are colors and padding, so re-rendering (which rebuilds every card and moves the live
		// editor pane) on each one would be work nobody sees.
		var summary = function(records) {
			return $.map(records, function(record, key) {
				return [key, record.label, record.enabled ? 1 : 0, (record.instructions || []).length].join(':');
			}).join('|');
		};
		var changed = summary(fresh) !== summary(buttonRecords);

		buttonRecords = fresh;

		// The usage map is derived from these records, so any save that returns a fresh set can
		// have changed it.
		recomputeFormUsage();

		if (changed) {
			renderButtonList();
		}
	}

	function openButton(key) {
		if (!Object.prototype.hasOwnProperty.call(buttonRecords, key)) {
			return;
		}
		flushButtonSave();
		currentButtonKey = key;
		renderButtonList();
		loadButtonIntoFields(key);
	}

	// --- Instructions: a list of directives, not a blob ----------------------

	function currentInstructions() {
		var record = buttonRecords[currentButtonKey];
		return (record && record.instructions) || [];
	}

	/**
	 * The business-wide instructions, with a per-button opt-out on each.
	 *
	 * A row switched off at the BUSINESS level is shown greyed and cannot be switched back on
	 * here — a button may narrow what it inherits, never widen it.
	 */
	function renderInherited() {
		var $list = $('#sitestaffr-btn-inherited-list');
		if (!$list.length) {
			return;
		}

		var business = (window.sitestaffr_admin_data && sitestaffr_admin_data.business_instructions) || [];
		var record = buttonRecords[currentButtonKey] || {};
		var excluded = record.excluded || [];

		$list.empty();
		$('#sitestaffr-btn-inherited-count').text(business.length);

		// With nothing to inherit there is one message, not three: the empty-state line stands in
		// for both the explanation of how inheritance works and the list itself.
		$('#sitestaffr-btn-no-business-ci').toggle(0 === business.length);
		$('#sitestaffr-btn-inherited-hint').toggle(business.length > 0);

		if (!business.length) {
			return;
		}

		$.each(business, function(_, ci) {
			var offAtSource = !ci.enabled;
			var on = !offAtSource && excluded.indexOf(ci.id) === -1;

			$list.append(
				'<div class="sitestaffr-ci-card' + (offAtSource ? ' is-source-off' : '') + '" data-ci-id="' + esc(ci.id) + '">' +
					'<label class="sitestaffr-toggle-switch">' +
						'<input type="checkbox" class="sitestaffr-btn-inherited-toggle"' +
							(on ? ' checked' : '') + (offAtSource ? ' disabled' : '') + ' />' +
						'<span class="sitestaffr-toggle-slider"></span>' +
					'</label>' +
					'<span class="sitestaffr-ci-text">' + esc(ci.text) + '</span>' +
					(offAtSource
						? '<span class="sitestaffr-ws-button-card-tag is-off">' + esc(wsI18n('off_everywhere')) + '</span>'
						: '') +
				'</div>'
			);
		});
	}

	function renderInstructions() {
		var list = currentInstructions();
		var $list = $('#sitestaffr-btn-ci-list').empty();

		$('#sitestaffr-btn-ci-count').text(list.length);
		$('.sitestaffr-ws-ci-summary').text(
			list.length
				? list.length + ' ' + (list.length === 1 ? wsI18n('instruction') : wsI18n('instructions'))
				: wsI18n('none_yet')
		);

		$.each(list, function(_, ci) {
			$list.append(
				'<div class="sitestaffr-ci-card" data-ci-id="' + esc(ci.id) + '">' +
					'<label class="sitestaffr-toggle-switch">' +
						'<input type="checkbox" class="sitestaffr-btn-ci-toggle"' + (ci.enabled ? ' checked' : '') + ' />' +
						'<span class="sitestaffr-toggle-slider"></span>' +
					'</label>' +
					'<span class="sitestaffr-ci-text">' + esc(ci.text) + '</span>' +
					'<div class="sitestaffr-ci-actions">' +
						'<button type="button" class="sitestaffr-btn-ci-edit" title="' + esc(wsI18n('edit')) + '"><span class="dashicons dashicons-edit-page"></span></button>' +
						'<button type="button" class="sitestaffr-btn-ci-delete" title="' + esc(wsI18n('delete')) + '"><span class="dashicons dashicons-trash"></span></button>' +
					'</div>' +
				'</div>'
			);
		});
	}

	// --- GUIDED FORMS: the questions this button asks -----------------------
	//
	// ⚠️ **The bar is that a working form can be built here without writing a single line of
	// prose.** SiteStaffr's own Get Started button needed twelve hand-written instructions to
	// behave; ten of them described generic form behavior. Every control below replaces one of
	// those sentences. If something in this screen ever needs an instruction to work, the answer
	// is a control or a change in the type library — never a default instruction string.

	/** Every stored form, keyed by key. Refreshed from each save response. */
	var formRecords = (window.sitestaffr_admin_data && sitestaffr_admin_data.forms) || {};

	/** The type library, exactly as the plugin's SiteStaffr_Form_Fields defines it. */
	function fieldTypes() {
		return (window.sitestaffr_admin_data && sitestaffr_admin_data.form_field_types) || {};
	}

	function fieldType(id) {
		var types = fieldTypes();
		return types[id] || types.text || {};
	}

	/** The key of the form the open button points at, or ''. */
	function currentFormKey() {
		var record = buttonRecords[currentButtonKey];
		return (record && record.form) || '';
	}

	/**
	 * The form record currently loaded into the shared editor, or null.
	 *
	 * ⚠️ NOT currentFormKey() — that is the open button's pointer, which is a different question
	 * now that the editor lives on the Form tab / in the modal rather than under the button. This
	 * reads currentFormCardKey, the key of whichever form the editor is actually showing.
	 */
	function currentForm() {
		return (currentFormCardKey && formRecords[currentFormCardKey]) || null;
	}

	function currentFormFields() {
		var form = currentForm();
		return (form && form.fields) || [];
	}

	// #701, #766: the language the Form tab is showing. '' is the main one; otherwise that
	// language's slot ('es', 'pt'...). Every edit made in another language lands in `i18n[slot]`.
	var formLang = '';

	function langData() {
		return (window.sitestaffr_admin_data && sitestaffr_admin_data.form_language) || {};
	}

	/** SiteStaffr's own words for one other language: { types, words, card_heading }. 1.78's data had only the second. */
	function langFor(slot) {
		var data = langData();
		return (data.langs && data.langs[slot]) || { types: data.types || {}, words: data.words || {}, card_heading: data.card_heading };
	}

	function langName(slot) {
		return (langData().names || {})[slot] || slot;
	}

	function formLanguage() {
		return window.SiteStaffrFormLanguage;
	}

	/**
	 * The `i18n[lang]` object of a form or a field. PHP sends an empty `i18n` as `[]`, and a
	 * property set on an array does not survive JSON.stringify, so it is swapped for `{}` first.
	 */
	function i18nSlot(holder, lang, create) {
		if (!holder.i18n || Array.isArray(holder.i18n)) {
			if (!create) return {};
			holder.i18n = {};
		}
		if (!holder.i18n[lang]) {
			if (!create) return {};
			holder.i18n[lang] = {};
		}
		return holder.i18n[lang];
	}

	/** A stable, readable key from what the owner typed. This is the enum value the AI sees. */
	function fieldKeyFrom(label) {
		return ssTrim(String(label || ''))
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, '_')
			.replace(/^_+|_+$/g, '')
			.slice(0, 32);
	}

	// ⚠️ Form keys are minted SERVER-SIDE by SiteStaffr_Admin::unique_form_key(), which is the
	// only place that can see every stored form. The client pair that used to do it here was
	// deleted with the window.prompt create flow — a second key generator that drifts from the
	// server's is worse than no client one at all.

	/**
	 * Resolve a stored field the same way SiteStaffr_Form_Fields::resolve() does.
	 *
	 * ⚠️ A deliberate second implementation, and the only one in the codebase. The screen has to
	 * show the owner the question the agent will ACTUALLY ask before they save, and the only
	 * alternative is a round trip on every keystroke. Two rules keep it honest: it reads the type
	 * library the server sent rather than a copy of it, and it is only ever used to DISPLAY —
	 * every stored value still goes through the PHP resolver before it reaches a visitor.
	 */
	function resolveField(field) {
		var type = fieldType(field && field.type);
		var raw = ssTrim(String((field && field.label) || '')) || type.label || '';
		var renamed = raw.toLowerCase() !== String(type.label || '').toLowerCase();

		return {
			key: (field && field.key) || type.key || '',
			type: (field && field.type) || 'text',
			// The DISPLAY label, tidied the same way SiteStaffr_Form_Fields::display_label()
			// tidies it, so the row an owner sees here matches the row a visitor sees on the
			// card. The question keeps the raw wording, which is what it was written for.
			label: displayLabel(raw),
			required: !field || field.required === undefined || !!field.required,
			question: ((field && field.type) === 'checkbox')
				? questionWithOptions(renamed ? raw : (type.question || ''), ['Yes', 'No'])
				: ((field && field.type) === 'choice')
					? questionWithOptions(renamed ? derivedQuestion(raw, 'choice') : (type.question || ''), (field.settings && field.settings.options) || [])
					: (renamed ? derivedQuestion(raw, (field && field.type) || 'text') : (type.question || '')),
			// ⚠️ No `readBack` here any more, and no badge for it.
			//
			// It was computed from the type and never rendered — the `form_read_back` string
			// ("read back on voice") is localized and has no reader either. Leaving a stale
			// copy of a rule the server no longer follows is how a second definition gets
			// picked up by the next person who needs one. Nothing is read back now: the
			// captured-details card shows every value as it is stored, which is a better
			// check than the agent spelling its own re-derivation out loud.
			// Whether the row should bother showing the type.
			//
			// ⚠️ NOT `renamed`. That compares the RAW stored label, which for a migrated field is
			// AI-side prose ("their name"), so it read as renamed on every single row and the
			// echo came straight back. What matters is whether the label the owner SEES already
			// tells them the type: "Email address" says Email, "Phone number" says Phone, and
			// "Business website address" says Website. Containment either way covers all three
			// without a list of synonyms — and "Practice name" vs "Business name", the case worth
			// tagging, still shows, because neither contains the other.
			showType: !labelImplies(displayLabel(raw), type.label || '')
		};
	}

	/**
	 * A stored field as a visitor on a page in `lang` will read it (#701). '' is the main
	 * language, so the result is resolveField() untouched. `mainLabel` is the main-language
	 * label, shown under the second-language one; `derived` is true when the owner wrote no
	 * label in this language and the one shown is what the server makes of the main one.
	 */
	function resolveFieldIn(stored, lang) {
		var base = resolveField(stored);
		if (!lang) {
			return base;
		}
		var FL = formLanguage();
		var own = FL.ownWords(stored, lang);
		var shown;
		if (lang === 'es') {
			shown = FL.resolveSpanish(stored, fieldTypes(), langFor('es').types || {});
		} else if (lang !== 'en') {
			shown = FL.resolveIn(stored, fieldTypes(), langFor(lang).types || {}, lang, (langFor(lang).words || {}).or);
		} else {
			var options = ((stored.settings && stored.settings.options) || []).map(function(value, i) {
				return ssTrim(own.options[i] || '') || value;
			});
			var copy = $.extend({}, stored, { label: own.label || stored.label });
			if (stored.type === 'choice') {
				copy.settings = $.extend({}, stored.settings, { options: options });
			}
			var english = resolveField(copy);
			shown = { label: english.label, question: english.question, derived: own.label === '' };
		}
		return $.extend({}, base, { mainLabel: base.label, label: shown.label, question: shown.question, derived: shown.derived });
	}

	/** True when one of the two strings already contains the other, ignoring case. */
	function labelImplies(label, typeLabel) {
		var a = ssTrim(String(label || '')).toLowerCase();
		var b = ssTrim(String(typeLabel || '')).toLowerCase();
		if (!a || !b) return false;
		return a.indexOf(b) !== -1 || b.indexOf(a) !== -1;
	}

	/** Mirrors SiteStaffr_Form_Fields::display_label(): "their job title" → "Job title". */
	function displayLabel(label) {
		var out = ssTrim(String(label || ''))
			.replace(/^(their|your|the\s+visitor'?s|visitor'?s)\s+/i, '')
			.replace(/\s+/g, ' ');
		return out ? out.charAt(0).toUpperCase() + out.slice(1) : '';
	}

	/** Mirrors SiteStaffr_Form_Fields::with_options(): "Which service would you like: A, B or C?". */
	function questionWithOptions(question, options) {
		var list = $.map(options || [], function(o) { o = ssTrim(String(o || '')); return o || null; });
		question = ssTrim(String(question || ''));
		if (!list.length || list.length > 6 || !question) return question;
		var named = list.length === 1 ? list[0] : list.slice(0, -1).join(', ') + ' or ' + list[list.length - 1];
		return question.replace(/\?+$/, '') + ': ' + named + '?';
	}

	/** The label-derived question, mirroring SiteStaffr_Form_Fields::derive_question(). */
	function derivedQuestion(label, typeId) {
		// A label that is already a question is the question (see derive_question()).
		var flat = ssTrim(String(label || '').replace(/\s+/g, ' '))
			.replace(/\b(the\s+visitor'?s|visitor'?s|their)\b/gi, 'your');
		if (!flat) {
			return '';
		}
		if (/\?$/.test(flat)) {
			return flat.charAt(0).toUpperCase() + flat.slice(1);
		}
		if (/^(how|what|when|where|which|who|why|is|are|do|does|did|can|could|would|will|should|have|has|any|anything)\b/i.test(flat)) {
			flat = flat.replace(/[.!]+$/, '');
			return flat.charAt(0).toUpperCase() + flat.slice(1) + '?';
		}

		var phrase = ssTrim(String(label || ''))
			.replace(/\b(the\s+visitor'?s|visitor'?s|their)\b/gi, 'your')
			.replace(/\s+/g, ' ');

		if (!phrase) {
			return '';
		}
		if (phrase === phrase.charAt(0).toUpperCase() + phrase.slice(1).toLowerCase()) {
			phrase = phrase.charAt(0).toLowerCase() + phrase.slice(1);
		}
		if (!/\byour\b/i.test(phrase)) {
			phrase = 'your ' + phrase;
		}
		if (typeId === 'choice') {
			return 'Which ' + phrase.replace(/^your\s+/i, '') + ' would you like?';
		}
		return "What's " + phrase + '?';
	}

	/**
	 * The picker lists FORMS AND NOTHING ELSE.
	 *
	 * ⚠️ It used to carry two entries that were not forms: "This button does not collect
	 * anything" at the top and "Build a new form…" at the bottom. The first read as a
	 * statement that the BUTTON was inert (Mario, 2026-09-02) rather than a statement about
	 * the form slot; the second was a verb hiding in a list of nouns. Off is now the
	 * #sitestaffr_button_collect_enabled toggle and creating is now the "New form" button,
	 * so a dropdown of nouns contains only nouns.
	 */
	function renderFormPicker() {
		var $picker = $('#sitestaffr-btn-form').empty();
		var selected = currentFormKey();

		$.each(formRecords, function(key, form) {
			$picker.append(
				'<option value="' + esc(key) + '"' + (key === selected ? ' selected' : '') + '>' +
					esc(form.name || key) +
				'</option>'
			);
		});

		// ⚠️ Resolve a selection ONLY when this button actually points at a form.
		//
		// An earlier version fell back to the first form whenever the button had none, on
		// the reasoning that the block is hidden with the toggle off so it could not matter.
		// It did: the Default button, which collects nothing, then sat there with the picker
		// reading "Onboarding", the Edit button showing and the count claiming "5 questions".
		// Invisible, but it is a value every save path can read, and the derived UI was
		// describing a form the button does not use. Caught by driving the real screen —
		// nothing about the markup or the diff showed it.
		//
		// With no empty <option> in the list, an unmatched value leaves selectedIndex at -1
		// and the control renders blank, which is what a button with no form should show.
		$picker.val(selected && formRecords[selected] ? selected : '');
	}

	function renderOffTopic() {
		var modes = (window.sitestaffr_admin_data && sitestaffr_admin_data.form_off_topic) || {};
		var form = currentForm();
		var $select = $('#sitestaffr-form-offtopic').empty();

		$.each(modes, function(value, label) {
			$select.append('<option value="' + esc(value) + '">' + esc(label) + '</option>');
		});

		$select.val((form && form.off_topic) || 'brief');
	}

	function renderTypePicker() {
		var $select = $('#sitestaffr-btn-cf-type');
		if ($select.children().length) {
			return;
		}
		$.each(fieldTypes(), function(id, type) {
			$select.append('<option value="' + esc(id) + '">' + esc(type.label) + '</option>');
		});
	}

	function renderContactFields() {
		var list = currentFormFields();
		var $list = $('#sitestaffr-btn-cf-list').empty();

		$('#sitestaffr-btn-cf-count').text(list.length);

		if (!currentFormCardKey) {
			renderGreetingPreview();
			return;
		}

		if (!list.length) {
			$list.append('<p class="description"><em>' + esc(wsI18n('form_no_fields')) + '</em></p>');
			renderGreetingPreview();
			return;
		}

		$.each(list, function(_, stored) {
			var field = resolveFieldIn(stored, formLang);

			// ⚠️ ONE LINE PER QUESTION: what it is, and what the agent will say. Nothing else.
			//
			// This row used to carry five things — a type chip, the label, the question, the
			// storage key, and "Required" — for a single question, and five rows of that read as
			// a database table rather than a list of questions someone will be asked.
			//
			// The key moved into the edit panel where it is set. "Required" is the DEFAULT, so
			// showing it on every row is noise; only the exception is worth a tag, which is the
			// same reason the button list does not label every enabled button "Enabled".
			var tags = '';
			// ⚠️ The TYPE only earns a place on the row when the label does not already say it.
			// Showing it always produced "Name — Name", "Email — Email address" on every row: an
			// echo, in the same section where the point was to stop repeating one question five
			// ways. It appears when the owner renamed the question, which is exactly when knowing
			// "this is still an Email underneath" is worth something.
			if (field.showType) {
				tags += '<span class="sitestaffr-ci-char-badge">' + esc(fieldType(field.type).label || field.type) + '</span>';
			}
			if (!field.required) {
				tags += '<span class="sitestaffr-ci-char-badge">' + esc(wsI18n('form_optional')) + '</span>';
			}

			$list.append(
				'<div class="sitestaffr-ci-card sitestaffr-form-question" data-cf-key="' + esc(field.key) + '">' +
					(list.length > 1
						? '<button type="button" class="sitestaffr-form-question__handle" title="' + esc(wsI18n('form_reorder')) + '" aria-label="' + esc(wsI18n('form_reorder')) + '"><span class="dashicons dashicons-menu" aria-hidden="true"></span></button>'
						: '') +
					(formLang
						? '<span class="sitestaffr-ci-text sitestaffr-form-question__ask sitestaffr-form-question__ask--lang">' +
							'<span class="sitestaffr-form-question__names">' +
								'<strong' + (field.derived ? ' class="is-derived"' : '') + '>' + esc(field.label) + '</strong>' +
								'<span class="sitestaffr-form-question__was">' + esc(langName(langData().main)) + ': ' + esc(field.mainLabel) + '</span>' +
							'</span>' +
							'<em>' + esc(field.question) + '</em>' +
						'</span>'
						: '<span class="sitestaffr-ci-text sitestaffr-form-question__ask">' +
							'<strong>' + esc(field.label) + '</strong>' +
							'<em> ' + esc(field.question) + '</em>' +
						'</span>') +
					tags +
					'<div class="sitestaffr-ci-actions">' +
						'<button type="button" class="sitestaffr-btn-cf-edit" title="' + esc(wsI18n('edit')) + '"><span class="dashicons dashicons-edit-page"></span></button>' +
						'<button type="button" class="sitestaffr-btn-cf-delete" title="' + esc(wsI18n('delete')) + '"><span class="dashicons dashicons-trash"></span></button>' +
					'</div>' +
				'</div>'
			);
		});

		// Drag a question by its handle to change the order the agent asks in (Mario,
		// 2026-09-26). The order of `form.fields` IS the asking order, so a drop just rewrites it.
		if (list.length > 1 && $.fn.sortable) {
			$list.sortable({
				items: '.sitestaffr-form-question',
				handle: '.sitestaffr-form-question__handle',
				// ⚠️ jQuery UI's default `cancel` includes `button`, which silently refuses every
				// drag that starts on the handle, because the handle IS a button (so the keyboard
				// can reach it).
				cancel: 'input, textarea, select, option, .sitestaffr-ci-actions button',
				axis: 'y',
				containment: 'parent',
				tolerance: 'pointer',
				placeholder: 'sitestaffr-form-question--placeholder',
				update: function() {
					reorderQuestions($list.children('.sitestaffr-form-question').map(function() {
						return $(this).attr('data-cf-key');
					}).get());
				}
			});
		}

		renderGreetingPreview();
	}

	/**
	 * Put the open form's questions in the given key order. Unknown keys are ignored and any
	 * question missing from the order keeps its place at the end, so a stale drop can never
	 * delete a question.
	 */
	function reorderQuestions(order) {
		var fields = currentFormFields();
		var byKey = {};
		$.each(fields, function(_, field) { byKey[field.key] = field; });
		var next = [];
		$.each(order, function(_, key) {
			if (byKey[key]) {
				next.push(byKey[key]);
				delete byKey[key];
			}
		});
		$.each(fields, function(_, field) {
			if (byKey[field.key]) next.push(field);
		});
		setContactFields(next);
	}

	/**
	 * Show the opening line the visitor will actually see.
	 *
	 * ⚠️ The automatic greeting is built from the FIRST field's type, and an owner has no other
	 * way to discover that. Without this preview the natural move is to write an opening line by
	 * hand — which is precisely the prose the feature exists to remove.
	 */
	function renderGreetingPreview() {
		var $preview = $('#sitestaffr-form-greeting-preview');
		var own = ssTrim($('#sitestaffr-form-greeting').val() || '');
		var fields = currentFormFields();

		if (formLang) {
			renderSecondGreetingPreview($preview, own, fields);
			return;
		}

		if (!fields.length) {
			$preview.text(own ? wsI18n('form_will_ask') + ' "' + own + '"' : '');
			return;
		}

		var first = resolveField(fields[0]);
		$preview.text(wsI18n('form_will_ask') + ' "' + leadIntoFirstQuestion(own || 'Hi there! Happy to help.', first.question) + '"');
	}

	/** The same preview for the second language: built the way the server builds it for a page in it. */
	function renderSecondGreetingPreview($preview, own, fields) {
		var words = langFor(formLang).words || {};
		var prefix = wsI18n('form_will_ask_in').replace('%s', (langData().labels || {})[formLang] || langName(formLang));
		if (!fields.length) {
			$preview.text(own ? prefix + ' \u201c' + own + '\u201d' : '');
			return;
		}
		var line = formLanguage().leadIntoFirstQuestion(own || words.opener || '', resolveFieldIn(fields[0], formLang).question, words, formLang);
		$preview.text(prefix + ' \u201c' + line + '\u201d');
	}

	/**
	 * Mirror of SiteStaffr_Buttons::lead_into_first_question(): "<opening> To start, <question>",
	 * or the opening untouched when it already asks something. Keep the two in step.
	 */
	function leadIntoFirstQuestion(opening, question) {
		opening = ssTrim(opening || '');
		question = ssTrim(question || '');
		if (opening.slice(-1) === '?') return opening;
		if (!question) return ssTrim(opening + ' Let me take a few quick details. What should I put down first?');
		if (!/^(I\b|[A-Z]{2})/.test(question)) {
			question = question.charAt(0).toLowerCase() + question.slice(1);
		}
		return ssTrim(opening + ' To start, ' + question);
	}

	/** Write a change back to the open form and mark the section dirty. */
	function updateForm(mutate) {
		var key = currentFormCardKey;
		if (!key || !formRecords[key]) {
			return;
		}
		mutate(formRecords[key]);
		renderContactFields();
		markSectionDirty($('#sitestaffr-btn-cf-list'));
	}

	// Forms on a page (#466): the "On a page" strip and the Look dialog live in
	// sitestaffr-form-page.js and reach the open form only through this bridge, so this file's
	// state (formRecords, currentFormCardKey, the autosave) keeps one owner.
	var formLoadListeners = [];
	window.SiteStaffrFormsBridge = {
		currentKey: function() { return currentFormCardKey; },
		record: function(key) { return formRecords[key] || null; },
		update: function(mutate) { updateForm(mutate); },
		onLoad: function(fn) { formLoadListeners.push(fn); },
		inDialog: function() { return dialogHoldsEditor(); }
	};

	function setContactFields(list) {
		updateForm(function(form) { form.fields = list; });
	}

	function closeContactFieldForm() {
		$('#sitestaffr-btn-cf-form').hide();
		$('#sitestaffr-btn-cf-label').val('');
		$('#sitestaffr-btn-cf-key').val('').removeData('touched');
		$('#sitestaffr-btn-cf-options').val('');
		$('#sitestaffr-btn-cf-scope').prop('checked', false);
		$('#sitestaffr-btn-cf-name-ask').val($('#sitestaffr-btn-cf-name-ask option').first().val());
		$('#sitestaffr-btn-cf-required').prop('checked', true);
		$('#sitestaffr-btn-cf-edit-key').val('');
		$('.sitestaffr-ws-cf-key-hint').text('');
		$('#sitestaffr-btn-cf-save').prop('disabled', true);
		$('#sitestaffr-btn-cf-form').removeAttr('data-lang');
		syncPanelLanguage();
	}

	/** The stored question the panel is editing, or null when it is adding a new one. */
	function editedField() {
		var key = $('#sitestaffr-btn-cf-edit-key').val();
		var found = null;
		$.each(currentFormFields(), function(_, field) {
			if (key && field.key === key) found = field;
		});
		return found;
	}

	/**
	 * In a second language the panel edits only the question's words in that language: the
	 * label and, for a Choice, the options. Type, Required and the key stay shared. Boxes show
	 * the main-language words in gray so the owner sees what they are translating.
	 */
	function syncPanelLanguage() {
		var lang = $('#sitestaffr-btn-cf-form').attr('data-lang') || '';
		var field = lang ? editedField() : null;
		var $labelText = $('#sitestaffr-btn-cf-label-text');
		var $optionsText = $('#sitestaffr-btn-cf-options-text');
		if ($labelText.data('main') === undefined) $labelText.data('main', $labelText.text());
		if ($optionsText.data('main') === undefined) $optionsText.data('main', $optionsText.text());

		if (!lang || !field) {
			$labelText.text($labelText.data('main'));
			$optionsText.text($optionsText.data('main'));
			$('#sitestaffr-btn-cf-options').attr('placeholder', '');
			return;
		}
		var main = ssTrim(field.label || '') || fieldType(field.type).label || '';
		$labelText.text(wsI18n('form_call_it_in').replace('%s', langName(lang)));
		$optionsText.text(wsI18n('form_options_in').replace('%s', langName(lang)));
		$('#sitestaffr-btn-cf-label').attr('placeholder', main);
		$('#sitestaffr-btn-cf-options').attr('placeholder', ((field.settings && field.settings.options) || []).join('\n'));
		$('#sitestaffr-cf-name-row').prop('hidden', true);
	}

	/**
	 * Show only the extra controls this type actually has.
	 *
	 * Choice needs its options and Address needs its scope; every other type needs neither, and
	 * showing an empty options box on a Name field is how a screen starts looking like a form
	 * builder rather than a list of questions.
	 */
	function syncTypeControls() {
		var type = $('#sitestaffr-btn-cf-type').val();
		$('#sitestaffr-cf-options-row').prop('hidden', type !== 'choice');
		$('#sitestaffr-cf-scope-row').prop('hidden', type !== 'address');
		$('#sitestaffr-cf-name-row').prop('hidden', type !== 'name');
		// A Checkbox's label is the wording the visitor agrees to, so it may run long.
		$('#sitestaffr-btn-cf-label').attr('maxlength', type === 'checkbox' ? 400 : 60);
		syncPanelLanguage();
	}

	/**
	 * Point the Name field's "Ask for" choice at the current label, when it is one of them.
	 * The choice only ever WRITES the label; the label is the source of truth, because the
	 * server derives the question from it.
	 */
	function syncNameAsk() {
		var label = ssTrim($('#sitestaffr-btn-cf-label').val() || '').toLowerCase();
		var $ask = $('#sitestaffr-btn-cf-name-ask');
		var match = $ask.find('option').filter(function() {
			return String($(this).val()).toLowerCase() === label;
		}).first();
		$ask.val(match.length ? match.val() : $ask.find('option').first().val());
	}

	/** Fill label and key from the chosen type, unless the owner has already typed their own. */
	function prefillFromType() {
		var type = fieldType($('#sitestaffr-btn-cf-type').val());
		// #466: a type may carry a one-line hint (Long answer: "A few sentences...").
		var hint = type.hint || '';
		if (hint) {
			$('#sitestaffr-btn-cf-type-hint').text(hint).prop('hidden', false);
		} else {
			$('#sitestaffr-btn-cf-type-hint').text('').attr('hidden', 'hidden');
		}
		var $label = $('#sitestaffr-btn-cf-label');
		var $key = $('#sitestaffr-btn-cf-key');

		if (!$label.data('touched')) {
			$label.val(type.label || '');
		}
		if (!$key.data('touched')) {
			$key.val(type.key || fieldKeyFrom(type.label));
		}

		$label.attr('placeholder', type.label || '');
		$key.attr('placeholder', type.key || '');
		$('#sitestaffr-btn-cf-save').prop('disabled', '' === fieldKeyFrom($key.val()));
		syncTypeControls();
	}

	function initContactFields() {
		if (!$('#sitestaffr-btn-cf-add').length) {
			return;
		}

		renderTypePicker();

		// --- The form picker -------------------------------------------------

		$('#sitestaffr-btn-form').on('change', function() {
			var value = $(this).val();

			// '__new__' used to be an option here; creating now has its own button and
			// createFormForCurrentButton(). Kept as a guard because a stale cached script
			// could still hold the old markup.
			if (value === '__new__') {
				createFormForCurrentButton();
				return;
			}

			if (buttonRecords[currentButtonKey]) {
				buttonRecords[currentButtonKey].form = value;
			}

			// ⚠️ Repointing a button IS a change to "used by N buttons". Without this the Form
			// tab keeps showing the count from page load, and the delete confirmation names the
			// wrong buttons — or says a form is unused while a live button points at it.
			recomputeFormUsage();

			renderFormPicker();
			loadFormIntoFields();
			updateButtonFormRow();
			renderFormList();
			// ⚠️ NOT $('#sitestaffr-btn-cf-list') — that element now lives inside the form editor,
			// which is parked inside the Form section when nothing is open, so .closest() there
			// resolves to the WRONG section and this button action queues (or silently drops) a
			// form save instead of the button save it actually is. #sitestaffr-btn-form is the
			// picker itself, which lives in the Button tab.
			markSectionDirty($('#sitestaffr-btn-form'));
		});

		// --- Form-level settings ---------------------------------------------

		// Renaming a form renames it in the picker too — the picker IS the name now, so the two
		// drifting apart would leave the owner reading a stale label with no way to reconcile it.
		$('#sitestaffr-form-name').on('input', function() {
			var name = $(this).val();
			updateForm(function(form) { form.name = name; });
			renderFormPicker();
		});

		$('#sitestaffr-form-offtopic').on('change', function() {
			var mode = $(this).val();
			updateForm(function(form) { form.off_topic = mode; });
		});

		// #701: in a second language these boxes hold that language's words, in `i18n[slot]`.
		$('#sitestaffr-form-greeting').on('input', function() {
			var greeting = $(this).val();
			updateForm(function(form) {
				if (formLang) { i18nSlot(form, formLang, true).greeting = greeting; } else { form.greeting = greeting; }
			});
		});

		$('#sitestaffr-form-card-heading').on('input', function() {
			var heading = $(this).val();
			updateForm(function(form) {
				if (formLang) { i18nSlot(form, formLang, true).card_heading = heading; } else { form.card_heading = heading; }
			});
		});

		$('#sitestaffr-form-button-text').on('input', function() {
			var text = $(this).val();
			updateForm(function(form) {
				if (formLang) { i18nSlot(form, formLang, true).button_text = text; }
			});
		});

		$('#sitestaffr-form-done-title').on('input', function() {
			var title = $(this).val();
			updateForm(function(form) {
				if (formLang) {
					var slot = i18nSlot(form, formLang, true);
					slot.completion = $.extend({}, slot.completion, { title: title });
				} else {
					form.completion = $.extend({}, form.completion, { title: title });
				}
			});
		});

		$('#sitestaffr-form-done-message').on('input', function() {
			var message = $(this).val();
			updateForm(function(form) {
				if (formLang) {
					var slot = i18nSlot(form, formLang, true);
					slot.completion = $.extend({}, slot.completion, { message: message });
				} else {
					form.completion = $.extend({}, form.completion, { message: message });
				}
			});
		});

		// "Questions in  English (main) | Español": which language the questions and wording show.
		// Nothing is saved by switching; the edits it leads to are.
		$(document).on('click', '#sitestaffr-form-lang button', function() {
			formLang = $(this).attr('data-form-lang') || '';
			closeContactFieldForm();
			syncLanguageSwitch();
			fillWordingFields();
			renderContactFields();
		});

		$('#sitestaffr-form-notify').on('input', function() {
			var notify = $(this).val();
			$('#sitestaffr-form-notify-note').attr('hidden', 'hidden').text('');
			updateForm(function(form) { form.notify_email = notify; });
		});

		// --- Adding and editing a question -----------------------------------

		$('#sitestaffr-btn-cf-add').on('click', function() {
			closeContactFieldForm();
			$('#sitestaffr-btn-cf-label').removeData('touched');
			$('#sitestaffr-btn-cf-type').val('name');
			prefillFromType();
			$('#sitestaffr-btn-cf-form').show();
			$('#sitestaffr-btn-cf-type').trigger('focus');
		});

		$('#sitestaffr-btn-cf-type').on('change', function() {
			prefillFromType();
			syncNameAsk();
		});

		// ⚠️ Sets the LABEL only, and deliberately does not fire the label's input handler, which
		// would re-derive the storage key from it ("first_name"). A Name field keeps the key
		// `name`, which is what lead emails, the recap and integrations read.
		$('#sitestaffr-btn-cf-name-ask').on('change', function() {
			$('#sitestaffr-btn-cf-label').val($(this).val()).data('touched', true);
		});

		// The key follows the label until the owner types one themselves, then it is theirs.
		$('#sitestaffr-btn-cf-label').on('input', function() {
			$(this).data('touched', true);
			var $key = $('#sitestaffr-btn-cf-key');
			if (!$key.data('touched')) {
				$key.val(fieldKeyFrom($(this).val()));
			}
			$('#sitestaffr-btn-cf-save').prop('disabled', '' === fieldKeyFrom($key.val()));
			syncNameAsk();
		});

		$('#sitestaffr-btn-cf-key').on('input', function() {
			$(this).data('touched', true);
			$('#sitestaffr-btn-cf-save').prop('disabled', '' === fieldKeyFrom($(this).val()));
		});

		$('#sitestaffr-btn-cf-key').on('blur', function() {
			$(this).val(fieldKeyFrom($(this).val()));
		});

		$('#sitestaffr-btn-cf-cancel').on('click', closeContactFieldForm);

		$('#sitestaffr-btn-cf-save').on('click', function() {
			var type = $('#sitestaffr-btn-cf-type').val() || 'text';
			var label = ssTrim($('#sitestaffr-btn-cf-label').val());
			var key = fieldKeyFrom($('#sitestaffr-btn-cf-key').val()) || fieldKeyFrom(label);
			if (!key) {
				return;
			}

			// #701: in a second language the panel's label and options are that language's words.
			// The question's own label and options stay as they were.
			var existing = editedField();
			var lang = $('#sitestaffr-btn-cf-form').attr('data-lang') || '';
			var secondEdit = !!lang && !!existing;
			var typed = label;
			if (secondEdit) {
				label = ssTrim(existing.label || '');
			}

			var entry = {
				type: type,
				key: key,
				label: label,
				required: $('#sitestaffr-btn-cf-required').is(':checked')
			};

			if (type === 'choice') {
				entry.settings = {
					options: secondEdit
						? ((existing.settings && existing.settings.options) || [])
						: formLanguage().uniqueOptions(($('#sitestaffr-btn-cf-options').val() || '').split(/\r\n|\r|\n/))
				};
			} else if (type === 'address') {
				entry.settings = { scope: $('#sitestaffr-btn-cf-scope').is(':checked') ? 'city' : 'full' };
			}

			// The other language's words ride along on the question, so a rename or a type change
			// in the main view does not lose them.
			var i18n = existing && existing.i18n && !Array.isArray(existing.i18n) ? $.extend(true, {}, existing.i18n) : {};
			if (!secondEdit && type === 'choice') {
				var before = (existing && existing.settings && existing.settings.options) || [];
				$.each(i18n, function(code, own) {
					if (own && own.options) {
						own.options = formLanguage().remapOptions(before, entry.settings.options, own.options);
						if (!own.options.length) delete own.options;
					}
				});
			}
			if (secondEdit) {
				var words = { label: typed };
				if (type === 'choice') {
					var options = formLanguage().optionsFromLines($('#sitestaffr-btn-cf-options').val(), entry.settings.options);
					if (options.join('') !== '') words.options = options;
				}
				if (words.label || words.options) {
					i18n[lang] = words;
				} else {
					delete i18n[lang];
				}
			}
			if (!$.isEmptyObject(i18n)) {
				entry.i18n = i18n;
			}

			var editKey = $('#sitestaffr-btn-cf-edit-key').val();
			var list = currentFormFields().slice();
			var replaced = false;

			list = $.map(list, function(field) {
				if (editKey && field.key === editKey) {
					replaced = true;
					return entry;
				}
				// Two questions with one key would collide in the tool enum and in the browser's
				// contact memory, where the second silently overwrites the first.
				return field.key === key && !editKey ? null : field;
			});

			if (!replaced) {
				list.push(entry);
			}

			setContactFields(list);
			closeContactFieldForm();
		});

		$(document).on('click', '.sitestaffr-btn-cf-edit', function() {
			var key = String($(this).closest('.sitestaffr-ci-card').data('cf-key'));

			$.each(currentFormFields(), function(_, field) {
				if (field.key !== key) {
					return;
				}

				var settings = field.settings || {};

				$('#sitestaffr-btn-cf-edit-key').val(key);
				$('#sitestaffr-btn-cf-type').val(field.type || 'text');
				$('#sitestaffr-btn-cf-key').val(key).data('touched', true);
				$('#sitestaffr-btn-cf-label').val(field.label || '').data('touched', true);
				$('#sitestaffr-btn-cf-required').prop('checked', field.required === undefined || !!field.required);
				$('#sitestaffr-btn-cf-options').val((settings.options || []).join('\n'));
				$('#sitestaffr-btn-cf-scope').prop('checked', settings.scope === 'city');
				$('#sitestaffr-btn-cf-save').prop('disabled', false);
				if (formLang) {
					var words = formLanguage().ownWords(field, formLang);
					$('#sitestaffr-btn-cf-form').attr('data-lang', formLang);
					$('#sitestaffr-btn-cf-label').val(words.label);
					$('#sitestaffr-btn-cf-options').val(formLanguage().optionsForEditing(settings.options || [], field.i18n && !Array.isArray(field.i18n) ? field.i18n[formLang] : null).join('\n'));
				}
				syncTypeControls();
				syncNameAsk();
				$('#sitestaffr-btn-cf-form').show();
				$('#sitestaffr-btn-cf-label').trigger('focus');
			});
		});

		// Keyboard reordering on the drag handle: Up and Down move the question one place.
		$(document).on('keydown', '.sitestaffr-form-question__handle', function(e) {
			if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') {
				return;
			}
			e.preventDefault();
			var key = $(this).closest('.sitestaffr-ci-card').attr('data-cf-key');
			var order = $.map(currentFormFields(), function(field) { return field.key; });
			var i = order.indexOf(key);
			var j = e.key === 'ArrowUp' ? i - 1 : i + 1;
			if (i === -1 || j < 0 || j >= order.length) {
				return;
			}
			order[i] = order[j];
			order[j] = key;
			reorderQuestions(order);
			$('#sitestaffr-btn-cf-list .sitestaffr-form-question').filter(function() {
				return $(this).attr('data-cf-key') === key;
			}).find('.sitestaffr-form-question__handle').trigger('focus');
		});

		$(document).on('click', '.sitestaffr-btn-cf-delete', function() {
			var key = String($(this).closest('.sitestaffr-ci-card').data('cf-key'));
			if (!window.confirm(wsI18n('form_delete_field'))) {
				return;
			}
			setContactFields(currentFormFields().filter(function(field) { return field.key !== key; }));
		});
	}

	function syncLanguageSwitch() {
		$('#sitestaffr-form-lang button').each(function() {
			$(this).attr('aria-pressed', ($(this).attr('data-form-lang') || '') === formLang ? 'true' : 'false');
		});
		$('#sitestaffr-form-button-text-row').prop('hidden', !formLang);
	}

	/**
	 * Fill the wording boxes for the language on show. The main language reads the form's own
	 * words; a second one reads `i18n[slot]`, and an empty box shows SiteStaffr's own word in that
	 * language in gray, so the owner sees what a visitor gets if they write nothing.
	 */
	function fillWordingFields() {
		var form = currentForm();
		var boxes = {
			greeting: $('#sitestaffr-form-greeting'),
			card_heading: $('#sitestaffr-form-card-heading'),
			button_text: $('#sitestaffr-form-button-text'),
			title: $('#sitestaffr-form-done-title'),
			message: $('#sitestaffr-form-done-message')
		};
		$.each(boxes, function(_, $box) {
			if ($box.data('main-placeholder') === undefined) $box.data('main-placeholder', $box.attr('placeholder') || '');
		});

		var values;
		var hints;
		if (formLang) {
			var words = (form && i18nSlot(form, formLang, false)) || {};
			var own = langFor(formLang).words || {};
			values = {
				greeting: words.greeting, card_heading: words.card_heading, button_text: words.button_text,
				title: (words.completion || {}).title, message: (words.completion || {}).message
			};
			hints = { greeting: '', card_heading: langFor(formLang).card_heading, button_text: own.send, title: own.thanks_title, message: own.thanks_message };
		} else {
			var completion = (form && form.completion) || {};
			values = { greeting: form && form.greeting, card_heading: form && form.card_heading, button_text: '', title: completion.title, message: completion.message };
			hints = {};
		}
		$.each(boxes, function(name, $box) {
			$box.val(values[name] || '');
			$box.attr('placeholder', formLang ? (hints[name] || '') : $box.data('main-placeholder'));
		});
	}

	/**
	 * Refill every form control from the form the editor is currently showing.
	 *
	 * ⚠️ A control that is NOT refilled keeps whatever the last button left in it and then saves
	 * that here — the defect behind "a preset saved its style to the other button" in 1.49.1, and
	 * the reason every field below is written unconditionally rather than only when it has a value.
	 */
	function loadFormIntoFields() {
		var form = currentForm();

		renderFormPicker();
		renderOffTopic();

		$('#sitestaffr-form-name').val((form && form.name) || '');
		syncLanguageSwitch();
		fillWordingFields();
		$('#sitestaffr-form-notify').val((form && form.notify_email) || '');
		$('#sitestaffr-form-notify-note').attr('hidden', 'hidden').text('');

		closeContactFieldForm();
		renderContactFields();
		$.each(formLoadListeners, function(i, fn) { fn(form); });
	}

	function setInstructions(list) {
		if (buttonRecords[currentButtonKey]) {
			buttonRecords[currentButtonKey].instructions = list;
		}
		renderInstructions();
		renderButtonList();
		markSectionDirty($('#sitestaffr-btn-ci-list'));
	}

	function closeInstructionForm() {
		$('#sitestaffr-btn-ci-form').hide();
		$('#sitestaffr-btn-ci-text').val('');
		$('#sitestaffr-btn-ci-edit-id').val('');
		$('.sitestaffr-ci-char-current').text('0');
		$('#sitestaffr-btn-ci-save').prop('disabled', true);
	}

	function initInstructions() {
		$('#sitestaffr-btn-ci-add').on('click', function() {
			$('#sitestaffr-btn-ci-edit-id').val('');
			$('#sitestaffr-btn-ci-text').val('');
			$('.sitestaffr-ci-char-current').text('0');
			$('#sitestaffr-btn-ci-save').prop('disabled', true);
			$('#sitestaffr-btn-ci-form').show();
			$('#sitestaffr-btn-ci-text').trigger('focus');
		});

		$('#sitestaffr-btn-ci-text').on('input', function() {
			var len = $(this).val().length;
			$('.sitestaffr-ci-char-current').text(len);
			$('#sitestaffr-btn-ci-save').prop('disabled', 0 === ssTrim($(this).val()).length);
		});

		$('#sitestaffr-btn-ci-cancel').on('click', closeInstructionForm);

		$('#sitestaffr-btn-ci-save').on('click', function() {
			var text = ssTrim($('#sitestaffr-btn-ci-text').val());
			if (!text) {
				return;
			}

			var editId = $('#sitestaffr-btn-ci-edit-id').val();
			var list = currentInstructions().slice();

			if (editId) {
				$.each(list, function(_, ci) {
					if (ci.id === editId) {
						ci.text = text;
					}
				});
			} else {
				list.push({ id: 'i' + Date.now().toString(36), text: text, enabled: true });
			}

			setInstructions(list);
			closeInstructionForm();
		});

		// Delegated: the rows are re-rendered constantly.
		$(document).on('click', '.sitestaffr-btn-ci-edit', function() {
			var id = $(this).closest('.sitestaffr-ci-card').data('ci-id');
			$.each(currentInstructions(), function(_, ci) {
				if (ci.id === id) {
					$('#sitestaffr-btn-ci-edit-id').val(id);
					$('#sitestaffr-btn-ci-text').val(ci.text).trigger('input');
					$('#sitestaffr-btn-ci-form').show();
					$('#sitestaffr-btn-ci-text').trigger('focus');
				}
			});
		});

		$(document).on('click', '.sitestaffr-btn-ci-delete', function() {
			var id = $(this).closest('.sitestaffr-ci-card').data('ci-id');
			setInstructions(currentInstructions().filter(function(ci) { return ci.id !== id; }));
		});

		$(document).on('change', '.sitestaffr-btn-inherited-toggle', function() {
			var id = String($(this).closest('.sitestaffr-ci-card').data('ci-id'));
			var on = $(this).is(':checked');
			var record = buttonRecords[currentButtonKey];
			if (!record) {
				return;
			}

			var excluded = (record.excluded || []).filter(function(x) { return x !== id; });
			if (!on) {
				excluded.push(id);
			}
			record.excluded = excluded;

			renderButtonList();
			markSectionDirty($('#sitestaffr-btn-inherited-list'));
		});

		$('#sitestaffr_button_collect, #sitestaffr_button_pii').on('change', function() {
			var record = buttonRecords[currentButtonKey];
			if (record) {
				record.collect_contact = $('#sitestaffr_button_collect').val();
				record.disregard_pii = $('#sitestaffr_button_pii').val();
			}
			markSectionDirty(this);
		});

		// Grow with the text (#370); `field-sizing: content` does this where supported. A
		// collapsed section measures 0, so measure again when it opens.
		$('#sitestaffr_button_greeting').on('input', function() { growToFit(this); });
		$('details.sitestaffr-ws-behavior').on('toggle', function() {
			growToFit(document.getElementById('sitestaffr_button_greeting'));
		});

		$('#sitestaffr_button_greeting').on('change input', function() {
			var record = buttonRecords[currentButtonKey];
			if (record) {
				record.greeting = $('#sitestaffr_button_greeting').val();
			}
			markSectionDirty(this);
		});

		$(document).on('change', '.sitestaffr-btn-ci-toggle', function() {
			var id = $(this).closest('.sitestaffr-ci-card').data('ci-id');
			var on = $(this).is(':checked');
			var list = currentInstructions().slice();
			$.each(list, function(_, ci) {
				if (ci.id === id) {
					ci.enabled = on;
				}
			});
			setInstructions(list);
		});
	}

	// --- Create / duplicate / delete -----------------------------------------

	function manageButton(op, extra, onDone) {
		$.post(ajaxurl, $.extend({
			action: 'sitestaffr_manage_button',
			nonce: sitestaffr_admin_data.save_widget_nonce,
			op: op,
			key: currentButtonKey
		}, extra || {})).done(function(response) {
			if (!response || !response.success) {
				window.alert((response && response.data && response.data.message) || wsI18n('failed'));
				return;
			}
			buttonRecords = response.data.buttons;
			adoptForms(response.data.forms);
			onDone(response.data);
		}).fail(function() {
			window.alert(wsI18n('failed'));
		});
	}

	function initButtonList() {
		if (!$('#sitestaffr-button-list').length) {
			return;
		}

		renderButtonList();
		initInstructions();

		// Open a card. Ignore clicks that landed on a control inside the header.
		//
		// ⚠️ Scoped to #sitestaffr-button-list, not $(document). Form cards carry this same class
		// (they reuse the button card shell) — bound on document, every click on a FORM card also
		// ran this handler, and a form key that collided with a button key opened the wrong card.
		$('#sitestaffr-button-list').on('click keydown', '.sitestaffr-ws-button-card-head', function(e) {
			if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') {
				return;
			}
			if ($(e.target).closest('button, code').length) {
				return;
			}
			e.preventDefault();

			var key = $(this).closest('.sitestaffr-ws-button-card').data('key');

			// Clicking the open card closes it. Only one is open at a time because there is one
			// editor pane, and it moves into whichever card is open. Flush first: with no key
			// open, a save left in the debounce window would post an empty button_key, which the
			// server reads as the Default button — repainting it with the closed card's look.
			if (key === currentButtonKey) {
				flushButtonSave();
				currentButtonKey = null;
				renderButtonList();
				return;
			}

			openButton(key);
		});

		// ⚠️ NOT window.prompt. The browser draws its prompt outside the page, so it looks foreign
		// next to the rest of the admin and tutorial recordings can't capture the naming step.
		$('#sitestaffr-button-add').on('click', function() {
			window.SiteStaffrModal.promptDialog({
				title: wsI18n('name_title'),
				label: wsI18n('name_label'),
				placeholder: wsI18n('name_placeholder'),
				okLabel: wsI18n('name_ok')
			}).then(function(name) {
				if (name === null || !ssTrim(name)) {
					return;
				}
				manageButton('create', { label: ssTrim(name) }, function(data) {
					openButton(data.key);
				});
			});
		});

		$(document).on('click', '.sitestaffr-ws-card-duplicate', function(e) {
			e.stopPropagation();
			var key = $(this).closest('.sitestaffr-ws-button-card').data('key');
			flushButtonSave();
			currentButtonKey = key;
			manageButton('duplicate', { key: key }, function(data) {
				openButton(data.key);
			});
		});

		$(document).on('click', '.sitestaffr-ws-card-delete', function(e) {
			e.stopPropagation();
			var key = $(this).closest('.sitestaffr-ws-button-card').data('key');
			if (!window.confirm(wsI18n('delete_confirm'))) {
				return;
			}
			manageButton('delete', { key: key }, function() {
				currentButtonKey = null;
				renderButtonList();
			});
		});
	}


	/**
	 * The business-wide instructions, edited in a dialog from the button that inherits them.
	 *
	 * Every button's "From your business" list is a view of one site-wide setting, so editing it
	 * has to reach every open list — hence re-rendering the inherited rows on each change rather
	 * than only when the dialog closes. The editor itself is the shared module the My AI Agent
	 * screen uses; only the chrome around it differs.
	 */
	function initBusinessInstructionsModal() {
		var overlay = document.getElementById('sitestaffr-business-ci-modal');
		var $trigger = $('#sitestaffr-btn-edit-business-ci');

		if (!overlay || !$trigger.length || !window.SiteStaffrModal || !window.SiteStaffrCustomInstructions) {
			return;
		}

		var modal = window.SiteStaffrModal.enhance(overlay, {
			initialFocus: '.sitestaffr-ci-add-btn'
		});

		window.SiteStaffrCustomInstructions.init(overlay, {
			nonce: sitestaffr_admin_data.agent_nonce,
			limit: sitestaffr_admin_data.ci_limit,
			maxLength: sitestaffr_admin_data.ci_max_length,
			i18n: {
				saveFailed: wsI18n('failed'),
				confirmDelete: wsI18n('ci_delete_confirm'),
				planIncludes: wsI18n('ci_plan_includes'),
				edit: wsI18n('edit'),
				remove: wsI18n('delete')
			},
			onChange: function(list) {
				// The localized copy is what renderInherited() reads.
				sitestaffr_admin_data.business_instructions = list;
				$trigger.prop('disabled', 0 === list.length);
				renderInherited();
			}
		});

		$trigger.on('click', function() {
			modal.open();
		});
	}

	// =========================================================================
	// STYLE PRESETS — one click sets shape/style fields and never a color (#316);
	// the brand color picker drives the palette. Presets pre-fill the Advanced
	// fields; values stay the source of truth (saving works exactly as before).
	// =========================================================================

	var WS_PRESETS = {
		fixed: {
			round:   { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 200, fixed_border_radius_right: 200, fixed_border_radius_bottom: 200, fixed_border_radius_left: 200, fixed_border_style: 'none', fixed_border_width: 0 } },
			soft:    { outline: false, fields: { fixed_border_radius_locked: false, fixed_border_radius_top: 20, fixed_border_radius_right: 20, fixed_border_radius_bottom: 20, fixed_border_radius_left: 0, fixed_border_style: 'none', fixed_border_width: 0 } },
			rounded: { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 16, fixed_border_radius_right: 16, fixed_border_radius_bottom: 16, fixed_border_radius_left: 16, fixed_border_style: 'none', fixed_border_width: 0 } },
			square:  { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 4, fixed_border_radius_right: 4, fixed_border_radius_bottom: 4, fixed_border_radius_left: 4, fixed_border_style: 'none', fixed_border_width: 0 } },
			outline: { outline: true,  fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 200, fixed_border_radius_right: 200, fixed_border_radius_bottom: 200, fixed_border_radius_left: 200, fixed_border_style: 'solid', fixed_border_width: 2 } },
			neon:    { outline: false, neon: true, fields: { fixed_border_radius_locked: false, fixed_border_radius_top: 20, fixed_border_radius_right: 20, fixed_border_radius_bottom: 20, fixed_border_radius_left: 0, fixed_border_style: 'solid', fixed_border_width: 2, fixed_glow_strength: 60, fixed_icon_glow_strength: 60 } }
		},
		button: {
			pill:     { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: true } },
			gradient: { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'none', button_border_width: 0, button_gradient: true, button_box_shadow: true } },
			rounded:  { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 12, button_border_radius_right: 12, button_border_radius_bottom: 12, button_border_radius_left: 12, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: true } },
			square:   { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 4, button_border_radius_right: 4, button_border_radius_bottom: 4, button_border_radius_left: 4, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: false } },
			outline:  { outline: true,  fields: { button_border_radius_locked: true, button_border_radius_top: 12, button_border_radius_right: 12, button_border_radius_bottom: 12, button_border_radius_left: 12, button_border_style: 'solid', button_border_width: 2, button_gradient: false, button_box_shadow: false } },
			neon:     { outline: false, neon: true, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'solid', button_border_width: 2, button_gradient: false, button_box_shadow: false, button_glow_strength: 60, button_icon_glow_strength: 60 } }
		}
	};

	/** Is the section currently on the Neon preset? */
	function isNeonPreset(section) {
		var preset = (WS_PRESETS[section] || {})[$('#' + section + '_preset').val()];
		return !!(preset && preset.neon);
	}

	var WS_DEFAULT_PRESET = { fixed: 'soft', button: 'pill' };

	/**
	 * The color Reset returns a section to: the brand's while the section follows
	 * it, otherwise the stock color declared once in the markup (data-default-color).
	 */
	function defaultBrandColor(section) {
		if (isFollowingBrand(section)) {
			return sitestaffr_admin_data.brand_primary;
		}
		return $('#' + section + '_brand_color').data('default-color');
	}

	// =========================================================================
	// BRAND FOLLOW — while a section follows the brand (Settings → Brand), its
	// picker shows the brand primary and is locked; a brand change is carried to
	// the section by the Brand save, server-side (SiteStaffr_Brand::save()).
	// =========================================================================

	/**
	 * Only the launcher and the Default button follow. A named button is a
	 * deliberate one-off (a red "Emergency" button), so it keeps its own color.
	 */
	function brandFollowApplies(section) {
		return 'fixed' === section || null === currentButtonKey || currentButtonKey === defaultButtonKey();
	}

	function isFollowingBrand(section) {
		return brandFollowApplies(section) && $('#' + section + '_brand_follow').is(':checked');
	}

	function syncBrandFollow(section) {
		var $field = $('#' + section + '_brand_color').closest('.sitestaffr-ws-field');
		var following = isFollowingBrand(section);
		// Following shows the brand color itself, full strength, in place of the
		// picker — hidden rather than dimmed, so it cannot be edited here either.
		$field.toggleClass('is-brand-locked', following);
		$field.find('.sitestaffr-brand-chip-swatch').css('background', sitestaffr_admin_data.brand_primary);
		$field.find('.sitestaffr-brand-chip-hex').text(sitestaffr_admin_data.brand_primary);
		$field.find('.sitestaffr-ws-brand-follow').prop('hidden', !brandFollowApplies(section));
		$field.find('.sitestaffr-ws-brand-follow-link').prop('hidden', !following);
	}

	function initBrandFollow() {
		$('.sitestaffr-ws-brand-follow input').on('change', function() {
			var section = $(this).data('brand-section');
			// Switching ON repaints the section in the brand, exactly as picking that
			// color by hand would. Switching OFF keeps what is showing, now editable.
			if (isFollowingBrand(section)) {
				setColorField(section + '_brand_color', sitestaffr_admin_data.brand_primary);
			}
			syncBrandFollow(section);
			markSectionDirty(this);
		});
		syncBrandFollow('fixed');
		syncBrandFollow('button');
	}

	/** Darken a #rrggbb color by a 0-1 amount (returns input when not hex). */
	/** Mix a hex color toward white by `amount` (0-1), as a hex the color pickers accept. */
	function tintHex(hex, amount) {
		var m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim());
		if (!m) return hex;
		var n = parseInt(m[1], 16);
		return '#' + [16, 8, 0].map(function(shift) {
			var c = (n >> shift) & 255;
			return ('0' + Math.round(c + (255 - c) * amount).toString(16)).slice(-2);
		}).join('');
	}

	function darkenHex(hex, amount) {
		var m = /^#?([0-9a-f]{6})$/i.exec(String(hex).trim());
		if (!m) return hex;
		var num = parseInt(m[1], 16);
		var r = Math.round(((num >> 16) & 255) * (1 - amount));
		var g = Math.round(((num >> 8) & 255) * (1 - amount));
		var b = Math.round((num & 255) * (1 - amount));
		return '#' + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
	}

	/** Set a color field through iris so its change pipeline (preview + dirty) runs. */
	function setColorField(id, value) {
		var $field = $('#' + id);
		if (!$field.length) return;
		if ($.fn.wpColorPicker && $field.closest('.wp-picker-container').length) {
			$field.wpColorPicker('color', value);
		} else {
			$field.val(value).trigger('change');
		}
	}

	/**
	 * Apply the brand color across a section's color fields (preset-aware).
	 *
	 * Which field takes which color is not decided here: it is
	 * SiteStaffr_Brand::color_field_templates(), sent as brand_color_fields, so this
	 * page and a brand change saved on Settings → Brand cannot disagree. This only
	 * fills in the tokens.
	 */
	function applyBrandColor(section, color) {
		var preset = (WS_PRESETS[section] || {})[$('#' + section + '_preset').val()];
		var kind = preset && preset.neon ? 'neon' : (preset && preset.outline ? 'outline' : 'plain');
		var template = ((sitestaffr_admin_data.brand_color_fields || {})[section] || {})[kind] || {};
		var tokens = { brand: color, hover: darkenHex(color, 0.15), deep: darkenHex(color, 0.3) };

		Object.keys(template).forEach(function(id) {
			setColorField(id, tokens.hasOwnProperty(template[id]) ? tokens[template[id]] : template[id]);
		});
	}

	/** The section's three colors whose meaning changes between Neon and the rest. */
	var NEON_SWAP_FIELDS = {
		fixed:  { background: 'fixed_background_color', hover: 'fixed_hover_background_color', glow: 'fixed_glow_color', border: 'fixed_border_color' },
		button: { background: 'button_background_color', hover: 'button_hover_background', glow: 'button_glow_color', border: 'button_border_color' }
	};

	/**
	 * Carry the owner's colors across the Neon boundary instead of replacing them
	 * (Mario, 2026-09-27: "why can't neon just take on the current colors and turn
	 * them into the glow effect").
	 *
	 * The Background field means two things: the fill in every other style, the dark
	 * inside of the tube in Neon. So the brand MOVES rather than being lost or reset:
	 * into Neon, the color the widget is showing (the fill, or the outline under
	 * Outline) becomes the glow and the inside goes dark; out of Neon, the glow
	 * becomes the fill again, with its usual darker hover. Icon, hover icon and border
	 * colors are never touched (#316).
	 *
	 * A fill that is already near-black is a surface, not a brand: it stays the inside
	 * and the glow keeps its own color, or Neon would glow black.
	 */
	function translateAcrossNeon(section, fromName, toName) {
		var presets = WS_PRESETS[section] || {};
		var from = presets[fromName] || {};
		var to = presets[toName] || {};
		if (!!from.neon === !!to.neon) return;

		// Neon comes with its glow; leaving it takes the glow off. Either way it stays the
		// owner's switch afterward (#377).
		$('#' + section + '_glow').prop('checked', !!to.neon).trigger('change');

		var f = NEON_SWAP_FIELDS[section];
		var val = function(key) { return String($('#' + f[key]).val() || '').trim(); };
		var neonTable = ((sitestaffr_admin_data.brand_color_fields || {})[section] || {}).neon || {};

		if (to.neon) {
			var shown = from.outline ? (val('border') || val('glow')) : val('background');
			if (!shown || relativeLuminance(shown) < 0.03) return;
			setColorField(f.glow, shown);
			setColorField(f.background, neonTable[f.background] || '#0B1A24');
			setColorField(f.hover, neonTable[f.hover] || '#122432');
			return;
		}

		var brand = val('glow') || $('#' + section + '_brand_color').val();
		if (!brand) return;
		setColorField(f.background, brand);
		setColorField(f.hover, darkenHex(brand, 0.15));
	}

	/**
	 * Fill in Outline's colors ONCE, when the owner picks it (#367; Mario, 2026-10-11: fill
	 * in once, every color stays editable after).
	 *
	 * A preset otherwise never changes a color (#316), so a button switched from Pill kept
	 * Pill's fill and white label and looked the same as Pill. Into Outline: Fill goes off,
	 * and the label and icon take the border color, with a light tint of it on hover. Out of
	 * Outline into a filled style: Fill comes back on, painted in that same color with a white
	 * label — the plain brand look. Nothing here runs again until the style changes, so any
	 * color the owner sets afterward is theirs. Neon handles its own colors.
	 */
	function translateAcrossOutline(section, fromName, toName) {
		if ('button' !== section) return;
		var presets = WS_PRESETS[section] || {};
		var from = presets[fromName] || {};
		var to = presets[toName] || {};
		if (!!from.outline === !!to.outline) return;

		var val = function(id) { return String($('#' + id).val() || '').trim(); };

		if (to.outline) {
			var ink = val('button_border_color') || val('button_background_color');
			if (!ink) return;
			$('#button_fill').prop('checked', false).trigger('change');
			setColorField('button_text_color', ink);
			setColorField('button_icon_color', ink);
			setColorField('button_hover_icon_color', ink);
			setColorField('button_hover_background', tintHex(ink, 0.88));
			return;
		}

		$('#button_fill').prop('checked', true).trigger('change');
		if (to.neon) return;
		var brand = val('button_border_color') || val('button_text_color');
		if (!brand) return;
		setColorField('button_background_color', brand);
		setColorField('button_hover_background', darkenHex(brand, 0.15));
		setColorField('button_text_color', '#ffffff');
		setColorField('button_icon_color', '#ffffff');
		setColorField('button_hover_icon_color', '#ffffff');
	}

	/**
	 * Apply a preset's shape and style fields and pulse the preview.
	 *
	 * A preset never overwrites a color the owner chose (#316). It used to re-run
	 * applyBrandColor(), so trying a style replaced the icon, hover and border colors,
	 * and the section autosaves at once, so they were gone. The one exception moves
	 * rather than replaces: see translateAcrossNeon(). "Reset to preset" is the way
	 * back to the stock look.
	 */
	function applyPreset(section, name) {
		var preset = (WS_PRESETS[section] || {})[name];
		if (!preset) return;

		var previous = $('#' + section + '_preset').val();
		$('#' + section + '_preset').val(name);
		translateAcrossNeon(section, previous, name);
		translateAcrossOutline(section, previous, name);

		Object.keys(preset.fields).forEach(function(fieldId) {
			var value = preset.fields[fieldId];
			var $field = $('#' + fieldId);
			if (!$field.length) return;
			if ($field.is(':checkbox')) {
				$field.prop('checked', !!value).trigger('change');
			} else {
				$field.val(value).trigger('change');
			}
		});

		var $cards = $('.sitestaffr-ws-presets[data-preset-section="' + section + '"] .sitestaffr-ws-preset-card');
		$cards.removeClass('is-active').filter('[data-preset="' + name + '"]').addClass('is-active');

		// Show Neon against a dark backdrop when it is picked. Preview-only, and a
		// hint rather than a rule — the owner can move the backdrop back, and the
		// preset works fine on a light background once they recolor it. Leaving Neon
		// takes the hint back (#367): the preview stayed dark for every later preset.
		// A backdrop the owner picked themselves stays.
		if (preset.neon) {
			setNeonBackdrop(section, true);
		} else if ((WS_PRESETS[section] || {})[previous] && WS_PRESETS[section][previous].neon) {
			setNeonBackdrop(section, false);
		}
		$('.sitestaffr-ws-reset-preset[data-preset-section="' + section + '"]').prop('disabled', false);

		markSectionDirty($('#' + section + '_preset'));
		// Neon lets go of the chat style's corners, and leaving it takes them back.
		if ('fixed' === section) updateFixedWidgetPreview();

		// Animate the change so the preview visibly responds.
		var previewId = section === 'fixed' ? '#sitestaffr-fixed-widget-preview' : '#sitestaffr-button-widget-preview';
		var $preview = $(previewId);
		$preview.addClass('sitestaffr-ws-preview-animate');
		setTimeout(function() { $preview.removeClass('sitestaffr-ws-preview-animate'); }, 450);
	}

	/**
	 * Draw a section's preset cards in its brand color (#367). They were always teal, so
	 * after a brand change the cards disagreed with the preview right beside them.
	 */
	function syncPresetSwatches(section) {
		var color = String($('#' + section + '_brand_color').val() || '');
		if (!/^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(color)) return;
		$('.sitestaffr-ws-presets[data-preset-section="' + section + '"]').css('--ws-preset-brand', color);
	}

	function initPresets() {
		$('.sitestaffr-ws-preset-card').on('click', function() {
			var section = $(this).closest('.sitestaffr-ws-presets').data('preset-section');
			applyPreset(section, $(this).data('preset'));
		});

		// Reset restores the preset's stock look — brand color included, so a widget
		// whose saved colors have drifted goes back to a known-good state in one click.
		$('.sitestaffr-ws-reset-preset').on('click', function() {
			var section = $(this).data('preset-section');
			var current = $('#' + section + '_preset').val() || WS_DEFAULT_PRESET[section];
			var color = defaultBrandColor(section);
			var $brand = $('#' + section + '_brand_color');
			var unchanged = String($brand.val()).toLowerCase() === String(color).toLowerCase();
			applyPreset(section, current);
			// The preset first, so the fan-out reads the kind being reset to. A new color
			// fans out through the picker's change; iris fires none for the same color.
			setColorField(section + '_brand_color', color);
			if (unchanged) {
				applyBrandColor(section, color);
			}
		});
	}

	// =========================================================================
	// PREVIEW BACKDROPS — light / dark / custom, per preview column.
	// =========================================================================

	function showBackdrop($btn) {
		var $col = $btn.closest('.sitestaffr-ws-preview-col');
		$btn.addClass('is-active').siblings('.sitestaffr-ws-backdrop-btn').removeClass('is-active');
		$col.toggleClass('is-dark-backdrop', $btn.data('backdrop') === 'dark');
		$col.css('--ws-backdrop', '');
	}

	/**
	 * Neon's dark-backdrop hint: on puts a section's preview on Dark and remembers that
	 * Neon did it; off puts it back on Light, but only while the hint is still the one
	 * showing. Any backdrop the owner picks clears the flag, so theirs is never undone.
	 */
	function setNeonBackdrop(section, on) {
		var $col = $('#' + section + '_preset').closest('.sitestaffr-ws-section').find('.sitestaffr-ws-preview-col').first();
		if (!on && !$col.data('neon-backdrop')) return;
		showBackdrop($col.find('.sitestaffr-ws-backdrop-btn[data-backdrop="' + (on ? 'dark' : 'light') + '"]').first());
		$col.data('neon-backdrop', on);
	}

	function initPreviewBackdrops() {
		$('.sitestaffr-ws-backdrop-btn').on('click', function() {
			showBackdrop($(this));
			$(this).closest('.sitestaffr-ws-preview-col').data('neon-backdrop', false);
		});

		$('.sitestaffr-ws-backdrop-color').on('input change', function() {
			var $col = $(this).closest('.sitestaffr-ws-preview-col');
			$col.data('neon-backdrop', false);
			$col.removeClass('is-dark-backdrop');
			$col.find('.sitestaffr-ws-backdrop-btn').removeClass('is-active');
			$col.css('--ws-backdrop', $(this).val());
		});

		// A section already saved on Neon opens on the light backdrop otherwise, and
		// a dark widget on white reads as broken to the owner who chose it last week.
		// Switching on selection but not on load only ever fixes the first visit.
		//
		// This is a HINT, not a correction: the preview backdrop says nothing about
		// the page the widget ships on, and a Neon widget whose background the owner
		// has since set to something light is perfectly valid.
		['fixed', 'button'].forEach(function(section) {
			if (isNeonPreset(section)) setNeonBackdrop(section, true);
		});
	}

	// Per-section dirty trackers (populated in initSectionSave); the color
	// picker commits values via .val() with no event, so its callbacks mark
	// the section dirty explicitly.
	var sectionDirty = {};

	function markSectionDirty(target) {
		// A draft that only its own Publish writes (#584): not this section's autosave.
		if ($(target).closest('[data-autosave-skip]').length) {
			return;
		}
		var section = $(target).closest('.sitestaffr-ws-section').data('section');

		// The form dialog lives outside every section. Anything edited in it belongs to the
		// Form section's autosave.
		if (!section && $(target).closest('#sitestaffr-form-modal').length) {
			section = 'form';
		}

		// Loading a record into the fields is not an edit, however many change events it fires.
		if ('button' === section && loadingButton) {
			return;
		}
		if ('form' === section && loadingForm) {
			return;
		}
		if (sectionDirty[section]) {
			sectionDirty[section].markDirty();
			// With no Save button, marking dirty is not enough — a color change
			// would be flagged as unsaved and then never written. queue() is
			// debounced, so dragging a swatch is one save, not one per frame.
			if (sectionDirty[section].queue) {
				sectionDirty[section].queue();
			}
		}
	}

	/**
	 * Initialize WordPress color pickers.
	 */
	function initColorPickers() {
		if ($.fn.wpColorPicker) {
			$('.sitestaffr-color-field').wpColorPicker({
				change: function(event, ui) {
					// wpColorPicker can fire before the input value is committed.
					// Apply the UI value first, then update preview on next frame.
					if (ui && ui.color) {
						$(event.target).val(ui.color.toString());
					}
					// Brand color fans out across the section's color fields.
					if ($(event.target).hasClass('sitestaffr-ws-brand-color') && ui && ui.color) {
						applyBrandColor($(event.target).data('brand-section'), ui.color.toString());
						syncPresetSwatches($(event.target).data('brand-section'));
					}
					markSectionDirty(event.target);
					// iris commits through .val(), which fires nothing the chat preview
					// listens for; a Chat Window color picker needs its own nudge.
					$(event.target).trigger('ss-color-change');
					window.requestAnimationFrame(function() {
						updateFixedWidgetPreview();
						updateButtonWidgetPreview();
					});
				},
				clear: function(event) {
					markSectionDirty(event.target);
					$(event.target).trigger('ss-color-change');
					window.requestAnimationFrame(function() {
						updateFixedWidgetPreview();
						updateButtonWidgetPreview();
					});
				}
			});
		}
	}

	/**
	 * Get fixed widget icon SVG markup for the admin preview.
	 *
	 * @param {string} icon - Icon type: 'phone', 'microphone', 'chat', 'headset'.
	 * @returns {string} SVG markup string.
	 */
	function getFixedIconSVG(icon) {
		// The filled icons, the SiteStaffr mark and the owner's own come from PHP (#707), the same markup the site prints.
		const own = 'custom' === icon ? launcherIcons.custom : (launcherIcons.svgs || {})[icon];
		if (own) {
			return own.replace('class="sitestaffr-icon sitestaffr-icon-phone"', 'class="sitestaffr-widget-icon"');
		}
		if ('custom' === icon || /^fill-/.test(icon)) {
			return getFixedIconSVG(launcherIcons.default || 'typing');
		}
		if (icon === 'sitestaffr' && sitestaffr_admin_data.sitestaffr_icon_svg) {
			// Replace outer SVG tag with widget-preview attributes
			return sitestaffr_admin_data.sitestaffr_icon_svg.replace(
				/<svg[^>]*>/,
				'<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="74 104 412 412" fill="currentColor" stroke="none" aria-hidden="true">'
			);
		}
		const svgs = {
			'typing': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path><circle cx="8.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="12" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="15.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle></svg>',
			'bubble': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path></svg>',
			'sparkle': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.6l2.1 5.3 5.3 2.1-5.3 2.1L12 17.4l-2.1-5.3-5.3-2.1 5.3-2.1z"></path><path d="M18.5 15.5l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"></path><path d="M5 3l.6 1.5L7.1 5l-1.5.6L5 7.1l-.6-1.5L2.9 5l1.5-.6z"></path></svg>',
			'waveform': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="2.5" y1="10" x2="2.5" y2="14"></line><line x1="6.5" y1="6.5" x2="6.5" y2="17.5"></line><line x1="10.5" y1="3" x2="10.5" y2="21"></line><line x1="14.5" y1="8.5" x2="14.5" y2="15.5"></line><line x1="18" y1="5.5" x2="18" y2="18.5"></line><line x1="21.5" y1="10" x2="21.5" y2="14"></line></svg>',
			'phone': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>',
			'microphone': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line></svg>',
			'chat': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
			'headset': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>'
		};
		return svgs[icon] || getFixedIconSVG('typing');
	}

	/**
	 * Initialize fixed widget preview.
	 */
	function initFixedWidgetPreview() {
		const preview = $('#sitestaffr-fixed-widget-preview');
		if (preview.length === 0) return;

		const icon = $('#fixed_icon').val() || 'typing';

		// Create preview HTML using the selected icon
		const previewHTML = `
			<div class="sitestaffr-preview-widget-container">
				<div class="sitestaffr-preview-scene">
					<div class="sitestaffr-preview-widget" id="sitestaffr-preview-fixed">
						<button type="button" class="sitestaffr-widget-trigger" aria-label="Talk to us">
							${getFixedIconSVG(icon)}
						</button>
					</div>
				</div>
			</div>
		`;

		preview.html(previewHTML);
		updateFixedWidgetPreview();
	}

	/**
	 * Initialize button widget preview.
	 */
	function initButtonWidgetPreview() {
		const preview = $('#sitestaffr-button-widget-preview');
		if (preview.length === 0) return;

		// Create preview HTML with initial icon
		updateButtonWidgetPreview();
	}

	/**
	 * Watch for fixed widget settings changes.
	 */
	function watchFixedWidgetSettings() {
		// Icon type
		$('#fixed_icon').on('change', updateFixedWidgetPreview);

		// Background (#707). Bound on the switch itself, so the size is set before the section's autosave reads it.
		// Fill in once, like a preset: off makes the icon the button's size, on brings an icon that fills the button
		// back to 24px. Both stay editable after.
		$('#fixed_icon_bg').on('change', function() {
			const buttonSize = parseInt($('#fixed_size').val(), 10) || 60;
			const $iconSize = $('#fixed_icon_size');
			if (!$(this).is(':checked')) {
				$iconSize.val(Math.max(12, Math.min(80, buttonSize)));
			} else if ((parseInt($iconSize.val(), 10) || 24) >= buttonSize * 0.8) {
				$iconSize.val(24);
			}
			updateFixedWidgetPreview();
		});
		$('#ws-tab-fixed').on('click', '.sitestaffr-ws-backdrop-btn', updateFixedWidgetPreview)
			.on('input change', '.sitestaffr-ws-backdrop-color', updateFixedWidgetPreview);

		// Background color
		$('#fixed_background_color').on('change', updateFixedWidgetPreview);

		// Icon color
		$('#fixed_icon_color').on('change', updateFixedWidgetPreview);

		// Icon size
		$('#fixed_icon_size').on('input change', updateFixedWidgetPreview);

		// Hover background color
		$('#fixed_hover_background_color').on('change', updateFixedWidgetPreview);

		// Hover icon color
		$('#fixed_hover_icon_color').on('change', updateFixedWidgetPreview);

		// Tooltip
		$('#fixed_tooltip_text').on('input', updateFixedWidgetPreview);
		$('#fixed_tooltip_behavior').on('change', function() {
			$('#sitestaffr-ws-tooltip-fields').toggle($(this).val() !== 'off');
			updateFixedWidgetPreview();
		});
		$('#fixed_tooltip_position').on('change', updateFixedWidgetPreview);

		// Size
		$('#fixed_size').on('input change', updateFixedWidgetPreview);
		$('#fixed_mode').on('change', updateFixedWidgetPreview);

		// Glow (read by the Neon preset)
		$('#fixed_glow_color').on('change', updateFixedWidgetPreview);
		$('#fixed_glow').on('change', updateFixedWidgetPreview);
		$('#fixed_glow_strength, #fixed_icon_glow_strength').on('input change', function(event) {
			syncIconGlow('fixed', event);
			updateFixedWidgetPreview();
		});

		// Border radius
		$('#fixed_border_radius_locked').on('change', updateFixedWidgetPreview);
		$('#fixed_border_radius_top, #fixed_border_radius_right, #fixed_border_radius_bottom, #fixed_border_radius_left')
			.on('input change', updateFixedWidgetPreview);

		// Border style, width, color
		$('#fixed_border_style').on('change', function() {
			toggleBorderDependents('fixed');
			updateFixedWidgetPreview();
		});
		$('#fixed_border_width').on('input change', updateFixedWidgetPreview);
		$('#fixed_border_color').on('change', updateFixedWidgetPreview);
	}

	/**
	 * Update fixed widget preview.
	 */
	/**
	 * Ensure a CSS value has 'px' units. Handles both '60' and '60px' inputs.
	 */
	function ensurePx(val, fallback) {
		if (!val && val !== 0) return fallback;
		val = String(val).trim();
		if (val === '') return fallback;
		// Already has units? Return as-is.
		if (/[a-z%]$/i.test(val)) return val;
		return val + 'px';
	}

	/**
	 * Convert a hex color to the "r, g, b" triplet the neon glow composes into rgba().
	 *
	 * Mirrors SiteStaffr_Widget_Settings_Provider::hex_to_rgb_triplet() so the
	 * preview and the front end derive the same glow from the same brand color.
	 * An unparseable value falls back to the brand cyan rather than returning
	 * nothing, which would make every rgba() built from it invalid.
	 */
	function hexToRgbTriplet(hex) {
		var raw = String(hex == null ? '' : hex).replace(/^#/, '');

		if (raw.length === 3 && /^[0-9a-f]{3}$/i.test(raw)) {
			raw = raw[0] + raw[0] + raw[1] + raw[1] + raw[2] + raw[2];
		}

		if (!/^[0-9a-f]{6}$/i.test(raw)) {
			raw = '1FB6CC';
		}

		return [
			parseInt(raw.substr(0, 2), 16),
			parseInt(raw.substr(2, 2), 16),
			parseInt(raw.substr(4, 2), 16)
		].join(', ');
	}

	/**
	 * The Neon glow as a box-shadow, from a glow color and a 0-100 strength.
	 *
	 * Mirrors the --neon-blur-* calc() chain in public/css/sitestaffr-theme-neon.css.
	 * The preview builds its own markup rather than loading the front-end stylesheet,
	 * so the two have to be kept in step by hand; the multipliers here are the same
	 * ones the stylesheet uses, which is why 60 produces 12px / 32px / 12px in both.
	 *
	 * @param {string} rgb    "r, g, b" triplet.
	 * @param {number} level  0-100; NaN falls back to the 60 default.
	 * @param {number} scale  1 at rest, >1 on hover.
	 */
	function glowShadow(rgb, level, scale) {
		var s = isNaN(level) ? 60 : Math.max(0, Math.min(100, level));
		var hot = scale > 1;
		var near = (s * 0.2 * scale).toFixed(1);
		var far = (s * 0.5333 * scale).toFixed(1);
		var spread = (s * 0.0667 * scale).toFixed(1);

		return '0 0 ' + near + 'px 1px rgba(' + rgb + ', ' + (hot ? 0.5 : 0.35) + '),'
			+ ' 0 0 ' + far + 'px ' + spread + 'px rgba(' + rgb + ', ' + (hot ? 0.3 : 0.22) + '),'
			+ ' inset 0 0 ' + near + 'px rgba(' + rgb + ', ' + (hot ? 0.38 : 0.28) + ')';
	}

	/** WCAG relative luminance (gamma 2.2), 0 = black, 1 = white. */
	function relativeLuminance(hex) {
		var c = hexToRgbTriplet(hex).split(', ').map(function(v) { return Math.pow(v / 255, 2.2); });
		return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
	}

	/**
	 * SiteStaffr_Widget_Settings_Provider::is_light_color(): sRGB coefficients on the
	 * gamma-encoded channels, light above 0.55.
	 */
	function isLightHex(hex) {
		var c = hexToRgbTriplet(hex).split(', ');
		return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255 > 0.55;
	}

	/**
	 * SiteStaffr_Widget_Settings_Provider::neon_ink() (#334): dark or light by the WCAG
	 * crossover, the skin's tinted tone where it clears 4.5:1 (exact sRGB), else pure.
	 */
	function neonInk(surface) {
		var exact = function(hex) {
			var c = hexToRgbTriplet(hex).split(', ').map(function(v) {
				v /= 255;
				return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
			});
			return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
		};
		var ratio = function(a, b) {
			var x = exact(a), y = exact(b);
			return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
		};

		if (relativeLuminance(surface) > 0.179) {
			return ratio(surface, '#0B1A24') >= 4.5 ? '#0B1A24' : '#000000';
		}
		return ratio(surface, '#EEF7FA') >= 4.5 ? '#EEF7FA' : '#FFFFFF';
	}

	/**
	 * The launcher tooltip's colors, as the front end paints them (#318): the brand
	 * accent (the background, or under a light background the glow, then border) with
	 * black or white text by WCAG luminance; under Neon, the surface and its ink.
	 *
	 * @param {boolean} neon       Neon preset.
	 * @param {string}  background Background color field.
	 * @param {string}  glow       Glow color field.
	 * @param {string}  border     Border color field.
	 * @return {{bg: string, ink: string, border: string}}
	 */
	function tooltipColors(neon, background, glow, border) {
		var lum = relativeLuminance;
		var light = isLightHex;

		if (neon) {
			return {
				bg: background,
				ink: neonInk(background),
				border: '1px solid rgba(' + hexToRgbTriplet(glow) + ', 0.35)'
			};
		}

		var accent = light(background) ? (glow || border || background) : background;
		return { bg: accent, ink: lum(accent) > 0.179 ? '#000000' : '#ffffff', border: '' };
	}

	/**
	 * Icon glow is LINKED to the outline glow until the owner moves it (#317): linked,
	 * it has no name, so it is not posted and the server keeps following the outline;
	 * here it mirrors the outline slider so what shows is what the site does.
	 */
	function syncIconGlow(section, event) {
		var $icon = $('#' + section + '_icon_glow_strength');
		if (event && event.target === $icon[0] && 'input' === event.type) {
			$icon.attr('name', $icon.attr('data-name'));
		}
		if (!$icon.attr('name')) {
			$icon.val($('#' + section + '_glow_strength').val());
		}
		$('#' + section + '_glow_strength, #' + section + '_icon_glow_strength').each(function() {
			$(this).siblings('.sitestaffr-ws-range-value').text($(this).val());
		});
	}

	/**
	 * The Neon icon glow, as the real skin computes it: 4px/10px at 60, and no filter
	 * at all at 0 (#317). Mirrors --neon-icon-filter in sitestaffr-theme-neon.css.
	 *
	 * @param {string} rgb   "r, g, b" triplet.
	 * @param {number} level 0-100; NaN falls back to the 60 default.
	 */
	function neonIconFilter(rgb, level) {
		var s = isNaN(level) ? 60 : Math.max(0, Math.min(100, level));
		if (0 === s) return 'none';
		return 'drop-shadow(0 0 ' + (s / 15).toFixed(1) + 'px rgba(' + rgb + ', 0.9))'
			+ ' drop-shadow(0 0 ' + (s / 6).toFixed(1) + 'px rgba(' + rgb + ', 0.55))';
	}

	/**
	 * Toggle visibility of border width/color fields based on border style.
	 */
	function toggleBorderDependents(section) {
		var style = $('#' + section + '_border_style').val();
		$('.sitestaffr-ws-border-dependent[data-border-section="' + section + '"]').toggleClass('is-hidden', style === 'none');
	}

	/**
	 * What the chat style does to the Fixed Widget launcher on the site (#697). Concierge draws
	 * min(the look's radius, 10px) corners and Front Desk a circle; Workshop (min(radius, 10px)) and Talk Now
	 * (fully round) also turn it into a pill that says what to do. All of it replaces the corner fields and
	 * skips the Neon skin. null when the owner's own settings are the ones that show.
	 * The server sends the look the site has now, with the launcher's own words; publishing the Chat Window
	 * tab updates it live.
	 */
	var launcherLook = (window.sitestaffr_admin_data || {}).launcher_look || null;
	var launcherIcons = (window.sitestaffr_admin_data || {}).launcher_icons || { svgs: {}, labels: {}, legacy_map: {}, custom: '' };
	var launcherIconText = (window.sitestaffr_admin_data || {}).launcher_icon_text || {};

	/** Background off (#707), except on a labeled pill, which keeps its background for its words. */
	function fixedIconOnly(shape) {
		const $bg = $('#fixed_icon_bg');
		return $bg.length > 0 && !$bg.is(':checked') && !(shape && 'pill' === shape.kind);
	}

	/** An icon on its own must be filled: an older stroke icon shows as its filled match, as on the site. */
	function filledIconFor(icon) {
		if ((launcherIcons.svgs || {})[icon] || 'custom' === icon) {
			return icon;
		}
		return (launcherIcons.legacy_map || {})[icon] || launcherIcons.default || 'fill-chat';
	}

	/** The halo: a 1.5px ring in black or white, whichever the icon color needs, and a soft shadow (the site's CSS). */
	function haloFilter(halo, extra) {
		return ['1.5px 0', '-1.5px 0', '0 1.5px', '0 -1.5px'].map(function(o) {
			return 'drop-shadow(' + o + ' 0 ' + halo + ')';
		}).join(' ') + ' ' + (extra || 'drop-shadow(0 3px 6px rgba(15, 23, 42, 0.35))');
	}

	function contrastRatio(a, b) {
		const la = luminance(a);
		const lb = luminance(b);
		return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
	}

	function cssColorToHex(value) {
		const m = String(value || '').match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
		return m ? '#' + [m[1], m[2], m[3]].map(function(c) { return ('0' + parseInt(c, 10).toString(16)).slice(-2); }).join('') : '';
	}

	/**
	 * With no background, the icon on a white and a dark page, and a warning when its color is close to the page the
	 * preview shows (under 3:1, the WCAG figure for graphics): the halo keeps it visible, a stronger color reads better.
	 */
	function updateIconContrast(bare, iconName, iconColor, halo, blend) {
		const $check = $('[data-icon-contrast]');
		$check.prop('hidden', !bare);
		if (!bare) {
			return;
		}
		$check.find('.sitestaffr-ws-icon-contrast-art').each(function(i) {
			const $art = $(this);
			const svg = getFixedIconSVG(iconName);
			// Each tile's gradient needs its own id: the preview button already uses the plain one.
			$art.html(blend ? svg + blendIconDefs(svg, blend).replace('sitestaffr-preview-icon-blend', 'sitestaffr-preview-icon-blend-' + i) : svg)
				.css({ color: iconColor, '--ss-knock': halo, '--ss-preview-blend': blend ? 'url(#sitestaffr-preview-icon-blend-' + i + ')' : '' })
				.toggleClass('sitestaffr-preview-blend-icon', !!blend);
			$art.find('svg').first().css('filter', haloFilter(halo));
		});
		const container = document.querySelector('#sitestaffr-fixed-widget-preview .sitestaffr-preview-widget-container');
		const page = (container && cssColorToHex(window.getComputedStyle(container).backgroundColor)) || '#ffffff';
		const $warn = $check.find('[data-contrast-warning]');
		if (blend) {
			// The icon is the blend, so what matters is how it stands out from its own halo (round 2026-11-21 mockup 6).
			const weak = blend.halo_weakest < 3;
			$warn.text(weak ? String(launcherIconText.blendWarn || '').replace('%s', (Math.floor(blend.halo_weakest * 10) / 10).toFixed(1)) : '').prop('hidden', !weak);
		} else if (contrastRatio(iconColor, page) < 3) {
			const kind = luminance(page) > 0.179 ? launcherIconText.white : launcherIconText.dark;
			$warn.text(String(launcherIconText.warn || '').replace('%s', kind || '')).prop('hidden', false);
		} else {
			$warn.text('').prop('hidden', true);
		}
	}

	function setFixedIcon(name) {
		$('#fixed_icon').val(name);
		$('[data-icon-picker="fixed"] [data-icon]').each(function() {
			const on = $(this).attr('data-icon') === name;
			$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
		});
	}

	function iconUploadMessage(text, isError) {
		$('[data-icon-upload-message]').text(text || '').toggleClass('is-error', !!isError);
	}

	/** The owner's own SVG: sent as text, cleaned and saved by the server, then shown as the "Your icon" tile. */
	function initIconPicker() {
		const $picker = $('[data-icon-picker="fixed"]');
		if (!$picker.length) {
			return;
		}
		// A saved older icon's picture (its "current" tile): the same drawing the preview uses.
		$picker.find('[data-icon]').each(function() {
			const $art = $(this).find('.sitestaffr-ws-icon-tile-art');
			if (!$art.children().length) {
				$art.html(getFixedIconSVG($(this).attr('data-icon')));
			}
		});
		$picker.on('click', 'button[data-icon]', function() {
			setFixedIcon($(this).attr('data-icon'));
			markSectionDirty($('#fixed_icon'));
			updateFixedWidgetPreview();
		});
		$picker.on('click', '[data-icon-upload-replace]', function() {
			$('#fixed_icon_upload').trigger('click');
		});

		const post = function(data) {
			return $.post(ajaxurl, $.extend({ action: 'sitestaffr_launcher_icon', nonce: sitestaffr_admin_data.save_widget_nonce }, data));
		};
		const failed = function(xhr) {
			const r = xhr && xhr.responseJSON;
			iconUploadMessage((r && r.data && r.data.message) || launcherIconText.failed, true);
		};

		$('#fixed_icon_upload').on('change', function() {
			const file = this.files && this.files[0];
			this.value = '';
			if (!file) {
				return;
			}
			if (!/\.svg$/i.test(file.name) && 'image/svg+xml' !== file.type) {
				iconUploadMessage(launcherIconText.not_svg, true);
				return;
			}
			if (file.size > 51200) {
				iconUploadMessage(launcherIconText.too_big, true);
				return;
			}
			const reader = new FileReader();
			reader.onload = function() {
				iconUploadMessage(launcherIconText.uploading, false);
				post({ op: 'upload', svg: String(reader.result || '') }).done(function(response) {
					if (!response || !response.success) {
						failed({ responseJSON: response });
						return;
					}
					launcherIcons.custom = response.data.svg;
					let $tile = $picker.find('[data-icon="custom"]');
					if (!$tile.length) {
						$tile = $('<button type="button" class="sitestaffr-ws-icon-tile" data-icon="custom" aria-pressed="false"><span class="sitestaffr-ws-icon-tile-art" aria-hidden="true"></span><span class="sitestaffr-ws-icon-tile-label"></span></button>');
						$tile.find('.sitestaffr-ws-icon-tile-label').text((launcherIcons.labels || {}).custom || 'Your icon');
						$picker.find('[data-icon-own-tiles]').prepend($tile);
					}
					// The server's own cleaned markup, passed through wp_kses again on its way here.
					$tile.find('.sitestaffr-ws-icon-tile-art').html(response.data.svg);
					$picker.find('[data-icon-upload-tile]').prop('hidden', true);
					$picker.find('[data-icon-own]').prop('hidden', false);
					setFixedIcon('custom');
					iconUploadMessage('', false);
					updateFixedWidgetPreview();
				}).fail(failed);
			};
			reader.onerror = function() {
				iconUploadMessage(launcherIconText.failed, true);
			};
			reader.readAsText(file);
		});

		$picker.on('click', '[data-icon-upload-remove]', function() {
			post({ op: 'remove' }).done(function(response) {
				if (!response || !response.success) {
					failed({ responseJSON: response });
					return;
				}
				launcherIcons.custom = '';
				$picker.find('[data-icon="custom"]').remove();
				$picker.find('[data-icon-upload-tile]').prop('hidden', false);
				$picker.find('[data-icon-own]').prop('hidden', true);
				setFixedIcon(response.data.icon);
				iconUploadMessage(launcherIconText.removed, false);
				updateFixedWidgetPreview();
			}).fail(failed);
		});
	}
	var LAUNCHER_PILLS = { workshop: 18, talk_now: 20, lobby: 26 };

	function fixedLauncherShape() {
		if (!launcherLook || !launcherLook.look || isNeonPreset('fixed')) return null;
		const look = launcherLook.look;
		const shape = {
			name: (launcherLook.names || {})[look] || '',
			kind: look in LAUNCHER_PILLS ? 'pill' : 'corners',
			radius: 'front_desk' === look ? '50%' : ('talk_now' === look ? '999px' : ('lobby' === look ? launcherLook.px + 'px' : ('atrium' === look ? 'min(' + launcherLook.px + 'px, 50%)' : Math.min(launcherLook.px, 10) + 'px'))),
			wide: look in LAUNCHER_PILLS,
			padRight: LAUNCHER_PILLS[look] || 0,
			// Lobby's icon sits 22px in on the site (sitestaffr-panel-looks.css), the other pills' 16px.
			padLeft: 'lobby' === look ? 22 : 16,
			pill: null
		};
		if (shape.wide) {
			// A Type only button has no pill under Talk Now; Workshop's second line is the hours, as the browser writes it.
			const mode = $('#fixed_mode').val() || 'both';
			const words = ((launcherLook.pills || {})[look] || {})[mode];
			if (words) {
				let note = words.note;
				if ('workshop' === look && launcherLook.show_hours && window.SiteStaffrPanel && window.SiteStaffrPanel.hoursLine) {
					note = window.SiteStaffrPanel.hoursLine(launcherLook.hours, new Date());
				}
				shape.pill = { label: words.label, note: note || '' };
			}
		}
		return shape;
	}

	/** The launcher's fill and ink while the chat window's Main color paints it (#699); null when the owner's colors show. */
	function launcherColors() {
		return launcherLook && launcherLook.colors && !isNeonPreset('fixed') ? launcherLook.colors : null;
	}

	/**
	 * The chat window's blend on the launcher (#808), as SiteStaffr_Panel_Look::blend() and launcher_colors()
	 * work it out: null for one color or a pair no text reads on.
	 */
	function launcherBlend(main, spec) {
		const P = window.SiteStaffrPanel;
		if (!spec || !P || !P.blendColors) return null;
		const pair = 'deep' === spec ? P.deepPair(main) : (/^#[0-9a-f]{6}$/i.test(spec) ? [String(main).toLowerCase(), spec.toLowerCase()] : null);
		if (!pair) return null;
		const c = P.blendColors(pair[0], pair[1]);
		if (!c.ink) return null;
		return { from: c.from, to: c.to, ink: c.ink, halo: c.halo, halo_weakest: c.haloWeakest, mid: P.mixHex(c.from, c.to, 0.5) };
	}

	/** The gradient an icon with no background fills with, laid over the icon's own drawing box (blend_defs()). */
	function blendIconDefs(svg, blend) {
		const m = /viewBox="(-?[\d.]+) (-?[\d.]+) ([\d.]+) ([\d.]+)"/i.exec(String(svg));
		const box = m ? m.slice(1).map(Number) : [0, 0, 24, 24];
		return '<svg width="0" height="0" aria-hidden="true" style="position:absolute"><defs><linearGradient id="sitestaffr-preview-icon-blend" gradientUnits="userSpaceOnUse"'
			+ ' x1="' + box[0] + '" y1="' + box[1] + '" x2="' + (box[0] + box[2]) + '" y2="' + (box[1] + box[3]) + '">'
			+ '<stop offset="0" stop-color="' + blend.from + '"/><stop offset="1" stop-color="' + blend.to + '"/></linearGradient></defs></svg>';
	}

	/** Show the note that fits ("corners" or "shape and label"), and lock the corner fields while the chat style sets them. */
	function syncLauncherLook() {
		const colored = !!launcherColors();
		$('[data-launcher-color-note]').prop('hidden', !colored);
		$('[data-launcher-color-field]').prop('hidden', colored);
		const shape = fixedLauncherShape();
		$('[data-launcher-note]').each(function() {
			$(this).prop('hidden', !shape || $(this).attr('data-launcher-note') !== shape.kind);
		});
		if (shape) {
			$('[data-launcher-note-name]').text(shape.name);
		}
		const pill = !!shape && 'pill' === shape.kind;
		$('[data-icon-bg-field]').prop('hidden', pill);
		$('[data-icon-bg-pill-note]').prop('hidden', !pill);
		const applyLock = $('#fixed_border_radius_locked').data('applyLockState');
		if (applyLock) applyLock(false);
	}

	/** The Chat Window tab was just published: its look and corners are the ones the site shows now. */
	$(document).on('sitestaffr:chat-published', function(e, chat) {
		if (!launcherLook || !chat) return;
		const radii = launcherLook.radii || {};
		const corners = String(chat.corners);
		launcherLook.look = (chat.look in (launcherLook.names || {})) ? chat.look : '';
		launcherLook.px = /^\d{1,2}$/.test(corners) ? Math.min(24, Number(corners)) : (radii[corners] || launcherLook.site_radius || 12);
		launcherLook.show_hours = 'on' === chat.hours;
		const main = /^#[0-9a-f]{6}$/i.test(String(chat.color || '')) ? chat.color : launcherLook.site_brand;
		if (main) {
			const fill = textSafeFill(main);
			const blend = launcherBlend(main, String(chat.blend || ''));
			launcherLook.colors = { fill: fill, ink: blend ? blend.ink : wcagInk(fill), blend: blend };
		}
		updateFixedWidgetPreview();
	});

	$(document).on('click', '[data-launcher-note-goto]', function() {
		const tab = document.getElementById('ws-tab-btn-chat');
		if (tab) tab.click();
	});

	/**
	 * Initialize lock/unlock toggles for border radius controls.
	 */
	function initRadiusControls() {
		['fixed', 'button'].forEach(function(prefix) {
			const lockInput = $('#' + prefix + '_border_radius_locked');
			if (lockInput.length === 0) {
				return;
			}

			const topInput = $('#' + prefix + '_border_radius_top');
			const rightInput = $('#' + prefix + '_border_radius_right');
			const bottomInput = $('#' + prefix + '_border_radius_bottom');
			const leftInput = $('#' + prefix + '_border_radius_left');
			const linkedInputs = rightInput.add(bottomInput).add(leftInput);

			function syncLockedValues() {
				const topValue = topInput.val();
				linkedInputs.val(topValue);
			}

			function applyLockState(syncOnLock) {
				const locked = lockInput.is(':checked');
				const group = $('[data-radius-group="' + prefix + '"]');
				const lockIcon = $('[data-radius-lock-icon="' + prefix + '"]');
				const lockToggle = $('[data-radius-lock-toggle="' + prefix + '"]');

				// While the chat style sets the Fixed Widget's corners these fields do nothing on the site.
				const shaped = 'fixed' === prefix && !!fixedLauncherShape();

				group.toggleClass('is-locked', locked);
				group.toggleClass('is-launcher-set', shaped);
				topInput.prop('disabled', shaped);
				lockInput.prop('disabled', shaped);
				lockToggle.toggleClass('is-disabled', shaped);
				linkedInputs.prop('disabled', locked || shaped);
				lockIcon.toggleClass('dashicons-lock', locked);
				lockIcon.toggleClass('dashicons-unlock', !locked);
				lockToggle.toggleClass('is-locked', locked);
				lockToggle.attr('title', locked ? 'Unlock corners' : 'Lock all corners');

				if (locked && syncOnLock) {
					syncLockedValues();
				}
			}

			lockInput.data('applyLockState', applyLockState);

			lockInput.on('change', function() {
				applyLockState(true);
				if (prefix === 'fixed') {
					updateFixedWidgetPreview();
				} else {
					updateButtonWidgetPreview();
				}
			});

			topInput.on('input change', function() {
				if (lockInput.is(':checked')) {
					syncLockedValues();
				}
			});

			applyLockState(lockInput.is(':checked'));
		});
	}

	/**
	 * Build border-radius shorthand from per-side inputs.
	 */
	function getBorderRadiusValue(prefix, defaults) {
		const top = ensurePx($('#' + prefix + '_border_radius_top').val(), defaults.top);
		const right = ensurePx($('#' + prefix + '_border_radius_right').val(), defaults.right);
		const bottom = ensurePx($('#' + prefix + '_border_radius_bottom').val(), defaults.bottom);
		const left = ensurePx($('#' + prefix + '_border_radius_left').val(), defaults.left);

		if ($('#' + prefix + '_border_radius_locked').is(':checked')) {
			return [top, top, top, top].join(' ');
		}

		return [top, right, bottom, left].join(' ');
	}

	function updateFixedWidgetPreview() {
		const widget = $('#sitestaffr-preview-fixed');
		if (widget.length === 0) return;

		// The chat window's Main color, when it paints the launcher, replaces all four fields, hover included (#699).
		const painted = launcherColors();
		const backgroundColor = painted ? painted.fill : ($('#fixed_background_color').val() || '#10b981');
		const hoverBackgroundColor = painted ? painted.fill : ($('#fixed_hover_background_color').val() || backgroundColor);
		let iconColor = painted ? painted.ink : ($('#fixed_icon_color').val() || '#ffffff');
		let hoverIconColor = painted ? painted.ink : ($('#fixed_hover_icon_color').val() || iconColor);
		const size = ensurePx($('#fixed_size').val(), '60px');
		const iconSize = ensurePx($('#fixed_icon_size').val(), '24px');
		const icon = $('#fixed_icon').val() || 'typing';
		// The chat style's launcher corners, when it sets them, replace the fields' (#697).
		syncLauncherLook();
		const launcherShape = fixedLauncherShape();
		const borderRadius = launcherShape ? launcherShape.radius : getBorderRadiusValue('fixed', {
			top: '20px',
			right: '20px',
			bottom: '20px',
			left: '0px'
		});
		const fixedBorderStyle = $('#fixed_border_style').val() || 'none';
		const fixedBorderWidth = ensurePx($('#fixed_border_width').val(), '0px');
		const fixedBorderColor = $('#fixed_border_color').val() || '#cccccc';
		const tooltipText = $('#fixed_tooltip_text').val() || 'Talk to AI Assistant';
		const tooltipBehavior = $('#fixed_tooltip_behavior').val() || 'auto';

		// Background off (#707): no fill, border or shadow, a filled icon in a halo. Under the chat window's Main color
		// the icon takes that color, as on the site.
		const bare = fixedIconOnly(launcherShape);
		if (bare && painted) {
			iconColor = painted.fill;
			hoverIconColor = painted.fill;
		}
		const iconName = bare ? filledIconFor(icon) : icon;
		const blend = painted && painted.blend ? painted.blend : null;
		const halo = blend && bare ? blend.halo : wcagInk(iconColor);
		const hoverHalo = blend && bare ? blend.halo : wcagInk(hoverIconColor);

		// Swap icon SVG based on selected type
		const iconSvg = getFixedIconSVG(iconName);
		widget.find('.sitestaffr-widget-trigger').html(iconSvg + (blend && bare ? blendIconDefs(iconSvg, blend) : ''))
			.toggleClass('sitestaffr-preview-blend-icon', !!(blend && bare));

		// Neon skin — the preview uses its own markup rather than the front-end
		// widget classes, so the skin is applied here instead of by the shipped
		// stylesheet. Values mirror public/css/sitestaffr-theme-neon.css.
		const neon = isNeonPreset('fixed');
		// The Glow switch, on any style (#377). Neon with it off draws at strength 0.
		const glowOn = $('#fixed_glow').length ? $('#fixed_glow').is(':checked') : neon;
		const glows = neon || glowOn;
		const neonRgb = hexToRgbTriplet($('#fixed_glow_color').val() || '#1FB6CC');
		const neonStrength = glowOn ? parseInt($('#fixed_glow_strength').val(), 10) : 0;
		const neonGlow = glowShadow(neonRgb, neonStrength, 1);
		const neonGlowHover = glowShadow(neonRgb, neonStrength, 1.4);
		const neonIconGlow = glowOn ? neonIconFilter(neonRgb, parseInt($('#fixed_icon_glow_strength').val(), 10)) : 'none';

		// The idle face of the button, reused by the mouseleave handler below.
		// Neon no longer substitutes a surface of its own: the background field IS
		// the surface. Set the background to white and the preview goes white, which
		// is what makes "pick your own background" mean anything.
		const restBackground = backgroundColor;
		// The Icon color field, under every preset. This read `neon ? backgroundColor`
		// from when the background WAS the glow color; once the background became the
		// dark surface, that painted the glyph the same color as the button it sits
		// on -- the icon looked black and the Icon picker appeared to do nothing.
		const restIconColor = iconColor;

		// Update button styles
		const button = widget.find('.sitestaffr-widget-trigger');
		const pill = launcherShape ? launcherShape.pill : null;
		const restKnock = bare ? halo : (blend ? blend.mid : restBackground);
		button.css({
			'background-color': bare ? 'transparent' : restBackground,
			'background-image': blend && !bare ? 'linear-gradient(135deg, ' + blend.from + ', ' + blend.to + ')' : 'none',
			'--ss-knock': restKnock,
			// Workshop and Talk Now: a pill that grows with its words, the icon in a slot on the left.
			'width': launcherShape && launcherShape.wide ? 'auto' : size,
			'min-width': launcherShape && launcherShape.wide ? size : '',
			// The live button keeps the pill's padding (the icon's slot, then the words) even with no words under it.
			'padding': launcherShape && launcherShape.wide ? '0 ' + (launcherShape.padRight + (pill ? 0 : 12)) + 'px 0 ' + launcherShape.padLeft + 'px' : '',
			'gap': pill ? '12px' : '',
			'justify-content': launcherShape && launcherShape.wide ? 'flex-start' : '',
			'height': size,
			'color': restIconColor,
			'border-radius': borderRadius,
			// Neon's edge is the glow, 2px solid, whatever the Border fields say — the skin
			// sets `border: 2px solid var(--neon)`. The preview drew the Border color.
			'border': bare ? 'none' : neon
				? '2px solid rgb(' + neonRgb + ')'
				: ((fixedBorderStyle !== 'none' && fixedBorderWidth !== '0px' && fixedBorderWidth !== '0')
					? fixedBorderWidth + ' ' + fixedBorderStyle + ' ' + fixedBorderColor
					: 'none'),
			'box-shadow': glows && !bare ? neonGlow : 'none'
		});

		// The pill's words: the same text the live launcher prints (sent by the server), set in its own two lines.
		widget.find('.sitestaffr-preview-pill').remove();
		if (pill) {
			const $pill = $('<span class="sitestaffr-preview-pill"><b></b><small></small></span>');
			$pill.find('b').text(pill.label).css(('workshop' === launcherLook.look) ? { 'text-transform': 'uppercase', 'letter-spacing': '0.06em' } : {});
			$pill.find('small').text(pill.note).prop('hidden', !pill.note);
			button.append($pill);
		}

		// Update icon size
		widget.find('.sitestaffr-widget-icon').css({
			'width': iconSize,
			'height': iconSize
		});

		const restIconFilter = bare
			? haloFilter(halo, glowOn ? neonIconGlow : '')
			: (glows ? neonIconGlow : '');
		const hoverIconFilter = bare ? haloFilter(hoverHalo, glowOn ? neonIconGlow : '') : restIconFilter;
		widget.find('.sitestaffr-widget-icon').css('filter', restIconFilter);
		updateIconContrast(bare, iconName, iconColor, halo, blend);

		// Apply hover color preview (background + icon)
		button.off('mouseenter.preview mouseleave.preview');
		button.on('mouseenter.preview', function() {
			$(this).css({
				// The Hover background field under every style, Neon included (the skin reads
				// --widget-hover-bg-color too). It used to be a fixed dark glass here.
				'background-color': bare ? 'transparent' : hoverBackgroundColor,
				'--ss-knock': bare ? hoverHalo : (blend ? blend.mid : hoverBackgroundColor),
				'color': hoverIconColor,
				'box-shadow': glows && !bare ? neonGlowHover : ''
			});
			$(this).find('.sitestaffr-widget-icon').css({ 'color': hoverIconColor, 'filter': hoverIconFilter });
		}).on('mouseleave.preview', function() {
			$(this).css({
				'background-color': bare ? 'transparent' : restBackground,
				'--ss-knock': restKnock,
				'color': restIconColor,
				'box-shadow': glows && !bare ? neonGlow : ''
			});
			$(this).find('.sitestaffr-widget-icon').css({ 'color': restIconColor, 'filter': restIconFilter });
		});

		// Update icon color — set both wrapper and SVG for consistent inheritance.
		widget.find('.sitestaffr-widget-icon').css('color', restIconColor);

		// Tooltip preview — mode-aware behavior
		const tooltipPosition = $('#fixed_tooltip_position').val() || 'top';
		let tooltipEl = widget.find('.sitestaffr-preview-tooltip');
		if (tooltipEl.length === 0) {
			widget.append('<div class="sitestaffr-preview-tooltip"></div>');
			tooltipEl = widget.find('.sitestaffr-preview-tooltip');
		}
		tooltipEl.text(tooltipText);
		const tip = tooltipColors(neon, backgroundColor, $('#fixed_glow_color').val(), $('#fixed_border_color').val());
		tooltipEl.css({ 'background': tip.bg, 'color': tip.ink, 'border': tip.border });
		tooltipEl.stop(true, true).css('opacity', '');
		button.off('mouseenter.tooltip mouseleave.tooltip');

		if (tooltipBehavior === 'off') {
			tooltipEl.hide();
		} else if (tooltipBehavior === 'always') {
			tooltipEl.show().css('opacity', '1');
		} else if (tooltipBehavior === 'hover') {
			tooltipEl.hide();
			button.on('mouseenter.tooltip', function() {
				tooltipEl.stop(true, true).show().animate({ opacity: 1 }, 200);
			}).on('mouseleave.tooltip', function() {
				tooltipEl.stop(true, true).animate({ opacity: 0 }, 200, function() { $(this).hide(); });
			});
		} else if (tooltipBehavior === 'auto') {
			tooltipEl.show().css('opacity', '1');
			tooltipEl.stop(true, true)
				.delay(3000).animate({ opacity: 0 }, 400, function() {
					button.on('mouseenter.tooltip', function() {
						tooltipEl.stop(true, true).show().animate({ opacity: 1 }, 200);
					}).on('mouseleave.tooltip', function() {
						tooltipEl.stop(true, true).animate({ opacity: 0 }, 200);
					});
				});
		}

		// Position tooltip above or below the button
		if (tooltipPosition === 'bottom') {
			tooltipEl.css({ 'bottom': 'auto', 'top': 'calc(100% + 8px)' });
		} else {
			tooltipEl.css({ 'top': '', 'bottom': 'calc(100% + 8px)' });
		}
	}

	/**
	 * Watch for button widget settings changes.
	 */
	function watchButtonWidgetSettings() {
		// Text
		$('#button_text').on('input', updateButtonWidgetPreview);
		$('#button_font_size').on('input change', updateButtonWidgetPreview);
		$('#button_font_weight').on('change', updateButtonWidgetPreview);
		$('#button_text_color').on('change', updateButtonWidgetPreview);
		$('#button_text_transform').on('change', updateButtonWidgetPreview);

		// Glow (read by the Neon preset)
		$('#button_glow_color').on('change', updateButtonWidgetPreview);
		$('#button_glow').on('change', updateButtonWidgetPreview);
		$('#button_glow_strength, #button_icon_glow_strength').on('input change', function(event) {
			syncIconGlow('button', event);
			updateButtonWidgetPreview();
		});

		// Background
		$('#button_background_color').on('change', updateButtonWidgetPreview);
		$('#button_hover_background').on('change', updateButtonWidgetPreview);
		$('#button_gradient').on('change', updateButtonWidgetPreview);
		$('#button_fill').on('change', updateButtonWidgetPreview);
		$('#button_gradient_end').on('change', updateButtonWidgetPreview);

		// Border
		$('#button_border_radius_locked').on('change', updateButtonWidgetPreview);
		$('#button_border_radius_top, #button_border_radius_right, #button_border_radius_bottom, #button_border_radius_left')
			.on('input change', updateButtonWidgetPreview);
		$('#button_border_width').on('input change', updateButtonWidgetPreview);
		$('#button_border_color').on('change', updateButtonWidgetPreview);
		$('#button_border_style').on('change', function() {
			toggleBorderDependents('button');
			updateButtonWidgetPreview();
		});

		// Shadow
		$('#button_box_shadow').on('change', updateButtonWidgetPreview);
		$('#button_shadow_color').on('input change', updateButtonWidgetPreview);
		$('#button_shadow_blur').on('input change', updateButtonWidgetPreview);
		$('#button_shadow_offset').on('input change', updateButtonWidgetPreview);

		// Size
		$('#button_padding_x').on('input change', updateButtonWidgetPreview);
		$('#button_padding_y').on('input change', updateButtonWidgetPreview);
		$('#button_full_width').on('change', updateButtonWidgetPreview);

		// Icon
		$('#button_icon').on('change', updateButtonWidgetPreview);
		$('#button_icon_position').on('change', updateButtonWidgetPreview);
		$('#button_icon_size').on('input change', updateButtonWidgetPreview);
		$('#button_icon_color').on('change', updateButtonWidgetPreview);

		// Hover animation
		$('#button_hover_animation').on('change', updateButtonWidgetPreview);

		// Listening state
		$('#button_listening_text').on('input', updateButtonWidgetPreview);
		$('#button_listening_color').on('change', updateButtonWidgetPreview);
	}

	/**
	 * Get icon SVG markup.
	 */
	function getIconSVG(icon, size) {
		if (icon === 'sitestaffr' && sitestaffr_admin_data.sitestaffr_icon_svg) {
			return sitestaffr_admin_data.sitestaffr_icon_svg.replace(
				/<svg[^>]*>/,
				'<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="74 104 412 412" fill="currentColor" stroke="none" aria-hidden="true">'
			);
		}
		const svgs = {
			'typing': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path><circle cx="8.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="12" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle><circle cx="15.5" cy="11.5" r="0.9" fill="currentColor" stroke="none"></circle></svg>',
			'bubble': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-9.1 8.5 8.9 8.9 0 0 1-3.5-.8L3 21l1.8-5.4a8.5 8.5 0 0 1-.8-3.6 8.5 8.5 0 0 1 8.5-8.5 8.5 8.5 0 0 1 8.5 8.5z"></path></svg>',
			'sparkle': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.6l2.1 5.3 5.3 2.1-5.3 2.1L12 17.4l-2.1-5.3-5.3-2.1 5.3-2.1z"></path><path d="M18.5 15.5l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"></path><path d="M5 3l.6 1.5L7.1 5l-1.5.6L5 7.1l-.6-1.5L2.9 5l1.5-.6z"></path></svg>',
			'waveform': '<svg class="sitestaffr-widget-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="2.5" y1="10" x2="2.5" y2="14"></line><line x1="6.5" y1="6.5" x2="6.5" y2="17.5"></line><line x1="10.5" y1="3" x2="10.5" y2="21"></line><line x1="14.5" y1="8.5" x2="14.5" y2="15.5"></line><line x1="18" y1="5.5" x2="18" y2="18.5"></line><line x1="21.5" y1="10" x2="21.5" y2="14"></line></svg>',
			'microphone': '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line></svg>',
			'phone': '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>',
			'chat': '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
			'headset': '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>',
			'none': ''
		};

		return svgs[icon] || getIconSVG('typing', size);
	}

	/**
	 * Update button widget preview.
	 */
	function updateButtonWidgetPreview() {
		const preview = $('#sitestaffr-button-widget-preview');
		if (preview.length === 0) return;

		// Get all settings (ensurePx for numeric inputs that need CSS units)
		const text = $('#button_text').val() || 'Contact Us';
		const fontSize = ensurePx($('#button_font_size').val(), '16px');
		const fontWeight = $('#button_font_weight').val() || '600';
		const textColor = $('#button_text_color').val() || '#ffffff';
		const textTransform = $('#button_text_transform').val() || 'none';
		const backgroundColor = $('#button_background_color').val() || '#1FB6CC';
		const gradient = $('#button_gradient').is(':checked');
		const gradientEnd = $('#button_gradient_end').val() || '#10b981';
		const borderRadius = getBorderRadiusValue('button', {
			top: '80px',
			right: '80px',
			bottom: '80px',
			left: '80px'
		});
		const borderWidth = ensurePx($('#button_border_width').val(), '0px');
		const borderColor = $('#button_border_color').val() || '#1FB6CC';
		const borderStyle = $('#button_border_style').val() || 'solid';
		const boxShadow = $('#button_box_shadow').is(':checked');
		const shadowColor = $('#button_shadow_color').val() || 'rgba(0,0,0,0.2)';
		const shadowBlur = ensurePx($('#button_shadow_blur').val(), '10px');
		const shadowOffset = ensurePx($('#button_shadow_offset').val(), '4px');
		const paddingX = ensurePx($('#button_padding_x').val(), '24px');
		const paddingY = ensurePx($('#button_padding_y').val(), '12px');
		const fullWidth = $('#button_full_width').is(':checked');
		const icon = $('#button_icon').val() || 'phone';
		const iconPosition = $('#button_icon_position').val() || 'left';
		const iconSize = ensurePx($('#button_icon_size').val(), '18px');
		const iconColor = $('#button_icon_color').val() || textColor;

		// Build background style
		let background;
		if (gradient && gradientEnd) {
			background = 'linear-gradient(135deg, ' + backgroundColor + ' 0%, ' + gradientEnd + ' 100%)';
		} else {
			background = backgroundColor;
		}

		// Build box shadow style
		let shadow = 'none';
		if (boxShadow) {
			shadow = '0 ' + shadowOffset + ' ' + shadowBlur + ' ' + shadowColor;
		}

		// Build border style
		let border = 'none';
		if (borderStyle !== 'none' && borderWidth !== '0px' && borderWidth !== '0') {
			border = borderWidth + ' ' + borderStyle + ' ' + borderColor;
		}

		// Neon skin — mirrors public/css/sitestaffr-theme-neon.css. It overrides
		// background, border and shadow, so it is resolved after those are built.
		const neon = isNeonPreset('button');
		// Ink and edge under neon. Mirrors the real rule in sitestaffr-theme-neon.css:
		//   --btn-text-color / --btn-icon-color: var(--widget-icon-color, var(--neon))
		//   --btn-bdc:                           var(--neon)
		// i.e. the Icon color field, falling back to the GLOW color — and the edge is the
		// glow. Both used to read `backgroundColor` here, which under neon is the dark
		// surface the preset pre-fills, so the label and glyph rendered near-black on a
		// near-black tube and the Icon picker looked like it did nothing. The fixed widget
		// had the same bug and was corrected; the inline button never was.
		let neonInk = '';
		let iconFilter = '';
		// The Glow switch, on any style (#377). Neon with it off draws at strength 0.
		const glowOn = $('#button_glow').length ? $('#button_glow').is(':checked') : neon;
		const glowColor = $('#button_glow_color').val() || '#1FB6CC';
		const glowRgb = hexToRgbTriplet(glowColor);
		if (neon || glowOn) {
			iconFilter = ' filter: ' + (glowOn ? neonIconFilter(glowRgb, parseInt($('#button_icon_glow_strength').val(), 10)) : 'none') + ';';
			shadow = glowShadow(glowRgb, glowOn ? parseInt($('#button_glow_strength').val(), 10) : 0, 1);
		}
		if (neon) {
			neonInk = iconColor || glowColor;
			// The background field IS the surface (--btn-background: var(--neon-surface)).
			background = backgroundColor;
			border = '2px solid ' + glowColor;
		}

		// Fill off — mirrors render_button(): nothing painted at rest (#367).
		const fill = $('#button_fill').length === 0 || $('#button_fill').is(':checked');
		if (!fill && !neon) {
			background = 'transparent';
		}
		const ink = neon ? neonInk : textColor;
		const glyphInk = neon ? neonInk : iconColor;

		// Build button styles
		const buttonStyles = {
			'color': ink,
			'font-size': fontSize,
			'font-weight': fontWeight,
			'text-transform': textTransform,
			'background': background,
			'border-radius': borderRadius,
			'border': border,
			'box-shadow': shadow,
			'padding': paddingY + ' ' + paddingX,
			'display': 'inline-flex',
			'align-items': 'center',
			'gap': '8px',
			'cursor': 'pointer',
			'transition': 'all 0.3s ease',
			'width': fullWidth ? '100%' : 'auto',
			// The page's own limits (sitestaffr-button-widget.css), so a label wraps here
			// exactly where it wraps on the page.
			'min-width': '150px',
			'max-width': '100%',
			'box-sizing': 'border-box',
			'justify-content': 'center'
		};

		// Get icon SVG
		const iconSVG = getIconSVG(icon, iconSize);

		// Build button HTML
		let buttonHTML = '<button type="button" class="sitestaffr-button-preview" style="' +
			Object.entries(buttonStyles).map(([key, value]) => key + ': ' + value).join('; ') +
			'">';

		if (icon !== 'none' && iconPosition === 'left') {
			buttonHTML += '<span class="sitestaffr-button-icon" style="color: ' + glyphInk + ';' + iconFilter + '">' + iconSVG + '</span>';
		}

		buttonHTML += '<span class="sitestaffr-button-text">' + text + '</span>';

		if (icon !== 'none' && iconPosition === 'right') {
			buttonHTML += '<span class="sitestaffr-button-icon" style="color: ' + glyphInk + ';' + iconFilter + '">' + iconSVG + '</span>';
		}

		buttonHTML += '</button>';

		// Update preview
		preview.html('<div class="sitestaffr-button-preview-container">' + buttonHTML + '</div>');

		// Apply hover animation preview
		var hoverAnimation = $('#button_hover_animation').val() || 'none';
		var hoverBg = $('#button_hover_background').val() || '#005a87';
		var $btn = preview.find('.sitestaffr-button-preview');

		$btn.on('mouseenter', function() {
			var $this = $(this);
			$this.data('orig-bg', $this.css('background'));
			$this.data('orig-shadow', $this.css('box-shadow'));
			// Apply hover background (use inline so gradient buttons get solid hover).
			// The Hover background field under every style, Neon included.
			$this.css('background', hoverBg);
			if (hoverAnimation === 'scale') {
				$this.css('transform', 'scale(1.05)');
			} else if (hoverAnimation === 'glow') {
				$this.css('box-shadow', '0 0 20px ' + (backgroundColor || '#0073aa'));
			} else if (hoverAnimation === 'pulse') {
				$this.addClass('sitestaffr-ws-preview-pulse');
			}
		}).on('mouseleave', function() {
			var $this = $(this);
			$this.css({
				'background': $this.data('orig-bg'),
				'transform': '',
				// What it had before the hover, glow included; this used to rebuild the plain
				// drop shadow and lose the glow.
				'box-shadow': $this.data('orig-shadow')
			}).removeClass('sitestaffr-ws-preview-pulse');
		});
	}

	/**
	 * Initialize click-to-copy shortcodes in section headers.
	 */
	function initCopyButtons() {
		// Delegated and namespaced: the Buttons list re-renders and calls this again, and a
		// direct .on() stacked one more handler per render on the elements that survive it.
		$(document).off('click.sitestaffrCopy').on('click.sitestaffrCopy', '.sitestaffr-ws-shortcode-click', function() {
			var $code = $(this);
			var shortcode = $code.data('shortcode');
			var originalText = $code.text();

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(shortcode).then(function() {
					showCopiedFeedback($code, originalText);
				}).catch(function() {
					copyToClipboardFallback(shortcode, $code, originalText);
				});
			} else {
				copyToClipboardFallback(shortcode, $code, originalText);
			}
		});
	}

	/**
	 * Show copied feedback on shortcode element.
	 */
	function showCopiedFeedback($el, originalText) {
		$el.text('Copied!').addClass('copied');
		setTimeout(function() {
			$el.text(originalText).removeClass('copied');
		}, 1500);
	}

	/**
	 * Fallback method to copy text to clipboard.
	 */
	function copyToClipboardFallback(text, $el, originalText) {
		var textarea = document.createElement('textarea');
		textarea.value = text;
		textarea.style.position = 'fixed';
		textarea.style.opacity = '0';
		document.body.appendChild(textarea);
		textarea.select();

		try {
			document.execCommand('copy');
			showCopiedFeedback($el, originalText);
		} catch (err) {
			console.error('Failed to copy shortcode:', err);
		}

		document.body.removeChild(textarea);
	}

	// Tab behavior lives in the shared SiteStaffrTabs component
	// (admin/js/sitestaffr-tabs.js) — each tablist carries data-tab-storage.

	/**
	 * Per-section AJAX save (no page reload).
	 */
	/**
	 * Per-section autosave (no Save button, no page reload).
	 *
	 * Color pickers commit through hidden inputs via .val(), which fires no event at
	 * all — initColorPickers() marks the section dirty directly, so each section keeps
	 * a handle here for that. Iris also fires `change` continuously while a swatch is
	 * dragged, which is why colors are collected on the debounced path rather than
	 * saving on every frame.
	 */
	/** Everything a section's fields currently say, in the shape the endpoint wants. */
	function collectSectionFields($section) {
		var settings = {};

		// Controls inside [data-autosave-skip] are saved by their own button (Chat Window Publish, #584).
		$section.find('[name^="sitestaffr_widget_settings["]').not('[data-autosave-skip] *').each(function() {
			var name = $(this).attr('name');
			var key = name.replace('sitestaffr_widget_settings[', '').replace(']', '');
			if ($(this).is(':checkbox')) {
				settings[key] = $(this).is(':checked') ? '1' : '';
			} else {
				settings[key] = $(this).val();
			}
		});

		// Color pickers use hidden inputs.
		$section.find('.sitestaffr-color-field').not('[data-autosave-skip] *').each(function() {
			var name = $(this).attr('name');
			if (name) {
				var key = name.replace('sitestaffr_widget_settings[', '').replace(']', '');
				settings[key] = $(this).val();
			}
		});

		return settings;
	}

	function initSectionSave() {
		$('.sitestaffr-ws-section').each(function() {
			var $section = $(this);
			var section = $section.data('section');
			if (!section) {
				return;
			}

			// The Button and Form sections both edit one record at a time out of a list, so a
			// save that fires after the owner has moved on would otherwise write whatever the
			// editor happens to be showing. Both take a snapshot at the moment of the edit
			// instead. Fixed Widget is a singleton with nothing to move under it.
			var auto = SiteStaffrSaveUX.autosave({
				container: $section,
				status: $section.find('.sitestaffr-ws-save-status'),
				snapshot: 'button' === section ? snapshotButtonEdit
					: ('form' === section ? snapshotFormEdit : null),
				save: function(done, snapshot) {
					var payload = {
						action: 'sitestaffr_save_widget_section',
						nonce: sitestaffr_admin_data.save_widget_nonce,
						section: section,
						settings: collectSectionFields($section)
					};

					// The Button section edits one button at a time. Telling the server WHICH
					// keeps a named button's colors on its own record instead of repainting the
					// Default button — and every preset-less shortcode on the site with it.
					if (section === 'button') {
						payload = $.extend(payload, snapshot);
					}

					// The Form section posts the whole form and nothing else — it has no
					// widget-settings fields of its own.
					if (section === 'form') {
						payload = $.extend(payload, snapshot);
					}

					$.post(ajaxurl, payload).done(function(response) {
						// Take the saved records back. Without this the in-memory copy still holds
						// what the button looked like BEFORE the edit, so reopening its card
						// re-displayed the old look and then wrote it back — the change appeared
						// to undo itself.
						if ('button' === section && response && response.success &&
							response.data && response.data.buttons) {
							adoptForms(response.data.forms);
							adoptButtonRecords(response.data.buttons);
						}
						if ('form' === section && response && response.success &&
							response.data && response.data.forms) {
							adoptForms(response.data.forms);
							showNotifyNote(snapshot, response.data.forms);
						}
						done(!!(response && response.success));
					}).fail(function() {
						done(false);
					});
				}
			});

			sectionDirty[section] = auto;
		});

		// The Chat Window's "Publish and leave" waits for these before it navigates (#598).
		window.SiteStaffrWidgetSections = sectionDirty;
	}

	/**
	 * The Chat Window's Publish moved Settings → Brand's color (#598), and the server repainted the
	 * launchers that follow it. This page still shows their old colors, and the next autosave would
	 * write them back: take the server's values instead. The Button tab edits one record at a time,
	 * so its fields are touched only while the Default button (the record the Brand repaints) is open.
	 */
	$(document).on('sitestaffr:brand-repainted', function(event, data) {
		data = data || {};
		if (data.buttons) {
			adoptButtonRecords(data.buttons);
		}
		var defaultOpen = 'default' === currentButtonKey;
		Object.keys(data.repainted || {}).forEach(function(key) {
			if (0 === key.indexOf('button_') && !defaultOpen) {
				return;
			}
			if (String($('#' + key).val()).toLowerCase() !== String(data.repainted[key]).toLowerCase()) {
				setColorField(key, data.repainted[key]);
			}
		});
	});

	/**
	 * Initialize voice preview buttons.
	 */
	function initVoicePreviewButtons() {
		// Store reference to currently playing audio
		let currentAudio = null;
		let isLoading = false;

		// Compact voice preview button (in header)
		$('#voice-preview-btn-compact').on('click', function(e) {
			e.preventDefault();

			const button = $(this);
			const voice = $('#ai_voice').val();

			// If loading, ignore clicks
			if (isLoading) return;

			// Stop any currently playing audio
			if (currentAudio) {
				currentAudio.pause();
				currentAudio = null;
				button.removeClass('playing');
				button.find('.dashicons').removeClass('dashicons-controls-pause dashicons-update').addClass('dashicons-controls-play');
				return;
			}

			// Show loading state
			isLoading = true;
			button.find('.dashicons').removeClass('dashicons-controls-play').addClass('dashicons-update spin');

			// Use static voice sample files (bundled with plugin)
			// Add version parameter to prevent caching issues
			const audioUrl = sitestaffr_admin_data.plugin_url + 'assets/audio/voice-samples/' + voice + '.mp3?v=' + sitestaffr_admin_data.version;

			// Create and play audio
			const audio = new Audio(audioUrl);
			currentAudio = audio;

			// Set up event handlers
			audio.addEventListener('canplaythrough', function() {
				isLoading = false;
				button.addClass('playing');
				button.find('.dashicons').removeClass('dashicons-update spin').addClass('dashicons-controls-pause');
				audio.play().catch(function(error) {
					console.error('SiteStaffr: Error playing audio:', error);
					resetButton();
				});
			}, { once: true });

			audio.addEventListener('ended', function() {
				resetButton();
			});

			audio.addEventListener('error', function(e) {
				console.error('SiteStaffr: Voice preview error for ' + voice, e);
				resetButton();
				if (window.SiteStaffrModal) {
					window.SiteStaffrModal.alertDialog({ message: 'Could not load voice preview. Please try again.' });
				}
			});

			// Start loading
			audio.load();

			function resetButton() {
				isLoading = false;
				button.removeClass('playing');
				button.find('.dashicons').removeClass('dashicons-controls-pause dashicons-update spin').addClass('dashicons-controls-play');
				currentAudio = null;
			}
		});
	}

})(jQuery);
