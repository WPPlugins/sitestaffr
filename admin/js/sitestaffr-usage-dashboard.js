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
	// Move up a plan (#592 round 6, 1-rev1): from the plan card or from Keep voice answering
	// ====================================================================

	var $upgradeModal = $('#sitestaffr-upgrade-modal');
	// Asked again every time the window opens, because checkout prices the credit at the moment of
	// the click; a price fetched when the page loaded can be days old.
	function fetchPreview() {
		return $.post(config.ajaxUrl, {
			action: 'sitestaffr_preview_upgrade',
			nonce: config.upgradeNonce,
			plan_name: String($upgradeModal.data('plan') || '')
		}).then(function(response) {
			if (!response || !response.success || !response.data) {
				var message = (response && response.data && response.data.message) ? response.data.message : 'Could not get today\'s price. Please try again.';
				return $.Deferred().reject(message).promise();
			}
			return response.data;
		}, function(xhr) {
			var body = xhr && xhr.responseJSON;
			if (body && body.data && body.data.message) {
				return $.Deferred().reject(body.data.message).promise();
			}
			return $.Deferred().reject('Could not reach the server. Please check your connection and try again.').promise();
		});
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
		var label = String($upgradeModal.data('plan-label') || '');
		var current = String($upgradeModal.data('current-label') || '');
		var renews = String($upgradeModal.data('renews') || '');
		// The preview's own renewal date wins over the one the page was drawn with, which can be a day
		// old in a tab left open overnight (security review, #599).
		var next = data.next_renewal_date ? new Date(data.next_renewal_date) : null;
		if (next && !isNaN(next.getTime())) {
			var parts = {};
			new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'America/New_York' }).formatToParts(next).forEach(function(p) {
				parts[p.type] = p.value;
			});
			if (parts.month && parts.day) {
				renews = parts.month + ' ' + parts.day;
				var n = parseInt(parts.day, 10);
				var suffix = (n % 100 >= 11 && n % 100 <= 13) ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] || 'th');
				$('#sitestaffr-upgrade-day').text(n + suffix);
			}
		}

		// One renewal date: the new plan starts today, so the billing date moves to today's (#480).
		$('#sitestaffr-upgrade-next-price').text(wholeDollars(a.term) + a.per);
		$('#sitestaffr-upgrade-due-today').text(dollarsFromCents(a.due));
		$('#sitestaffr-upgrade-how').text(
			a.credit > 0
				? dollarsFromCents(a.term) + ' for ' + label + ', less ' + dollarsFromCents(a.credit) + ' for your unused ' + current + ' days'
				: dollarsFromCents(a.term) + ' for ' + label + (data.billing_interval === 'year' ? ', the first year' : ', the first month')
		);
		$('#sitestaffr-upgrade-then-label').text(renews ? 'Then, from ' + renews : 'Then');
		$('#sitestaffr-upgrade-then').text(wholeDollars(a.term) + a.per);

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
		$('#sitestaffr-upgrade-next-price').text('');
		$('#sitestaffr-upgrade-loading').show();
		$('#sitestaffr-upgrade-error').hide();
		$('#sitestaffr-upgrade-preview').hide();
		$('#sitestaffr-upgrade-footer').hide();
		$('#sitestaffr-upgrade-processing').hide();
		$('#sitestaffr-upgrade-confirm').prop('disabled', false);
		upgradeController.open();
		fetchPreview().done(fillUpgradeModal).fail(showUpgradeError);
	});

	// Continue to payment: the middleware opens a Stripe Checkout for the new plan.
	$(document).on('click', '#sitestaffr-upgrade-confirm', function(e) {
		e.preventDefault();
		var plan = String($upgradeModal.data('plan') || '');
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

	// ====================================================================
	// Tooltips (#592 round 5, mockup 3): hover, tap or tab to any bar, day, ring or donut
	// ====================================================================

	// The charts are drawn in PHP; each target carries its tooltip as data-tip-h (heading), data-tip
	// (lines, split on "|") and, inside a chart, data-ax/data-ay (where it points, in chart units).
	// One tooltip shows at a time.
	var tipEl = null;
	var tipOn = null;

	function tipBox() {
		if (!tipEl) {
			tipEl = document.createElement('div');
			tipEl.className = 'sitestaffr-ub-tip';
			tipEl.setAttribute('role', 'tooltip');
			tipEl.hidden = true;
			document.body.appendChild(tipEl);
		}
		return tipEl;
	}

	// Where the tooltip points, in page pixels, and which side of it the box goes.
	function tipAnchor(el) {
		var svg = el.ownerSVGElement;
		var ax = parseFloat(el.getAttribute('data-ax'));
		if (svg && Number.isFinite(ax) && svg.viewBox && svg.viewBox.baseVal) {
			var box = svg.getBoundingClientRect();
			var vb = svg.viewBox.baseVal;
			var k = Math.min(box.width / vb.width, box.height / vb.height);
			var padX = (box.width - vb.width * k) / 2;
			var padY = (box.height - vb.height * k) / 2;
			return {
				x: box.left + padX + (ax - vb.x) * k,
				y: box.top + padY + (parseFloat(el.getAttribute('data-ay')) - vb.y) * k,
				side: 'above'
			};
		}
		var r = el.getBoundingClientRect();
		var side = el.getAttribute('data-tip-pos') || 'above';
		if (side === 'below') {
			return { x: r.left + r.width / 2, y: r.bottom, side: 'below' };
		}
		if (side === 'right') {
			return { x: r.right, y: r.top + r.height / 2, side: 'right' };
		}
		return { x: r.left + r.width / 2, y: r.top, side: 'above' };
	}

	function showTip(el) {
		if (tipOn === el) {
			return;
		}
		hideTip();
		var box = tipBox();
		var head = document.createElement('b');
		head.textContent = el.getAttribute('data-tip-h') || '';
		box.textContent = '';
		box.appendChild(head);
		(el.getAttribute('data-tip') || '').split('|').forEach(function(line) {
			if (line) {
				var row = document.createElement('span');
				row.textContent = line;
				box.appendChild(row);
			}
		});
		box.hidden = false;
		tipOn = el;
		el.classList.add('is-on');

		if (el.getAttribute('data-dot') && el.ownerSVGElement) {
			var dot = el.ownerSVGElement.querySelector('.hpt');
			if (dot) {
				dot.setAttribute('cx', el.getAttribute('data-ax'));
				dot.setAttribute('cy', el.getAttribute('data-ay'));
				dot.setAttribute('visibility', 'visible');
			}
		}

		var a = tipAnchor(el);
		var w = box.offsetWidth;
		var h = box.offsetHeight;
		var gap = 10;
		var left;
		var top;
		if (a.side === 'right') {
			left = a.x + gap;
			top = a.y - h / 2;
		} else {
			left = a.x - w / 2;
			top = a.side === 'below' ? a.y + gap : a.y - h - gap;
			// No room above: below instead.
			if (top < 8) {
				top = a.y + gap;
			}
		}
		var maxLeft = document.documentElement.clientWidth - w - 8;
		left = Math.max(8, Math.min(left, maxLeft));
		box.style.left = (left + window.pageXOffset) + 'px';
		box.style.top = (top + window.pageYOffset) + 'px';
	}

	function hideTip() {
		if (!tipOn) {
			return;
		}
		tipOn.classList.remove('is-on');
		if (tipOn.ownerSVGElement) {
			var dot = tipOn.ownerSVGElement.querySelector('.hpt');
			if (dot) {
				dot.setAttribute('visibility', 'hidden');
			}
		}
		tipOn = null;
		if (tipEl) {
			tipEl.hidden = true;
		}
	}

	var tipTargets = '.sitestaffr-ub [data-tip-h]';
	$(document).on('mouseenter focusin', tipTargets, function() {
		showTip(this);
	});
	$(document).on('mouseleave focusout', tipTargets, function() {
		if (tipOn === this) {
			hideTip();
		}
	});
	// A tap on a phone opens it; a tap anywhere else closes it.
	$(document).on('touchstart', function(e) {
		var target = $(e.target).closest(tipTargets)[0];
		if (target) {
			showTip(target);
		} else {
			hideTip();
		}
	});
	$(document).on('keydown', function(e) {
		if (e.key === 'Escape') {
			hideTip();
		}
	});
	// The box is placed in page coordinates, so a scroll keeps it beside its target; a resize moves the target.
	$(window).on('resize', hideTip);

})(jQuery);
