/**
 * Setup wizard, step 4: "Your chat window" (#395, Task 6.4).
 *
 * Shows the Match my site result once, suggests a look from the business info, and shows the five
 * looks as small static previews in the owner's colors. The previews are the real panel: the header
 * and first screen come from SiteStaffrPanel.headerHtml / startHtml inside a real
 * `.sitestaffr-chat-panel.sitestaffr-panel`, scaled down by CSS. Nothing here is a screenshot.
 *
 * Reading goes through `sitestaffr_wizard_look`. Saving goes through two handlers that already
 * check a nonce and `manage_options`: `sitestaffr_save_site_style` (the confirmed Match my site
 * style) and `sitestaffr_save_widget_section` (section `chat`: panel_look, panel_version = 1 and
 * the controls the owner changed). This file writes nothing by itself. "Skip for now" sends
 * nothing, so the new panel stays off.
 *
 * The owner's own changes (color, corners, font) are tagged "yours" through the panel model
 * (SiteStaffrPanel.model.setControl), the same arithmetic the Chat Window tab uses.
 */
(function (root, factory) {
	'use strict';
	if (typeof module === 'object' && module.exports) {
		module.exports = factory();
	} else {
		root.SiteStaffrWizardLook = factory();
	}
}(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var FALLBACK_BRAND = '#1fb6cc';

	/** Corner radius in px for a Corners choice; "site" is the theme's own (already capped by the server). */
	function radiusFor(choice, radii) {
		if (choice === 'site') { return radii.site; }
		return radii[choice] !== undefined ? radii[choice] : radii.site;
	}

	/** "Soft, 12 px" for the summary. */
	function cornersText(radius) {
		if (radius === null || radius === undefined) { return 'Standard rounded corners'; }
		var word = radius <= 3 ? 'Square' : (radius <= 14 ? 'Soft' : 'Round');
		return word + ', ' + radius + ' px';
	}

	/** The color the previews use: the owner's pick, else the site's, else the Brand color. */
	function brandFor(state) {
		if (state.touched.color && state.color) { return state.color; }
		if (state.style.color) { return state.style.color; }
		return state.data.brand || FALLBACK_BRAND;
	}

	/** The panel model's settings for the screen as it stands; only what the owner changed is tagged "yours". */
	function settingsFor(model, state, lookName) {
		var looks = state.data.table;
		var settings = { panel_look: lookName };
		[['color', 'panel_color'], ['corners', 'panel_corners'], ['font', 'panel_font']].forEach(function (pair) {
			if (state.touched[pair[0]]) { settings = model.setControl(looks, settings, pair[1], state[pair[0]]); }
		});
		return settings;
	}

	/** What the chat section save posts: the look, the switch that turns the new panel on, and the owner's changes. */
	function savePayload(model, state) {
		var settings = settingsFor(model, state, state.look);
		var out = { panel_look: state.look, panel_version: '1' };
		['panel_color', 'panel_corners', 'panel_font', 'panel_overrides'].forEach(function (key) {
			if (settings[key] !== undefined) { out[key] = String(settings[key]); }
		});
		return out;
	}

	/**
	 * The Match my site style to confirm, or null when there is nothing to confirm.
	 *
	 * A block theme's reading is live: the server reads it from the theme on every request, so it
	 * is never posted just because the owner pressed Use this look (a stored snapshot would freeze
	 * it and hide later theme changes). It is posted only when the owner changed something under
	 * Change, and then it is their pick, stored as a sampled style, never as a block reading.
	 * A home page sample is posted only when the owner pressed "Looks right" (state.accepted):
	 * it may have read a maintenance page or a popup, so it is never confirmed on their behalf.
	 */
	function styleBody(state) {
		var s = state.style;
		if (!s.color && !s.font && (s.radius === null || s.radius === undefined)) { return null; }
		if (s.source === 'block') {
			var t = state.touched || {};
			if (!(t.color || t.corners || t.font)) { return null; }
		} else if (!state.accepted) {
			return null;
		}
		return {
			color: s.color || '',
			font: s.font || '',
			radius: s.radius === null || s.radius === undefined ? '' : String(s.radius),
			source: 'sampled',
			confirmed: '1'
		};
	}

	/**
	 * SiteStaffr_Site_Style::is_brand_like(): WCAG relative luminance (gamma 2.2) between 0.03 and 0.85.
	 * Outside that a color is text or a page base, and the server drops it, so the preview must not show it.
	 */
	function isBrandLike(hex) {
		var m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(hex || '').trim());
		if (!m) { return false; }
		var h = m[1].length === 3 ? m[1].replace(/./g, '$&$&') : m[1];
		var c = [0, 2, 4].map(function (i) { return Math.pow(parseInt(h.substr(i, 2), 16) / 255, 2.2); });
		var lum = 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
		return lum >= 0.03 && lum <= 0.85;
	}

	/** The server's radius rule: 0 to 48 kept, anything else unknown. */
	function cleanRadius(value) {
		var n = Number(value);
		if (value === null || value === undefined || value === '' || !isFinite(n) || n < 0) { return null; }
		return Math.min(48, Math.round(n));
	}

	/** SiteStaffr_Panel_Look::site_radius(): the theme's button radius capped at 20, else 12. */
	function siteRadius(radius) {
		return radius === null || radius === undefined ? 12 : Math.min(20, radius);
	}

	/** What headerHtml / startHtml read for one look's preview. */
	function previewConfig(state, lookName) {
		return {
			look: lookName,
			name: state.data.name,
			short: state.data.short,
			logo: state.data.logo || '',
			phone: state.data.phone || '',
			questions: state.data.questions || [],
			hours: null,
			mainAction: state.data.phone ? { type: 'call' } : null
		};
	}

	/** The look's resolved controls, with the owner's changes on top. */
	function resolved(model, state, lookName) {
		return model.resolve(state.data.table, settingsFor(model, state, lookName));
	}

	/** data-ssp-* attributes for one preview (the same set SiteStaffr_Panel_Look::attr_map() prints). */
	function previewAttrs(model, state, lookName) {
		var r = resolved(model, state, lookName);
		var mark = (r.panel_mark === 'logo' && !state.data.logo) ? 'initial' : r.panel_mark;
		return {
			'data-ssp-look': r.panel_look,
			'data-ssp-bg': r.panel_background,
			'data-ssp-corners': r.panel_corners,
			'data-ssp-font': r.panel_font,
			'data-ssp-mark': mark,
			'data-ssp-start': r.panel_start,
			'data-ssp-phone': 'full',
			'data-ssp-screen': 'start'
		};
	}

	function esc(value) {
		return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	/** One look's preview markup: a real panel (header and first screen), not interactive. */
	function previewHtml(panel, model, state, lookName) {
		var attrs = previewAttrs(model, state, lookName);
		var attrText = Object.keys(attrs).map(function (name) { return name + '="' + esc(attrs[name]) + '"'; }).join(' ');
		var config = previewConfig(state, lookName);
		// The look's First screen picks the screen, as SiteStaffr_Panel_Look's panel config does for the live panel.
		config.start = attrs['data-ssp-start'];
		return '<div class="sitestaffr-chat-panel sitestaffr-panel" ' + attrText + '>' +
			panel.headerHtml(config, attrs['data-ssp-mark'], '', false) +
			panel.startHtml(config, { canTalk: true, canType: true }) +
			'</div>';
	}

	/* ---------- the screen (browser only) ---------- */

	function open(win, d, onDone) {
		var doc = win.document;
		var panel = win.SiteStaffrPanel;
		var model = panel && panel.model;
		var $ = function (id) { return doc.getElementById(id); };
		var els = {
			loading: $('wizard-look-loading'), body: $('wizard-look-body'),
			loadError: $('wizard-look-load-error'), loadFinish: $('wizard-look-load-finish'), skipFailed: $('wizard-look-skip-failed'),
			note: $('wizard-look-match-note'), swatch: $('wizard-look-swatch'), hex: $('wizard-look-hex'),
			logo: $('wizard-look-logo'), logoText: $('wizard-look-logo-text'), font: $('wizard-look-font'), corners: $('wizard-look-corners'),
			read: $('wizard-look-read'), ok: $('wizard-look-ok'), change: $('wizard-look-change'), changePanel: $('wizard-look-change-panel'),
			color: $('wizard-look-color'), cornerChoice: $('wizard-look-corner-choice'), fontChoice: $('wizard-look-font-choice'),
			suggested: $('wizard-look-suggested'), grid: $('wizard-look-grid'),
			error: $('wizard-look-error'), use: $('wizard-look-use'), skip: $('wizard-look-skip')
		};
		var i18n = d.i18n || {};
		// Whether the theme can be sampled (a classic theme) travels with the page data, not the screen's data.
		var canSample = !!(d.look && d.look.canSample);
		var state = null;

		function showLoadError(message) {
			els.loading.hidden = true;
			els.loadError.textContent = message;
			els.loadError.hidden = false;
			els.loadFinish.hidden = false;
		}

		function post(params) {
			var body = new win.URLSearchParams();
			Object.keys(params).forEach(function (key) { body.set(key, params[key]); });
			return win.fetch(d.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (res) { return res.json(); });
		}

		/* The summary: swatch, logo, font name and corners of what Match my site found. */
		function renderSummary() {
			var s = state.style;
			var brand = brandFor(state);
			els.swatch.style.background = brand;
			els.hex.textContent = brand;

			if (state.data.logo) {
				els.logo.src = state.data.logo;
				els.logo.hidden = false;
				els.logoText.textContent = '';
			} else {
				els.logo.hidden = true;
				els.logoText.textContent = 'None found';
			}

			els.font.textContent = s.name || (s.font ? s.font : 'Your site\'s own font');
			els.corners.textContent = cornersText(state.touched.corners ? radiusFor(state.corners, state.data.radii) : s.radius);

			if (state.accepted) {
				els.note.textContent = 'Good. We will use your site\'s color, font and corners.';
			} else if (s.found) {
				els.note.textContent = s.pending
					? 'We read your home page earlier. Is this right?'
					: (s.source === 'block' ? 'Read from your theme. Is this right?' : 'Read from your home page. Is this right?');
			} else if (canSample) {
				els.note.textContent = 'Your theme does not say what your colors are. Read your home page to match it, or we will use your Brand color.';
			} else {
				els.note.textContent = 'Your theme does not set a brand color, so we will use your Brand color.';
			}

			els.read.hidden = !(canSample && !s.found);
			els.ok.hidden = !!state.accepted;
		}

		/* The Change panel shows what the chosen look would use, so an untouched look is never tagged "yours". */
		function syncControls() {
			var r = resolved(model, state, state.look);
			if (!state.touched.color) { els.color.value = brandFor(state); }
			if (!state.touched.corners) { state.corners = r.panel_corners; }
			if (!state.touched.font) { state.font = r.panel_font; }
			els.cornerChoice.value = state.corners;
			els.fontChoice.value = state.font;
		}

		/* Colors, corners and font reach every preview through custom properties on the grid. */
		function paintVars() {
			els.grid.style.setProperty('--widget-bg-color', brandFor(state));
			// A preview whose Font is Clean ignores this: only data-ssp-font="site" reads it.
			if (state.style.font) {
				els.grid.style.setProperty('--ss-site-font', state.style.font);
			} else {
				els.grid.style.removeProperty('--ss-site-font');
			}
		}

		function cardRadius(lookName) {
			var r = resolved(model, state, lookName);
			return radiusFor(r.panel_corners, state.data.radii);
		}

		function renderGrid() {
			els.grid.innerHTML = '';
			paintVars();
			state.data.looks.forEach(function (look) {
				var label = doc.createElement('label');
				label.className = 'sitestaffr-look-card' + (look.name === state.look ? ' is-selected' : '');
				label.setAttribute('data-look', look.name);
				label.innerHTML =
					'<input type="radio" name="wizard_look" value="' + esc(look.name) + '"' + (look.name === state.look ? ' checked' : '') + '>' +
					'<span class="sitestaffr-look-preview" aria-hidden="true" inert><span class="sitestaffr-look-scale">' + previewHtml(panel, model, state, look.name) + '</span></span>' +
					'<span class="sitestaffr-look-name">' + esc(look.label) + (look.name === state.data.suggested ? ' <em>Suggested</em>' : '') + '</span>' +
					'<span class="sitestaffr-look-blurb">' + esc(look.blurb) + '</span>';
				// Each look carries its own corner radius, so the grid's single variable is overridden per card.
				label.querySelector('.sitestaffr-chat-panel').style.setProperty('--ss-radius', cardRadius(look.name) + 'px');
				els.grid.appendChild(label);
			});
		}

		function renderAll() {
			renderSummary();
			syncControls();
			renderGrid();
			var chosen = state.data.looks.filter(function (look) { return look.name === state.data.suggested; })[0];
			els.suggested.textContent = chosen
				? 'We suggest ' + chosen.label + ' for your business. Choose any look you like.'
				: 'Choose the look you like best.';
		}

		function fail(message) {
			els.error.textContent = message;
			els.error.hidden = false;
		}

		els.grid.addEventListener('change', function (event) {
			if (!event.target || event.target.name !== 'wizard_look') { return; }
			state.look = event.target.value;
			Array.prototype.forEach.call(els.grid.children, function (card) {
				card.classList.toggle('is-selected', card.getAttribute('data-look') === state.look);
			});
			syncControls();
		});

		els.ok.addEventListener('click', function () {
			state.accepted = true;
			els.changePanel.hidden = true;
			els.change.setAttribute('aria-expanded', 'false');
			renderSummary();
		});

		els.change.addEventListener('click', function () {
			var show = els.changePanel.hidden;
			els.changePanel.hidden = !show;
			els.change.setAttribute('aria-expanded', show ? 'true' : 'false');
			if (show) { syncControls(); els.color.focus(); }
		});

		function changed(key, value) {
			state.touched[key] = true;
			state[key] = value;
			state.accepted = false;
			renderSummary();
			renderGrid();
		}
		els.color.addEventListener('input', function () { changed('color', els.color.value.toLowerCase()); });
		els.cornerChoice.addEventListener('change', function () { changed('corners', els.cornerChoice.value); });
		els.fontChoice.addEventListener('change', function () { changed('font', els.fontChoice.value); });

		els.read.addEventListener('click', function () {
			var sampler = win.SiteStaffrSiteStyleSampler;
			var look = d.look || {};
			if (!sampler) { return; }
			els.read.disabled = true;
			els.note.textContent = 'Reading your home page...';
			var config = { ajax_url: d.ajaxUrl, nonce: d.lookNonce };
			var read = look.sameOrigin === false
				? sampler.serverSample(config, win.fetch.bind(win))
				: sampler.sample({ url: look.sampleUrl, fetch: win.fetch.bind(win), createFrame: function (url) { return sampler.realFrame(win, url); } });
			read.then(function (result) {
				els.read.disabled = false;
				if (!result || !result.ok) {
					var reason = result && result.reason;
					els.note.textContent = ((sampler.MESSAGES && sampler.MESSAGES[reason]) || 'We could not read your home page.') + ' We will use your Brand color.';
					return;
				}
				var found = result.style || {};
				// The same rules the server applies on save, so the preview never shows what it would drop.
				var radius = cleanRadius(found.radius);
				var color = isBrandLike(found.color) ? String(found.color).toLowerCase() : '';
				if (!color && !found.font && radius === null) {
					els.note.textContent = ((sampler.MESSAGES && sampler.MESSAGES.nothing_usable) || 'We could not read your home page.') + ' We will use your Brand color.';
					return;
				}
				state.style = {
					color: color, font: found.font || '', name: '',
					radius: radius,
					source: 'sampled', found: true, pending: false
				};
				state.style.name = String(state.style.font).split(',')[0].replace(/^[\s"']+|[\s"']+$/g, '');
				// "Like my site" corners follow the sample, as they follow the theme on the server.
				state.data.radii.site = siteRadius(radius);
				state.accepted = false;
				renderAll();
			});
		});

		function finishSkipped() { onDone(); }
		els.skip.addEventListener('click', finishSkipped);
		els.skipFailed.addEventListener('click', finishSkipped);

		els.use.addEventListener('click', function () {
			els.error.hidden = true;
			els.use.disabled = true;
			els.skip.disabled = true;
			var failure = function () {
				els.use.disabled = false;
				els.skip.disabled = false;
				fail(i18n.lookSaveFailed || 'We could not save your chat window. Please try again.');
			};

			// 1. The confirmed Match my site style (when the theme said anything).
			var style = styleBody(state);
			var first = style
				? post(Object.assign({ action: 'sitestaffr_save_site_style', nonce: d.lookNonce }, style))
				: Promise.resolve({ success: true });

			first.then(function (json) {
				if (!json || !json.success) { throw new Error('style'); }
				// 2. The look, the switch that turns the new panel on, and what the owner changed.
				var params = { action: 'sitestaffr_save_widget_section', nonce: d.lookNonce, section: 'chat' };
				var payload = savePayload(model, state);
				Object.keys(payload).forEach(function (key) { params['settings[' + key + ']'] = payload[key]; });
				return post(params);
			}).then(function (json) {
				if (!json || !json.success) { throw new Error('look'); }
				onDone();
			}).catch(failure);
		});

		/* Go: fetch the data, then draw. */
		post({ action: 'sitestaffr_wizard_look', nonce: doc.getElementById('sitestaffr_wizard_nonce').value })
			.then(function (json) {
				if (!json || !json.success || !json.data || !model || !panel.headerHtml) { throw new Error('read'); }
				var data = json.data;
				var style = data.style || {};
				state = {
					data: data,
					style: style,
					look: (data.looks.filter(function (look) { return look.name === data.suggested; })[0] || data.looks[0]).name,
					color: '', corners: 'site', font: 'site',
					touched: { color: false, corners: false, font: false },
					accepted: false
				};
				els.loading.hidden = true;
				els.body.hidden = false;
				renderAll();
			})
			.catch(function () {
				showLoadError(i18n.lookReadFailed || 'We could not read your site just now. You can skip this step.');
			});
	}

	return {
		radiusFor: radiusFor,
		cornersText: cornersText,
		brandFor: brandFor,
		settingsFor: settingsFor,
		savePayload: savePayload,
		styleBody: styleBody,
		isBrandLike: isBrandLike,
		previewConfig: previewConfig,
		previewAttrs: previewAttrs,
		previewHtml: previewHtml,
		// open(onDone) is what the wizard calls; openWith takes the window and data, so a test can hand it a fake.
		openWith: open,
		open: function (onDone) { open(window, window.sitestaffrWizardData, onDone); }
	};
}));
