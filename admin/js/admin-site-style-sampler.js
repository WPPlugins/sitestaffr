/**
 * Match my site, for classic and page-builder themes (#395).
 *
 * A block theme declares its brand in theme.json and the server reads it. A classic or
 * page-builder theme does not, so the OWNER'S browser looks at the real home page: an
 * off-screen same-origin iframe, the computed style of the first button (background, corner
 * radius) and the first heading (font), posted to the server as an unconfirmed sample. The
 * owner confirms it on screen; until then "From my site" does not use it.
 *
 * Never on a visitor's page load: this runs only in wp-admin, when the owner presses the
 * button. The page it reads can be unreachable (password-protected staging, maintenance mode,
 * a bot firewall, a blocked frame); each of those ends in a plain message and no saved style,
 * never an error, and the panel keeps the Brand color.
 *
 * The frame is sandboxed with `allow-same-origin` only: the page's scripts do not run, so
 * sampling loads no analytics and never starts the chat widget on the page it is reading.
 */
(function (root, factory) {
	'use strict';
	if (typeof module === 'object' && module.exports) {
		module.exports = factory();
	} else {
		root.SiteStaffrSiteStyleSampler = factory();
		if (root.document) {
			root.document.addEventListener('DOMContentLoaded', function () { root.SiteStaffrSiteStyleSampler.bind(root.document, root); });
		}
	}
}(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var BUTTONS = '.wp-block-button__link, .elementor-button, .et_pb_button, .fl-button, a.button, button[type=submit], .btn';
	var HEADINGS = 'h1, h2';
	var TIMEOUT_MS = 15000;
	var MAX_RADIUS = 48;

	var MESSAGES = {
		blocked: 'Your home page asked for a password or blocked this check, so we could not read it.',
		unavailable: 'Your home page did not load right now (maintenance mode or a server error).',
		not_found: 'We could not find your home page.',
		timeout: 'Your home page took too long to load.',
		network: 'We could not reach your home page from here.',
		nothing_found: 'We looked at your home page but found no button or heading to read.',
		nothing_usable: 'We read your home page but found nothing we can use (plain black or white is skipped).',
		cross_origin: 'Your home page is on a different address than this screen (http vs https, or www), so it was read from the server and may be less exact.',
		save_failed: 'We read your home page but could not save the result. Try again.'
	};

	/** "rgb(250, 128, 114)" or "rgba(…, 1)" as "#fa8072"; '' for transparent, translucent or anything else. */
	function rgbToHex(value) {
		var m = /^rgba?\(\s*(\d{1,3})[,\s]+(\d{1,3})[,\s]+(\d{1,3})\s*(?:[,/]\s*([\d.]+%?)\s*)?\)$/i.exec(String(value || '').trim());
		if (!m) { return ''; }
		var alpha = m[4] === undefined ? 1 : (m[4].slice(-1) === '%' ? parseFloat(m[4]) / 100 : parseFloat(m[4]));
		if (!(alpha >= 1)) { return ''; }
		var parts = [m[1], m[2], m[3]].map(Number);
		if (parts.some(function (n) { return n > 255; })) { return ''; }
		return '#' + parts.map(function (n) { return (n < 16 ? '0' : '') + n.toString(16); }).join('');
	}

	/** A computed corner radius as whole px (0 to 48); a percentage of 50 or more is a pill. */
	function radiusToPx(value) {
		var m = /^\s*([\d.]+)(px|%)?\s*$/.exec(String(value || ''));
		if (!m) { return null; }
		var n = parseFloat(m[1]);
		if (m[2] === '%') { return n >= 50 ? MAX_RADIUS : null; }
		return Math.min(MAX_RADIUS, Math.max(0, Math.round(n)));
	}

	/** A computed font-family list, trimmed; the server accepts only a safe stack. */
	function fontStack(value) {
		return String(value || '').replace(/\s+/g, ' ').trim();
	}

	/** Elements that name a call to action, in the order a theme or page builder is likely to use them. */
	var CTA = '.wp-block-button__link, .elementor-button, .et_pb_button, .fl-button, a.button, .btn';
	/** Where a button is chrome, not the site's brand: navigation, search, menu toggles. */
	var CHROME_ANCESTOR = 'nav, [role="navigation"], [role="search"], .search-form, .searchform, .wp-block-search, .wp-block-navigation';
	var CHROME_SELF = '.menu-toggle, .search-submit, .navbar-toggler, .wp-block-search__button, .wp-block-navigation__responsive-container-open';
	var HEADER = 'header, .site-header, #masthead';

	function isVisible(el, win) {
		var cs = win.getComputedStyle(el);
		if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) { return false; }
		if (typeof el.getBoundingClientRect === 'function') {
			var rect = el.getBoundingClientRect();
			if (rect && (rect.width <= 0 || rect.height <= 0)) { return false; }
		}
		return true;
	}

	function within(el, selector) {
		return typeof el.closest === 'function' && !!el.closest(selector);
	}

	function matches(el, selector) {
		return typeof el.matches === 'function' && el.matches(selector);
	}

	/**
	 * The buttons worth reading, best first: visible, not navigation or search chrome, call-to-action
	 * markup in the page body before the same in the header before any other button (a form submit).
	 */
	function rankButtons(doc, win) {
		var tiers = [[], [], []];
		Array.prototype.slice.call(doc.querySelectorAll(BUTTONS)).forEach(function (el) {
			if (!isVisible(el, win) || within(el, CHROME_ANCESTOR) || matches(el, CHROME_SELF)) { return; }
			var inHeader = within(el, HEADER);
			if (matches(el, CTA)) { tiers[inHeader ? 1 : 0].push(el); } else if (!inHeader) { tiers[2].push(el); }
		});
		return tiers[0].concat(tiers[1], tiers[2]);
	}

	/**
	 * What a loaded document says: the best visible call-to-action button with a solid
	 * background (or, failing that, the best button, for its corners) and the first heading's font.
	 *
	 * @param {Document} doc  The sampled page.
	 * @param {Window}   win  Its window (getComputedStyle).
	 * The body's font comes along as the text font (#820). Every page has one, so alone it finds nothing.
	 *
	 * @return {{color:string,font:string,text_font:string,radius:number|null,found:boolean}}
	 */
	function extract(doc, win) {
		var out = { color: '', font: '', text_font: '', radius: null, found: false };
		var buttons = rankButtons(doc, win);
		var chosen = null;
		var color = '';

		for (var i = 0; i < buttons.length; i++) {
			var hex = rgbToHex(win.getComputedStyle(buttons[i]).backgroundColor);
			if (hex) { chosen = buttons[i]; color = hex; break; }
		}
		if (!chosen && buttons.length) { chosen = buttons[0]; }

		if (chosen) {
			out.color = color;
			out.radius = radiusToPx(win.getComputedStyle(chosen).borderTopLeftRadius);
			out.found = true;
		}

		var heading = doc.querySelector(HEADINGS);
		if (heading) {
			out.font = fontStack(win.getComputedStyle(heading).fontFamily);
			out.found = out.found || out.font !== '';
		}

		if (doc.body) {
			out.text_font = fontStack(win.getComputedStyle(doc.body).fontFamily);
		}

		return out;
	}

	/**
	 * Why a loaded page is a wall rather than the owner's site, or ''. Structural evidence only:
	 * a password form, a firewall challenge's own markup, a maintenance plugin's body class or
	 * generator tag. A title alone never counts ("Coming Soon Bakery" is a business name).
	 */
	function wallReason(doc) {
		if (doc.querySelector('form[action*="postpass"], input[name="post_password"]')) { return 'blocked'; }
		if (doc.querySelector('#challenge-form, #cf-challenge-running, #cf-wrapper, .cf-browser-verification')) { return 'blocked'; }
		if (doc.querySelector('body[class*="maintenance"], body[class*="coming-soon"], body[class*="comingsoon"], body[class*="under-construction"], meta[name="generator"][content*="Coming Soon" i], meta[name="generator"][content*="Maintenance" i]')) { return 'unavailable'; }
		return '';
	}

	function statusReason(res) {
		if (res.redirected && /wp-login\.php|password|maintenance|coming-soon/i.test(res.url || '')) { return 'blocked'; }
		if (res.ok) { return ''; }
		if (res.status === 401 || res.status === 403) { return 'blocked'; }
		if (res.status === 404) { return 'not_found'; }
		return 'unavailable';
	}

	/**
	 * Sample the home page. Resolves, never rejects: `{ok:true, style}` or `{ok:false, reason}`.
	 *
	 * @param {Object}   opts
	 * @param {string}   opts.url           Same-origin home page URL.
	 * @param {Function} opts.fetch         fetch().
	 * @param {Function} opts.createFrame   (url) => { frame, ready: Promise<{doc, win}>, remove() }.
	 * @param {number}   [opts.timeoutMs]
	 */
	function sample(opts) {
		var timeoutMs = opts.timeoutMs || TIMEOUT_MS;
		var frame = null;

		function fail(reason) { return { ok: false, reason: reason }; }

		return Promise.resolve()
			.then(function () { return opts.fetch(opts.url, { credentials: 'same-origin' }); })
			.then(function (res) {
				var reason = statusReason(res);
				if (reason) { return fail(reason); }

				frame = opts.createFrame(opts.url);
				var timer;
				var timeout = new Promise(function (resolve) { timer = setTimeout(function () { resolve(null); }, timeoutMs); });
				return Promise.race([frame.ready, timeout]).then(function (loaded) {
					clearTimeout(timer);
					if (!loaded) { return fail('timeout'); }
					if (!loaded.doc) { return fail('blocked'); }

					var wall = wallReason(loaded.doc);
					if (wall) { return fail(wall); }

					var style = extract(loaded.doc, loaded.win);
					if (!style.found || (style.color === '' && style.font === '' && style.radius === null)) { return fail('nothing_found'); }

					return { ok: true, style: { color: style.color, font: style.font, text_font: style.text_font, radius: style.radius } };
				});
			})
			.catch(function (error) {
				return fail(error && error.name === 'SecurityError' ? 'blocked' : 'network');
			})
			.then(function (result) {
				if (frame) { try { frame.remove(); } catch (e) { /* already gone */ } }
				return result;
			});
	}

	/** The real frame: off-screen, sandboxed without scripts, resolving when it loads. */
	function realFrame(win, url) {
		var doc = win.document;
		var el = doc.createElement('iframe');
		el.setAttribute('aria-hidden', 'true');
		el.setAttribute('tabindex', '-1');
		el.setAttribute('sandbox', 'allow-same-origin');
		el.style.cssText = 'position:absolute;left:-10000px;top:0;width:1280px;height:800px;border:0;visibility:hidden;';
		var ready = new Promise(function (resolve) {
			el.addEventListener('load', function () {
				try { resolve({ doc: el.contentDocument, win: el.contentWindow }); } catch (e) { resolve({ doc: null, win: null }); }
			});
			el.addEventListener('error', function () { resolve({ doc: null, win: null }); });
		});
		el.src = url;
		doc.body.appendChild(el);
		return { ready: ready, remove: function () { if (el.parentNode) { el.parentNode.removeChild(el); } } };
	}

	/** What the server answered, or why the owner's screen should say it failed. */
	function reply(fetchFn, config, body, fallbackReason) {
		return fetchFn(config.ajax_url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) { return res.json(); })
			.then(function (json) {
				if (!json || !json.success) { return { ok: false, reason: fallbackReason }; }
				var data = json.data || {};
				if (data.ok === false) { return { ok: false, reason: data.reason || fallbackReason }; }
				if (data.empty) { return { ok: false, reason: 'nothing_usable' }; }
				return { ok: true, style: data.style || {}, brand: data.brand || '' };
			})
			.catch(function () { return { ok: false, reason: fallbackReason }; });
	}

	/**
	 * Post a style to the server (nonce + capability are checked there). An unconfirmed style
	 * waits as pending; a confirmed one becomes the site's. A style the server found nothing
	 * usable in comes back as `nothing_usable`, never as something to confirm.
	 */
	function save(config, fetchFn, style, confirmed) {
		var body = new URLSearchParams();
		body.set('action', 'sitestaffr_save_site_style');
		body.set('nonce', config.nonce);
		body.set('color', style.color || '');
		body.set('font', style.font || '');
		body.set('text_font', style.text_font || '');
		body.set('radius', style.radius === null || style.radius === undefined ? '' : String(style.radius));
		body.set('source', 'sampled');
		body.set('confirmed', confirmed ? '1' : '0');

		return reply(fetchFn, config, body, 'save_failed');
	}

	/** The owner cancelled the pending sample: drop it and keep the current style. */
	function discard(config, fetchFn) {
		var body = new URLSearchParams();
		body.set('action', 'sitestaffr_save_site_style');
		body.set('nonce', config.nonce);
		body.set('discard', '1');

		return reply(fetchFn, config, body, 'save_failed');
	}

	/** Ask the server to read the home page, for a site whose home page the browser cannot read (a different origin). */
	function serverSample(config, fetchFn) {
		var body = new URLSearchParams();
		body.set('action', 'sitestaffr_sample_site_style');
		body.set('nonce', config.nonce);

		return reply(fetchFn, config, body, 'network');
	}

	/** Tell the open screen the site's brand changed, so its picker and preview stop showing the old one. */
	function announce(doc, win, brand) {
		doc.dispatchEvent(new win.CustomEvent('sitestaffr:site-style-changed', { detail: { brand: brand } }));
	}

	function describe(style, messages) {
		var parts = [];
		if (style.color) { parts.push(messages.color + ' ' + style.color); }
		if (style.font) { parts.push(messages.font + ' ' + style.font); }
		if (style.text_font && style.text_font !== style.font && messages.text_font) { parts.push(messages.text_font + ' ' + style.text_font); }
		if (style.radius !== null && style.radius !== undefined) { parts.push(messages.corners + ' ' + style.radius + 'px'); }
		return parts.join(', ');
	}

	/**
	 * Wire the owner's buttons: `[data-site-style-sample]` reads the page, `[data-site-style-confirm]`
	 * (Looks right) makes the read style the site's, `[data-site-style-cancel]` drops it,
	 * `[data-site-style-status]` says what happened. The current style stays in use until the owner
	 * confirms a new one.
	 */
	function bind(doc, win) {
		var config = win.sitestaffr_site_style;
		var button = doc.querySelector('[data-site-style-sample]');
		if (!config || !button) { return; }

		var status = doc.querySelector('[data-site-style-status]');
		var confirm = doc.querySelector('[data-site-style-confirm]');
		var cancel = doc.querySelector('[data-site-style-cancel]');
		var labels = config.labels || {};
		var messages = Object.assign({}, MESSAGES, config.messages || {});
		var fetchFn = win.fetch.bind(win);
		var pending = null;

		// A sample taken earlier and not confirmed yet comes with the page.
		if (confirm && confirm.getAttribute('data-site-style-pending')) {
			try { pending = JSON.parse(confirm.getAttribute('data-site-style-pending')); } catch (e) { pending = null; }
		}

		function say(text) { if (status) { status.textContent = text; } }
		function offer(show) {
			if (confirm) { confirm.hidden = !show; }
			if (cancel) { cancel.hidden = !show; }
		}

		button.addEventListener('click', function () {
			button.disabled = true;
			offer(false);
			say(labels.reading || 'Reading your home page...');

			var read = config.same_origin === false
				? serverSample(config, fetchFn)
				: sample({ url: config.sample_url, fetch: fetchFn, createFrame: function (url) { return realFrame(win, url); } })
					.then(function (result) { return result.ok ? save(config, fetchFn, result.style, false) : result; });

			read.then(function (result) {
				button.disabled = false;
				if (!result.ok) {
					pending = null;
					var why = messages[result.reason] || messages.network;
					if (config.same_origin === false && messages.cross_origin) { why += ' ' + messages.cross_origin; }
					say(why + ' ' + (labels.fallback || 'Your Brand color is used until you pick one.'));
					return;
				}
				pending = result.style;
				say((labels.found || 'We found:') + ' ' + describe(pending, labels) + '.' + (config.same_origin === false && messages.cross_origin ? ' ' + messages.cross_origin : ''));
				offer(true);
			});
		});

		if (confirm) {
			confirm.addEventListener('click', function () {
				if (!pending) { return; }
				confirm.disabled = true;
				save(config, fetchFn, pending, true).then(function (result) {
					confirm.disabled = false;
					if (!result.ok) { say(messages[result.reason] || messages.save_failed); if (result.reason === 'nothing_usable') { offer(false); } return; }
					pending = null;
					offer(false);
					say((labels.using || 'Using your site:') + ' ' + describe(result.style, labels) + '.');
					if (result.brand) { announce(doc, win, result.brand); }
				});
			});
		}

		if (cancel) {
			cancel.addEventListener('click', function () {
				pending = null;
				offer(false);
				say(labels.cancelled || 'Kept your current look.');
				discard(config, fetchFn);
			});
		}
	}

	return {
		rgbToHex: rgbToHex,
		radiusToPx: radiusToPx,
		extract: extract,
		sample: sample,
		realFrame: realFrame,
		save: save,
		discard: discard,
		serverSample: serverSample,
		announce: announce,
		bind: bind,
		MESSAGES: MESSAGES
	};
}));
