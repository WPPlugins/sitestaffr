/**
 * Widget Settings → Chat Window: the chat panel's looks and controls (#395).
 *
 * Drives admin/views/partials/panel-settings.php with SiteStaffrPanel.model
 * (public/js/sitestaffr-panel.js). A look click writes every control the owner has not
 * changed; a control the owner changes is tagged "yours" in #panel_overrides and survives the
 * next look click. Saving rides on the Chat Window section's own autosave, which collects every
 * named field in the section: this file only keeps the hidden inputs true and nudges the
 * autosave. Kept out of admin-widget-settings.js on purpose (it is already a god file).
 *
 * The autosave listens for typing in text inputs and for `change` on selects, not for `change`
 * on type="hidden" inputs, so the state inputs here are hidden text inputs and are nudged with
 * an `input` event.
 *
 * Owner screen 2 (Phase 7): every control the owner changed shows a "yours" tag and its own Reset,
 * "Reset to <look>" clears them all, and a look switch raises a 10-second toast with Undo. All of
 * the arithmetic is SiteStaffrPanel.model (overrides, resetControl, resetToLook, switchLook().undo);
 * this file only paints the result and nudges the autosave.
 *
 * "Visitors can" is not a panel control: it is a view onto #fixed_mode, which owns the site's
 * mode. It has no name (a Chat Window save never posts mode); a change is written to #fixed_mode
 * and saved by the Fixed Widget section's own autosave.
 */
(function ($, root) {
	'use strict';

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

	// Under node (tests/unit/panel-owner-fill.test.js) only the formatter is wanted.
	if ('undefined' !== typeof module && module.exports) {
		module.exports = { fill: fill };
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

		var looks = $root.data('panelLooks') || {};
		var brand = String($root.data('panelBrand') || '#1fb6cc');
		// The look's own Common questions value: a sentinel an owner cannot type.
		var SUGGESTED = (looks.front_desk || {}).panel_questions;
		var $look = $('#panel_look');
		var $overrides = $('#panel_overrides');
		var $version = $('#panel_version');
		var $mode = $root.find('[data-panel-mode]');
		var $fixedMode = $('#fixed_mode');
		var $colorMode = $root.find('[data-panel-color-mode]');
		var $colorWrap = $root.find('[data-panel-color-picker-wrap]');
		var $colorPicker = $root.find('[data-panel-color-picker]');
		var $color = $('#panel_color');
		var $mainActionField = $root.find('[data-panel-field="panel_main_action"]');
		var $toast = $root.find('[data-panel-toast]');
		var $banner = $root.find('[data-panel-banner]');
		var applying = false;
		// The settings as they were before the last look switch, offered back by the toast.
		var lastUndo = null;
		var TOAST_MS = 10000;
		var toastTimer = null;
		// The live preview (Task 7.3), when the screen has one; set up below, before the first paint.
		var preview = null;

		function control(key) {
			return $root.find('[data-panel-control="' + key + '"]');
		}

		function field(key) {
			return $root.find('[data-panel-field="' + key + '"]');
		}

		function controlLabel(key) {
			return $.trim(field(key).find('.sitestaffr-ws-panel-label label').first().text());
		}

		/**
		 * A look's name. A look with no button (Quick Sheet while the half sheet is unverified) is
		 * shown as the look the screen really uses, so no sentence ever reads "Using  as it comes".
		 */
		function lookLabel(key) {
			var $button = $root.find('[data-panel-look="' + key + '"]').first();
			if (!$button.length) {
				$button = $root.find('.sitestaffr-ws-panel-look.is-active').first();
			}
			if (!$button.length) {
				$button = $root.find('[data-panel-look="front_desk"]').first();
			}
			return $.trim($button.text());
		}

		/** The model's settings object, read back from the screen. */
		var settings = { panel_look: $look.val(), panel_overrides: $overrides.val() };
		Model.CONTROL_KEYS.forEach(function (key) {
			settings[key] = control(key).val();
		});
		// The textarea is empty while the look's own suggested questions apply.
		if (!Model.overrides(settings).includes('panel_questions')) {
			settings.panel_questions = SUGGESTED;
		}

		function writeControls() {
			var resolved = Model.resolve(looks, settings);
			// Writing a value into the picker fires its own change events; those are not edits.
			applying = true;
			Model.CONTROL_KEYS.forEach(function (key) {
				var value = resolved[key];
				if ('panel_color' === key) {
					$color.val(value);
					$colorMode.val('site' === value ? 'site' : 'custom');
					$colorWrap.prop('hidden', 'site' === value);
					if ('site' !== value && String($colorPicker.val()).toLowerCase() !== String(value).toLowerCase()) {
						$colorPicker.val(value);
						if ($colorPicker.data('wpWpColorPicker')) {
							$colorPicker.wpColorPicker('color', value);
						}
					}
				} else if ('panel_questions' === key) {
					control(key).val(SUGGESTED === value ? '' : value);
				} else {
					control(key).val(String(value));
				}
			});
			$look.val(resolved.panel_look);
			$root.find('.sitestaffr-ws-panel-look').each(function () {
				var on = $(this).data('panelLook') === resolved.panel_look;
				$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
			});
			$mainActionField.prop('hidden', !('main_actions' === resolved.panel_start || 'workshop' === resolved.panel_look));
			applying = false;
			paintYours();
		}

		/** "yours" tags and per-control Reset, from the model's own list of what is yours. */
		function paintYours() {
			var yours = Model.overrides(settings);
			Model.CONTROL_KEYS.forEach(function (key) {
				var on = yours.indexOf(key) !== -1;
				var $f = field(key);
				$f.toggleClass('is-yours', on);
				$f.find('[data-panel-yours], [data-panel-reset]').prop('hidden', !on);
			});

			var name = lookLabel(Model.resolve(looks, settings).panel_look);
			var $reset = $banner.find('[data-panel-reset-all]');
			if (yours.length) {
				$banner.find('[data-panel-banner-text]').text(fill($banner.data('panelBannerChanged'), [name, yours.map(controlLabel).join(', ')]));
				$reset.text(fill($banner.data('panelBannerReset'), [name])).prop('hidden', false);
			} else {
				$banner.find('[data-panel-banner-text]').text(fill($banner.data('panelBannerClean'), [name]));
				$reset.prop('hidden', true);
			}
			if (preview) {
				preview.changed();
			}
		}

		/** The 10-second undo offer. It waits while the owner hovers or focuses it. */
		function armToast() {
			clearTimeout(toastTimer);
			toastTimer = null;
			if (!$toast.children().length || $toast.is(':hover') || $toast.find(':focus').length) {
				return;
			}
			toastTimer = setTimeout(hideToast, TOAST_MS);
		}

		function hideToast() {
			clearTimeout(toastTimer);
			toastTimer = null;
			lastUndo = null;
			$toast.empty();
		}

		function showToast(lookKey) {
			$toast.empty()
				.append($('<span>').text(fill($toast.data('panelToastText'), [lookLabel(lookKey)])))
				.append(document.createTextNode(' '))
				.append($('<button type="button" class="button-link sitestaffr-ws-panel-undo" data-panel-undo></button>').text(String($toast.data('panelToastUndo'))));
			armToast();
		}

		$toast.on('mouseenter focusin', function () {
			clearTimeout(toastTimer);
			toastTimer = null;
		});
		$toast.on('mouseleave focusout', function () {
			// During focusout the old element still has focus; look again once it has moved.
			setTimeout(armToast, 0);
		});

		/**
		 * Persist: keep the state inputs true and, unless the control that changed already
		 * saves itself (a select does, on `change`; a textarea does, on `input`), nudge the
		 * section autosave.
		 */
		function commit(nudge) {
			$overrides.val(Model.overrides(settings).join(','));
			$look.val(settings.panel_look || 'front_desk');
			$version.val('1');
			if (nudge) {
				$look.trigger('input');
			}
		}

		$root.on('click', '.sitestaffr-ws-panel-look', function () {
			var target = String($(this).data('panelLook'));
			var same = Model.resolve(looks, settings).panel_look === target;
			var next = Model.switchLook(settings, target);
			settings = next.settings;
			writeControls();
			commit(true);
			// Picking the look already in use changes nothing, so there is nothing to undo.
			if (!same) {
				lastUndo = next.undo;
				showToast(target);
			}
		});

		// Undo: every control and #panel_overrides go back to what they were before the switch,
		// and the autosave posts them.
		$root.on('click', '[data-panel-undo]', function () {
			if (!lastUndo) {
				return;
			}
			settings = lastUndo;
			hideToast();
			writeControls();
			commit(true);
			$root.find('.sitestaffr-ws-panel-look.is-active').trigger('focus');
		});

		// Reset one control to the look's value; the tag goes with it.
		$root.on('click', '[data-panel-reset]', function () {
			var key = String($(this).data('panelReset'));
			hideToast();
			settings = Model.resetControl(settings, key);
			writeControls();
			commit(true);
			field(key).find('select, textarea').first().trigger('focus');
		});

		// Reset to the look: every tag clears.
		$root.on('click', '[data-panel-reset-all]', function () {
			hideToast();
			settings = Model.resetToLook(settings);
			writeControls();
			commit(true);
			$root.find('.sitestaffr-ws-panel-look.is-active').trigger('focus');
		});

		$root.on('change', 'select[data-panel-control]', function () {
			if (applying) {
				return;
			}
			hideToast(); // The owner moved on; an undo would now discard this edit too.
			settings = Model.setControl(looks, settings, $(this).data('panelControl'), $(this).val());
			writeControls();
			commit(false);
		});

		// Typing saves itself (the autosave queues on `input`), so this only keeps the state
		// inputs true and leaves the box alone: rewriting it would fight the cursor.
		$root.on('input', 'textarea[data-panel-control]', function () {
			if (applying) {
				return;
			}
			hideToast();
			settings = Model.setControl(looks, settings, $(this).data('panelControl'), $(this).val());
			paintYours();
			commit(false);
		});

		// Main color: the select decides From my site / a picked color; the picker is the color.
		$colorMode.on('change', function () {
			if (applying) {
				return;
			}
			var value = 'site' === $colorMode.val() ? 'site' : String($colorPicker.val() || brand);
			hideToast();
			settings = Model.setControl(looks, settings, 'panel_color', value);
			writeControls();
			commit(false);
		});
		$colorPicker.on('ss-color-change change', function () {
			if (applying || 'custom' !== $colorMode.val()) {
				return;
			}
			hideToast();
			settings = Model.setControl(looks, settings, 'panel_color', String($colorPicker.val() || brand));
			$color.val(settings.panel_color);
			paintYours();
			commit(false);
		});

		// Match my site: the owner just confirmed a new reading of their site (the sampler announces
		// it). "From my site" now means a different color, so the brand this screen and its picker
		// started with is stale. A color the owner picked is theirs and stays.
		$(document).on('sitestaffr:site-style-changed', function (event) {
			var next = event && event.originalEvent && event.originalEvent.detail ? String(event.originalEvent.detail.brand || '') : '';
			if (!/^#[0-9a-f]{6}$/i.test(next)) {
				return;
			}
			brand = next;
			$root.attr('data-panel-brand', next).data('panelBrand', next);
			if ('site' === $colorMode.val()) {
				applying = true;
				$colorPicker.val(next);
				if ($colorPicker.data('wpWpColorPicker')) {
					$colorPicker.wpColorPicker('color', next);
				}
				applying = false;
			}
		});

		// Visitors can: show #fixed_mode as it is, and write to it. Once the panel owns the mode the
		// Fixed Widget row is hidden, so this select always offers Voice only (the markup renders it);
		// before that, Voice only is shown only while it is the site's setting.
		var ownsMode = '1' === String($mode.data('panelOwnsMode'));
		function showMode(value) {
			var $voice = $mode.find('option[value="voice"]');
			if (ownsMode) {
				$mode.val(value);
				return;
			}
			if ('voice' === value && !$voice.length) {
				$mode.append($('<option>', { value: 'voice', text: String($mode.data('panelVoiceLabel') || 'Voice only') }));
			} else if ('voice' !== value) {
				$voice.remove();
			}
			$mode.val(value);
		}
		$mode.on('change', function () {
			$fixedMode.val($mode.val()).trigger('change');
			if (preview) {
				preview.changed();
			}
		});
		$fixedMode.on('change', function () {
			showMode($(this).val());
		});

		/**
		 * Live preview (Task 7.3): the owner's home page in a frame, at desktop or phone width. Every
		 * change is posted to it at once (the frame redraws from the look arithmetic) and then, a moment
		 * later, the server's own render of the unsaved settings (color, corners, font, questions, hours)
		 * follows. Messages go to this site's origin only; nothing here saves.
		 */
		function makePreview($box) {
			var frame = $box.find('[data-panel-preview-frame]')[0];
			var stage = $box.find('[data-panel-preview-stage]')[0];
			var origin = root.location.origin;
			var SIZES = { desktop: [1280, 800], phone: [390, 760] };
			var device = 'desktop';
			var state = 'start';
			var render = null;
			var ready = false;
			var seq = 0;
			var timer = null;

			/**
			 * Real size, never scaled (a scaled styling preview is unreadable, #370): the frame keeps the
			 * device's width and the stage scrolls, opened on the right where the chat sits.
			 */
			function fit() {
				var size = SIZES[device];
				frame.style.width = size[0] + 'px';
				frame.style.height = size[1] + 'px';
				stage.scrollLeft = stage.scrollWidth;
			}

			/** The panel's own values only. Common questions left to the look carry no text. */
			function payload() {
				var out = { panel_look: settings.panel_look || 'front_desk', panel_overrides: Model.overrides(settings).join(',') };
				Model.CONTROL_KEYS.forEach(function (key) {
					if (undefined !== settings[key] && null !== settings[key] && ('panel_questions' !== key || Model.overrides(settings).indexOf(key) !== -1)) {
						out[key] = String(settings[key]);
					}
				});
				return out;
			}

			function post() {
				if (!ready || !frame.contentWindow) {
					return;
				}
				frame.contentWindow.postMessage({ type: 'sitestaffr-panel-preview', settings: payload(), looks: looks, state: state, render: render }, origin);
			}

			function fetchRender() {
				var mine = ++seq;
				var data = root.sitestaffr_admin_data || {};
				$.post(root.ajaxurl, { action: 'sitestaffr_panel_preview', nonce: data.save_widget_nonce, settings: payload(), mode: $mode.val() })
					.done(function (res) {
						if (mine !== seq || !res || !res.success) {
							return;
						}
						render = res.data;
						post();
					});
			}

			function load() {
				if (!frame.getAttribute('src')) {
					frame.setAttribute('src', String($box.data('panelPreviewUrl')));
				}
			}

			root.addEventListener('message', function (e) {
				if (e.origin !== origin || e.source !== frame.contentWindow || !e.data || 'sitestaffr-panel-preview-ready' !== e.data.type) {
					return;
				}
				ready = true;
				post();
				fetchRender();
			});

			$box.on('click', '[data-panel-preview-device]', function () {
				device = String($(this).data('panelPreviewDevice'));
				$box.find('[data-panel-preview-device]').each(function () {
					var on = $(this).data('panelPreviewDevice') === device;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
				fit();
				post();
			});

			$box.on('click', '[data-panel-preview-state]', function () {
				state = String($(this).data('panelPreviewState'));
				$box.find('[data-panel-preview-state]').each(function () {
					var on = $(this).data('panelPreviewState') === state;
					$(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
				});
				post();
			});

			fit();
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
				changed: function () {
					// The last render is for the old settings: the frame keeps its colors until the new one comes.
					render = null;
					post();
					clearTimeout(timer);
					timer = setTimeout(fetchRender, 300);
				}
			};
		}

		var $previewBox = $root.find('[data-panel-preview]');
		if ($previewBox.length) {
			preview = makePreview($previewBox);
		}

		writeControls();
	});
})('undefined' !== typeof jQuery ? jQuery : null, 'undefined' !== typeof window ? window : globalThis);
