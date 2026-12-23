/**
 * Forms on a page (#466): checks answers, posts them, shows the thank-you state.
 * The checks mirror SiteStaffr_Form_Submissions::validate(); the server is the authority and
 * its messages are printed into each field (data-msg-*), so both say the same words.
 * Defines window.SiteStaffrForm without touching the DOM, so it can be unit tested.
 */
(function (root) {
	'use strict';

	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function check(spec, value) {
		var v = String(value === null || value === undefined ? '' : value).trim();
		if (!v) {
			return spec.required ? 'required' : '';
		}
		if (Array.from(v).length > spec.max) {
			return 'too_long';
		}
		switch (spec.validate) {
			case 'email':
				return EMAIL.test(v) ? '' : 'invalid';
			case 'phone':
				var digits = (v.match(/\d/g) || []).length;
				return digits >= 7 && digits <= 15 ? '' : 'invalid';
			case 'url':
				return !/\s/.test(v) && /^(https?:\/\/)?[^\s\/?#]+\.[^\s\/?#]+/i.test(v) ? '' : 'invalid';
			case 'number':
				var n = v.replace(/[,\s]/g, '');
				return n !== '' && isFinite(Number(n)) ? '' : 'invalid';
			case 'choice':
				return !spec.options || !spec.options.length || spec.options.indexOf(v) !== -1 ? '' : 'invalid';
		}
		return '';
	}

	function config() {
		return root.sitestaffrFormConfig || { endpoint: '', provider: 'none', siteKey: '', action: 'sitestaffr_form', messages: {} };
	}

	function controlsOf(field) {
		return field.querySelectorAll('input, select, textarea');
	}

	function valueOf(field) {
		var controls = controlsOf(field);
		if (controls.length && controls[0].type === 'checkbox') {
			if (controls[0].checked) {
				return controls[0].value;
			}
			return field.getAttribute('data-required') === '1' ? '' : 'No';
		}
		if (controls.length && controls[0].type === 'radio') {
			for (var i = 0; i < controls.length; i++) {
				if (controls[i].checked) {
					return controls[i].value;
				}
			}
			return '';
		}
		return controls.length ? controls[0].value : '';
	}

	function specOf(field) {
		var options = [];
		var controls = controlsOf(field);
		for (var i = 0; i < controls.length; i++) {
			if (controls[i].type === 'radio') {
				options.push(controls[i].value);
			} else if (controls[i].tagName === 'SELECT') {
				for (var j = 0; j < controls[i].options.length; j++) {
					if (controls[i].options[j].value !== '') {
						options.push(controls[i].options[j].value);
					}
				}
			}
		}
		return {
			validate: field.getAttribute('data-validate') || 'text',
			required: field.getAttribute('data-required') === '1',
			max: parseInt(field.getAttribute('data-max'), 10) || 500,
			options: options
		};
	}

	function showError(field, message) {
		var controls = controlsOf(field);
		var error = field.querySelector('.sitestaffr-form__error');
		var id = (controls[0] && controls[0].id ? controls[0].id : field.getAttribute('data-key')) + '-error';
		if (!message) {
			field.classList.remove('is-invalid');
			if (error) {
				error.parentNode.removeChild(error);
			}
			for (var i = 0; i < controls.length; i++) {
				controls[i].removeAttribute('aria-invalid');
				controls[i].removeAttribute('aria-describedby');
			}
			return;
		}
		if (!error) {
			error = field.ownerDocument.createElement('p');
			error.className = 'sitestaffr-form__error';
			error.id = id;
			field.appendChild(error);
		}
		error.textContent = message;
		field.classList.add('is-invalid');
		for (var k = 0; k < controls.length; k++) {
			controls[k].setAttribute('aria-invalid', 'true');
			controls[k].setAttribute('aria-describedby', id);
		}
	}

	function validateField(field) {
		var result = check(specOf(field), valueOf(field));
		var keyName = { required: 'data-msg-required', invalid: 'data-msg-invalid', too_long: 'data-msg-too-long' }[result];
		showError(field, result ? field.getAttribute(keyName) : '');
		return !result;
	}

	function syncFilled(field) {
		field.classList.toggle('is-filled', valueOf(field) !== '');
	}

	function init(form) {
		if (!form || form.getAttribute('data-ready') === '1') {
			return;
		}
		form.setAttribute('data-ready', '1');

		var started = Date.now();
		var fields = form.querySelectorAll('.sitestaffr-form__field');
		var alertBox = form.querySelector('.sitestaffr-form__alert');
		var button = form.querySelector('.sitestaffr-form__submit');
		var body = form.querySelector('.sitestaffr-form__body');
		var thanks = form.querySelector('.sitestaffr-form__thanks');
		var preview = form.getAttribute('data-preview') === '1';
		var provider = form.getAttribute('data-provider') || 'none';
		var cfg = config();
		var turnstileId = null;
		var reported = false;
		// #693: the server turned down this page's post without a reCAPTCHA token, so another try
		// without one would only be turned down again.
		var fallbackRefused = false;

		// The check could not load. Tell the site once per page view (it only counts one for the
		// owner's Spam protection card), and never let it get in the visitor's way. It names the
		// check this page carries, so a page cached before a change is not counted (#775).
		function reportFailed() {
			if (reported || !cfg.failed || !root.fetch) {
				return;
			}
			reported = true;
			try {
				var sent = root.fetch(cfg.failed, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					credentials: 'same-origin',
					keepalive: true,
					body: JSON.stringify({
						form_key: form.getAttribute('data-form-key'),
						check_provider: provider,
						check_site_key: cfg.siteKey || ''
					})
				});
				if (sent && sent.then) {
					sent.then(function () {}, function () {});
				}
			} catch (e) {}
		}

		function setAlert(message) {
			if (!alertBox) {
				return;
			}
			alertBox.textContent = message || '';
			if (message) {
				alertBox.removeAttribute('hidden');
			} else {
				alertBox.setAttribute('hidden', 'hidden');
			}
		}

		function showThanks() {
			body.setAttribute('hidden', 'hidden');
			thanks.removeAttribute('hidden');
			thanks.focus();
		}

		function renderTurnstile(tries) {
			var box = form.querySelector('.sitestaffr-form__check');
			if (!box || turnstileId !== null) {
				return;
			}
			if (root.turnstile && root.turnstile.render) {
				turnstileId = root.turnstile.render(box, { sitekey: cfg.siteKey, action: cfg.action });
			} else if (tries < 50) {
				setTimeout(function () { renderTurnstile(tries + 1); }, 200);
			}
		}

		// No token means no post: the route would answer "bot" (403), tell the visitor to refresh
		// (losing their answers) and charge them a rate-limit slot. Say what to do and let them retry.
		// Never resets Turnstile: no token was spent, and a reset would restart a challenge that may
		// still be solving. "failed" is true when the check itself could not load.
		function noToken(failed) {
			var messages = cfg.messages || {};
			if (failed) {
				reportFailed();
				setAlert(messages.check_failed || "We couldn't load the spam check. Please try again in a moment.");
			} else {
				setAlert(messages.check || 'Please complete the check above, then send again.');
			}
			button.removeAttribute('disabled');
		}

		function withToken(done) {
			if (preview || provider === 'none') {
				done('');
				return;
			}
			if (provider === 'turnstile') {
				var response = '';
				try {
					response = root.turnstile && turnstileId !== null ? root.turnstile.getResponse(turnstileId) || '' : '';
				} catch (e) {
					response = '';
				}
				if (response) {
					done(response);
				} else {
					noToken(!root.turnstile || turnstileId === null);
				}
				return;
			}
			if (provider === 'recaptcha') {
				var settled = false;
				var settle = function (token) {
					if (settled) {
						return;
					}
					settled = true;
					if (token) {
						done(token, false);
					} else if (fallbackRefused) {
						noToken(true);
					} else {
						// reCAPTCHA could not load or give a token (a key Google will not run on this
						// site, a blocked script). Send anyway and say so: the server keeps the lead as
						// Not verified while the keys have never worked here, and refuses it otherwise.
						// Reported either way: a kept lead is how a wrong site key shows up on the
						// Settings card (#775).
						done('', true);
						reportFailed();
					}
				};
				if (!(root.grecaptcha && root.grecaptcha.ready && root.grecaptcha.execute)) {
					settle('');
					return;
				}
				// A ready/execute that never settles must not leave the button stuck.
				setTimeout(function () { settle(''); }, 10000);
				try {
					root.grecaptcha.ready(function () {
						try {
							root.grecaptcha.execute(cfg.siteKey, { action: cfg.action }).then(settle, function () { settle(''); });
						} catch (e) {
							settle('');
						}
					});
				} catch (e) {
					settle('');
				}
				return;
			}
			done('');
		}

		function answers() {
			var out = {};
			for (var i = 0; i < fields.length; i++) {
				out[fields[i].getAttribute('data-key')] = valueOf(fields[i]);
			}
			return out;
		}

		function finish() {
			button.removeAttribute('disabled');
			if (provider === 'turnstile' && root.turnstile && turnstileId !== null) {
				root.turnstile.reset(turnstileId);
			}
		}

		function send(token, checkFailed) {
			var hp = form.querySelector('[name="sitestaffr_hp"]');
			var payload = {
				form_key: form.getAttribute('data-form-key'),
				answers: answers(),
				page_url: root.location ? root.location.href : '',
				page_lang: form.getAttribute('data-lang') || '',
				elapsed_ms: Date.now() - started,
				sitestaffr_hp: hp ? hp.value : '',
				token: token,
				// The check this page was rendered with: a page from an old cache may carry another one.
				check_provider: provider,
				check_site_key: provider === 'none' ? '' : (cfg.siteKey || ''),
				check_failed: checkFailed === true
			};
			var request;
			try {
				request = root.fetch(cfg.endpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					credentials: 'same-origin',
					body: JSON.stringify(payload)
				});
			} catch (e) {
				// Some privacy wrappers throw instead of rejecting; the button must not stay stuck.
				setAlert(cfg.messages.network || cfg.messages.generic);
				finish();
				return;
			}
			request.then(function (response) {
				return response.json().then(function (data) { return data; }, function () { return {}; });
			}).then(function (data) {
				if (data && data.ok) {
					showThanks();
					return;
				}
				if (checkFailed === true && data && data.code === 'bot') {
					fallbackRefused = true;
					noToken(true);
					return;
				}
				if (data && data.errors) {
					var firstWithError = null;
					for (var i = 0; i < fields.length; i++) {
						var key = fields[i].getAttribute('data-key');
						showError(fields[i], data.errors[key] || '');
						if (data.errors[key] && !firstWithError) {
							firstWithError = fields[i];
						}
					}
					if (firstWithError) {
						var errored = controlsOf(firstWithError)[0];
						if (errored) {
							errored.focus();
						}
					}
				}
				setAlert((data && data.message) || cfg.messages.generic);
				finish();
			}, function () {
				setAlert(cfg.messages.network || cfg.messages.generic);
				finish();
			});
		}

		for (var i = 0; i < fields.length; i++) {
			(function (field) {
				syncFilled(field);
				field.addEventListener('input', function () { syncFilled(field); });
				field.addEventListener('change', function () {
					syncFilled(field);
					if (field.classList.contains('is-invalid')) {
						validateField(field);
					}
				});
				field.addEventListener('focusout', function (event) {
					if (!field.contains(event.relatedTarget)) {
						validateField(field);
					}
				});
			})(fields[i]);
		}

		if (provider === 'turnstile' && !preview) {
			renderTurnstile(0);
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			setAlert('');
			var first = null;
			for (var i = 0; i < fields.length; i++) {
				if (!validateField(fields[i]) && !first) {
					first = fields[i];
				}
			}
			if (first) {
				var control = controlsOf(first)[0];
				if (control) {
					control.focus();
				}
				return;
			}
			if (preview) {
				showThanks();
				return;
			}
			button.setAttribute('disabled', 'disabled');
			withToken(send);
		});
	}

	function initAll(scope) {
		var forms = (scope || root.document).querySelectorAll('form.sitestaffr-form');
		for (var i = 0; i < forms.length; i++) {
			init(forms[i]);
		}
	}

	root.SiteStaffrForm = { check: check, value: valueOf, init: init, initAll: initAll };

	if (root.document) {
		if (root.document.readyState === 'loading') {
			root.document.addEventListener('DOMContentLoaded', function () { initAll(root.document); });
		} else {
			initAll(root.document);
		}
	}
})(typeof window !== 'undefined' ? window : this);
