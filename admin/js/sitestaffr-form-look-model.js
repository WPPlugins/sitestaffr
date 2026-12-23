/**
 * Forms on a page (#466, Task 19): the arithmetic behind the Look dialog's styles, with no DOM in
 * it so `node --test` can run it. It mirrors the chat window's looks (SiteStaffrPanel.model in
 * public/js/sitestaffr-panel.js): a style writes only the style keys, the owner's own choices are
 * the kept keys, and "N changes" is the style keys that differ from the style.
 *
 * The style table, the style keys and the kept keys are not written here. PHP owns them
 * (SiteStaffr_Forms::LOOK_STYLES, LOOK_STYLE_KEYS, LOOK_KEPT_KEYS) and localizes them as `cfg`:
 * { styles: { simple: { fields: 'boxed', ... } }, styleKeys: [...], keptKeys: [...] }.
 */
(function (root) {
	'use strict';

	var COLOR_KEYS = ['background', 'text', 'label', 'line', 'button_text'];
	var FALLBACK_STYLE = 'simple';

	/** '#rgb' or '#rrggbb' in any case becomes '#rrggbb' in lowercase; anything else is ''. */
	function normalizeHex(value) {
		var color = String(value === undefined || value === null ? '' : value).trim().toLowerCase();
		var short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(color);
		if (short) {
			return '#' + short[1] + short[1] + short[2] + short[2] + short[3] + short[3];
		}
		return /^#[0-9a-f]{6}$/.test(color) ? color : '';
	}

	/** WCAG relative luminance of a hex color, 0 (black) to 1 (white); -1 for a value that is not a color. */
	function luminance(hex) {
		var color = normalizeHex(hex);
		if (!color) {
			return -1;
		}
		var channels = [1, 3, 5].map(function (at) {
			var c = parseInt(color.substr(at, 2), 16) / 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
		});
		return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
	}

	/**
	 * Light or Dark for a background color: dark when white text reads better on it than black
	 * (luminance under about 0.18, where the two contrasts are equal). '' when it is not a color.
	 */
	function modeForColor(hex) {
		var l = luminance(hex);
		if (l < 0) {
			return '';
		}
		return l < 0.179 ? 'dark' : 'light';
	}

	function styleName(cfg, look) {
		return look && cfg.styles[look.style] ? look.style : FALLBACK_STYLE;
	}

	function same(a, b) {
		return String(a) === String(b);
	}

	/**
	 * A look with every key present: what is stored, and where something is missing the starting
	 * style's value (Simple, which is also what a form saved before styles existed has).
	 */
	function complete(cfg, stored) {
		stored = stored || {};
		var name = styleName(cfg, stored);
		var base = cfg.styles[name] || {};
		var look = {
			style: name,
			background: stored.background === 'dark' ? 'dark' : 'light',
			button_color: normalizeHex(stored.button_color),
			button_text: typeof stored.button_text === 'string' ? stored.button_text : '',
			custom_css: typeof stored.custom_css === 'string' ? stored.custom_css : '',
			colors: {}
		};
		cfg.styleKeys.forEach(function (key) {
			look[key] = stored[key] === undefined || stored[key] === null || stored[key] === '' ? base[key] : stored[key];
		});
		look.button_wide = look.button_wide === true || look.button_wide === 'true' || look.button_wide === 1 || look.button_wide === '1';
		var colors = stored.colors && typeof stored.colors === 'object' ? stored.colors : {};
		COLOR_KEYS.forEach(function (key) {
			look.colors[key] = normalizeHex(colors[key]);
		});
		return look;
	}

	function copy(look) {
		var next = {};
		Object.keys(look).forEach(function (key) {
			next[key] = look[key];
		});
		next.colors = {};
		COLOR_KEYS.forEach(function (key) {
			next.colors[key] = (look.colors && look.colors[key]) || '';
		});
		return next;
	}

	/** The owner's changes from the style ("N changes from <style>"): the style keys that differ, in order. */
	function changes(cfg, look) {
		var table = cfg.styles[styleName(cfg, look)];
		return cfg.styleKeys.filter(function (key) {
			return !same(look[key], table[key]);
		});
	}

	/**
	 * Choose a style: its values replace the style keys and nothing else. The kept keys (background,
	 * colors, button color, button text, custom CSS) stay as they are.
	 */
	function switchStyle(cfg, look, name) {
		var next = copy(look);
		if (!cfg.styles[name]) {
			return next;
		}
		cfg.styleKeys.forEach(function (key) {
			next[key] = cfg.styles[name][key];
		});
		next.style = name;
		return next;
	}

	/** Back to <style>: the style's values again; the owner's own choices stay. */
	function backToStyle(cfg, look) {
		return switchStyle(cfg, look, styleName(cfg, look));
	}

	function setControl(look, key, value) {
		var next = copy(look);
		next[key] = value;
		return next;
	}

	/**
	 * Set one optional color ('' puts it back to the default). A background color also sets Light or
	 * Dark from its luminance; the owner can still change that choice afterwards.
	 */
	function setColor(look, key, hex) {
		var next = copy(look);
		var color = normalizeHex(hex);
		next.colors[key] = color;
		if ('background' === key && color) {
			next.background = modeForColor(color);
		}
		return next;
	}

	/** What is saved: every look key, colors included (SiteStaffr_Forms::sanitize_look() cleans it). */
	function payload(cfg, look) {
		var out = {
			style: styleName(cfg, look),
			background: look.background === 'dark' ? 'dark' : 'light',
			button_color: normalizeHex(look.button_color),
			button_text: String(look.button_text || '').trim(),
			custom_css: String(look.custom_css || ''),
			colors: {}
		};
		cfg.styleKeys.forEach(function (key) {
			out[key] = key === 'button_wide' ? look[key] === true : look[key];
		});
		COLOR_KEYS.forEach(function (key) {
			out.colors[key] = normalizeHex(look.colors && look.colors[key]);
		});
		return out;
	}

	/** Black or white text for a fill, whichever reads better on it (the same midpoint as modeForColor). */
	function inkFor(hex) {
		return luminance(hex) > 0.179 ? '#000000' : '#ffffff';
	}

	/** Fill %s, %1$s, %2$s ... in a translated string; a missing argument prints nothing. */
	function fill(text, args) {
		var next = 0;
		return String(text === undefined || text === null ? '' : text).replace(/%(\d+\$)?s/g, function (match, position) {
			var at = position ? parseInt(position, 10) - 1 : next++;
			return args[at] === undefined ? '' : String(args[at]);
		});
	}

	/**
	 * Fine-tune's summary: "Same as Refined", "1 change from Refined" or "N changes from Refined", and
	 * the "Back to Refined" link, which shows only while there is something to go back from.
	 * `texts` is { none, one, many, back }, the translated patterns.
	 */
	function foldSummary(texts, count, name) {
		var line = 0 === count ? fill(texts.none, [name]) : (1 === count ? fill(texts.one, [name]) : fill(texts.many, [count, name]));
		return { count: line, back: fill(texts.back, [name]), showBack: count > 0 };
	}

	/**
	 * What the inline question says before another style replaces the owner's changes.
	 * `texts` is { one, many, stay }: "Switch to %1$s? Your change to %2$s will be replaced." and so on.
	 */
	function switchText(texts, count, from, to) {
		var lead = 1 === count ? fill(texts.one, [to, from]) : fill(texts.many, [to, from, count]);
		return lead + ' ' + fill(texts.stay, []);
	}

	var model = {
		COLOR_KEYS: COLOR_KEYS,
		normalizeHex: normalizeHex,
		luminance: luminance,
		modeForColor: modeForColor,
		styleName: styleName,
		complete: complete,
		changes: changes,
		switchStyle: switchStyle,
		backToStyle: backToStyle,
		setControl: setControl,
		setColor: setColor,
		inkFor: inkFor,
		fill: fill,
		foldSummary: foldSummary,
		switchText: switchText,
		payload: payload
	};

	root.SiteStaffrFormLook = model;
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = model;
	}
}(typeof window !== 'undefined' ? window : this));
