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
		watchButtonWidgetSettings();

		// Initialize copy buttons
		initCopyButtons();

		// Initialize voice preview buttons
		initVoicePreviewButtons();

		// Initialize per-section AJAX save buttons
		initSectionSave();

		// Presets row + brand color + reset-to-preset
		initPresets();

		// Preview backdrop toggle (light / dark / custom)
		initPreviewBackdrops();

		// Border-dependent field visibility (tabs = shared component)
		toggleBorderDependents('fixed');
		toggleBorderDependents('button');

		// The Button section is a list of buttons; one is open at a time.
		initButtonList();

		// "Edit these" on a button's inherited instructions — a dialog, not a trip to
		// another screen.
		initBusinessInstructionsModal();

	});

	// =========================================================================
	// BUTTONS — the Button section is a list, not a single widget.
	//
	// Default is simply the first card, not a separate screen: its styling reads
	// through to the global widget settings, so every existing preset-less
	// shortcode is unchanged. Opening a card moves the single editor pane into
	// it — one editor, so the preview and preset code keep working on the fixed
	// #button_* ids they were written against.
	// =========================================================================

	// null = every card collapsed, which is how the section loads. A button is only opened by
	// the owner clicking it.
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
			excluded: JSON.stringify(record.excluded || []),
			collect_contact: $('#sitestaffr_button_collect').val() || 'inherit',
			disregard_pii: $('#sitestaffr_button_pii').val() || 'inherit',
			// Explicit 0/1 — an unticked checkbox posts nothing, and "absent" would read as
			// "unchanged" on the server rather than "off".
			start_in_collection: $('#sitestaffr_button_start_collecting').is(':checked') ? 1 : 0,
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

	function esc(text) {
		return $('<div></div>').text(text == null ? '' : String(text)).html();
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
			$editor.removeAttr('hidden');
		}

		initCopyButtons();
	}

	/** Strings live in the markup elsewhere; these few are only needed from JS. */
	function wsI18n(slug) {
		var strings = (window.sitestaffr_admin_data && sitestaffr_admin_data.button_strings) || {};
		return strings[slug] || slug;
	}

	/**
	 * Load a button record into the editor fields and refresh everything reading them.
	 */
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
			} else {
				$field.val(value);
			}
		});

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
		$('#sitestaffr_button_start_collecting').prop('checked', !!record.start_in_collection);
		$('#sitestaffr_button_greeting').val(record.greeting || '');

		renderInherited();
		renderInstructions();
		renderContactFields();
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
		var parts = $.trim(String(shorthand || '')).split(/\s+/).filter(function(p) { return p !== ''; });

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

		if (changed) {
			renderButtonList();
		}
	}

	function openButton(key) {
		if (!buttonRecords[key]) {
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

	// --- Contact fields: what this button is allowed to capture ------------

	function currentContactFields() {
		var record = buttonRecords[currentButtonKey];
		return (record && record.contact_fields) || [];
	}

	/** A stable, readable key from what the owner typed. This is the enum value the AI sees. */
	function fieldKeyFrom(label) {
		return $.trim(String(label || ''))
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, '_')
			.replace(/^_+|_+$/g, '')
			.slice(0, 32);
	}

	function renderContactFields() {
		var list = currentContactFields();
		var $list = $('#sitestaffr-btn-cf-list').empty();

		$('#sitestaffr-btn-cf-count').text(list.length);

		if (!list.length) {
			$list.append('<p class="description"><em>' + esc(wsI18n('cf_default')) + '</em></p>');
			return;
		}

		$.each(list, function(_, field) {
			$list.append(
				'<div class="sitestaffr-ci-card" data-cf-key="' + esc(field.key) + '">' +
					'<span class="sitestaffr-ci-text">' + esc(field.label || field.key) + '</span>' +
					'<code class="sitestaffr-ws-cf-key">' + esc(field.key) + '</code>' +
					(field.format ? '<span class="sitestaffr-ci-char-badge">' + esc(wsI18n('cf_format_' + field.format) || field.format) + '</span>' : '') +
					'<div class="sitestaffr-ci-actions">' +
						'<button type="button" class="sitestaffr-btn-cf-edit" title="' + esc(wsI18n('edit')) + '"><span class="dashicons dashicons-edit-page"></span></button>' +
						'<button type="button" class="sitestaffr-btn-cf-delete" title="' + esc(wsI18n('delete')) + '"><span class="dashicons dashicons-trash"></span></button>' +
					'</div>' +
				'</div>'
			);
		});
	}

	function setContactFields(list) {
		if (buttonRecords[currentButtonKey]) {
			buttonRecords[currentButtonKey].contact_fields = list;
		}
		renderContactFields();
		markSectionDirty($('#sitestaffr-btn-cf-list'));
	}

	function closeContactFieldForm() {
		$('#sitestaffr-btn-cf-form').hide();
		$('#sitestaffr-btn-cf-label').val('');
		$('#sitestaffr-btn-cf-key').val('').removeData('touched');
		$('#sitestaffr-btn-cf-format').val('');
		$('#sitestaffr-btn-cf-edit-key').val('');
		$('.sitestaffr-ws-cf-key-hint').text('');
		$('#sitestaffr-btn-cf-save').prop('disabled', true);
	}

	function initContactFields() {
		if (!$('#sitestaffr-btn-cf-add').length) {
			return;
		}

		$('#sitestaffr-btn-cf-add').on('click', function() {
			closeContactFieldForm();
			$('#sitestaffr-btn-cf-form').show();
			$('#sitestaffr-btn-cf-label').trigger('focus');
		});

		// The key follows the label until the owner types one themselves, then it is theirs.
		$('#sitestaffr-btn-cf-label').on('input', function() {
			var $key = $('#sitestaffr-btn-cf-key');
			if (!$key.data('touched')) {
				$key.val(fieldKeyFrom($(this).val()));
			}
			$('#sitestaffr-btn-cf-save').prop('disabled', '' === fieldKeyFrom($key.val()));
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
			var label = $.trim($('#sitestaffr-btn-cf-label').val());
			var key = fieldKeyFrom($('#sitestaffr-btn-cf-key').val()) || fieldKeyFrom(label);
			if (!key) {
				return;
			}

			var editKey = $('#sitestaffr-btn-cf-edit-key').val();
			var list = currentContactFields().slice();
			var entry = { key: key, label: label, format: $('#sitestaffr-btn-cf-format').val() || '' };
			var replaced = false;

			list = $.map(list, function(field) {
				if (editKey && field.key === editKey) {
					replaced = true;
					return entry;
				}
				// Two fields with one key would collide in the enum; the later one wins.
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
			$.each(currentContactFields(), function(_, field) {
				if (field.key === key) {
					$('#sitestaffr-btn-cf-edit-key').val(key);
					$('#sitestaffr-btn-cf-key').val(key).data('touched', true);
					$('#sitestaffr-btn-cf-label').val(field.label || field.key).trigger('input');
					$('#sitestaffr-btn-cf-format').val(field.format || '');
					$('#sitestaffr-btn-cf-form').show();
					$('#sitestaffr-btn-cf-label').trigger('focus');
				}
			});
		});

		$(document).on('click', '.sitestaffr-btn-cf-delete', function() {
			var key = String($(this).closest('.sitestaffr-ci-card').data('cf-key'));
			setContactFields(currentContactFields().filter(function(field) { return field.key !== key; }));
		});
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
			$('#sitestaffr-btn-ci-save').prop('disabled', 0 === $.trim($(this).val()).length);
		});

		$('#sitestaffr-btn-ci-cancel').on('click', closeInstructionForm);

		$('#sitestaffr-btn-ci-save').on('click', function() {
			var text = $.trim($('#sitestaffr-btn-ci-text').val());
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

		$('#sitestaffr_button_start_collecting, #sitestaffr_button_greeting').on('change input', function() {
			var record = buttonRecords[currentButtonKey];
			if (record) {
				record.start_in_collection = $('#sitestaffr_button_start_collecting').is(':checked');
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
		initContactFields();

		// Open a card. Ignore clicks that landed on a control inside the header.
		$(document).on('click keydown', '.sitestaffr-ws-button-card-head', function(e) {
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

		$('#sitestaffr-button-add').on('click', function() {
			var name = window.prompt(wsI18n('name_prompt'), '');
			if (name === null || !$.trim(name)) {
				return;
			}
			manageButton('create', { label: $.trim(name) }, function(data) {
				openButton(data.key);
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
			i18n: {
				saveFailed: wsI18n('failed'),
				confirmDelete: wsI18n('ci_delete_confirm'),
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
	// STYLE PRESETS — one click sets shape/style fields; brand color drives the
	// palette. Presets pre-fill the Advanced fields; values stay the source of
	// truth (saving works exactly as before).
	// =========================================================================

	var WS_PRESETS = {
		fixed: {
			round:   { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 200, fixed_border_radius_right: 200, fixed_border_radius_bottom: 200, fixed_border_radius_left: 200, fixed_border_style: 'none', fixed_border_width: 0 } },
			soft:    { outline: false, fields: { fixed_border_radius_locked: false, fixed_border_radius_top: 20, fixed_border_radius_right: 20, fixed_border_radius_bottom: 20, fixed_border_radius_left: 0, fixed_border_style: 'none', fixed_border_width: 0 } },
			rounded: { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 16, fixed_border_radius_right: 16, fixed_border_radius_bottom: 16, fixed_border_radius_left: 16, fixed_border_style: 'none', fixed_border_width: 0 } },
			square:  { outline: false, fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 4, fixed_border_radius_right: 4, fixed_border_radius_bottom: 4, fixed_border_radius_left: 4, fixed_border_style: 'none', fixed_border_width: 0 } },
			outline: { outline: true,  fields: { fixed_border_radius_locked: true, fixed_border_radius_top: 200, fixed_border_radius_right: 200, fixed_border_radius_bottom: 200, fixed_border_radius_left: 200, fixed_border_style: 'solid', fixed_border_width: 2 } },
			neon:    { outline: false, neon: true, fields: { fixed_border_radius_locked: false, fixed_border_radius_top: 20, fixed_border_radius_right: 20, fixed_border_radius_bottom: 20, fixed_border_radius_left: 0, fixed_border_style: 'solid', fixed_border_width: 2, fixed_glow_strength: 60 } }
		},
		button: {
			pill:     { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: true } },
			gradient: { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'none', button_border_width: 0, button_gradient: true, button_box_shadow: true } },
			rounded:  { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 12, button_border_radius_right: 12, button_border_radius_bottom: 12, button_border_radius_left: 12, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: true } },
			square:   { outline: false, fields: { button_border_radius_locked: true, button_border_radius_top: 4, button_border_radius_right: 4, button_border_radius_bottom: 4, button_border_radius_left: 4, button_border_style: 'none', button_border_width: 0, button_gradient: false, button_box_shadow: false } },
			outline:  { outline: true,  fields: { button_border_radius_locked: true, button_border_radius_top: 12, button_border_radius_right: 12, button_border_radius_bottom: 12, button_border_radius_left: 12, button_border_style: 'solid', button_border_width: 2, button_gradient: false, button_box_shadow: false } },
			neon:     { outline: false, neon: true, fields: { button_border_radius_locked: true, button_border_radius_top: 80, button_border_radius_right: 80, button_border_radius_bottom: 80, button_border_radius_left: 80, button_border_style: 'solid', button_border_width: 2, button_gradient: false, button_box_shadow: false, button_glow_strength: 60 } }
		}
	};

	/** Is the section currently on the Neon preset? */
	function isNeonPreset(section) {
		var preset = (WS_PRESETS[section] || {})[$('#' + section + '_preset').val()];
		return !!(preset && preset.neon);
	}

	/* The surface Neon pre-fills as a background. It is a PRE-FILL, not a rule —
	   the background color picker still owns the value afterwards, which is the
	   whole point of neon being a preset rather than a mode that forces a dark box. */
	var WS_NEON_SURFACE = '#0B1A24';
	/* One step up from the surface for hover. A literal rather than darkenHex()
	   with a negative amount: that helper multiplies each channel by (1 - amount),
	   so a negative value can push a channel past 255 and the bit-shifted hex it
	   rebuilds then carries the overflow into the neighbouring channel. */
	var WS_NEON_SURFACE_HOVER = '#122432';

	var WS_DEFAULT_PRESET = { fixed: 'soft', button: 'pill' };

	/** The stock brand color, declared once in the markup (data-default-color). */
	function defaultBrandColor(section) {
		return $('#' + section + '_brand_color').data('default-color');
	}

	/** Darken a #rrggbb color by a 0-1 amount (returns input when not hex). */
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
	 * EVERY branch below writes EVERY field for its section. That is not
	 * repetition for its own sake — it is the fix for a real bug. Outline used to
	 * be the only branch that set a hover ICON color, so switching Outline → Round
	 * left Outline's `#0e9d6e` behind while Round set the hover BACKGROUND to the
	 * same `#0e9d6e`, and the icon vanished into the button on hover. A branch that
	 * writes only the fields it cares about inherits whatever the last preset left.
	 *
	 * If you add a color field to a section, add it to all of that section's
	 * branches — an omission here is invisible until two specific presets are
	 * clicked in one specific order.
	 */
	function applyBrandColor(section, color) {
		var presetName = $('#' + section + '_preset').val();
		var preset = (WS_PRESETS[section] || {})[presetName];
		var isOutline = !!(preset && preset.outline);
		var isNeon = !!(preset && preset.neon);
		var hover = darkenHex(color, 0.15);
		var values;

		if (section === 'fixed') {
			if (isNeon) {
				// Neon puts the brand color in the GLOW and the icon, and gives the
				// surface a dark DEFAULT to sit behind them. Every one of these is an
				// ordinary field the owner can change afterwards — the background most
				// of all, which is what lets a light-page site use this preset.
				values = {
					fixed_background_color: WS_NEON_SURFACE,
					fixed_hover_background_color: WS_NEON_SURFACE_HOVER,
					fixed_icon_color: color,
					fixed_hover_icon_color: '#ffffff',
					fixed_border_color: color,
					fixed_glow_color: color
				};
			} else if (isOutline) {
				values = {
					fixed_background_color: '#ffffff',
					fixed_hover_background_color: '#f2f2f2',
					fixed_icon_color: color,
					fixed_hover_icon_color: hover,
					fixed_border_color: color,
					fixed_glow_color: color
				};
			} else {
				values = {
					fixed_background_color: color,
					fixed_hover_background_color: hover,
					fixed_icon_color: '#ffffff',
					fixed_hover_icon_color: '#ffffff',
					fixed_border_color: color,
					fixed_glow_color: color
				};
			}
		} else if (isNeon) {
			values = {
				button_background_color: WS_NEON_SURFACE,
				button_hover_background: WS_NEON_SURFACE_HOVER,
				button_text_color: color,
				button_icon_color: color,
				button_hover_icon_color: '#ffffff',
				button_border_color: color,
				button_gradient_end: darkenHex(WS_NEON_SURFACE, 0.3),
				button_glow_color: color
			};
		} else if (isOutline) {
			values = {
				button_background_color: '#ffffff',
				button_hover_background: '#f2f2f2',
				button_text_color: color,
				button_icon_color: color,
				button_hover_icon_color: hover,
				button_border_color: color,
				button_gradient_end: darkenHex(color, 0.3),
				button_glow_color: color
			};
		} else {
			values = {
				button_background_color: color,
				button_hover_background: hover,
				button_text_color: '#ffffff',
				button_icon_color: '#ffffff',
				button_hover_icon_color: '#ffffff',
				button_border_color: color,
				button_gradient_end: darkenHex(color, 0.3),
				button_glow_color: color
			};
		}

		Object.keys(values).forEach(function(id) {
			setColorField(id, values[id]);
		});
	}

	/** Apply a preset's fields, recolor from the brand picker, and pulse the preview. */
	function applyPreset(section, name) {
		var preset = (WS_PRESETS[section] || {})[name];
		if (!preset) return;

		$('#' + section + '_preset').val(name);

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

		applyBrandColor(section, $('#' + section + '_brand_color').val() || defaultBrandColor(section));

		var $cards = $('.sitestaffr-ws-presets[data-preset-section="' + section + '"] .sitestaffr-ws-preset-card');
		$cards.removeClass('is-active').filter('[data-preset="' + name + '"]').addClass('is-active');

		// Show Neon against a dark backdrop when it is picked. Preview-only, and a
		// hint rather than a rule — the owner can move the backdrop back, and the
		// preset works fine on a light background once they recolor it.
		if (preset.neon) {
			$('#' + section + '_preset').closest('.sitestaffr-ws-section')
				.find('.sitestaffr-ws-preview-col .sitestaffr-ws-backdrop-btn[data-backdrop="dark"]')
				.first().trigger('click');
		}
		$('.sitestaffr-ws-reset-preset[data-preset-section="' + section + '"]').prop('disabled', false);

		markSectionDirty($('#' + section + '_preset'));

		// Animate the change so the preview visibly responds.
		var previewId = section === 'fixed' ? '#sitestaffr-fixed-widget-preview' : '#sitestaffr-button-widget-preview';
		var $preview = $(previewId);
		$preview.addClass('sitestaffr-ws-preview-animate');
		setTimeout(function() { $preview.removeClass('sitestaffr-ws-preview-animate'); }, 450);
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
			setColorField(section + '_brand_color', defaultBrandColor(section));
			applyPreset(section, current);
		});
	}

	// =========================================================================
	// PREVIEW BACKDROPS — light / dark / custom, per preview column.
	// =========================================================================

	function initPreviewBackdrops() {
		$('.sitestaffr-ws-backdrop-btn').on('click', function() {
			var $col = $(this).closest('.sitestaffr-ws-preview-col');
			$(this).addClass('is-active').siblings('.sitestaffr-ws-backdrop-btn').removeClass('is-active');
			$col.toggleClass('is-dark-backdrop', $(this).data('backdrop') === 'dark');
			$col.css('--ws-backdrop', '');
		});

		$('.sitestaffr-ws-backdrop-color').on('input change', function() {
			var $col = $(this).closest('.sitestaffr-ws-preview-col');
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
			if (!isNeonPreset(section)) return;
			$('#' + section + '_preset').closest('.sitestaffr-ws-section')
				.find('.sitestaffr-ws-preview-col .sitestaffr-ws-backdrop-btn[data-backdrop="dark"]')
				.first().trigger('click');
		});
	}

	// Per-section dirty trackers (populated in initSectionSave); the color
	// picker commits values via .val() with no event, so its callbacks mark
	// the section dirty explicitly.
	var sectionDirty = {};

	function markSectionDirty(target) {
		var section = $(target).closest('.sitestaffr-ws-section').data('section');
		// Loading a record into the fields is not an edit, however many change events it fires.
		if ('button' === section && loadingButton) {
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
					}
					markSectionDirty(event.target);
					window.requestAnimationFrame(function() {
						updateFixedWidgetPreview();
						updateButtonWidgetPreview();
					});
				},
				clear: function(event) {
					markSectionDirty(event.target);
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

		// Glow (read by the Neon preset)
		$('#fixed_glow_color').on('change', updateFixedWidgetPreview);
		$('#fixed_glow_strength').on('input change', function() {
			$(this).siblings('.sitestaffr-ws-range-value').text($(this).val());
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

	/**
	 * Toggle visibility of border width/color fields based on border style.
	 */
	function toggleBorderDependents(section) {
		var style = $('#' + section + '_border_style').val();
		$('.sitestaffr-ws-border-dependent[data-border-section="' + section + '"]').toggleClass('is-hidden', style === 'none');
	}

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

				group.toggleClass('is-locked', locked);
				linkedInputs.prop('disabled', locked);
				lockIcon.toggleClass('dashicons-lock', locked);
				lockIcon.toggleClass('dashicons-unlock', !locked);
				lockToggle.toggleClass('is-locked', locked);
				lockToggle.attr('title', locked ? 'Unlock corners' : 'Lock all corners');

				if (locked && syncOnLock) {
					syncLockedValues();
				}
			}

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

		const backgroundColor = $('#fixed_background_color').val() || '#10b981';
		const hoverBackgroundColor = $('#fixed_hover_background_color').val() || backgroundColor;
		const iconColor = $('#fixed_icon_color').val() || '#ffffff';
		const hoverIconColor = $('#fixed_hover_icon_color').val() || iconColor;
		const size = ensurePx($('#fixed_size').val(), '60px');
		const iconSize = ensurePx($('#fixed_icon_size').val(), '24px');
		const icon = $('#fixed_icon').val() || 'typing';
		const borderRadius = getBorderRadiusValue('fixed', {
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

		// Swap icon SVG based on selected type
		widget.find('.sitestaffr-widget-trigger').html(getFixedIconSVG(icon));

		// Neon skin — the preview uses its own markup rather than the front-end
		// widget classes, so the skin is applied here instead of by the shipped
		// stylesheet. Values mirror public/css/sitestaffr-theme-neon.css.
		const neon = isNeonPreset('fixed');
		const neonRgb = hexToRgbTriplet($('#fixed_glow_color').val() || '#1FB6CC');
		const neonStrength = parseInt($('#fixed_glow_strength').val(), 10);
		const neonGlow = glowShadow(neonRgb, neonStrength, 1);
		const neonGlowHover = glowShadow(neonRgb, neonStrength, 1.4);
		const neonIconFilter = 'drop-shadow(0 0 4px rgba(' + neonRgb + ', 0.9))'
			+ ' drop-shadow(0 0 10px rgba(' + neonRgb + ', 0.55))';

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
		button.css({
			'background-color': restBackground,
			'width': size,
			'height': size,
			'color': restIconColor,
			'border-radius': borderRadius,
			'border': (fixedBorderStyle !== 'none' && fixedBorderWidth !== '0px' && fixedBorderWidth !== '0')
				? fixedBorderWidth + ' ' + fixedBorderStyle + ' ' + fixedBorderColor
				: 'none',
			'box-shadow': neon ? neonGlow : 'none'
		});

		// Update icon size
		widget.find('.sitestaffr-widget-icon').css({
			'width': iconSize,
			'height': iconSize
		});

		widget.find('.sitestaffr-widget-icon').css('filter', neon ? neonIconFilter : '');

		// Apply hover color preview (background + icon)
		button.off('mouseenter.preview mouseleave.preview');
		button.on('mouseenter.preview', function() {
			$(this).css({
				'background-color': neon ? 'rgba(18, 36, 50, 0.95)' : hoverBackgroundColor,
				'color': hoverIconColor,
				'box-shadow': neon ? neonGlowHover : ''
			});
			$(this).find('.sitestaffr-widget-icon').css('color', hoverIconColor);
		}).on('mouseleave.preview', function() {
			$(this).css({
				'background-color': restBackground,
				'color': restIconColor,
				'box-shadow': neon ? neonGlow : ''
			});
			$(this).find('.sitestaffr-widget-icon').css('color', restIconColor);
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
		$('#button_glow_strength').on('input change', function() {
			$(this).siblings('.sitestaffr-ws-range-value').text($(this).val());
			updateButtonWidgetPreview();
		});

		// Background
		$('#button_background_color').on('change', updateButtonWidgetPreview);
		$('#button_hover_background').on('change', updateButtonWidgetPreview);
		$('#button_gradient').on('change', updateButtonWidgetPreview);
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
		if (neon) {
			const glowColor = $('#button_glow_color').val() || '#1FB6CC';
			const neonRgb = hexToRgbTriplet(glowColor);
			neonInk = iconColor || glowColor;
			background = 'rgba(11, 26, 36, 0.92)';
			border = '2px solid ' + glowColor;
			shadow = glowShadow(neonRgb, parseInt($('#button_glow_strength').val(), 10), 1);
		}

		// Build button styles
		const buttonStyles = {
			'color': neon ? neonInk : textColor,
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
			'justify-content': 'center'
		};

		// Get icon SVG
		const iconSVG = getIconSVG(icon, iconSize);

		// Build button HTML
		let buttonHTML = '<button type="button" class="sitestaffr-button-preview" style="' +
			Object.entries(buttonStyles).map(([key, value]) => key + ': ' + value).join('; ') +
			'">';

		if (icon !== 'none' && iconPosition === 'left') {
			buttonHTML += '<span class="sitestaffr-button-icon" style="color: ' + (neon ? neonInk : iconColor) + ';">' + iconSVG + '</span>';
		}

		buttonHTML += '<span class="sitestaffr-button-text">' + text + '</span>';

		if (icon !== 'none' && iconPosition === 'right') {
			buttonHTML += '<span class="sitestaffr-button-icon" style="color: ' + (neon ? neonInk : iconColor) + ';">' + iconSVG + '</span>';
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
			// Apply hover background (use inline so gradient buttons get solid hover).
			// The neon skin keeps its dark glass on hover — the brand color is the
			// glow, so swapping the fill to it would erase the effect.
			$this.css('background', neon ? 'rgba(18, 36, 50, 0.95)' : hoverBg);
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
				'box-shadow': boxShadow ? '0 ' + shadowOffset + ' ' + shadowBlur + ' ' + shadowColor : 'none'
			}).removeClass('sitestaffr-ws-preview-pulse');
		});
	}

	/**
	 * Initialize click-to-copy shortcodes in section headers.
	 */
	function initCopyButtons() {
		$('.sitestaffr-ws-shortcode-click').on('click', function() {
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

		$section.find('[name^="sitestaffr_widget_settings["]').each(function() {
			var name = $(this).attr('name');
			var key = name.replace('sitestaffr_widget_settings[', '').replace(']', '');
			if ($(this).is(':checkbox')) {
				settings[key] = $(this).is(':checked') ? '1' : '';
			} else {
				settings[key] = $(this).val();
			}
		});

		// Color pickers use hidden inputs.
		$section.find('.sitestaffr-color-field').each(function() {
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

			// The Button section is the only one whose fields belong to something that changes
			// under them, so it writes a snapshot taken at the moment of the edit rather than
			// whatever the editor happens to be showing when the request goes out. The other
			// sections have nothing to move under them and read their fields as before.
			var auto = SiteStaffrSaveUX.autosave({
				container: $section,
				status: $section.find('.sitestaffr-ws-save-status'),
				snapshot: 'button' === section ? snapshotButtonEdit : null,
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

					$.post(ajaxurl, payload).done(function(response) {
						// Take the saved records back. Without this the in-memory copy still holds
						// what the button looked like BEFORE the edit, so reopening its card
						// re-displayed the old look and then wrote it back — the change appeared
						// to undo itself.
						if ('button' === section && response && response.success &&
							response.data && response.data.buttons) {
							adoptButtonRecords(response.data.buttons);
						}
						done(!!(response && response.success));
					}).fail(function() {
						done(false);
					});
				}
			});

			sectionDirty[section] = auto;
		});
	}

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
