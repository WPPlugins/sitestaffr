/**
 * "Set your time zone" (#696): offers the owner's browser time zone as one button, and saves it as the
 * site's time zone. The notice (admin/views/partials/timezone-notice.php) carries the AJAX URL, nonce
 * and words as data attributes.
 *
 * The button stays hidden when the browser has no named zone, or reports UTC itself: then only the
 * link to Settings > General is offered.
 */
(function () {
	'use strict';

	/** "America/New_York" to "New York"; "America/Argentina/Buenos_Aires" to "Buenos Aires". */
	function cityOf(zone) {
		const parts = String(zone || '').split('/');
		return parts[parts.length - 1].replace(/_/g, ' ');
	}

	/** The browser's named zone, or '' when there is none worth offering. */
	function browserZone() {
		let zone = '';
		try {
			zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
		} catch (e) {
			return '';
		}
		// "UTC", "Etc/UTC", "Etc/GMT+5": the clock the owner is being asked to replace, or no place at all.
		if (zone.indexOf('/') === -1 || zone.indexOf('Etc/') === 0) return '';
		return zone;
	}

	function init(notice) {
		const zone = browserZone();
		const button = notice.querySelector('.sitestaffr-tz-use');
		const status = notice.querySelector('.sitestaffr-tz-status');
		if (!zone || !button) return;

		button.textContent = String(notice.dataset.useLabel || 'Use %s time').replace('%s', cityOf(zone));
		button.hidden = false;

		button.addEventListener('click', function () {
			button.disabled = true;
			status.textContent = notice.dataset.savingLabel || '';
			const body = new URLSearchParams({ action: 'sitestaffr_set_site_timezone', nonce: notice.dataset.nonce || '', zone: zone });
			fetch(notice.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) throw new Error('not saved');
					notice.classList.add('is-done');
					notice.querySelector('p').textContent = res.data.message;
					notice.querySelector('.sitestaffr-tz-actions').hidden = true;
					status.textContent = '';
				})
				.catch(function () {
					button.disabled = false;
					status.textContent = notice.dataset.errorLabel || '';
				});
		});
	}

	function start() {
		document.querySelectorAll('[data-sitestaffr-tz-notice]').forEach(init);
	}

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = { cityOf, browserZone };
	} else if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
