/**
 * Forms on a page (#466): the Form tab's "On a page" strip and the Look dialog.
 * Reads and changes the open form only through window.SiteStaffrFormsBridge
 * (admin-widget-settings.js), so the existing autosave sends the change.
 */
(function($) {
	'use strict';
	// jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
	var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

	$(function() {
		var bridge = window.SiteStaffrFormsBridge;
		var data = window.sitestaffr_admin_data || {};
		var strings = data.button_strings || {};
		var overlay = document.getElementById('sitestaffr-form-look-modal');
		if (!bridge || !$('#sitestaffr-form-on-page').length) {
			return;
		}

		function t(slug) { return strings[slug] || slug; }

		// --- The strip -------------------------------------------------------

		function shortcodeFor(key) { return '[sitestaffr_form key="' + key + '"]'; }

		function renderStrip() {
			var key = bridge.currentKey();
			if (!key) {
				return;
			}
			$('#sitestaffr-form-shortcode').text(shortcodeFor(key));
			var pages = (data.forms_on_pages || {})[key] || [];
			var $pages = $('#sitestaffr-form-pages').empty();
			if (!pages.length) {
				$pages.text(t('form_pages_none'));
				return;
			}
			$pages.append(document.createTextNode(t('form_pages_label') + ' '));
			$.each(pages, function(i, page) {
				if (i > 0) {
					$pages.append(document.createTextNode(', '));
				}
				$('<a>', { href: page.edit_url, text: page.title }).appendTo($pages);
			});
		}

		bridge.onLoad(renderStrip);
		renderStrip();

		// The label is read once, here. Reading it inside done() meant a second click inside the
		// 1.5 second window saved "Copied" as the label and the button stayed on it.
		var copyLabel = $('#sitestaffr-form-shortcode-copy').text();

		$('#sitestaffr-form-shortcode-copy').on('click', function() {
			var $btn = $(this);
			var text = $('#sitestaffr-form-shortcode').text();
			var done = function() {
				$btn.text(t('form_copied'));
				setTimeout(function() { $btn.text(copyLabel); }, 1500);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(done, function() {});
			} else {
				var $tmp = $('<textarea>').val(text).appendTo('body').trigger('select');
				document.execCommand('copy');
				$tmp.remove();
				done();
			}
		});

		// --- The Look dialog -------------------------------------------------
		//
		// The draft look lives in `draft` (a SiteStaffrFormLook record, see sitestaffr-form-look-model.js);
		// every control writes to it and paint() draws the controls from it, so a style, a color and a
		// Fine-tune button can never disagree. The style table is PHP's (data.form_look.styles).

		var Model = window.SiteStaffrFormLook;
		var cfg = data.form_look || {};
		if (!overlay || !window.SiteStaffrModal || !Model || !cfg.styles) {
			return;
		}

		var $overlay = $(overlay);
		var lookModal = window.SiteStaffrModal.enhance(overlay, {
			onOpen: function() { $overlay.find('[data-look-style][aria-pressed="true"]').first().trigger('focus'); }
		});
		var lookKey = null;
		var draft = Model.complete(cfg, {});
		var switchTo = null;
		var previewTimer = null;
		var previewRequest = null;
		var previewSerial = 0;
		var previewPending = false;
		var cssRefused = false;
		var $useLook = $('#sitestaffr-form-look-save');
		var $fold = $('#sitestaffr-form-look-fold');
		var $back = $('#sitestaffr-form-look-back');
		var $switch = $('#sitestaffr-form-look-switch');
		var SHEET = { light: { bg: '#ffffff', ink: '#1d2327' }, dark: { bg: '#1d2327', ink: '#f6f7f7' } };
		// What an optional color's picker opens on before the owner has chosen one.
		var COLOR_START = { background: '#ffffff', text: '#1d2327', label: '#50575e', line: '#c3c4c7', button_text: '#ffffff' };

		// "Use this look" waits for a clean preview. A record the server refuses (unbalanced CSS)
		// would otherwise be stored in the open form and make every later autosave fail.
		function syncUseLook() {
			$useLook.prop('disabled', previewPending || cssRefused);
		}

		function styleLabel(name) {
			return ssTrim($overlay.find('[data-look-style="' + name + '"] b').first().text()) || name;
		}

		function readLook() {
			return Model.payload(cfg, draft);
		}

		// The sheet behind the form: Light or Dark, or the background color when one is set.
		function sheet() {
			var base = SHEET['dark' === draft.background ? 'dark' : 'light'];
			if (!draft.colors.background) {
				return base;
			}
			return { bg: draft.colors.background, ink: '#ffffff' === Model.inkFor(draft.colors.background) ? SHEET.dark.ink : SHEET.light.ink };
		}

		// --- The preview: the form alone, in a frame of its own ----------------

		var frame = null;
		var frameReady = false;
		var frameHtml = null;

		function attrSafe(text) {
			return String(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
		}

		function paintFrame() {
			if (!frame || !frameReady || null === frameHtml) {
				return;
			}
			var doc = frame.contentDocument;
			if (!doc || !doc.body) {
				return;
			}
			var look = sheet();
			// Only a plain family name goes into the style: letters, digits, spaces and hyphens.
			var font = String(cfg.font || '').replace(/[^\w\s-]/g, '').trim();
			doc.body.style.background = look.bg;
			doc.body.style.color = look.ink;
			doc.body.style.fontFamily = (font ? '"' + font + '", ' : '') + 'system-ui, -apple-system, "Segoe UI", sans-serif';
			// Server-rendered by the plugin's own renderer: every value in it is escaped there.
			doc.getElementById('sitestaffr-look-root').innerHTML = frameHtml;
			if (frame.contentWindow && frame.contentWindow.SiteStaffrForm) {
				frame.contentWindow.SiteStaffrForm.initAll(doc);
			}
			// The content's own height, not the document's: scrollHeight never drops below the frame's
			// current height, so a shorter style would leave the frame tall.
			frame.style.height = Math.max(320, doc.body.offsetHeight) + 'px';
		}

		// Does the frame itself have this family? Measures a sample in the family against two generic
		// fonts; a different width means the family drew. (fonts.check() answers true for a family the
		// frame has never heard of, so it cannot be the test.)
		function frameHasFont(doc, name) {
			var canvas = doc.createElement('canvas');
			var ctx = canvas.getContext ? canvas.getContext('2d') : null;
			if (!ctx || !name) {
				return false;
			}
			function width(face) {
				ctx.font = '72px ' + face;
				return ctx.measureText('mmmmmmmmmmlli').width;
			}
			var quoted = '"' + name + '"';
			return width(quoted + ', monospace') !== width('monospace') || width(quoted + ', serif') !== width('serif');
		}

		// The line over the preview names the site's font only when the frame really shows it. The theme's
		// web font is not loaded in the frame, so otherwise it says what the owner will actually see.
		function paintFontLine() {
			var $line = $('#sitestaffr-form-look-font');
			var yes = $line.attr('data-font-yes');
			var no = $line.attr('data-font-no');
			var font = String(cfg.font || '').replace(/[^\w\s-]/g, '').trim();
			var doc = frame && frame.contentDocument;
			if (!yes || !no || !font || !doc) {
				return;
			}
			var show = function() {
				$line.text(frameHasFont(doc, font) ? yes : no).prop('hidden', false);
			};
			if (doc.fonts && doc.fonts.ready && doc.fonts.ready.then) {
				doc.fonts.ready.then(show, show);
			} else {
				show();
			}
		}

		function ensureFrame() {
			if (frame) {
				return;
			}
			frame = document.createElement('iframe');
			frame.setAttribute('title', t('form_look_preview_title'));
			frame.addEventListener('load', function() {
				frameReady = true;
				paintFrame();
				paintFontLine();
			});
			// Only the form stylesheet and its script: wp-admin's form CSS cannot reach the preview.
			// The second script keeps a "Send" in the preview from ever leaving the page.
			frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8">' +
				'<link rel="stylesheet" href="' + attrSafe(cfg.cssUrl || '') + '">' +
				'<style>html,body{margin:0}body{padding:32px;font-size:16px;line-height:1.6}</style></head>' +
				'<body><div id="sitestaffr-look-root"></div>' +
				'<script src="' + attrSafe(cfg.jsUrl || '') + '"><\/script>' +
				'<script>document.addEventListener("submit",function(e){e.preventDefault()});<\/script></body></html>';
			$('#sitestaffr-form-look-preview').empty().append(frame);
		}

		function showPreview(html) {
			ensureFrame();
			frameHtml = html;
			paintFrame();
		}

		function dropFrame() {
			frame = null;
			frameReady = false;
			frameHtml = null;
		}

		// --- The style cards' pictures: drawn once by PHP, painted with the owner's background and button color ---

		function paintThumbs() {
			var look = sheet();
			var accent = draft.button_color || data.brand_primary || '';
			$overlay.find('iframe[data-look-thumb]').each(function() {
				var doc = this.contentDocument;
				var form = doc && doc.querySelector ? doc.querySelector('form') : null;
				if (!form) {
					return;
				}
				doc.body.style.background = look.bg;
				doc.body.style.color = look.ink;
				form.classList.toggle('sitestaffr-form--on-dark', 'dark' === draft.background);
				if (Model.normalizeHex(accent)) {
					form.style.setProperty('--sitestaffr-form-accent', accent);
					form.style.setProperty('--sitestaffr-form-accent-ink', draft.colors.button_text || Model.inkFor(accent));
				}
			});
		}

		$overlay.find('iframe[data-look-thumb]').on('load', paintThumbs);

		// --- Painting the controls from the draft ---------------------------------

		function paintColors() {
			$overlay.find('[data-look-color]').each(function() {
				var $cell = $(this);
				var key = String($cell.attr('data-look-color'));
				var hex = draft.colors[key] || '';
				$cell.toggleClass('is-unset', !hex);
				$cell.find('[data-look-color-input]').val(hex || COLOR_START[key] || '#ffffff');
				$cell.find('[data-look-color-state]').text(hex ? hex.toUpperCase() : t('form_look_site_default'));
				$cell.find('[data-look-color-reset]').prop('hidden', !hex);
			});
		}

		function paintButtonColor(keepText) {
			var hex = draft.button_color;
			$('#sitestaffr-form-look-swatches').find('[data-swatch]').each(function() {
				var on = String($(this).attr('data-look-brand-color') || '') === hex;
				$(this).attr('aria-pressed', on ? 'true' : 'false').toggleClass('is-on', on);
			});
			$('#sitestaffr-form-look-color-picker').val(hex || data.brand_primary || '#3957ff');
			if (!keepText) {
				$('#sitestaffr-form-look-color').val(hex).attr('placeholder', data.brand_primary || '');
			}
		}

		function paint(keepText) {
			var name = Model.styleName(cfg, draft);
			$overlay.find('[data-look-card]').each(function() {
				var on = String($(this).attr('data-look-card')) === name;
				$(this).toggleClass('is-active', on);
				$(this).find('[data-look-style]').attr('aria-pressed', on ? 'true' : 'false');
			});
			$overlay.find('[data-look-seg]').each(function() {
				var key = String($(this).attr('data-look-seg'));
				$(this).find('button[data-value]').each(function() {
					$(this).attr('aria-pressed', String($(this).attr('data-value')) === String(draft[key]) ? 'true' : 'false');
				});
			});
			$('#sitestaffr-form-look-wide').prop('checked', draft.button_wide === true);
			paintButtonColor(keepText);
			paintColors();
			var fold = Model.foldSummary({
				none: $fold.attr('data-fold-none'),
				one: $fold.attr('data-fold-one'),
				many: $fold.attr('data-fold-many'),
				back: $fold.attr('data-fold-back')
			}, Model.changes(cfg, draft).length, styleLabel(name));
			$('#sitestaffr-form-look-fold-count').text(fold.count);
			$back.text(fold.back).prop('hidden', !fold.showBack);
			paintThumbs();
			paintFrame();
		}

		function fillLook(look) {
			draft = Model.complete(cfg, look);
			$('#sitestaffr-form-look-text').val(draft.button_text);
			$('#sitestaffr-form-look-css').val(draft.custom_css).prop('readonly', !data.can_custom_css);
			if (data.can_custom_css) {
				$('#sitestaffr-form-look-css-locked').attr('hidden', 'hidden');
			} else {
				$('#sitestaffr-form-look-css-locked').prop('hidden', false);
			}
			$('#sitestaffr-form-look-css-error').attr('hidden', 'hidden').text('');
			$switch.attr('hidden', 'hidden');
			switchTo = null;
			cssRefused = false;
			paint(false);
		}

		function previewRecord() {
			var record = $.extend(true, {}, bridge.record(lookKey));
			record.look = readLook();
			return record;
		}

		function loadPreview() {
			if (previewRequest) {
				previewRequest.abort();
			}
			var serial = ++previewSerial;
			previewPending = true;
			syncUseLook();
			previewRequest = $.post(ajaxurl, {
				action: 'sitestaffr_form_preview',
				nonce: data.save_widget_nonce,
				form_record: JSON.stringify(previewRecord())
			}).done(function(res) {
				if (serial !== previewSerial) {
					return;
				}
				if (!res || !res.success) {
					dropFrame();
					$('#sitestaffr-form-look-preview').text(t('form_look_failed'));
					return;
				}
				showPreview(res.data.html);
				var $error = $('#sitestaffr-form-look-css-error');
				cssRefused = !!res.data.css_error;
				if (cssRefused) {
					$error.text(res.data.css_error).prop('hidden', false);
				} else {
					$error.attr('hidden', 'hidden').text('');
				}
				previewPending = false;
				syncUseLook();
			}).fail(function(xhr, status) {
				if ('abort' !== status && serial === previewSerial) {
					dropFrame();
					$('#sitestaffr-form-look-preview').text(t('form_look_failed'));
				}
			});
		}

		function schedulePreview() {
			clearTimeout(previewTimer);
			previewPending = true;
			syncUseLook();
			previewTimer = setTimeout(loadPreview, 300);
		}

		function changed(keepText) {
			paint(keepText);
			schedulePreview();
		}

		$('#sitestaffr-form-look-open').on('click', function() {
			lookKey = bridge.currentKey();
			if (!lookKey || bridge.inDialog()) {
				return;
			}
			fillLook((bridge.record(lookKey) || {}).look);
			// Form B must not open on form A's preview: drop the frame and what it was showing.
			dropFrame();
			$('#sitestaffr-form-look-preview').empty();
			$('#sitestaffr-form-look-font').attr('hidden', 'hidden');
			lookModal.open();
			loadPreview();
		});

		// --- Style: a card fills the style keys only; another style after changes asks first ---

		function useStyle(name) {
			draft = Model.switchStyle(cfg, draft, name);
			$switch.attr('hidden', 'hidden');
			switchTo = null;
			changed(true);
		}

		$overlay.on('click', '[data-look-style]', function() {
			var name = String($(this).attr('data-look-style'));
			if (name === Model.styleName(cfg, draft)) {
				return;
			}
			var count = Model.changes(cfg, draft).length;
			if (!count) {
				useStyle(name);
				return;
			}
			var from = styleLabel(Model.styleName(cfg, draft));
			var to = styleLabel(name);
			switchTo = name;
			$('#sitestaffr-form-look-switch-text').text(Model.switchText({
				one: t('form_look_switch_one'),
				many: t('form_look_switch_many'),
				stay: t('form_look_switch_stay')
			}, count, from, to));
			$('#sitestaffr-form-look-switch-keep').text(Model.fill(t('form_look_keep'), [from]));
			$('#sitestaffr-form-look-switch-go').text(Model.fill(t('form_look_switch_go'), [to]));
			$switch.prop('hidden', false);
			$('#sitestaffr-form-look-switch-keep').trigger('focus');
		});

		$('#sitestaffr-form-look-switch-keep').on('click', function() {
			$switch.attr('hidden', 'hidden');
			switchTo = null;
			$overlay.find('[data-look-style][aria-pressed="true"]').first().trigger('focus');
		});

		$('#sitestaffr-form-look-switch-go').on('click', function() {
			var name = switchTo;
			if (name) {
				useStyle(name);
				$overlay.find('[data-look-style="' + name + '"]').first().trigger('focus');
			}
		});

		// Back to <style>: it sits in the fold's summary, so its click must not open or close the fold.
		$back.on('click', function(e) {
			e.preventDefault();
			e.stopPropagation();
			draft = Model.backToStyle(cfg, draft);
			changed(true);
			$fold.children('summary').trigger('focus');
		});

		// --- The rows of buttons, Full width, and the colors ---

		$overlay.on('click', '[data-look-seg] button[data-value]', function() {
			var key = String($(this).closest('[data-look-seg]').attr('data-look-seg'));
			draft = Model.setControl(draft, key, String($(this).attr('data-value')));
			changed(true);
		});

		$('#sitestaffr-form-look-wide').on('change', function() {
			draft = Model.setControl(draft, 'button_wide', !!$(this).prop('checked'));
			changed(true);
		});

		// A brand swatch sets the button color; the first is the brand's main color, which is what an
		// empty Button color already uses, so it clears the field.
		$overlay.on('click', '[data-look-brand-color]', function() {
			draft = Model.setControl(draft, 'button_color', Model.normalizeHex($(this).attr('data-look-brand-color')));
			changed(false);
		});

		$('#sitestaffr-form-look-any').on('click', function() {
			var $box = $('#sitestaffr-form-look-any-box');
			var open = !$box.attr('hidden');
			if (open) {
				$box.attr('hidden', 'hidden');
			} else {
				$box.prop('hidden', false);
			}
			$(this).attr('aria-expanded', open ? 'false' : 'true');
		});

		$('#sitestaffr-form-look-color-picker').on('input change', function() {
			draft = Model.setControl(draft, 'button_color', Model.normalizeHex($(this).val()));
			changed(false);
		});

		// Typing a code: the draft follows once it is a color (or empty); a half-typed code waits.
		$('#sitestaffr-form-look-color').on('input', function() {
			var typed = ssTrim($(this).val());
			var hex = Model.normalizeHex(typed);
			if (hex || '' === typed) {
				draft = Model.setControl(draft, 'button_color', hex);
				changed(true);
			}
		});

		$overlay.on('input change', '[data-look-color-input]', function() {
			var key = String($(this).attr('data-look-color-input'));
			draft = Model.setColor(draft, key, $(this).val());
			changed(true);
		});

		$overlay.on('click', '[data-look-color-reset]', function() {
			var key = String($(this).closest('[data-look-color]').attr('data-look-color'));
			draft = Model.setColor(draft, key, '');
			changed(true);
		});

		$('#sitestaffr-form-look-text').on('input', function() {
			draft = Model.setControl(draft, 'button_text', $(this).val());
			changed(true);
		});

		$('#sitestaffr-form-look-css').on('input', function() {
			draft = Model.setControl(draft, 'custom_css', $(this).val());
			changed(true);
		});

		$('#sitestaffr-form-look-save').on('click', function() {
			if (!lookKey || lookKey !== bridge.currentKey()) {
				lookModal.close();
				return;
			}
			var look = readLook();
			bridge.update(function(form) { form.look = look; });
			lookModal.close();
		});
	});
})(jQuery);
