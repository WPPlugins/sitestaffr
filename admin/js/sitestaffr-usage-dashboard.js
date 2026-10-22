(function($) {
	'use strict';

	/*
	 * Usage & Billing (plugin #483, mockup 2-rev1). The cycle arrows are plain links, so the
	 * page and every window it owns are rendered together for the cycle on screen.
	 *
	 * Display only: the prorated price of a plan move is the middleware's upgrade preview,
	 * shown as it comes back. Nothing here works a price out.
	 */

	var config = window.sitestaffrUsageDashboard || {};

	// Copy the shareable analytics report link.
	$(document).on('click', '.sitestaffr-copy-report-link', function() {
		var $btn = $(this);
		var url = String($btn.data('report-url') || '');
		if (!url || !navigator.clipboard) {
			return;
		}
		navigator.clipboard.writeText(url).then(function() {
			var original = $btn.html();
			$btn.text($btn.data('copied-label') || 'Link copied');
			setTimeout(function() { $btn.html(original); }, 1500);
		}).catch(function() {});
	});

	function dollarsFromCents(cents) {
		var n = parseInt(cents, 10);
		return Number.isFinite(n) ? '$' + (n / 100).toFixed(2) : '';
	}

	function wholeDollars(cents) {
		var n = parseInt(cents, 10);
		if (!Number.isFinite(n)) {
			return '';
		}
		return n % 100 === 0 ? '$' + (n / 100) : dollarsFromCents(n);
	}

	// ====================================================================
	// Choose a plan (trial, Free, canceled)
	// ====================================================================

	var chooserEl = document.getElementById('sitestaffr-plan-chooser');
	var chooser = chooserEl && window.SiteStaffrModal ? window.SiteStaffrModal.enhance(chooserEl, {}) : null;

	$(document).on('click', '[data-open-plan-chooser]', function(e) {
		e.preventDefault();
		if (chooser) {
			chooser.open();
		}
	});

	// The Free notice and the old "upgrade" links land on #purchase-minutes.
	if (chooser && window.location.hash === '#purchase-minutes') {
		chooser.open();
	}

	// ====================================================================
	// Move up a plan
	// ====================================================================

	var $move = $('.sitestaffr-kv-move').first();
	var $upgradeModal = $('#sitestaffr-upgrade-modal');
	var preview = null;

	// fresh: the window asks again every time it opens, because checkout prices the credit at
	// the moment of the click; a price fetched when the page loaded can be days old.
	function fetchPreview(fresh) {
		if (preview && !fresh) {
			return preview;
		}
		preview = $.post(config.ajaxUrl, {
			action: 'sitestaffr_preview_upgrade',
			nonce: config.upgradeNonce,
			plan_name: String($move.data('plan') || '')
		}).then(function(response) {
			if (!response || !response.success || !response.data) {
				var message = (response && response.data && response.data.message) ? response.data.message : 'Could not get today\'s price. Please try again.';
				return $.Deferred().reject(message).promise();
			}
			return response.data;
		}, function() {
			return $.Deferred().reject('Could not reach the server. Please check your connection and try again.').promise();
		});
		// A failed preview is asked again next time.
		preview.fail(function() { preview = null; });
		return preview;
	}

	// The amounts the preview returns, as the page and the window say them.
	function moveAmounts(data) {
		var due = (typeof data.proration_amount === 'number') ? data.proration_amount : parseInt(data.proration_amount, 10);
		var term = (typeof data.next_renewal_amount === 'number') ? data.next_renewal_amount : parseInt(data.next_renewal_amount, 10);
		if (!Number.isFinite(due) || !Number.isFinite(term)) {
			return null;
		}
		// The term follows the interval being bought (#492): a yearly amount said "a month" reads
		// as a tenfold price.
		var per = data.billing_interval === 'year' ? ' a year' : ' a month';
		return { due: due, term: term, credit: Math.max(0, term - due), per: per };
	}

	function fillMoveCard(data) {
		var a = moveAmounts(data);
		if (!a) {
			return;
		}
		var label = String($move.data('plan-label') || '');
		var current = String($move.data('current-label') || '');
		var renews = String($move.data('renews') || '');
		$move.find('[data-move-price]').text(dollarsFromCents(a.due) + ' today, then ' + wholeDollars(a.term) + a.per);
		var credit = a.credit > 0
			? dollarsFromCents(a.due) + ' is ' + label + '\'s ' + wholeDollars(a.term) + ' less ' + dollarsFromCents(a.credit) + ' for the ' + current + ' days you have not used.'
			: dollarsFromCents(a.due) + ' is ' + label + '\'s price for its first ' + (data.billing_interval === 'year' ? 'year.' : 'month.');
		$move.find('[data-move-credit] span').text(credit + (renews ? ' Renews ' + renews : ''));
	}

	if ($move.length && config.ajaxUrl && config.upgradeNonce) {
		fetchPreview().done(fillMoveCard);
	}

	var upgradeController = $upgradeModal.length && window.SiteStaffrModal
		? window.SiteStaffrModal.enhance($upgradeModal[0], {})
		: null;

	function showUpgradeError(message) {
		$('#sitestaffr-upgrade-loading').hide();
		$('#sitestaffr-upgrade-preview').hide();
		$('#sitestaffr-upgrade-footer').hide();
		$('#sitestaffr-upgrade-processing').hide();
		$('#sitestaffr-upgrade-error-message').text(message);
		$('#sitestaffr-upgrade-error').show();
	}

	function fillUpgradeModal(data) {
		var a = moveAmounts(data);
		if (!a) {
			showUpgradeError('Could not get today\'s price. Please try again.');
			return;
		}
		var label = String($move.data('plan-label') || '');
		var current = String($move.data('current-label') || '');
		var minutes = parseInt($move.data('plan-minutes'), 10) || 0;
		var addon = parseInt($move.data('addon'), 10) || 0;
		var renews = String($move.data('renews') || '');
		var day = String($move.data('billing-day') || '');
		var range = String($move.data('credit-range') || '');
		var pace = parseInt($move.data('month-pace'), 10) || 0;

		// One renewal date: the new plan starts today, so the billing date moves to today's (#480).
		var lead = label + ' starts today with ' + minutes + ' voice minutes';
		lead += addon > 0 ? ', and your ' + addon + ' add-on minutes stay.' : '.';
		if (day) {
			lead += ' Your billing date moves to the ' + day + '.';
		}
		$('#sitestaffr-upgrade-lead').text(lead);
		$('#sitestaffr-upgrade-first-label').text(label + (data.billing_interval === 'year' ? ', first year' : ', first month'));
		$('#sitestaffr-upgrade-first').text(dollarsFromCents(a.term));
		$('#sitestaffr-upgrade-credit-row').toggle(a.credit > 0);
		$('#sitestaffr-upgrade-credit-label').text('Credit for unused ' + current + ' days' + (range ? ', ' + range : ''));
		$('#sitestaffr-upgrade-credit').text('−' + dollarsFromCents(a.credit));
		$('#sitestaffr-upgrade-due-today').text(dollarsFromCents(a.due));
		$('#sitestaffr-upgrade-then-label').text(renews ? 'Then, from ' + renews : 'Then');
		$('#sitestaffr-upgrade-then').text(wholeDollars(a.term) + a.per);
		var $pace = $('#sitestaffr-upgrade-pace-note');
		$pace.find('span').text(pace > 0 ? 'At this pace you use about ' + pace + ' voice minutes a month.' : '');
		$pace.toggle(pace > 0);

		$('#sitestaffr-upgrade-loading').hide();
		$('#sitestaffr-upgrade-error').hide();
		$('#sitestaffr-upgrade-preview').show();
		$('#sitestaffr-upgrade-footer').show();
	}

	$(document).on('click', '.sitestaffr-upgrade-plan-card[data-plan]', function(e) {
		e.preventDefault();
		if (!upgradeController) {
			return;
		}
		$('#sitestaffr-upgrade-loading').show();
		$('#sitestaffr-upgrade-error').hide();
		$('#sitestaffr-upgrade-preview').hide();
		$('#sitestaffr-upgrade-footer').hide();
		$('#sitestaffr-upgrade-processing').hide();
		$('#sitestaffr-upgrade-confirm').prop('disabled', false);
		upgradeController.open();
		fetchPreview(true).done(function(data) {
			fillMoveCard(data);
			fillUpgradeModal(data);
		}).fail(showUpgradeError);
	});

	// Continue to payment: the middleware opens a Stripe Checkout for the new plan.
	$(document).on('click', '#sitestaffr-upgrade-confirm', function(e) {
		e.preventDefault();
		var plan = String($move.data('plan') || '');
		if (!plan) {
			return;
		}
		$('#sitestaffr-upgrade-confirm').prop('disabled', true);
		$('#sitestaffr-upgrade-footer').hide();
		$('#sitestaffr-upgrade-processing').show();

		$.post(config.ajaxUrl, {
			action: 'sitestaffr_execute_upgrade',
			nonce: config.upgradeNonce,
			plan_name: plan
		})
			.done(function(response) {
				if (response && response.success && response.data && response.data.checkout_url) {
					window.location.href = response.data.checkout_url;
					return;
				}
				var message = (response && response.data && response.data.message) ? response.data.message : 'The move did not start. Please try again.';
				showUpgradeError(message);
			})
			.fail(function() {
				showUpgradeError('Could not reach the server. Please check your connection and try again.');
			});
	});

	// Cancel button (close X, backdrop, and Esc are component-handled)
	$(document).on('click', '#sitestaffr-upgrade-modal .sitestaffr-modal-cancel', function(e) {
		e.preventDefault();
		if (upgradeController) {
			upgradeController.close();
		}
	});

})(jQuery);
